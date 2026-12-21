<?php
namespace App\Services;

use App\Core\{DB, UserError};

/** Starts payments and applies verified results. Nothing else may mark an order or booking as paid. */
class Payments
{
    public static function log(?int $id, string $event, string $detail = ''): void
    {
        DB::insert('payment_logs', ['payment_id' => $id, 'event' => $event, 'detail' => mb_substr($detail, 0, 4000)]);
    }

    private static function target(string $purpose, int $id): ?array
    {
        return $purpose === 'order'
            ? DB::row("SELECT id, user_id, order_no AS no, total AS amount, name, email, phone, status, payment_status, (status = 'pending' AND payment_status IN ('unpaid','failed')) AS payable FROM orders WHERE id = ?", [$id])
            : DB::row("SELECT id, user_id, booking_no AS no, amount, name, email, phone, status, payment_status, (status = 'pending_payment' AND payment_status IN ('unpaid','failed') AND hold_expires_at > ?) AS payable FROM pandit_bookings WHERE id = ?", [now(), $id]);
    }

    /** Creates a gateway order for an unpaid order or booking and returns the payment row. */
    public static function start(string $purpose, int $id, string $gateway): array
    {
        if (self::settleOpen($purpose, $id)) { throw new UserError('This has already been paid. Thank you!'); }
        $t = self::target($purpose, $id);
        if (!$t || !$t['payable']) { throw new UserError($purpose === 'booking' ? 'The time held for this booking has ended. Please book again.' : 'This order can no longer be paid. Please place it again.'); }
        if ((float)$t['amount'] <= 0) { throw new UserError('There is nothing to pay.'); }
        $cfg = array_values(array_filter(Gateway::active(), fn($g) => $g['gateway'] === $gateway))[0] ?? null;
        if (!$cfg) { throw new UserError('Online payment is not available right now. Please contact us.'); }

        $no = ref_no('PAY');
        $pid = DB::insert('payments', ['payment_no' => $no, 'purpose' => $purpose, ($purpose === 'order' ? 'order_id' : 'booking_id') => $id, 'user_id' => $t['user_id'], 'gateway' => $gateway, 'environment' => $cfg['environment'], 'amount' => $t['amount']]);
        $p = DB::row('SELECT * FROM payments WHERE id = ?', [$pid]);
        $r = Gateway::make($gateway)->create($p, ['name' => $t['name'], 'email' => $t['email'], 'phone' => $t['phone'], 'note' => $t['no']], abs_url('payment/return/' . $no), abs_url('webhooks/' . $gateway));
        if (!empty($r['error'])) {
            DB::update('payments', ['status' => 'failed', 'gateway_message' => mb_substr($r['error'], 0, 250)], 'id = ?', [$pid]);
            self::log($pid, 'create_failed', $r['error']);
            log_line('payment', "$no create failed: {$r['error']}");
            throw new UserError('We could not start the payment. Please try again in a minute, or choose another method.');
        }
        DB::update('payments', ['status' => 'pending', 'gateway_order_id' => $r['order_id'], 'session_id' => $r['session']], 'id = ?', [$pid]);
        self::log($pid, 'created', 'Gateway order ' . $r['order_id']);
        return DB::row('SELECT * FROM payments WHERE id = ?', [$pid]);
    }

