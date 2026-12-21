<?php
namespace App\Services;

use App\Core\{DB, UserError};

class Bookings
{
    public const HOLD_MINUTES = 30;
    /** Statuses that do not occupy a pandit's time. */
    private const FREE = "'cancelled','rejected','refund_pending','refunded'";

    /** Bookings that block time on a date, including unexpired payment holds. */
    private static function busy(int $panditId, string $date, int $ignore = 0): array
    {
        return DB::all('SELECT start_time, end_time FROM pandit_bookings WHERE pandit_id = ? AND booking_date = ? AND id <> ? AND status NOT IN (' . self::FREE . ") AND (status <> 'pending_payment' OR hold_expires_at > ?)", [$panditId, $date, $ignore, now()]);
    }

    private static function min(string $t): int { [$h, $m] = array_map('intval', explode(':', $t)); return $h * 60 + $m; }
    private static function hm(int $m): string { return sprintf('%02d:%02d', intdiv($m, 60), $m % 60); }

    /** Start times a customer may choose, as ['HH:MM', ...]. */
    public static function slots(int $panditId, int $duration, string $date, int $ignore = 0, bool $lead = true): array
    {
        $ts = strtotime($date);
        if (!preg_match('/^\d{4}-\d\d-\d\d$/', $date) || !$ts || date('Y-m-d', $ts) !== $date) { return []; }
        $max = (int)setting('booking_window_days', '90');
        if ($date < date('Y-m-d') || $ts > strtotime("+$max days")) { return []; }
        if (DB::val('SELECT 1 FROM pandit_blocked_dates WHERE pandit_id = ? AND blocked_date = ?', [$panditId, $date])) { return []; }
        $buffer = (int)setting('booking_buffer_minutes', '30');
        $earliest = time() + ($lead ? (int)setting('booking_lead_hours', '12') * 3600 : 0);
        $busy = array_map(fn($b) => [self::min($b['start_time']) - $buffer, self::min($b['end_time']) + $buffer], self::busy($panditId, $date, $ignore));
        $out = [];
        foreach (DB::all('SELECT start_time, end_time FROM pandit_availability WHERE pandit_id = ? AND weekday = ? ORDER BY start_time', [$panditId, (int)date('w', $ts)]) as $a) {
            for ($m = self::min($a['start_time']); $m + $duration <= self::min($a['end_time']); $m += 30) {
                if (strtotime($date . ' ' . self::hm($m)) < $earliest) { continue; }
                foreach ($busy as [$s, $e]) { if ($m < $e && $m + $duration > $s) { continue 2; } }
                $out[] = self::hm($m);
            }
        }
        return array_values(array_unique($out));
    }

    /** Creates the booking and holds the slot. The pandit row is locked so two people cannot book the same time. */
    public static function create(array $user, array $pandit, array $service, float $price, string $date, string $time, array $d, string $key): array
    {
        if ($b = DB::row('SELECT * FROM pandit_bookings WHERE checkout_key = ? AND user_id = ?', [$key, $user['id']])) { return $b; }
        return DB::tx(function () use ($user, $pandit, $service, $price, $date, $time, $d, $key) {
            DB::row('SELECT id FROM pandits WHERE id = ? FOR UPDATE', [$pandit['id']]);
            $dur = (int)$service['duration_minutes'];
            if (!in_array($time, self::slots((int)$pandit['id'], $dur, $date), true)) { throw new UserError('That time has just been taken or is not available. Please choose another slot.'); }
            $id = DB::insert('pandit_bookings', [
                'booking_no' => ref_no('PBK'), 'checkout_key' => $key, 'user_id' => $user['id'], 'pandit_id' => $pandit['id'], 'service_id' => $service['id'], 'service_name' => $service['name'],
                'booking_date' => $date, 'start_time' => $time, 'end_time' => self::hm(self::min($time) + $dur), 'amount' => $price,
                'hold_expires_at' => date('Y-m-d H:i:s', time() + self::HOLD_MINUTES * 60),
            ] + $d);
            Orders::history('booking', $id, 'pending_payment', 'Slot held for ' . self::HOLD_MINUTES . ' minutes');
            return DB::row('SELECT * FROM pandit_bookings WHERE id = ?', [$id]);
        });
    }

    private static function fits(array $b): bool
    {
        $s = self::min($b['start_time']);
        $e = self::min($b['end_time']);
        foreach (self::busy((int)$b['pandit_id'], $b['booking_date'], (int)$b['id']) as $x) { if ($s < self::min($x['end_time']) && $e > self::min($x['start_time'])) { return false; } }
        return true;
    }

