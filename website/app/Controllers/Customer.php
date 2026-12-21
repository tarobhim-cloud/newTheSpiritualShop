<?php
namespace App\Controllers;

use App\Core\{Auth, DB, HttpError, Upload, UserError};
use App\Services\{Bookings, Catalog, Notify, Orders, Refunds};

/** Customer dashboard. Every query is limited to the signed-in customer. */
class Customer
{
    private function page(string $view, string $title, array $d = []): void { panel('customer/' . $view, $d + ['title' => $title, 'area' => 'customer']); }

    public static function boughtProduct(int $uid, int $pid): bool
    {
        return (bool)DB::val("SELECT 1 FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.user_id = ? AND i.product_id = ? AND o.payment_status IN ('paid','partially_refunded') LIMIT 1", [$uid, $pid]);
    }

    public function index(): void
    {
        $u = Auth::id();
        $this->page('index', 'Dashboard', [
            'stats' => [
                ['Orders', DB::val('SELECT COUNT(*) FROM orders WHERE user_id = ?', [$u]), 'bag-check', 'account/orders'],
                ['Downloads', DB::val("SELECT COUNT(*) FROM digital_downloads WHERE user_id = ? AND status = 'active'", [$u]), 'cloud-arrow-down', 'account/downloads'],
                ['Pooja bookings', DB::val('SELECT COUNT(*) FROM pandit_bookings WHERE user_id = ?', [$u]), 'calendar2-heart', 'account/bookings'],
                ['Wishlist', DB::val('SELECT COUNT(*) FROM wishlists WHERE user_id = ?', [$u]), 'heart', 'account/wishlist'],
            ],
            'orders' => DB::all('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 5', [$u]),
            'bookings' => DB::all("SELECT b.*, pu.name AS pandit FROM pandit_bookings b JOIN pandits p ON p.id = b.pandit_id JOIN users pu ON pu.id = p.user_id WHERE b.user_id = ? AND b.booking_date >= ? AND b.status IN ('booking_requested','accepted','confirmed','rescheduled') ORDER BY b.booking_date LIMIT 3", [$u, date('Y-m-d')]),
        ]);
    }

    public function profile(): void { $this->page('profile', 'My profile', ['c' => DB::row('SELECT * FROM customers WHERE user_id = ?', [Auth::id()])]); }

    public function profileSave(): void
    {
        DB::update('users', ['name' => need('name', 'Full name', 120), 'phone' => clean_phone(post('phone'))], 'id = ?', [Auth::id()]);
        DB::run('INSERT INTO customers (user_id, gst_number) VALUES (?, ?) ON DUPLICATE KEY UPDATE gst_number = VALUES(gst_number)', [Auth::id(), strtoupper(post('gst_number', '', 20))]);
        flash('success', 'Your profile is saved.');
        redirect('account/profile');
    }

    /** Shared by all three dashboards. */
    public static function changePassword(): void
    {
        if (!password_verify((string)($_POST['current'] ?? ''), Auth::user()['password_hash'])) { throw new UserError('Your current password is not correct.'); }
        if (($_POST['password'] ?? '') !== ($_POST['password_confirm'] ?? '')) { throw new UserError('The two new passwords do not match.'); }
        Auth::setPassword(Auth::id(), (string)$_POST['password']);
        flash('success', 'Your password is changed. Other devices have been logged out.');
        back();
    }

    public function password(): void { self::changePassword(); }

    public function orders(): void { $this->page('orders', 'My orders', ['list' => DB::paginate('o.*, (SELECT GROUP_CONCAT(name SEPARATOR ", ") FROM order_items i WHERE i.order_id = o.id) AS items', 'orders o WHERE o.user_id = ?', [Auth::id()], 'o.id DESC', 10)]); }

    private function own(string $no): array
    {
        $o = DB::row('SELECT * FROM orders WHERE order_no = ? AND user_id = ?', [$no, Auth::id()]);
        if (!$o) { throw new HttpError('We could not find that order.', 404); }
        return $o;
    }

    public function order(string $no): void
    {
        $o = $this->own($no);
        $this->page('order', 'Order ' . $no, [
            'o' => $o, 'items' => DB::all('SELECT i.*, p.slug, d.id AS download_id, d.status AS dl_status FROM order_items i LEFT JOIN products p ON p.id = i.product_id LEFT JOIN digital_downloads d ON d.order_item_id = i.id WHERE i.order_id = ?', [$o['id']]),
            'history' => DB::all("SELECT * FROM status_history WHERE entity = 'order' AND entity_id = ? ORDER BY id", [$o['id']]),
            'refunds' => DB::all('SELECT * FROM refunds WHERE order_id = ? ORDER BY id DESC', [$o['id']]),
            'can_cancel' => in_array($o['status'], ['pending', 'paid', 'processing'], true),
            'can_refund' => $o['payment_status'] === 'paid' && in_array($o['status'], ['delivered', 'returned'], true) && strtotime($o['updated_at']) > strtotime('-' . (int)setting('return_days', '7') . ' days'),
        ]);
    }

