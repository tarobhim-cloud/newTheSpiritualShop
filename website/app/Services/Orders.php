<?php
namespace App\Services;

use App\Core\{Auth, DB, UserError};

class Orders
{
    public const STATUSES = ['pending', 'paid', 'processing', 'packed', 'shipped', 'delivered', 'cancelled', 'returned', 'refunded'];
    /** Unpaid orders release their stock after this many minutes. */
    public const HOLD_MINUTES = 60;

    public static function history(string $entity, int $id, string $status, string $note = ''): void
    {
        DB::insert('status_history', ['entity' => $entity, 'entity_id' => $id, 'status' => $status, 'note' => mb_substr($note, 0, 400), 'user_id' => Auth::id() ?: null]);
    }

    /** Creates the order and reserves stock. The same checkout form can only ever create one order. */
    public static function place(array $user, array $d, string $key): array
    {
        if ($o = DB::row('SELECT * FROM orders WHERE checkout_key = ? AND user_id = ?', [$key, $user['id']])) { return $o; }
        $items = Cart::items();
        if (!$items) { throw new UserError('Your cart is empty.'); }
        $t = Cart::totals($items, $d['pincode'], (int)$user['id']);
        if ($t['coupon_error']) { throw new UserError($t['coupon_error'] . ' It has been removed from your order.'); }
        if ($t['ship_error']) { throw new UserError($t['ship_error']); }

        return DB::tx(function () use ($user, $d, $key, $t) {
            $id = DB::insert('orders', [
                'order_no' => ref_no('TSS'), 'user_id' => $user['id'], 'checkout_key' => $key,
                'subtotal' => $t['subtotal'], 'discount' => $t['discount'], 'coupon_code' => $t['coupon'], 'shipping' => $t['shipping'],
                'tax' => $t['tax'], 'tax_included' => $t['tax_included'], 'total' => $t['total'], 'needs_shipping' => $t['needs_shipping'], 'stock_reserved' => 1,
            ] + $d);
            $ref = DB::val('SELECT order_no FROM orders WHERE id = ?', [$id]);
            foreach ($t['items'] as $i) {
                $p = $i['product'];
                $v = $i['variant'];
                if ($p['type'] === 'physical' && !self::moveStock((int)$p['id'], $v ? (int)$v['id'] : null, -$i['qty'], 'order', $ref)) {
                    throw new UserError($p['name'] . ' does not have enough stock left. Please update your cart.');
                }
                DB::insert('order_items', [
                    'order_id' => $id, 'product_id' => $p['id'], 'variant_id' => $v['id'] ?? null, 'name' => $p['name'], 'variant_name' => $v['name'] ?? '',
                    'sku' => ($v['sku'] ?? '') ?: $p['sku'], 'hsn_code' => $p['hsn_code'], 'type' => $p['type'], 'price' => $i['price'], 'qty' => $i['qty'],
                    'gst_rate' => $p['gst_rate'], 'tax' => $i['tax'], 'discount' => $i['discount'], 'total' => $i['total'],
                ]);
            }
            self::history('order', $id, 'pending', 'Order placed');
            return DB::row('SELECT * FROM orders WHERE id = ?', [$id]);
        });
    }

    /** Changes stock in one statement, so two buyers cannot take the last piece. */
    public static function moveStock(int $pid, ?int $vid, int $qty, string $reason, string $ref = '', bool $force = false): bool
    {
        [$table, $id] = $vid ? ['product_variants', $vid] : ['products', $pid];
        $st = DB::run("UPDATE $table SET stock = stock + ? WHERE id = ?" . ($qty < 0 && !$force ? ' AND stock >= ' . -$qty : ''), [$qty, $id]);
        if (!$st->rowCount()) { return false; }
        $bal = (int)DB::val("SELECT stock FROM $table WHERE id = ?", [$id]);
        DB::insert('product_inventory', ['product_id' => $pid, 'variant_id' => $vid, 'change_qty' => $qty, 'balance' => $bal, 'reason' => $reason, 'reference' => $ref, 'user_id' => Auth::id() ?: null]);
        if ($qty < 0) {
            $p = DB::row('SELECT name, low_stock FROM products WHERE id = ?', [$pid]);
            if ($bal <= $p['low_stock'] && $bal - $qty > $p['low_stock']) { Notify::admins('Low stock: ' . $p['name'], "Only $bal left in stock.", 'admin/products/edit/' . $pid); }
        }
        return true;
    }

