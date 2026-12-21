<?php
namespace App\Controllers;

use App\Core\{Auth, Crypto, DB, HttpError, Upload, UserError};
use App\Services\{Bookings, Catalog, Notify};

/** Pandit dashboard. Every query is limited to the signed-in pandit's own records. */
class Pandit
{
    private array $me = [];

    public function __construct()
    {
        $this->me = DB::row('SELECT * FROM pandits WHERE user_id = ?', [Auth::id()]) ?? [];
        if (Auth::is('pandit') && !$this->me) { throw new HttpError('Your pandit profile is missing. Please contact us.', 404); }
    }

    private function page(string $view, string $title, array $d = []): void { panel('pandit/' . $view, $d + ['title' => $title, 'area' => 'pandit', 'me' => $this->me]); }

    private function approved(): void { if ($this->me['status'] !== 'approved') { throw new UserError('This opens once your profile is approved.'); } }

    // Field handling shared with registration and the admin form -------------
    public static function profileInput(): array
    {
        $exp = post('experience_years');
        if (!ctype_digit($exp) || $exp > 80) { throw new UserError('Please enter your years of experience as a number.'); }
        return [
            'whatsapp' => post('whatsapp') !== '' ? clean_phone(post('whatsapp'), 'WhatsApp number') : '', 'address' => need('address', 'Address', 400), 'city' => need('city', 'City', 80), 'state' => need_state(), 'pincode' => need_pin(),
            'languages' => need('languages', 'Languages'), 'experience_years' => (int)$exp, 'specialization' => post('specialization', '', 255), 'qualification' => post('qualification', '', 255),
            'service_areas' => post('service_areas', '', 400), 'bio' => post('bio', '', 3000),
        ];
    }

    public static function saveCategories(int $pid): void
    {
        DB::run('DELETE FROM pandit_category_map WHERE pandit_id = ?', [$pid]);
        $valid = array_keys(Catalog::cats('pandit_categories', false));
        foreach (array_unique(array_map('intval', (array)($_POST['categories'] ?? []))) as $c) { if (in_array($c, $valid)) { DB::insert('pandit_category_map', ['pandit_id' => $pid, 'category_id' => $c]); } }
    }

    /** Reads services[id] = price. An empty price means the service is not offered. */
    public static function saveServices(int $pid): void
    {
        $in = (array)($_POST['services'] ?? []);
        foreach (DB::all('SELECT id, name FROM pooja_services') as $s) {
            $v = str_replace([',', '₹', ' '], '', (string)($in[$s['id']] ?? ''));
            if ($v === '') { DB::run('DELETE FROM pandit_services WHERE pandit_id = ? AND service_id = ?', [$pid, $s['id']]); continue; }
            if (!is_numeric($v) || $v < 1 || $v > 999999) { throw new UserError('Please enter a valid charge for ' . $s['name'] . '.'); }
            DB::run('INSERT INTO pandit_services (pandit_id, service_id, price) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE price = VALUES(price), status = 1', [$pid, $s['id'], round((float)$v, 2)]);
        }
    }

