<?php
namespace App\Controllers;

use App\Core\{Auth, DB, HttpError, RateLimit, UserError};
use App\Services\{Cart, Gateway, Orders, Payments, Razorpay};

class Checkout
{
    public function cart(): void { view('site/cart', ['title' => 'Your cart', 'noindex' => true, 't' => Cart::totals(Cart::items(), '', Auth::id()), 'crumbs' => [['Cart', '']]]); }

    public function add(): void
    {
        $name = Cart::add((int)post('product'), (int)post('variant'), (int)post('qty', '1'));
        if (is_ajax()) { json(['ok' => true, 'count' => Cart::count(), 'message' => "$name added to your cart."]); }
        flash('success', "$name added to your cart.");
        redirect(post('buy') ? 'checkout' : 'cart');
    }

    /** Adds several products at once: custom kits and recommended samagri. */
    public function addMany(): void
    {
        $n = 0;
        $errors = [];
        foreach ((array)($_POST['items'] ?? []) as $id => $qty) {
            if ((int)$qty < 1) { continue; }
            try { Cart::add((int)$id, 0, (int)$qty); $n++; } catch (UserError $e) { $errors[] = $e->getMessage(); }
        }
        if (!$n && !$errors) { throw new UserError('Please choose at least one item.'); }
        if ($n) { flash('success', $n === 1 ? '1 item added to your cart.' : "$n items added to your cart."); }
        foreach ($errors as $m) { flash('error', $m); }
        redirect('cart');
    }

    public function update(): void
    {
        Cart::set(post('key'), isset($_POST['remove']) ? 0 : (int)post('qty', '1'));
        redirect('cart');
    }

    public function coupon(): void
    {
        if (post('remove')) { unset($_SESSION['coupon']); back('cart'); }
        RateLimit::guard('coupon', 20, 900);
        [$d, $code] = Cart::coupon(need('code', 'Coupon code', 40), (float)array_sum(array_column(Cart::items(), 'line')), Auth::id());
        $_SESSION['coupon'] = $code;
        flash('success', "$code applied. You save " . money($d) . '.');
        back('cart');
    }

    public function form(): void
    {
        $items = Cart::items();
        if (!$items) { flash('info', 'Your cart is empty.'); redirect('cart'); }
        foreach ($items as $i) { if ($i['short']) { flash('error', $i['product']['name'] . ": only {$i['stock']} left. Please update your cart."); redirect('cart'); } }
        $addr = DB::all('SELECT * FROM shipping_addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC', [Auth::id()]);
        $_SESSION['checkout_key'] ??= bin2hex(random_bytes(16));
        view('site/checkout', ['title' => 'Checkout', 'noindex' => true, 't' => Cart::totals($items, old('pincode', $addr[0]['pincode'] ?? ''), Auth::id()), 'addresses' => $addr, 'u' => Auth::user(), 'gateways' => Gateway::active(), 'crumbs' => [['Cart', 'cart'], ['Checkout', '']]]);
    }

    public function quote(): void
    {
        $t = Cart::totals(Cart::items(), preg_match('/^\d{6}$/', get('pincode')) ? get('pincode') : '', Auth::id());
        json(['ok' => $t['ship_error'] === '', 'error' => $t['ship_error'], 'note' => $t['ship_note'], 'shipping' => $t['shipping'] > 0 ? money($t['shipping']) : 'Free', 'total' => money($t['total'])]);
    }