    public function orderCancel(string $no): void
    {
        $o = $this->own($no);
        if (!in_array($o['status'], ['pending', 'paid', 'processing'], true)) { throw new UserError('This order has already been packed. Please contact us for help.'); }
        Orders::cancel((int)$o['id'], 'Cancelled by customer. ' . post('reason', '', 300));
        flash('success', $o['payment_status'] === 'paid' ? 'Your order is cancelled and a refund request has been created.' : 'Your order is cancelled.');
        redirect('account/orders/' . $no);
    }

    public function orderRefund(string $no): void
    {
        $o = $this->own($no);
        if ($o['payment_status'] !== 'paid' || !in_array($o['status'], ['delivered', 'returned'], true)) { throw new UserError('A refund cannot be requested for this order now.'); }
        Refunds::request('order', (int)$o['id'], Auth::id(), (float)$o['total'], need('reason', 'Reason', 500));
        flash('success', 'Your request has been sent. We will review it and write to you.');
        redirect('account/orders/' . $no);
    }

    public function invoice(string $no): void
    {
        $o = $this->own($no);
        if (!$o['paid_at']) { throw new UserError('The invoice is ready once the order is paid.'); }
        self::renderInvoice($o);
    }

    public static function renderInvoice(array $o): void { view('site/invoice', ['o' => $o, 'items' => DB::all('SELECT * FROM order_items WHERE order_id = ?', [$o['id']])], null); }

    public function downloads(): void
    {
        $this->page('downloads', 'My downloads', ['rows' => DB::all('SELECT d.*, i.name, o.order_no, p.digital_name, p.digital_file, p.slug, (SELECT path FROM product_images x WHERE x.product_id = p.id ORDER BY sort_order LIMIT 1) AS image FROM digital_downloads d JOIN order_items i ON i.id = d.order_item_id JOIN orders o ON o.id = i.order_id LEFT JOIN products p ON p.id = d.product_id WHERE d.user_id = ? ORDER BY d.id DESC', [Auth::id()])]);
    }

    /** The only way to a digital file: signed in, purchased, paid, within limits. */
    public function download(string $id): void
    {
        $d = DB::row("SELECT d.*, p.digital_file, p.digital_name, p.name FROM digital_downloads d JOIN order_items i ON i.id = d.order_item_id JOIN orders o ON o.id = i.order_id LEFT JOIN products p ON p.id = d.product_id WHERE d.id = ? AND d.user_id = ? AND o.payment_status IN ('paid','partially_refunded')", [(int)$id, Auth::id()]);
        if (!$d) { throw new HttpError('This download is not in your account.', 404); }
        if ($d['status'] !== 'active') { throw new UserError('This download is no longer active. Please contact us.'); }
        if ($d['expires_at'] && $d['expires_at'] < now()) { throw new UserError('This download has expired. Please contact us.'); }
        if (!$d['digital_file'] || !is_file(DATA . '/storage/' . $d['digital_file'])) { throw new UserError('This file is being updated. Please try again later or contact us.'); }
        if (!DB::run('UPDATE digital_downloads SET downloads = downloads + 1, last_download_at = ? WHERE id = ? AND (max_downloads = 0 OR downloads < max_downloads)', [now(), $d['id']])->rowCount()) { throw new UserError('You have used all downloads for this file. Please contact us if you need it again.'); }
        Upload::send($d['digital_file'], $d['digital_name'] ?: slugify($d['name']) . '.' . pathinfo($d['digital_file'], PATHINFO_EXTENSION));
    }

    public function bookings(): void { $this->page('bookings', 'My pooja bookings', ['list' => DB::paginate('b.*, pu.name AS pandit', 'pandit_bookings b JOIN pandits p ON p.id = b.pandit_id JOIN users pu ON pu.id = p.user_id WHERE b.user_id = ?', [Auth::id()], 'b.id DESC', 10)]); }

    private function ownBooking(string $no): array
    {
        $b = DB::row('SELECT b.*, pu.name AS pandit, pu.phone AS pandit_phone, p.slug AS pandit_slug, p.photo FROM pandit_bookings b JOIN pandits p ON p.id = b.pandit_id JOIN users pu ON pu.id = p.user_id WHERE b.booking_no = ? AND b.user_id = ?', [$no, Auth::id()]);
        if (!$b) { throw new HttpError('We could not find that booking.', 404); }
        return $b;
    }