    /** Reads avail[weekday][from|to], plus an optional second shift. */
    public static function saveAvailability(int $pid): void
    {
        $rows = [];
        foreach ((array)($_POST['avail'] ?? []) as $day => $a) {
            if ((int)$day < 0 || (int)$day > 6 || empty($a['on'])) { continue; }
            $prev = null;
            foreach ([['from', 'to'], ['from2', 'to2']] as [$f, $t]) {
                $s = (string)($a[$f] ?? '');
                $e = (string)($a[$t] ?? '');
                if ($s === '' && $e === '') { continue; }
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $s) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $e) || $s >= $e || ($prev && $s < $prev)) { throw new UserError('Please check the times for ' . ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'][(int)$day] . '. The end must be after the start.'); }
                $rows[] = [(int)$day, $s, $e];
                $prev = $e;
            }
        }
        DB::run('DELETE FROM pandit_availability WHERE pandit_id = ?', [$pid]);
        foreach ($rows as [$d, $s, $e]) { DB::insert('pandit_availability', ['pandit_id' => $pid, 'weekday' => $d, 'start_time' => $s, 'end_time' => $e]); }
    }

    public static function availabilityOf(int $pid): array
    {
        $o = [];
        foreach (DB::all('SELECT * FROM pandit_availability WHERE pandit_id = ? ORDER BY weekday, start_time', [$pid]) as $r) { $o[$r['weekday']][] = [substr($r['start_time'], 0, 5), substr($r['end_time'], 0, 5)]; }
        return $o;
    }

    // Dashboard -------------------------------------------------------------
    public function index(): void
    {
        $id = $this->me['id'];
        $n = fn(string $w) => DB::val("SELECT COUNT(*) FROM pandit_bookings WHERE pandit_id = ? AND payment_status = 'paid' AND $w", [$id]);
        $this->page('index', 'Dashboard', [
            'stats' => [
                ['Total bookings', $n('1 = 1'), 'calendar2-week', 'pandit/bookings'],
                ['Waiting for you', $n("status = 'booking_requested'"), 'bell', 'pandit/bookings?view=requests'],
                ['Upcoming', $n("status IN ('accepted','confirmed','rescheduled','in_progress')"), 'calendar2-check', 'pandit/bookings?view=upcoming'],
                ['Completed', $n("status = 'completed'"), 'check2-circle', 'pandit/bookings?view=completed'],
                ['Total earnings', money(DB::val("SELECT COALESCE(SUM(pandit_earning),0) FROM commission_records WHERE pandit_id = ? AND status <> 'reversed'", [$id])), 'cash-stack', 'pandit/earnings'],
                ['Pending payout', money(DB::val("SELECT COALESCE(SUM(pandit_earning),0) FROM commission_records WHERE pandit_id = ? AND status IN ('pending','in_payout')", [$id])), 'hourglass-split', 'pandit/payouts'],
                ['Average rating', $this->me['rating_count'] ? number_format((float)$this->me['rating_avg'], 1) . ' / 5' : 'No reviews', 'star', 'pandit/reviews'],
            ],
            'next' => $this->rows("b.status IN ('booking_requested','accepted','confirmed','rescheduled') AND b.booking_date >= '" . date('Y-m-d') . "'", 6),
        ]);
    }

    private function rows(string $w, int $limit): array { return DB::all("SELECT b.* FROM pandit_bookings b WHERE b.pandit_id = ? AND b.payment_status <> 'unpaid' AND b.status <> 'pending_payment' AND $w ORDER BY b.booking_date, b.start_time LIMIT $limit", [$this->me['id']]); }

    public function profile(): void
    {
        $this->page('profile', 'My profile', ['cats' => Catalog::cats('pandit_categories'), 'mine' => DB::col('SELECT category_id FROM pandit_category_map WHERE pandit_id = ?', [$this->me['id']]), 'payout' => json_decode(Crypto::decrypt($this->me['payout_details']), true) ?: []]);
    }

    public static function payoutInput(array $old): string
    {
        $d = ['holder' => post('pay_holder', '', 120), 'bank' => post('pay_bank', '', 120), 'ifsc' => strtoupper(post('pay_ifsc', '', 11)), 'upi' => post('pay_upi', '', 80)];
        $acc = preg_replace('/\s/', '', post('pay_account', '', 30));
        $d['account'] = $acc !== '' ? $acc : ($old['account'] ?? ''); // the saved number is shown masked, so an empty field keeps it
        if ($acc !== '' && !preg_match('/^\d{8,18}$/', $acc)) { throw new UserError('Please check the bank account number.'); }
        if ($d['ifsc'] !== '' && !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $d['ifsc'])) { throw new UserError('Please check the IFSC code.'); }
        return Crypto::encrypt(json_encode($d));
    }

    public function profileSave(): void
    {
        $d = self::profileInput();
        $d['payout_details'] = self::payoutInput(json_decode(Crypto::decrypt($this->me['payout_details']), true) ?: []);
        if (Upload::has('photo')) { $d['photo'] = Upload::image($_FILES['photo'], 'pandits', 800); Upload::delete($this->me['photo']); }
        DB::tx(function () use ($d) {
            DB::update('users', ['name' => need('name', 'Full name', 120), 'phone' => clean_phone(post('phone'))], 'id = ?', [Auth::id()]);
            DB::update('pandits', $d, 'id = ?', [$this->me['id']]);
            self::saveCategories((int)$this->me['id']);
        });
        flash('success', 'Your profile is saved.');
        redirect('pandit/profile');
    }

    public function password(): void { Customer::changePassword(); }

    public function services(): void { $this->page('services', 'My services and charges', ['services' => DB::all('SELECT s.*, c.name AS category, ps.price FROM pooja_services s JOIN pandit_categories c ON c.id = s.category_id LEFT JOIN pandit_services ps ON ps.service_id = s.id AND ps.pandit_id = ? WHERE s.status = 1 ORDER BY c.sort_order, s.name', [$this->me['id']])]); }

    public function servicesSave(): void { DB::tx(fn() => self::saveServices((int)$this->me['id'])); flash('success', 'Your services and charges are saved.'); redirect('pandit/services'); }

    public function availability(): void
    {
        $m = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', get('month')) ? get('month') : date('Y-m');
        $end = date('Y-m-t', strtotime("$m-01"));
        $this->page('availability', 'Availability calendar', [
            'avail' => self::availabilityOf((int)$this->me['id']), 'month' => $m, 'blocked' => DB::pairs('SELECT blocked_date, reason FROM pandit_blocked_dates WHERE pandit_id = ? AND blocked_date BETWEEN ? AND ?', [$this->me['id'], "$m-01", $end]),
            'booked' => DB::pairs("SELECT booking_date, COUNT(*) FROM pandit_bookings WHERE pandit_id = ? AND booking_date BETWEEN ? AND ? AND status IN ('booking_requested','accepted','confirmed','rescheduled','in_progress','completed') GROUP BY booking_date", [$this->me['id'], "$m-01", $end]),
        ]);
    }

    public function availabilitySave(): void { DB::tx(fn() => self::saveAvailability((int)$this->me['id'])); flash('success', 'Your weekly timings are saved.'); redirect('pandit/availability'); }

    public function block(): void
    {
        $d = post('date');
        if (!preg_match('/^\d{4}-\d\d-\d\d$/', $d) || $d < date('Y-m-d')) { throw new UserError('Please choose a date from today onwards.'); }
        if (!DB::run('DELETE FROM pandit_blocked_dates WHERE pandit_id = ? AND blocked_date = ?', [$this->me['id'], $d])->rowCount()) {
            DB::insert('pandit_blocked_dates', ['pandit_id' => $this->me['id'], 'blocked_date' => $d, 'reason' => post('reason', '', 190)]);
            flash('success', dt($d) . ' is marked as a day off.');
        } else { flash('success', dt($d) . ' is open for bookings again.'); }
        redirect('pandit/availability?month=' . substr($d, 0, 7));
    }

    public function bookings(): void
    {
        $v = get('view', 'all');
        $w = ['requests' => "status = 'booking_requested'", 'upcoming' => "status IN ('accepted','confirmed','rescheduled','in_progress')", 'completed' => "status = 'completed'"][$v] ?? "status <> 'pending_payment'";
        $this->page('bookings', ['requests' => 'Booking requests', 'upcoming' => 'Upcoming bookings', 'completed' => 'Completed bookings'][$v] ?? 'All bookings', ['v' => $v, 'list' => DB::paginate('*', "pandit_bookings WHERE pandit_id = ? AND paid_at IS NOT NULL AND $w", [$this->me['id']], $v === 'completed' || $v === 'all' ? 'booking_date DESC, start_time' : 'booking_date, start_time', 15)]);
    }

    private function own(string $no): array
    {
        $b = DB::row('SELECT b.*, s.duration_minutes, s.required_samagri FROM pandit_bookings b JOIN pooja_services s ON s.id = b.service_id WHERE b.booking_no = ? AND b.pandit_id = ? AND b.paid_at IS NOT NULL', [$no, $this->me['id']]);
        if (!$b) { throw new HttpError('We could not find that booking.', 404); }
        return $b;
    }

    public function booking(string $no): void
    {
        $b = $this->own($no);
        $this->page('booking', 'Booking ' . $no, ['b' => $b, 'history' => DB::all("SELECT * FROM status_history WHERE entity = 'booking' AND entity_id = ? ORDER BY id", [$b['id']]), 'earning' => DB::row('SELECT * FROM commission_records WHERE booking_id = ?', [$b['id']])]);
    }

    public function bookingAct(string $no): void
    {
        $this->approved();
        $b = $this->own($no);
        $a = post('action');
        $note = post('note', '', 300);
        if ($a === 'reschedule') { Bookings::propose((int)$b['id'], post('date'), post('time'), $note); flash('success', 'The new time has been sent to the customer.'); }
        elseif (in_array($a, ['accepted', 'rejected', 'in_progress', 'completed'], true)) {
            if ($a === 'accepted' && $b['status'] === 'rescheduled') { throw new UserError('Please wait for the customer to answer the new time.'); }
            Bookings::setStatus((int)$b['id'], $a, $note);
            flash('success', 'Booking updated: ' . label($a) . '.');
        } else { throw new UserError('Please choose an action.'); }
        redirect('pandit/bookings/' . $no);
    }

    public function customers(): void { $this->page('customers', 'Customer details', ['rows' => DB::all("SELECT MAX(name) AS name, phone, MAX(city) AS city, COUNT(*) AS n, MAX(booking_date) AS last FROM pandit_bookings WHERE pandit_id = ? AND status IN ('accepted','confirmed','rescheduled','in_progress','completed') GROUP BY user_id, phone ORDER BY last DESC", [$this->me['id']])]); }

    public function earnings(): void
    {
        $this->page('earnings', 'Earnings', ['sum' => DB::row("SELECT COALESCE(SUM(booking_amount),0) AS total, COALESCE(SUM(commission),0) AS fee, COALESCE(SUM(pandit_earning),0) AS earn, COALESCE(SUM(IF(status = 'paid', pandit_earning, 0)),0) AS paid FROM commission_records WHERE pandit_id = ? AND status <> 'reversed'", [$this->me['id']]),
            'list' => DB::paginate('c.*, b.booking_no, b.service_name, b.booking_date', 'commission_records c JOIN pandit_bookings b ON b.id = c.booking_id WHERE c.pandit_id = ?', [$this->me['id']], 'c.id DESC', 20)]);
    }

    public function payouts(): void { $this->page('payouts', 'Payout history', ['rows' => DB::all("SELECT * FROM payout_records WHERE pandit_id = ? AND status <> 'cancelled' ORDER BY id DESC", [$this->me['id']])]); }
    public function reviews(): void { $this->page('reviews', 'Reviews', ['rows' => DB::all("SELECT r.*, u.name FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.pandit_id = ? AND r.status = 'approved' ORDER BY r.id DESC", [$this->me['id']])]); }
    public function notifications(): void { $this->page('../shared/notifications', 'Notifications', ['list' => Customer::readNotifications()]); }
    public function documents(): void { $this->page('documents', 'Verification documents', ['rows' => DB::all('SELECT * FROM pandit_documents WHERE pandit_id = ? ORDER BY id DESC', [$this->me['id']])]); }

    public function documentsSave(): void
    {
        if (!Upload::has('document')) { throw new UserError('Please choose a file.'); }
        if (DB::val('SELECT COUNT(*) FROM pandit_documents WHERE pandit_id = ?', [$this->me['id']]) >= 15) { throw new UserError('You have reached the limit of 15 documents.'); }
        DB::insert('pandit_documents', ['pandit_id' => $this->me['id'], 'doc_type' => post('doc_type', 'Identity proof', 60), 'path' => Upload::private($_FILES['document'], 'documents', 8), 'original_name' => mb_substr($_FILES['document']['name'], 0, 190)]);
        Notify::admins('New verification document', Auth::user()['name'] . ' uploaded a document.', 'admin/pandits/edit/' . $this->me['id']);
        flash('success', 'Your document is uploaded and will be checked.');
        redirect('pandit/documents');
    }

    public function document(string $id): void
    {
        $d = DB::row('SELECT * FROM pandit_documents WHERE id = ? AND pandit_id = ?', [(int)$id, $this->me['id']]);
        if (!$d) { throw new HttpError('Document not found.', 404); }
        Upload::send($d['path'], $d['original_name'], true);
    }
}