    public function place(): void
    {
        $key = post('key');
        if ($o = DB::row('SELECT order_no FROM orders WHERE checkout_key = ? AND user_id = ?', [$key, Auth::id()])) { redirect('pay/order/' . $o['order_no']); }
        if ($key === '' || !hash_equals($_SESSION['checkout_key'] ?? '', $key)) { throw new UserError('Please reload the checkout page and try again.'); }
        $t = Cart::totals(Cart::items(), post('pincode'), Auth::id());
        $u = Auth::user();
        $ship = $t['needs_shipping'];
        $d = ['name' => need('name', 'Name', 120), 'email' => $u['email'], 'phone' => clean_phone(post('phone')), 'customer_note' => post('note', '', 1000), 'gst_number' => strtoupper(post('gst_number', '', 20)),
            'address' => $ship ? need('address', 'Address', 400) : '', 'city' => $ship ? need('city', 'City', 80) : '', 'state' => $ship ? need_state() : '', 'pincode' => $ship ? need_pin() : ''];
        if ($d['gst_number'] !== '' && !preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $d['gst_number'])) { throw new UserError('That GSTIN does not look right. Leave it empty if you do not need a GST invoice.'); }
        if (!post('agree')) { throw new UserError('Please accept the terms and policies to continue.'); }
        if ($t['total'] > 0 && !Gateway::active()) { throw new UserError('Online payment is not available right now. Please call us to place your order.'); }
        $o = Orders::place($u, $d, $key);
        \App\Services\Supabase::save('order', ['message' => $d['customer_note'], 'reference' => $o['order_no']] + $d, ['total' => (float)$o['total'], 'items' => DB::all('SELECT name, variant_name, sku, qty, price, total FROM order_items WHERE order_id = ?', [$o['id']])] + array_diff_key($d, array_flip(['name', 'phone', 'email', 'customer_note'])));
        if ($ship && post('save_address')) { Customer::storeAddress(Auth::id(), ['label' => 'Home'] + array_intersect_key($d, array_flip(['name', 'phone', 'address', 'city', 'state', 'pincode'])), 0); }
        unset($_SESSION['checkout_key']);
        Cart::clear();
        if ((float)$o['total'] <= 0) { // free download or full coupon: nothing to collect
            DB::tx(fn() => Orders::markPaid((int)$o['id'], 'free'));
            flash('success', 'Your order is confirmed. Shubh Labh!');
            redirect('account/orders/' . $o['order_no']);
        }
        redirect('pay/order/' . $o['order_no']);
    }

    private function mine(string $purpose, string $no): array
    {
        $r = $purpose === 'order' ? DB::row("SELECT o.*, order_no AS no, total AS pay FROM orders o WHERE order_no = ? AND user_id = ?", [$no, Auth::id()])
            : ($purpose === 'booking' ? DB::row("SELECT b.*, booking_no AS no, amount AS pay FROM pandit_bookings b WHERE booking_no = ? AND user_id = ?", [$no, Auth::id()]) : null);
        if (!$r) { throw new HttpError('We could not find that order.', 404); }
        return $r;
    }

    private static function home(string $purpose, string $no): string { return 'account/' . ($purpose === 'order' ? 'orders/' : 'bookings/') . $no; }

    public function pay(string $purpose, string $no): void
    {
        $r = $this->mine($purpose, $no);
        if (!in_array($r['payment_status'], ['unpaid', 'failed'], true) || !in_array($r['status'], ['pending', 'pending_payment'], true)) { redirect(self::home($purpose, $no)); }
        $last = DB::row('SELECT * FROM payments WHERE ' . ($purpose === 'order' ? 'order_id' : 'booking_id') . ' = ? ORDER BY id DESC LIMIT 1', [$r['id']]);
        view('site/pay', ['title' => 'Payment', 'noindex' => true, 'r' => $r, 'purpose' => $purpose, 'gateways' => Gateway::active(), 'last' => $last, 'crumbs' => [['Payment', '']]]);
    }

    /** Starts the gateway checkout. The amount always comes from the saved order. */
    public function payStart(string $purpose, string $no): void
    {
        RateLimit::guard('pay', 30, 900);
        $r = $this->mine($purpose, $no);
        $p = Payments::start($purpose, (int)$r['id'], post('gateway'));
        $_SESSION['last_payment'] = $p['payment_no'];
        view('site/pay-now', ['title' => 'Opening payment', 'noindex' => true, 'p' => $p, 'r' => $r, 'purpose' => $purpose, 'key' => $p['gateway'] === 'razorpay' ? DB::val("SELECT app_id FROM payment_gateway_settings WHERE gateway = 'razorpay'") : '', 'crumbs' => [['Payment', '']]]);
    }

    /** The customer is back from the gateway. This page proves nothing by itself, so the status is fetched from the gateway. */
    public function back(string $no): void
    {
        $p = DB::row('SELECT * FROM payments WHERE payment_no = ?', [$no]);
        if (!$p) { throw new HttpError('We could not find that payment.', 404); }
        $status = Payments::verify((int)$p['id'], 'return');
        if (Auth::id() !== (int)$p['user_id']) { flash('info', 'Please log in to see your order.'); redirect('login'); }
        $this->result($p, $status);
    }

    private function result(array $p, string $status): void
    {
        $no = $p['purpose'] === 'order' ? DB::val('SELECT order_no FROM orders WHERE id = ?', [$p['order_id']]) : DB::val('SELECT booking_no FROM pandit_bookings WHERE id = ?', [$p['booking_id']]);
        if (in_array($status, ['pending', 'created'], true)) { view('site/pay-wait', ['title' => 'Checking your payment', 'noindex' => true, 'p' => $p, 'no' => $no, 'crumbs' => [['Payment', '']]]); return; }
        if (in_array($status, ['failed', 'cancelled'], true)) {
            $why = DB::val('SELECT gateway_message FROM payments WHERE id = ?', [$p['id']]);
            flash('error', 'The payment was not completed. ' . ($why ?: 'No money has been taken.') . ' You can try again below.');
            redirect("pay/{$p['purpose']}/$no");
        }
        flash('success', $p['purpose'] === 'order' ? 'Payment received. Your order is confirmed. Shubh Labh!' : 'Payment received. Your booking request is with Pandit Ji.');
        redirect(self::home($p['purpose'], $no));
    }

    public function razorpay(): void
    {
        $p = DB::row("SELECT * FROM payments WHERE payment_no = ? AND user_id = ? AND gateway = 'razorpay'", [post('payment_no'), Auth::id()]);
        if (!$p) { throw new HttpError('We could not find that payment.', 404); }
        /** @var Razorpay $g */
        $g = Gateway::make('razorpay', $p['environment']);
        if (!$g->checkoutSignature((string)$p['gateway_order_id'], post('razorpay_payment_id'), post('razorpay_signature'))) {
            Payments::log((int)$p['id'], 'bad_signature', 'Checkout signature did not match');
            throw new UserError('We could not verify that payment. If money was deducted, please contact us.');
        }
        $this->result($p, Payments::verify((int)$p['id'], 'checkout'));
    }

    public function status(string $no): void
    {
        RateLimit::guard('paystatus', 60, 600);
        $p = DB::row('SELECT * FROM payments WHERE payment_no = ? AND user_id = ?', [$no, Auth::id()]);
        if (!$p) { json(['ok' => false], 404); }
        $s = Payments::verify((int)$p['id'], 'poll');
        json(['ok' => true, 'done' => !in_array($s, ['pending', 'created'], true)]);
    }

    public function webhook(string $gateway): void
    {
        if (!in_array($gateway, ['cashfree', 'razorpay'], true)) { http_response_code(404); return; }
        $h = [];
        foreach ($_SERVER as $k => $v) { if (str_starts_with($k, 'HTTP_X_')) { $h[strtolower(str_replace('_', '-', substr($k, 5)))] = $v; } }
        $code = Payments::webhook($gateway, (string)file_get_contents('php://input'), $h);
        http_response_code($code);
        echo $code === 200 ? 'OK' : 'Not accepted';
    }
}
