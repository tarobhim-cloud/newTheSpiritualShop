<?php
namespace App\Services;

use App\Core\{DB, UserError};

class Refunds
{
    /** Records a request. No money moves until an admin processes it. */
    public static function request(string $purpose, int $id, int $userId, float $amount, string $reason, ?int $paymentId = null): int
    {
        $col = $purpose === 'order' ? 'order_id' : 'booking_id';
        // After a double payment, prefer the one that is not already being refunded.
        $paymentId ??= (int)DB::val("SELECT p.id FROM payments p WHERE p.$col = ? AND p.status IN ('paid','partially_refunded') ORDER BY EXISTS (SELECT 1 FROM refunds r WHERE r.payment_id = p.id AND r.status IN ('requested','initiated')), p.id LIMIT 1", [$id]) ?: null;
        $open = DB::val("SELECT id FROM refunds WHERE $col = ? AND payment_id <=> ? AND status IN ('requested','initiated')", [$id, $paymentId]);
        if ($open) { return (int)$open; }
        $rid = DB::insert('refunds', ['refund_no' => ref_no('RF'), $col => $id, 'payment_id' => $paymentId, 'user_id' => $userId, 'amount' => $amount, 'reason' => mb_substr($reason, 0, 500)]);
        Notify::admins('Refund request: ' . money($amount), $reason, 'admin/refunds');
        return $rid;
    }

    private static function load(int $id): array
    {
        $r = DB::row('SELECT * FROM refunds WHERE id = ?', [$id]);
        $p = $r && $r['payment_id'] ? DB::row('SELECT * FROM payments WHERE id = ?', [$r['payment_id']]) : null;
        if (!$p) { throw new UserError('No paid transaction is linked to this refund.'); }
        return [$r, $p];
    }

    /** Sends the refund to the gateway. The status change happens first, so a double click cannot refund twice. */
    public static function process(int $id, float $amount): string
    {
        $new = ref_no('RF');
        DB::tx(function () use ($id, $amount, $new) {
            [$r, $p] = self::load($id);
            DB::row('SELECT id FROM payments WHERE id = ? FOR UPDATE', [$p['id']]);
            $held = (float)DB::val("SELECT COALESCE(SUM(amount), 0) FROM refunds WHERE payment_id = ? AND id <> ? AND status IN ('initiated','refunded')", [$p['id'], $id]);
            if ($amount <= 0 || $amount > round($p['amount'] - $held, 2) + 0.001) { throw new UserError('You can refund up to ' . money($p['amount'] - $held) . ' on this payment.'); }
            $n = DB::update('refunds', ['status' => 'initiated', 'amount' => $amount, 'refund_no' => $r['status'] === 'failed' ? $new : $r['refund_no'], 'gateway_refund_id' => '', 'gateway_message' => ''], "id = ? AND status IN ('requested','failed')", [$id]);
            if (!$n) { throw new UserError('This refund is already being processed.'); }
        });
        [$r, $p] = self::load($id);
        $res = Gateway::make($p['gateway'], $p['environment'])->refund($p, $r);
        Payments::log((int)$p['id'], 'refund', json_encode($res));
        return self::apply($id, $res);
    }

    /** Asks the gateway how an initiated refund is going. */
    public static function check(int $id): string
    {
        [$r, $p] = self::load($id);
        if ($r['status'] !== 'initiated') { return $r['status']; }
        $res = Gateway::make($p['gateway'], $p['environment'])->refundStatus($p, $r);
        return self::apply($id, $res);
    }