    public function booking(string $no): void
    {
        $b = $this->ownBooking($no);
        $this->page('booking', 'Booking ' . $no, ['b' => $b, 'history' => DB::all("SELECT * FROM status_history WHERE entity = 'booking' AND entity_id = ? ORDER BY id", [$b['id']]), 'refunds' => DB::all('SELECT * FROM refunds WHERE booking_id = ? ORDER BY id DESC', [$b['id']]),
            'review' => DB::row('SELECT * FROM reviews WHERE booking_id = ?', [$b['id']]), 'products' => $b['samagri_option'] === 'shop' ? Marketplace::samagri((int)$b['service_id']) : []]);
    }

    public function bookingCancel(string $no): void
    {
        $b = $this->ownBooking($no);
        Bookings::setStatus((int)$b['id'], 'cancelled', 'Cancelled by customer. ' . post('reason', '', 300));
        flash('success', $b['payment_status'] === 'paid' ? 'Your booking is cancelled and a refund request has been created.' : 'Your booking is cancelled.');
        redirect('account/bookings/' . $no);
    }

    public function bookingAnswer(string $no): void
    {
        $yes = post('answer') === 'yes';
        Bookings::answerProposal((int)$this->ownBooking($no)['id'], $yes);
        flash('success', $yes ? 'The new time is confirmed.' : 'We have told Pandit Ji that you prefer the original time.');
        redirect('account/bookings/' . $no);
    }

    public function payments(): void
    {
        $this->page('payments', 'My payments', ['list' => DB::paginate('p.*, o.order_no, b.booking_no', 'payments p LEFT JOIN orders o ON o.id = p.order_id LEFT JOIN pandit_bookings b ON b.id = p.booking_id WHERE p.user_id = ?', [Auth::id()], 'p.id DESC', 15), 'refunds' => DB::all('SELECT r.*, o.order_no, b.booking_no FROM refunds r LEFT JOIN orders o ON o.id = r.order_id LEFT JOIN pandit_bookings b ON b.id = r.booking_id WHERE r.user_id = ? ORDER BY r.id DESC LIMIT 30', [Auth::id()])]);
    }

    public function wishlist(): void { $this->page('wishlist', 'My wishlist', ['items' => Catalog::products('p.id IN (SELECT product_id FROM wishlists WHERE user_id = ?)', [Auth::id()], 'p.name', 100)]); }

    public function wishlistToggle(): void
    {
        $pid = (int)post('product');
        if (DB::run('DELETE FROM wishlists WHERE user_id = ? AND product_id = ?', [Auth::id(), $pid])->rowCount()) { $on = false; }
        else {
            if (!DB::val('SELECT 1 FROM products WHERE id = ?', [$pid])) { throw new UserError('This product is not available.'); }
            DB::insert('wishlists', ['user_id' => Auth::id(), 'product_id' => $pid]);
            $on = true;
        }
        if (is_ajax()) { json(['ok' => true, 'on' => $on, 'message' => $on ? 'Saved to your wishlist.' : 'Removed from your wishlist.']); }
        flash('success', $on ? 'Saved to your wishlist.' : 'Removed from your wishlist.');
        back('account/wishlist');
    }

    public function addresses(): void { $this->page('addresses', 'My addresses', ['rows' => DB::all('SELECT * FROM shipping_addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC', [Auth::id()]), 'edit' => DB::row('SELECT * FROM shipping_addresses WHERE id = ? AND user_id = ?', [(int)get('edit'), Auth::id()])]); }

    public static function storeAddress(int $uid, array $d, int $id): void
    {
        if ($id) { DB::update('shipping_addresses', $d, 'id = ? AND user_id = ?', [$id, $uid]); return; }
        if (DB::val('SELECT 1 FROM shipping_addresses WHERE user_id = ? AND address = ? AND pincode = ?', [$uid, $d['address'], $d['pincode']])) { return; }
        if (DB::val('SELECT COUNT(*) FROM shipping_addresses WHERE user_id = ?', [$uid]) >= 20) { throw new UserError('You can save up to 20 addresses.'); }
        DB::insert('shipping_addresses', ['user_id' => $uid, 'is_default' => $d['is_default'] ?? (DB::val('SELECT 1 FROM shipping_addresses WHERE user_id = ?', [$uid]) ? 0 : 1)] + $d);
    }