    /** Called only by Payments after the gateway confirms the money, inside its transaction. */
    public static function markPaid(int $id, string $gateway): void
    {
        $pid = (int)DB::val('SELECT pandit_id FROM pandit_bookings WHERE id = ?', [$id]);
        DB::row('SELECT id FROM pandits WHERE id = ? FOR UPDATE', [$pid]);
        $b = DB::row('SELECT * FROM pandit_bookings WHERE id = ? FOR UPDATE', [$id]);
        if (!$b || !in_array($b['payment_status'], ['unpaid', 'failed'], true)) { return; }
        DB::update('pandit_bookings', ['payment_status' => 'paid', 'paid_at' => now(), 'gateway' => $gateway], 'id = ?', [$id]);
        Orders::history('booking', $id, 'payment_successful', 'Payment verified');
        $when = dt($b['booking_date']) . ', ' . dt($b['start_time'], 'g:i A');
        if (!self::fits($b)) { // paid after the hold ended and someone else has the slot
            DB::update('pandit_bookings', ['status' => 'refund_pending'], 'id = ?', [$id]);
            Orders::history('booking', $id, 'refund_pending', 'The slot was taken before payment arrived');
            Refunds::request('booking', $id, (int)$b['user_id'], (float)$b['amount'], 'Slot no longer available when payment arrived');
            Notify::user((int)$b['user_id'], 'Booking ' . $b['booking_no'] . ' needs a new slot', 'Your payment arrived after the slot was released and it is now taken. We have started a refund request and will contact you.', 'account/bookings/' . $b['booking_no']);
            return;
        }
        self::move($b, 'booking_requested', 'Sent to Pandit Ji for acceptance');
        Notify::user((int)$b['user_id'], 'Booking received: ' . $b['booking_no'], "{$b['service_name']} on $when. Payment of " . money($b['amount']) . ' is received. Pandit Ji will confirm shortly.', 'account/bookings/' . $b['booking_no']);
        Notify::user((int)DB::val('SELECT user_id FROM pandits WHERE id = ?', [$pid]), 'New booking request', "{$b['service_name']} on $when in {$b['city']}. Please accept or reject it.", 'pandit/bookings/' . $b['booking_no']);
        Notify::admins('New pooja booking ' . $b['booking_no'], "{$b['service_name']}, $when, " . money($b['amount']) . '.', 'admin/bookings/view/' . $id);
    }

    private static function move(array $b, string $status, string $note): void
    {
        DB::update('pandit_bookings', ['status' => $status], 'id = ?', [$b['id']]);
        Orders::history('booking', (int)$b['id'], $status, $note);
    }

    /** Which statuses each status may follow. */
    private const FROM = [
        'accepted' => ['booking_requested', 'payment_successful', 'confirmed', 'rescheduled'],
        'confirmed' => ['booking_requested', 'payment_successful', 'accepted', 'rescheduled'],
        'rejected' => ['booking_requested', 'payment_successful', 'accepted', 'confirmed', 'rescheduled'],
        'in_progress' => ['accepted', 'confirmed'],
        'completed' => ['accepted', 'confirmed', 'in_progress'],
        'cancelled' => ['pending_payment', 'booking_requested', 'payment_successful', 'accepted', 'confirmed', 'rescheduled'],
    ];

    public static function can(array $b, string $to): bool { return in_array($b['status'], self::FROM[$to] ?? [], true) && ($to === 'cancelled' || $b['payment_status'] === 'paid'); }

