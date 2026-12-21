<?php
namespace App\Controllers;

use App\Core\{DB, HttpError, UserError};
use App\Services\{Orders, Payments, Refunds};

/** Orders, payments and refunds. */
class AdminOrders
{
    private function filter(): array
    {
        $w = ['1 = 1'];
        $p = [];
        if ($q = get('q')) { $l = '%' . addcslashes($q, '%_\\') . '%'; $w[] = '(o.order_no LIKE ? OR o.name LIKE ? OR o.email LIKE ? OR o.phone LIKE ? OR o.tracking_no LIKE ?)'; array_push($p, $l, $l, $l, $l, $l); }
        if (in_array(get('status'), Orders::STATUSES, true)) { $w[] = 'o.status = ?'; $p[] = get('status'); }
        foreach (['from' => ['>=', ' 00:00:00'], 'to' => ['<=', ' 23:59:59']] as $k => [$op, $t]) { if (preg_match('/^\d{4}-\d\d-\d\d$/', get($k))) { $w[] = "o.created_at $op ?"; $p[] = get($k) . $t; } }
        return [implode(' AND ', $w), $p];
    }

    public function index(): void
    {
        [$w, $p] = $this->filter();
        Admin::page('orders', 'Orders', ['list' => DB::paginate('o.*, (SELECT SUM(qty) FROM order_items i WHERE i.order_id = o.id) AS qty', "orders o WHERE $w", $p, 'o.id DESC', 25), 'counts' => DB::pairs('SELECT status, COUNT(*) FROM orders GROUP BY status')]);
    }

    public function export(): void
    {
        [$w, $p] = $this->filter();
        audit('export', 'orders');
        csv_out('orders', ['Order', 'Date', 'Status', 'Payment', 'Customer', 'Email', 'Phone', 'Address', 'City', 'State', 'PIN', 'Items', 'Subtotal', 'Discount', 'Shipping', 'GST', 'Total', 'Courier', 'Tracking'],
            DB::all("SELECT order_no, created_at, status, payment_status, name, email, phone, address, city, state, pincode, (SELECT GROUP_CONCAT(CONCAT(i.name, IF(i.variant_name <> '', CONCAT(' / ', i.variant_name), ''), ' x ', i.qty) SEPARATOR '; ') FROM order_items i WHERE i.order_id = o.id), subtotal, discount, shipping, tax, total, courier, tracking_no FROM orders o WHERE $w ORDER BY id DESC", $p));
    }

    private function get(string $id): array { return DB::row('SELECT * FROM orders WHERE id = ?', [(int)$id]) ?? throw new HttpError('Order not found.', 404); }

    public function show(string $id): void
    {
        $o = $this->get($id);
        Admin::page('order', 'Order ' . $o['order_no'], ['o' => $o, 'items' => DB::all('SELECT i.*, p.packaging_note, p.is_plant, p.weight_grams FROM order_items i LEFT JOIN products p ON p.id = i.product_id WHERE i.order_id = ?', [$o['id']]),
            'history' => DB::all("SELECT h.*, u.name FROM status_history h LEFT JOIN users u ON u.id = h.user_id WHERE entity = 'order' AND entity_id = ? ORDER BY h.id", [$o['id']]),
            'payments' => DB::all('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC', [$o['id']]), 'refunds' => DB::all('SELECT * FROM refunds WHERE order_id = ? ORDER BY id DESC', [$o['id']])]);
    }

    public function update(string $id): void
    {
        $o = $this->get($id);
        switch (post('action')) {
            case 'status':
                Orders::setStatus((int)$o['id'], post('status'), post('note', '', 300));
                flash('success', 'Order status updated and the customer notified.');
                break;
            case 'shipping':
                $url = post('tracking_url', '', 255);
                if ($url !== '' && !preg_match('~^https?://~i', $url)) { throw new UserError('The tracking link must start with https://'); }
                DB::update('orders', ['courier' => post('courier', '', 80), 'tracking_no' => post('tracking_no', '', 80), 'tracking_url' => $url], 'id = ?', [$o['id']]);
                if (post('ship') && $o['status'] !== 'shipped') { Orders::setStatus((int)$o['id'], 'shipped'); }
                flash('success', 'Shipping details saved.');
                break;
            case 'note': DB::update('orders', ['admin_note' => post('admin_note', '', 5000)], 'id = ?', [$o['id']]); flash('success', 'Note saved.'); break;
            case 'refund':
                $amt = amount('amount', 'Amount');
                if (!in_array($o['payment_status'], ['paid', 'partially_refunded'], true) || $amt <= 0) { throw new UserError('There is no paid amount to refund on this order.'); }
                Refunds::request('order', (int)$o['id'], (int)$o['user_id'], $amt, need('reason', 'Reason', 500));
                flash('success', 'Refund request created. Process it below to send the money back.');
                redirect('admin/refunds');
        }
        audit(post('action'), 'order', $o['order_no'], post('status'));
        redirect('admin/orders/view/' . $id);
    }