    public function addressSave(): void
    {
        $d = ['label' => post('label', 'Home', 40), 'name' => need('name', 'Name', 120), 'phone' => clean_phone(post('phone')), 'address' => need('address', 'Address', 400), 'city' => need('city', 'City', 80), 'state' => need_state(), 'pincode' => need_pin(), 'is_default' => post('is_default') ? 1 : 0];
        if ($d['is_default']) { DB::update('shipping_addresses', ['is_default' => 0], 'user_id = ?', [Auth::id()]); }
        self::storeAddress(Auth::id(), $d, (int)post('id'));
        flash('success', 'Address saved.');
        redirect('account/addresses');
    }

    public function addressDelete(): void { DB::run('DELETE FROM shipping_addresses WHERE id = ? AND user_id = ?', [(int)post('id'), Auth::id()]); flash('success', 'Address removed.'); redirect('account/addresses'); }

    public function reviews(): void
    {
        $this->page('reviews', 'My reviews', [
            'rows' => DB::all('SELECT r.*, p.name AS product, p.slug, pu.name AS pandit FROM reviews r LEFT JOIN products p ON p.id = r.product_id LEFT JOIN pandits d ON d.id = r.pandit_id LEFT JOIN users pu ON pu.id = d.user_id WHERE r.user_id = ? ORDER BY r.id DESC', [Auth::id()]),
            'todo' => DB::all("SELECT DISTINCT p.id, p.name, p.slug FROM order_items i JOIN orders o ON o.id = i.order_id JOIN products p ON p.id = i.product_id WHERE o.user_id = ? AND o.status = 'delivered' AND NOT EXISTS (SELECT 1 FROM reviews r WHERE r.user_id = o.user_id AND r.product_id = p.id) LIMIT 10", [Auth::id()]),
        ]);
    }

    public function reviewSave(): void
    {
        $r = (int)post('rating');
        if ($r < 1 || $r > 5) { throw new UserError('Please choose a rating from 1 to 5 stars.'); }
        $d = ['user_id' => Auth::id(), 'rating' => $r, 'title' => post('title', '', 120), 'comment' => post('comment', '', 1500)];
        if ($pid = (int)post('product')) {
            if (!self::boughtProduct(Auth::id(), $pid)) { throw new UserError('Only customers who bought this product can review it.'); }
            if (DB::val('SELECT 1 FROM reviews WHERE user_id = ? AND product_id = ?', [Auth::id(), $pid])) { throw new UserError('You have already reviewed this product.'); }
            $d['product_id'] = $pid;
        } else {
            $b = $this->ownBooking(post('booking'));
            if ($b['status'] !== 'completed') { throw new UserError('You can review Pandit Ji after the pooja is completed.'); }
            if (DB::val('SELECT 1 FROM reviews WHERE booking_id = ?', [$b['id']])) { throw new UserError('You have already reviewed this booking.'); }
            $d += ['pandit_id' => $b['pandit_id'], 'booking_id' => $b['id']];
        }
        DB::insert('reviews', $d);
        \App\Services\Supabase::save('review', ['message' => $d['comment'], 'reference' => $b['booking_no'] ?? ''] + Auth::user(), ['rating' => $r, 'title' => $d['title'], 'about' => $pid ? DB::val('SELECT name FROM products WHERE id = ?', [$pid]) : DB::val('SELECT u.name FROM pandits p JOIN users u ON u.id = p.user_id WHERE p.id = ?', [$d['pandit_id']])]);
        Notify::admins('New review to approve', "$r stars from " . Auth::user()['name'], 'admin/reviews');
        flash('success', 'Dhanyavaad! Your review will appear after a quick check.');
        back('account/reviews');
    }

    public static function readNotifications(): array
    {
        $l = DB::paginate('*', 'notifications WHERE user_id = ?', [Auth::id()], 'id DESC', 20);
        DB::update('notifications', ['read_at' => now()], 'user_id = ? AND read_at IS NULL', [Auth::id()]);
        return $l;
    }

    public function notifications(): void { $this->page('../shared/notifications', 'Notifications', ['list' => self::readNotifications()]); }

    public function support(): void { $this->page('support', 'Help and support', ['rows' => DB::all('SELECT * FROM support_tickets WHERE user_id = ? ORDER BY id DESC LIMIT 50', [Auth::id()])]); }

    public function supportSave(): void
    {
        \App\Core\RateLimit::guard('ticket', 6, 3600);
        DB::insert('support_tickets', ['user_id' => Auth::id(), 'subject' => need('subject', 'Subject'), 'message' => need('message', 'Message', 4000)]);
        \App\Services\Supabase::save('support', ['message' => post('message')] + Auth::user(), ['subject' => post('subject')]);
        Notify::admins('New support request', post('subject'), 'admin/tickets');
        flash('success', 'We have your request and will reply here and by email.');
        redirect('account/support');
    }
}