    public static function setStatus(int $id, string $to, string $note = ''): void
    {
        DB::tx(function () use ($id, $to, $note) {
            $b = DB::row('SELECT b.*, p.user_id AS pandit_user FROM pandit_bookings b JOIN pandits p ON p.id = b.pandit_id WHERE b.id = ? FOR UPDATE', [$id]);
            if (!$b || !self::can($b, $to)) { throw new UserError('This booking cannot be changed to "' . label($to) . '" from its current status.'); }
            $cust = 'account/bookings/' . $b['booking_no'];
            $when = dt($b['booking_date']) . ', ' . dt($b['start_time'], 'g:i A');
            if ($to === 'completed' && $b['booking_date'] > date('Y-m-d')) { throw new UserError('A booking can be completed on or after its date.'); }
            $paid = $b['payment_status'] === 'paid';
            if ($to === 'cancelled' && $paid) {
                self::move($b, 'refund_pending', $note ?: 'Cancelled');
                Refunds::request('booking', $id, (int)$b['user_id'], (float)$b['amount'], $note ?: 'Booking cancelled');
            } else {
                self::move($b, $to, $note);
            }
            switch ($to) {
                case 'accepted':
                case 'confirmed':
                    DB::update('pandit_bookings', ['proposed_date' => null, 'proposed_time' => null], 'id = ?', [$id]);
                    Notify::user((int)$b['user_id'], 'Booking confirmed: ' . $b['booking_no'], "Pandit Ji has confirmed {$b['service_name']} on $when.", $cust);
                    if ($to === 'confirmed') { Notify::user((int)$b['pandit_user'], 'Booking confirmed: ' . $b['booking_no'], "{$b['service_name']} on $when is confirmed by the store.", 'pandit/bookings/' . $b['booking_no']); }
                    break;
                case 'rejected':
                    Notify::user((int)$b['user_id'], 'Update on booking ' . $b['booking_no'], 'Pandit Ji is not available for this booking. We will arrange another Pandit Ji or refund you in full.', $cust);
                    Notify::admins('Booking rejected: ' . $b['booking_no'], 'Assign another pandit or refund the customer. ' . $note, 'admin/bookings/view/' . $id);
                    break;
                case 'cancelled':
                    Notify::user((int)$b['user_id'], 'Booking cancelled: ' . $b['booking_no'], $paid ? 'Your refund request has been recorded.' : 'Your booking has been cancelled.', $cust);
                    if ($paid) { Notify::user((int)$b['pandit_user'], 'Booking cancelled: ' . $b['booking_no'], "{$b['service_name']} on $when has been cancelled.", 'pandit/bookings/' . $b['booking_no']); }
                    break;
                case 'completed':
                    DB::update('pandit_bookings', ['completed_at' => now()], 'id = ?', [$id]);
                    Commission::record($b);
                    Notify::user((int)$b['user_id'], 'Pooja completed: ' . $b['booking_no'], 'We hope everything went well. Please share a review of Pandit Ji.', $cust);
                    break;
            }
        });
    }

    /** Pandit proposes a new time; the customer accepts or declines it. */
    public static function propose(int $id, string $date, string $time, string $note): void
    {
        $b = DB::row('SELECT b.*, s.duration_minutes FROM pandit_bookings b JOIN pooja_services s ON s.id = b.service_id WHERE b.id = ?', [$id]);
        if (!$b || $b['payment_status'] !== 'paid' || !in_array($b['status'], ['booking_requested', 'accepted', 'confirmed', 'rescheduled'], true)) { throw new UserError('This booking cannot be rescheduled now.'); }
        if (!in_array($time, self::slots((int)$b['pandit_id'], (int)$b['duration_minutes'], $date, $id, false), true)) { throw new UserError('That time is outside your availability or already booked.'); }
        DB::update('pandit_bookings', ['proposed_date' => $date, 'proposed_time' => $time], 'id = ?', [$id]);
        self::move($b, 'rescheduled', 'New time proposed: ' . dt($date) . ', ' . dt($time, 'g:i A') . ($note ? ". $note" : ''));
        Notify::user((int)$b['user_id'], 'New time suggested for ' . $b['booking_no'], 'Pandit Ji has suggested ' . dt($date) . ', ' . dt($time, 'g:i A') . '. Please accept or decline it.', 'account/bookings/' . $b['booking_no']);
    }

    public static function answerProposal(int $id, bool $yes): void
    {
        DB::tx(function () use ($id, $yes) {
            $b = DB::row('SELECT b.*, p.user_id AS pandit_user, s.duration_minutes FROM pandit_bookings b JOIN pandits p ON p.id = b.pandit_id JOIN pooja_services s ON s.id = b.service_id WHERE b.id = ? FOR UPDATE', [$id]);
            if (!$b || $b['status'] !== 'rescheduled' || !$b['proposed_date']) { throw new UserError('There is no new time to answer.'); }
            if ($yes) { self::setTime($b, $b['proposed_date'], substr($b['proposed_time'], 0, 5)); self::move($b, 'accepted', 'Customer accepted the new time'); }
            else { self::move($b, 'booking_requested', 'Customer kept the original time'); }
            DB::update('pandit_bookings', ['proposed_date' => null, 'proposed_time' => null], 'id = ?', [$id]);
            Notify::user((int)$b['pandit_user'], 'Booking ' . $b['booking_no'] . ($yes ? ': new time accepted' : ': new time declined'), $yes ? 'The booking has moved to the time you suggested.' : 'The customer prefers the original time. Please accept or reject it.', 'pandit/bookings/' . $b['booking_no']);
        });
    }