    private static function shiftAll(array $o, int $sign, string $reason): bool
    {
        foreach (DB::all("SELECT * FROM order_items WHERE order_id = ? AND type = 'physical' AND product_id IS NOT NULL", [$o['id']]) as $i) {
            if (!self::moveStock((int)$i['product_id'], $i['variant_id'] ? (int)$i['variant_id'] : null, $sign * $i['qty'], $reason, $o['order_no']) && $sign < 0) { return false; }
        }
        DB::update('orders', ['stock_reserved' => $sign < 0 ? 1 : 0], 'id = ?', [$o['id']]);
        return true;
    }

    /** Called only by Payments after the gateway confirms the money, inside its transaction. */
    public static function markPaid(int $orderId, string $gateway): void
    {
        $o = DB::row('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId]);
        if (!$o || in_array($o['payment_status'], ['paid', 'refund_initiated', 'partially_refunded', 'refunded'], true)) { return; }
        $note = 'Payment verified';
        if (!$o['stock_reserved'] && !self::stockBack($o)) {
            $note = 'Payment arrived after the hold ended and stock has run out. Check stock or refund.';
            Notify::admins('Paid order needs attention: ' . $o['order_no'], $note, 'admin/orders/view/' . $o['id']);
        }
        $services = DB::val("SELECT COUNT(*) FROM order_items WHERE order_id = ? AND type <> 'digital'", [$orderId]);
        // A digital-only order has nothing left to do once paid.
        $status = $services ? 'paid' : 'delivered';
        DB::update('orders', ['status' => $status, 'payment_status' => 'paid', 'gateway' => $gateway, 'paid_at' => now()], 'id = ?', [$orderId]);
        self::history('order', $orderId, 'paid', $note);
        if ($status === 'delivered') { self::history('order', $orderId, 'delivered', 'Digital files unlocked'); }
        DB::run('UPDATE products p JOIN order_items i ON i.product_id = p.id SET p.sales_count = p.sales_count + i.qty WHERE i.order_id = ?', [$orderId]);
        self::unlockDownloads($orderId, (int)$o['user_id']);
        $dl = DB::val("SELECT COUNT(*) FROM order_items WHERE order_id = ? AND type = 'digital'", [$orderId]);
        Notify::user((int)$o['user_id'], 'Order confirmed: ' . $o['order_no'], 'Dhanyavaad! We have received ' . money($o['total']) . ' for your order.' . ($dl ? ' Your digital files are ready in My Downloads.' : ''), 'account/orders/' . $o['order_no']);
        Notify::admins('New order ' . $o['order_no'], $o['name'] . ' paid ' . money($o['total']) . '.', 'admin/orders/view/' . $o['id']);
    }

    /** Takes stock again for an order whose hold had ended. All lines or none. */
    private static function stockBack(array $o): bool
    {
        foreach (DB::all("SELECT i.qty, COALESCE(v.stock, p.stock) AS stock FROM order_items i JOIN products p ON p.id = i.product_id LEFT JOIN product_variants v ON v.id = i.variant_id WHERE i.order_id = ? AND i.type = 'physical' FOR UPDATE", [$o['id']]) as $r) {
            if ($r['stock'] < $r['qty']) { return false; }
        }
        return self::shiftAll($o, -1, 'late payment');
    }

    public static function unlockDownloads(int $orderId, int $userId): void
    {
        foreach (DB::all("SELECT i.id, i.product_id, p.download_limit, p.download_days FROM order_items i JOIN products p ON p.id = i.product_id WHERE i.order_id = ? AND i.type = 'digital'", [$orderId]) as $i) {
            DB::run('INSERT IGNORE INTO digital_downloads (user_id, order_item_id, product_id, max_downloads, expires_at) VALUES (?, ?, ?, ?, ?)', [
                $userId, $i['id'], $i['product_id'], $i['download_limit'], $i['download_days'] > 0 ? date('Y-m-d H:i:s', time() + $i['download_days'] * 86400) : null,
            ]);
        }
    }

    public static function cancel(int $id, string $note): void
    {
        DB::tx(function () use ($id, $note) {
            $o = DB::row('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$id]);
            if (!$o || in_array($o['status'], ['cancelled', 'refunded', 'delivered', 'returned'], true)) { throw new UserError('This order can no longer be cancelled.'); }
            if ($o['stock_reserved'] && !in_array($o['status'], ['shipped'], true)) { self::shiftAll($o, 1, 'cancelled'); }
            DB::update('orders', ['status' => 'cancelled'], 'id = ?', [$id]);
            self::history('order', $id, 'cancelled', $note);
            DB::run("UPDATE digital_downloads d JOIN order_items i ON i.id = d.order_item_id SET d.status = 'revoked' WHERE i.order_id = ?", [$id]);
            if ($o['payment_status'] === 'paid') { Refunds::request('order', $id, (int)$o['user_id'], (float)$o['total'], $note); }
            Notify::user((int)$o['user_id'], 'Order cancelled: ' . $o['order_no'], $note . ($o['payment_status'] === 'paid' ? ' Your refund request has been recorded.' : ''), 'account/orders/' . $o['order_no']);
        });
    }

    public static function setStatus(int $id, string $status, string $note = ''): void
    {
        $o = DB::row('SELECT * FROM orders WHERE id = ?', [$id]);
        if (!$o || !in_array($status, self::STATUSES, true)) { throw new UserError('Please choose a valid status.'); }
        if ($status === $o['status']) { return; }
        if ($status === 'cancelled') { self::cancel($id, $note ?: 'Cancelled by the store'); return; }
        if ($status === 'refunded') { throw new UserError('Use Refunds to return money. The order is marked refunded once the gateway confirms it.'); }
        if ($o['payment_status'] === 'unpaid' && $status !== 'pending') { throw new UserError('This order is unpaid. It moves forward automatically once the gateway confirms payment.'); }
        if (in_array($o['status'], ['cancelled', 'refunded'], true) || $status === 'pending') { throw new UserError('This order is closed and its status cannot be changed.'); }
        DB::update('orders', ['status' => $status], 'id = ?', [$id]);
        self::history('order', $id, $status, $note);
        $msg = ['processing' => 'We have started preparing your order.', 'packed' => 'Your order is packed and will ship soon.', 'shipped' => 'Your order is on its way.' . ($o['tracking_no'] ? " {$o['courier']} tracking number: {$o['tracking_no']}." : ''), 'delivered' => 'Your order has been delivered. Shubh Labh!', 'returned' => 'We have received your return.'][$status] ?? '';
        if ($msg) { Notify::user((int)$o['user_id'], 'Order ' . $o['order_no'] . ': ' . label($status), trim("$msg $note"), 'account/orders/' . $o['order_no']); }
    }

    /** Cancels unpaid orders after their hold, asking the gateway once more first. */
    public static function expire(): int
    {
        $n = 0;
        foreach (DB::all("SELECT id FROM orders WHERE status = 'pending' AND payment_status IN ('unpaid','failed') AND created_at < ? LIMIT 20", [date('Y-m-d H:i:s', time() - self::HOLD_MINUTES * 60)]) as $o) {
            if (Payments::settleOpen('order', (int)$o['id'])) { continue; }
            try { self::cancel((int)$o['id'], 'Payment was not completed in time.'); $n++; } catch (UserError $e) {}
        }
        return $n;
    }
}