    public function invoice(string $id): void { Customer::renderInvoice($this->get($id)); }

    public function payments(): void
    {
        $w = ['1 = 1'];
        $p = [];
        if ($q = get('q')) { $l = '%' . addcslashes($q, '%_\\') . '%'; $w[] = '(p.payment_no LIKE ? OR p.gateway_order_id LIKE ? OR p.gateway_payment_id LIKE ? OR o.order_no LIKE ? OR b.booking_no LIKE ? OR u.email LIKE ?)'; array_push($p, $l, $l, $l, $l, $l, $l); }
        if (get('status')) { $w[] = 'p.status = ?'; $p[] = get('status'); }
        if (get('gateway')) { $w[] = 'p.gateway = ?'; $p[] = get('gateway'); }
        Admin::page('payments', 'Payments', ['list' => DB::paginate('p.*, o.order_no, b.booking_no, u.name', 'payments p JOIN users u ON u.id = p.user_id LEFT JOIN orders o ON o.id = p.order_id LEFT JOIN pandit_bookings b ON b.id = p.booking_id WHERE ' . implode(' AND ', $w), $p, 'p.id DESC', 25)]);
    }

    public function payment(string $id): void
    {
        $p = DB::row('SELECT p.*, o.order_no, b.booking_no, u.name, u.email FROM payments p JOIN users u ON u.id = p.user_id LEFT JOIN orders o ON o.id = p.order_id LEFT JOIN pandit_bookings b ON b.id = p.booking_id WHERE p.id = ?', [(int)$id]) ?? throw new HttpError('Payment not found.', 404);
        Admin::page('payment', 'Payment ' . $p['payment_no'], ['p' => $p, 'tx' => DB::all('SELECT * FROM cashfree_transactions WHERE payment_id = ? ORDER BY id DESC', [$p['id']]), 'logs' => DB::all('SELECT * FROM payment_logs WHERE payment_id = ? ORDER BY id DESC LIMIT 50', [$p['id']]),
            'hooks' => DB::all('SELECT event_type, processed, result, created_at FROM cashfree_webhook_events WHERE gateway = ? AND gateway_order_id = ? ORDER BY id DESC', [$p['gateway'], (string)$p['gateway_order_id']])]);
    }

    public function paymentCheck(string $id): void
    {
        $s = Payments::verify((int)$id, 'admin');
        audit('verify', 'payment', $id, $s);
        flash('success', 'The gateway was asked again. Status: ' . label($s) . '.');
        redirect('admin/payments/view/' . $id);
    }

    public function refunds(): void
    {
        $s = get('status');
        $ok = in_array($s, ['requested', 'initiated', 'refunded', 'failed', 'rejected'], true);
        Admin::page('refunds', 'Refunds', ['list' => DB::paginate('r.*, o.order_no, b.booking_no, u.name, p.amount AS paid, p.refunded_amount, p.gateway, p.payment_no', 'refunds r JOIN users u ON u.id = r.user_id LEFT JOIN orders o ON o.id = r.order_id LEFT JOIN pandit_bookings b ON b.id = r.booking_id LEFT JOIN payments p ON p.id = r.payment_id' . ($ok ? ' WHERE r.status = ?' : ''), $ok ? [$s] : [], "FIELD(r.status,'requested','failed','initiated','refunded','rejected'), r.id DESC", 20)]);
    }

    public function refundAct(): void
    {
        $id = (int)post('id');
        $a = post('action');
        if ($a === 'process') { $s = Refunds::process($id, amount('amount', 'Amount')); flash($s === 'failed' ? 'error' : 'success', $s === 'failed' ? 'The gateway refused this refund: ' . DB::val('SELECT gateway_message FROM refunds WHERE id = ?', [$id]) : 'Refund ' . ($s === 'refunded' ? 'completed.' : 'sent to the gateway. Its status updates automatically.')); }
        elseif ($a === 'check') { flash('success', 'Refund status: ' . label(Refunds::check($id)) . '.'); }
        elseif ($a === 'reject') { Refunds::reject($id, post('note', '', 400)); flash('success', 'Refund request declined and the customer notified.'); }
        audit('refund ' . $a, 'refund', $id, post('amount'));
        redirect('admin/refunds');
    }
}