    /** Asks the gateway about one payment and applies the answer. Safe to call any number of times. */
    public static function verify(int $id, string $source): string
    {
        $p = DB::row('SELECT * FROM payments WHERE id = ?', [$id]);
        if (!$p) { return 'failed'; }
        if (!in_array($p['status'], ['created', 'pending', 'failed', 'cancelled'], true) || !$p['gateway_order_id']) { return $p['status']; }
        $r = Gateway::make($p['gateway'], $p['environment'])->fetch($p);
        self::log($id, 'verify:' . $source, json_encode(['status' => $r['status'], 'message' => $r['message'] ?? '', 'payment_id' => $r['payment_id'] ?? '']));
        if (!empty($r['unreachable'])) { return $p['status'] === 'created' ? 'pending' : $p['status']; }

        return DB::tx(function () use ($id, $r) {
            $p = DB::row('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$id]);
            foreach ($r['transactions'] ?? [] as $t) {
                if ($p['gateway'] !== 'cashfree') { break; }
                DB::run('INSERT INTO cashfree_transactions (payment_id, cf_payment_id, cf_order_id, status, amount, method, bank_reference, message, transaction_time) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status = VALUES(status), message = VALUES(message), bank_reference = VALUES(bank_reference)', [
                    $id, $t['id'], $r['cf_order_id'] ?? '', $t['status'], $t['amount'], mb_substr($t['method'], 0, 40), mb_substr($t['ref'], 0, 80), mb_substr($t['message'], 0, 250), $t['time'] ? date('Y-m-d H:i:s', strtotime($t['time'])) : null,
                ]);
            }
            if (!in_array($p['status'], ['created', 'pending', 'failed', 'cancelled'], true)) { return $p['status']; } // another request got here first
            if ($r['status'] === 'paid') {
                if (abs((float)$r['amount'] - (float)$p['amount']) > 0.009 || $r['currency'] !== 'INR') {
                    self::log($id, 'amount_mismatch', "Expected {$p['amount']}, gateway says {$r['amount']} {$r['currency']}");
                    Notify::admins('Payment needs review: ' . $p['payment_no'], 'The amount the gateway reported does not match the order.', 'admin/payments/view/' . $id);
                    return $p['status'];
                }
                self::applyPaid($p, $r);
                return 'paid';
            }
            $new = ['failed' => 'failed', 'closed' => 'cancelled'][$r['status']] ?? 'pending';
            DB::update('payments', ['status' => $new, 'gateway_message' => mb_substr($r['message'] ?? '', 0, 250)], 'id = ?', [$id]);
            if ($new !== 'pending') {
                $table = $p['purpose'] === 'order' ? 'orders' : 'pandit_bookings';
                DB::update($table, ['payment_status' => 'failed'], "id = ? AND payment_status = 'unpaid'", [$p['order_id'] ?: $p['booking_id']]);
            }
            return $new;
        });
    }

    private static function applyPaid(array $p, array $r): void
    {
        DB::update('payments', ['status' => 'paid', 'gateway_payment_id' => $r['payment_id'] ?: null, 'method' => mb_substr($r['method'] ?? '', 0, 40), 'reference' => mb_substr($r['reference'] ?? '', 0, 80), 'gateway_message' => '', 'paid_at' => now()], 'id = ?', [$p['id']]);
        self::log((int)$p['id'], 'paid', 'Verified with ' . $p['gateway']);
        $col = $p['purpose'] === 'order' ? 'order_id' : 'booking_id';
        $target = (int)$p[$col];
        $dup = DB::val("SELECT COUNT(*) FROM payments WHERE $col = ? AND id <> ? AND status IN ('paid','refund_initiated','partially_refunded','refunded')", [$target, $p['id']]);
        if ($dup) { // the customer paid twice, e.g. in two tabs
            Refunds::request($p['purpose'], $target, (int)$p['user_id'], (float)$p['amount'], 'Duplicate payment ' . $p['payment_no'], (int)$p['id']);
            Notify::admins('Duplicate payment ' . $p['payment_no'], 'The customer paid twice. A refund request is ready for you to process.', 'admin/refunds');
            return;
        }
        $p['purpose'] === 'order' ? Orders::markPaid($target, $p['gateway']) : Bookings::markPaid($target, $p['gateway']);
    }

    /** Re-checks unfinished payments of an order or booking. True when it turns out to be paid. */
    public static function settleOpen(string $purpose, int $id): bool
    {
        $col = $purpose === 'order' ? 'order_id' : 'booking_id';
        foreach (DB::col("SELECT id FROM payments WHERE $col = ? AND status IN ('created','pending','failed') AND gateway_order_id IS NOT NULL ORDER BY id DESC LIMIT 5", [$id]) as $pid) { self::verify((int)$pid, 'recheck'); }
        $t = self::target($purpose, $id);
        return $t && !in_array($t['payment_status'], ['unpaid', 'failed'], true);
    }

    /** Finds payments whose customer never came back and whose webhook never arrived. */
    public static function sweep(): void
    {
        foreach (DB::col("SELECT id FROM payments WHERE status = 'pending' AND created_at BETWEEN ? AND ? ORDER BY id LIMIT 10", [date('Y-m-d H:i:s', time() - 86400), date('Y-m-d H:i:s', time() - 180)]) as $id) { self::verify((int)$id, 'sweep'); }
    }

    /** Handles a webhook. Returns the HTTP status to answer with. */
    public static function webhook(string $gateway, string $raw, array $headers): int
    {
        $ev = Gateway::make($gateway)->webhook($raw, $headers);
        if ($ev === null) {
            log_line('payment', "$gateway webhook rejected: bad signature from " . client_ip());
            return 401;
        }
        $key = hash('sha256', $gateway . $raw);
        DB::run('INSERT IGNORE INTO cashfree_webhook_events (gateway, event_key, event_type, gateway_order_id, payload) VALUES (?, ?, ?, ?, ?)', [$gateway, $key, mb_substr($ev['type'], 0, 80), mb_substr($ev['order_id'], 0, 60), $raw]);
        $row = DB::row('SELECT * FROM cashfree_webhook_events WHERE event_key = ?', [$key]);
        if ($row['processed']) { return 200; } // a repeat of something already handled
        $result = 'no matching record';
        if ($ev['refund_no'] !== '' && ($rid = DB::val('SELECT id FROM refunds WHERE refund_no = ?', [$ev['refund_no']]))) {
            $result = 'refund ' . Refunds::check((int)$rid);
        } elseif ($ev['order_id'] !== '' && ($pid = DB::val('SELECT id FROM payments WHERE gateway = ? AND gateway_order_id = ?', [$gateway, $ev['order_id']]))) {
            $status = self::verify((int)$pid, 'webhook');
            if ($status === 'pending' && preg_match('/SUCCESS|captured|order\.paid/', $ev['type'])) { return 503; } // the API is behind or unreachable: ask for a retry
            $result = 'payment ' . $status;
        }
        DB::update('cashfree_webhook_events', ['processed' => 1, 'result' => $result], 'id = ?', [$row['id']]);
        return 200;
    }
}