    private static function apply(int $id, array $res): string
    {
        return DB::tx(function () use ($id, $res) {
            $r = DB::row('SELECT * FROM refunds WHERE id = ? FOR UPDATE', [$id]);
            if ($r['status'] !== 'initiated') { return $r['status']; }
            // "unknown" means no answer: it may have gone through, so it stays open until checked.
            $status = $res['status'] === 'unknown' ? 'initiated' : $res['status'];
            DB::update('refunds', ['status' => $status, 'gateway_refund_id' => ($res['id'] ?? '') ?: $r['gateway_refund_id'], 'gateway_message' => mb_substr($res['message'] ?? '', 0, 250)], 'id = ?', [$id]);
            self::sync($r);
            if ($status === 'refunded') {
                [$no, $link] = $r['order_id'] ? [DB::val('SELECT order_no FROM orders WHERE id = ?', [$r['order_id']]), 'orders'] : [DB::val('SELECT booking_no FROM pandit_bookings WHERE id = ?', [$r['booking_id']]), 'bookings'];
                Notify::user((int)$r['user_id'], 'Refund processed: ' . money($r['amount']), "Your refund for $no has been processed. Banks usually take 5 to 7 working days to show it.", "account/$link/$no");
            }
            return $status;
        });
    }

    /** Brings payment, order and booking in line with their refunds. */
    private static function sync(array $r): void
    {
        $p = DB::row('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$r['payment_id']]);
        $done = (float)DB::val("SELECT COALESCE(SUM(amount), 0) FROM refunds WHERE payment_id = ? AND status = 'refunded'", [$p['id']]);
        $busy = (int)DB::val("SELECT COUNT(*) FROM refunds WHERE payment_id = ? AND status = 'initiated'", [$p['id']]);
        $state = $done >= $p['amount'] - 0.009 ? 'refunded' : ($busy ? 'refund_initiated' : ($done > 0 ? 'partially_refunded' : 'paid'));
        DB::update('payments', ['status' => $state, 'refund_status' => $state === 'paid' ? '' : $state, 'refunded_amount' => $done], 'id = ?', [$p['id']]);
        // A duplicate payment is refunded without touching the order it duplicated.
        $col = $r['order_id'] ? 'order_id' : 'booking_id';
        if (DB::val("SELECT COUNT(*) FROM payments WHERE $col = ? AND id <> ? AND status IN ('paid','partially_refunded','refund_initiated')", [$r[$col], $p['id']])) { return; }
        if ($r['order_id']) {
            $o = DB::row('SELECT * FROM orders WHERE id = ?', [$r['order_id']]);
            DB::update('orders', ['payment_status' => $state] + ($state === 'refunded' ? ['status' => 'refunded'] : []), 'id = ?', [$r['order_id']]);
            if ($state === 'refunded' && $o['status'] !== 'refunded') {
                Orders::history('order', (int)$r['order_id'], 'refunded', 'Refund confirmed by gateway');
                DB::run("UPDATE digital_downloads d JOIN order_items i ON i.id = d.order_item_id SET d.status = 'revoked' WHERE i.order_id = ?", [$r['order_id']]);
            }
        } else {
            $b = DB::row('SELECT * FROM pandit_bookings WHERE id = ?', [$r['booking_id']]);
            DB::update('pandit_bookings', ['payment_status' => $state] + ($state === 'refunded' ? ['status' => 'refunded'] : []), 'id = ?', [$r['booking_id']]);
            if ($state === 'refunded' && $b['status'] !== 'refunded') {
                Orders::history('booking', (int)$r['booking_id'], 'refunded', 'Refund confirmed by gateway');
                DB::update('commission_records', ['status' => 'reversed'], "booking_id = ? AND status = 'pending'", [$r['booking_id']]);
            }
        }
    }

    public static function reject(int $id, string $note): void
    {
        $r = DB::row('SELECT * FROM refunds WHERE id = ?', [$id]);
        if (!DB::update('refunds', ['status' => 'rejected', 'admin_note' => $note], "id = ? AND status IN ('requested','failed')", [$id])) { throw new UserError('This refund cannot be declined now.'); }
        Notify::user((int)$r['user_id'], 'Refund request declined', $note ?: 'Please contact us if you have questions.', 'account/payments');
    }

    public static function poll(): void
    {
        foreach (DB::col("SELECT id FROM refunds WHERE status = 'initiated' AND updated_at < ? LIMIT 10", [date('Y-m-d H:i:s', time() - 1800)]) as $id) {
            try { self::check((int)$id); DB::run('UPDATE refunds SET updated_at = ? WHERE id = ?', [now(), $id]); } catch (UserError $e) {}
        }
    }
}