    private static function setTime(array $b, string $date, string $time): void
    {
        DB::row('SELECT id FROM pandits WHERE id = ? FOR UPDATE', [$b['pandit_id']]);
        if (!in_array($time, self::slots((int)$b['pandit_id'], (int)$b['duration_minutes'], $date, (int)$b['id'], false), true)) { throw new UserError('That time is no longer free for this pandit.'); }
        DB::update('pandit_bookings', ['booking_date' => $date, 'start_time' => $time, 'end_time' => self::hm(self::min($time) + (int)$b['duration_minutes']), 'reminder_sent' => 0], 'id = ?', [$b['id']]);
    }

    /** Admin: move the booking to another pandit and/or time. The price the customer paid does not change. */
    public static function assign(int $id, int $panditId, string $date, string $time): void
    {
        DB::tx(function () use ($id, $panditId, $date, $time) {
            $b = DB::row('SELECT b.*, s.duration_minutes FROM pandit_bookings b JOIN pooja_services s ON s.id = b.service_id WHERE b.id = ? FOR UPDATE', [$id]);
            $p = DB::row("SELECT p.*, u.name FROM pandits p JOIN users u ON u.id = p.user_id WHERE p.id = ? AND p.status = 'approved'", [$panditId]);
            if (!$b || !$p) { throw new UserError('Please choose an approved pandit.'); }
            if (in_array($b['status'], ['completed', 'cancelled', 'refunded', 'refund_pending', 'in_progress'], true)) { throw new UserError('This booking can no longer be reassigned.'); }
            $changed = (int)$b['pandit_id'] !== $panditId;
            $b['pandit_id'] = $panditId;
            DB::update('pandit_bookings', ['pandit_id' => $panditId], 'id = ?', [$id]);
            self::setTime($b, $date, $time);
            if ($b['payment_status'] === 'paid') {
                self::move($b, $changed ? 'booking_requested' : 'confirmed', $changed ? 'Assigned to ' . $p['name'] : 'Moved to ' . dt($date) . ', ' . dt($time, 'g:i A'));
                Notify::user((int)$p['user_id'], $changed ? 'New booking request' : 'Booking time changed', "{$b['service_name']} on " . dt($date) . ', ' . dt($time, 'g:i A') . '.', 'pandit/bookings/' . $b['booking_no']);
                Notify::user((int)$b['user_id'], 'Booking updated: ' . $b['booking_no'], "{$b['service_name']} is now with {$p['name']} on " . dt($date) . ', ' . dt($time, 'g:i A') . '.', 'account/bookings/' . $b['booking_no']);
            }
        });
    }

    public static function expire(): void
    {
        foreach (DB::all("SELECT id FROM pandit_bookings WHERE status = 'pending_payment' AND hold_expires_at < ? LIMIT 20", [now()]) as $b) {
            if (Payments::settleOpen('booking', (int)$b['id'])) { continue; }
            try { self::setStatus((int)$b['id'], 'cancelled', 'Payment was not completed in time.'); } catch (UserError $e) {}
        }
    }

    public static function remind(): void
    {
        foreach (DB::all("SELECT b.*, p.user_id AS pandit_user FROM pandit_bookings b JOIN pandits p ON p.id = b.pandit_id WHERE b.status IN ('accepted','confirmed') AND b.reminder_sent = 0 AND b.booking_date IN (?, ?) LIMIT 30", [date('Y-m-d'), date('Y-m-d', strtotime('+1 day'))]) as $b) {
            if (!DB::update('pandit_bookings', ['reminder_sent' => 1], 'id = ? AND reminder_sent = 0', [$b['id']])) { continue; }
            $t = "{$b['service_name']} on " . dt($b['booking_date']) . ' at ' . dt($b['start_time'], 'g:i A') . '.';
            Notify::user((int)$b['user_id'], 'Pooja reminder: ' . $b['booking_no'], $t, 'account/bookings/' . $b['booking_no']);
            Notify::user((int)$b['pandit_user'], 'Booking reminder: ' . $b['booking_no'], $t . ' Address: ' . $b['address'] . ', ' . $b['city'], 'pandit/bookings/' . $b['booking_no']);
        }
    }
}
