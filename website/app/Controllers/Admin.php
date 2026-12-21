<?php
namespace App\Controllers;

use App\Core\{Auth, DB, HttpError, UserError};
use App\Services\Notify;

/** Admin overview, customers, reviews, enquiries and reports. */
class Admin
{
    public static function page(string $view, string $title, array $d = []): void { panel('admin/' . $view, $d + ['title' => $title, 'area' => 'admin']); }

    public const PAID = "payment_status IN ('paid','refund_initiated','partially_refunded')";

    /** Money received minus money refunded, by payment date. */
    private static function revenue(string $from): float
    {
        return (float)DB::val('SELECT COALESCE(SUM(amount - refunded_amount), 0) FROM payments WHERE paid_at >= ?', [$from]);
    }

    public function index(): void
    {
        $c = fn(string $q) => (int)DB::val("SELECT COUNT(*) FROM $q");
        $days = DB::pairs('SELECT DATE(paid_at) AS d, SUM(amount - refunded_amount) FROM payments WHERE paid_at >= ? GROUP BY d', [date('Y-m-d', strtotime('-29 days'))]);
        $chart = [];
        for ($i = 29; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i days")); $chart[$d] = (float)($days[$d] ?? 0); }
        self::page('index', 'Dashboard', [
            'money' => [['Total revenue', self::revenue('2000-01-01'), 'admin/payments'], ["Today's revenue", self::revenue(date('Y-m-d')), 'admin/payments'], ['This month', self::revenue(date('Y-m-01')), 'admin/reports'], ['Refunded', (float)DB::val("SELECT COALESCE(SUM(amount),0) FROM refunds WHERE status = 'refunded'"), 'admin/refunds']],
            'counts' => [
                ['Orders', $c('orders'), 'bag-check', 'admin/orders'], ['Bookings', $c("pandit_bookings WHERE status <> 'pending_payment'"), 'calendar2-heart', 'admin/bookings'],
                ['Bookings waiting', $c("pandit_bookings WHERE status IN ('booking_requested','rejected','rescheduled')"), 'hourglass-split', 'admin/bookings?status=booking_requested'], ['Bookings completed', $c("pandit_bookings WHERE status = 'completed'"), 'check2-circle', 'admin/bookings?status=completed'],
                ['Customers', $c('users WHERE role_id = 2'), 'people', 'admin/customers'], ['Pandits', $c("pandits WHERE status = 'approved'"), 'person-badge', 'admin/pandits'],
                ['Pandit applications', $c("pandits WHERE status IN ('pending','under_review')"), 'person-plus', 'admin/pandits?status=pending'], ['Products', $c('products'), 'box-seam', 'admin/products'],
                ['Categories', $c('product_categories'), 'diagram-3', 'admin/manage/categories'], ['Refund requests', $c("refunds WHERE status = 'requested'"), 'arrow-counterclockwise', 'admin/refunds'],
            ],
            'chart' => $chart,
            'gateway' => DB::all('SELECT gateway, SUM(paid_at IS NOT NULL) AS paid, SUM(status IN ("failed","cancelled")) AS failed, SUM(status IN ("pending","created")) AS pending, COALESCE(SUM(IF(paid_at IS NOT NULL, amount, 0)), 0) AS amount FROM payments GROUP BY gateway'),
            'best' => DB::all('SELECT id, name, sales_count, selling_price FROM products WHERE sales_count > 0 ORDER BY sales_count DESC LIMIT 6'),
            'low' => DB::all("SELECT id, name, stock FROM products WHERE type = 'physical' AND status = 1 AND stock <= low_stock AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = products.id) ORDER BY stock LIMIT 6"),
            'orders' => DB::all('SELECT * FROM orders ORDER BY id DESC LIMIT 7'),
            'bookings' => DB::all('SELECT b.*, pu.name AS pandit FROM pandit_bookings b JOIN pandits p ON p.id = b.pandit_id JOIN users pu ON pu.id = p.user_id ORDER BY b.id DESC LIMIT 7'),
            'todo' => self::setupTodo(),
        ]);
    }

    /** Things still to set up before taking real orders. */
    private static function setupTodo(): array
    {
        $t = [];
        if (!DB::val('SELECT 1 FROM payment_gateway_settings WHERE enabled = 1')) { $t[] = ['Add your Cashfree keys so customers can pay', 'admin/payment-gateway']; }
        elseif (!DB::val("SELECT 1 FROM payment_gateway_settings WHERE enabled = 1 AND environment = 'production'")) { $t[] = ['Payments are in test mode. Switch to live keys before launch', 'admin/payment-gateway']; }
        if (setting('smtp_host') === '' && setting('mail_method', 'smtp') === 'smtp') { $t[] = ['Set up email so order confirmations and password resets are sent', 'admin/settings?tab=alerts']; }
        if (setting('address') === '') { $t[] = ['Add your business address for invoices and the contact page', 'admin/settings']; }
        if (DB::val('SELECT 1 FROM products WHERE is_sample = 1') || DB::val('SELECT 1 FROM pandits WHERE is_demo = 1')) { $t[] = ['Replace or remove the sample products and demo pandits', 'admin/settings?tab=samples']; }
        return $t;
    }

    public function notifications(): void { panel('shared/notifications', ['title' => 'Notifications', 'area' => 'admin', 'list' => Customer::readNotifications()]); }

    public function customers(): void
    {
        $w = 'u.role_id = 2';
        $p = [];
        if ($q = get('q')) { $w .= ' AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)'; $l = '%' . addcslashes($q, '%_\\') . '%'; $p = [$l, $l, $l]; }
        if (in_array(get('status'), ['active', 'inactive', 'suspended'], true)) { $w .= ' AND u.status = ?'; $p[] = get('status'); }
        $sel = 'u.id, u.name, u.email, u.phone, u.status, u.created_at, (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id AND o.paid_at IS NOT NULL) AS orders, (SELECT COUNT(*) FROM pandit_bookings b WHERE b.user_id = u.id AND b.paid_at IS NOT NULL) AS bookings, (SELECT COALESCE(SUM(amount - refunded_amount),0) FROM payments x WHERE x.user_id = u.id AND x.paid_at IS NOT NULL) AS spent';
        if (get('export')) { audit('export', 'customers'); csv_out('customers', ['ID', 'Name', 'Email', 'Phone', 'Status', 'Joined', 'Orders', 'Bookings', 'Spent'], DB::all("SELECT $sel FROM users u WHERE $w ORDER BY u.id", $p)); }
        self::page('customers', 'Customers', ['list' => DB::paginate($sel, "users u WHERE $w", $p, 'u.id DESC', 25)]);
    }

    private function cust(string $id): array
    {
        $u = DB::row('SELECT u.*, c.gst_number, c.admin_note FROM users u LEFT JOIN customers c ON c.user_id = u.id WHERE u.id = ? AND u.role_id = 2', [(int)$id]);
        if (!$u) { throw new HttpError('Customer not found.', 404); }
        return $u;
    }

    public function customer(string $id): void
    {
        $u = $this->cust($id);
        self::page('customer', $u['name'], ['u' => $u, 'orders' => DB::all('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 50', [$u['id']]), 'bookings' => DB::all('SELECT * FROM pandit_bookings WHERE user_id = ? ORDER BY id DESC LIMIT 50', [$u['id']]),
            'downloads' => DB::all('SELECT d.*, i.name FROM digital_downloads d JOIN order_items i ON i.id = d.order_item_id WHERE d.user_id = ? ORDER BY d.id DESC', [$u['id']]), 'addresses' => DB::all('SELECT * FROM shipping_addresses WHERE user_id = ?', [$u['id']])]);
    }

    public function customerAct(string $id): void
    {
        $u = $this->cust($id);
        switch (post('action')) {
            case 'save':
                $email = need_email();
                if (DB::val('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $u['id']])) { throw new UserError('Another account already uses that email.'); }
                DB::update('users', ['name' => need('name', 'Name', 120), 'email' => $email, 'phone' => clean_phone(post('phone'))], 'id = ?', [$u['id']]);
                DB::run('INSERT INTO customers (user_id, admin_note) VALUES (?, ?) ON DUPLICATE KEY UPDATE admin_note = VALUES(admin_note)', [$u['id'], post('admin_note', '', 5000)]);
                flash('success', 'Customer saved.');
                break;
            case 'status':
                $s = post('status');
                if (!in_array($s, ['active', 'inactive', 'suspended'], true)) { throw new UserError('Please choose a status.'); }
                DB::run('UPDATE users SET status = ?, session_version = session_version + 1 WHERE id = ?', [$s, $u['id']]);
                flash('success', 'Account is now ' . $s . '.');
                break;
            case 'reset':
                Notify::email($u['email'], 'Choose a new password', "Namaste {$u['name']},\n\nUse the button below to choose a new password. The link works for 24 hours.", Auth::resetLink((int)$u['id'], 24), 'Choose a password');
                flash('success', 'A password reset link has been emailed.');
                break;
            case 'delete':
                if (DB::val('SELECT 1 FROM orders WHERE user_id = ?', [$u['id']]) || DB::val('SELECT 1 FROM pandit_bookings WHERE user_id = ?', [$u['id']])) { throw new UserError('This customer has orders or bookings, which must be kept for your accounts. Set the account to inactive instead.'); }
                DB::run('DELETE FROM users WHERE id = ?', [$u['id']]);
                audit('delete', 'customer', $u['id'], $u['email']);
                flash('success', 'Customer deleted.');
                redirect('admin/customers');
        }
        audit(post('action'), 'customer', $u['id'], post('status'));
        redirect('admin/customers/' . $id);
    }

    public function reviews(): void
    {
        $s = in_array(get('status'), ['pending', 'approved', 'rejected'], true) ? get('status') : 'pending';
        self::page('reviews', 'Reviews', ['s' => $s, 'list' => DB::paginate('r.*, u.name, p.name AS product, pu.name AS pandit', 'reviews r JOIN users u ON u.id = r.user_id LEFT JOIN products p ON p.id = r.product_id LEFT JOIN pandits d ON d.id = r.pandit_id LEFT JOIN users pu ON pu.id = d.user_id WHERE r.status = ?', [$s], 'r.id DESC', 20)]);
    }

    public function reviewAct(): void
    {
        $r = DB::row('SELECT * FROM reviews WHERE id = ?', [(int)post('id')]);
        if (!$r) { throw new UserError('Review not found.'); }
        $a = post('action');
        if ($a === 'delete') { DB::run('DELETE FROM reviews WHERE id = ?', [$r['id']]); }
        elseif (in_array($a, ['approved', 'rejected'], true)) { DB::update('reviews', ['status' => $a], 'id = ?', [$r['id']]); }
        foreach (['products' => 'product_id', 'pandits' => 'pandit_id'] as $t => $col) {
            if ($r[$col]) { DB::run("UPDATE $t SET rating_avg = (SELECT COALESCE(AVG(rating),0) FROM reviews WHERE $col = ? AND status = 'approved'), rating_count = (SELECT COUNT(*) FROM reviews WHERE $col = ? AND status = 'approved') WHERE id = ?", [$r[$col], $r[$col], $r[$col]]); }
        }
        audit($a, 'review', $r['id']);
        flash('success', 'Review updated.');
        back('admin/reviews');
    }

    public function messages(): void { self::page('messages', 'Contact enquiries', ['list' => DB::paginate('*', 'contact_messages', [], "FIELD(status,'new','read','replied'), id DESC", 20)]); }

    public function messageAct(): void
    {
        $id = (int)post('id');
        if (post('action') === 'delete') { DB::run('DELETE FROM contact_messages WHERE id = ?', [$id]); }
        elseif (in_array(post('action'), ['new', 'read', 'replied'], true)) { DB::update('contact_messages', ['status' => post('action')], 'id = ?', [$id]); }
        audit(post('action'), 'enquiry', $id);
        flash('success', 'Enquiry updated.');
        redirect('admin/messages');
    }

    public function tickets(): void { self::page('tickets', 'Support requests', ['list' => DB::paginate('t.*, u.name, u.email', 'support_tickets t JOIN users u ON u.id = t.user_id', [], "FIELD(t.status,'open','answered','closed'), t.id DESC", 20)]); }

    public function ticketAct(): void
    {
        $t = DB::row('SELECT * FROM support_tickets WHERE id = ?', [(int)post('id')]);
        if (!$t) { throw new UserError('Request not found.'); }
        if (post('action') === 'close') { DB::update('support_tickets', ['status' => 'closed'], 'id = ?', [$t['id']]); }
        else {
            DB::update('support_tickets', ['reply' => need('reply', 'Reply', 5000), 'status' => 'answered'], 'id = ?', [$t['id']]);
            Notify::user((int)$t['user_id'], 'Reply: ' . $t['subject'], mb_substr(post('reply'), 0, 600), 'account/support');
        }
        flash('success', 'Support request updated.');
        redirect('admin/tickets');
    }

    public function subscribers(): void
    {
        if (get('export')) { audit('export', 'subscribers'); csv_out('subscribers', ['Email', 'Joined'], DB::all('SELECT email, created_at FROM newsletter_subscribers ORDER BY id')); }
        self::page('subscribers', 'Newsletter subscribers', ['list' => DB::paginate('*', 'newsletter_subscribers', [], 'id DESC', 50)]);
    }

    public function audit(): void { self::page('audit', 'Audit log', ['list' => DB::paginate('a.*, u.name', 'audit_logs a LEFT JOIN users u ON u.id = a.user_id', [], 'a.id DESC', 50)]); }

    public function reports(): void
    {
        $ok = fn($d) => preg_match('/^\d{4}-\d\d-\d\d$/', $d);
        $from = $ok(get('from')) ? get('from') : date('Y-m-01');
        $to = $ok(get('to')) ? get('to') : date('Y-m-d');
        $r = [$from . ' 00:00:00', $to . ' 23:59:59'];
        $rows = DB::all("SELECT DATE(paid_at) AS day, SUM(purpose = 'order') AS orders, SUM(purpose = 'booking') AS bookings, SUM(IF(purpose = 'order', amount, 0)) AS product_sales, SUM(IF(purpose = 'booking', amount, 0)) AS booking_sales, SUM(refunded_amount) AS refunded FROM payments WHERE paid_at BETWEEN ? AND ? GROUP BY day ORDER BY day", $r);
        if (get('export')) { audit('export', 'report', '', "$from to $to"); csv_out('sales-report', ['Date', 'Orders', 'Bookings', 'Product sales', 'Booking sales', 'Refunded'], $rows); }
        self::page('reports', 'Reports and analytics', compact('from', 'to', 'rows') + [
            'products' => DB::all('SELECT i.name, SUM(i.qty) AS qty, SUM(i.total) AS total FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.paid_at BETWEEN ? AND ? GROUP BY i.product_id, i.name ORDER BY total DESC LIMIT 15', $r),
            'cats' => DB::all('SELECT c.name, SUM(i.qty) AS qty, SUM(i.total) AS total FROM order_items i JOIN orders o ON o.id = i.order_id JOIN products p ON p.id = i.product_id JOIN product_categories c ON c.id = p.category_id WHERE o.paid_at BETWEEN ? AND ? GROUP BY c.id, c.name ORDER BY total DESC LIMIT 15', $r),
            'services' => DB::all('SELECT service_name AS name, COUNT(*) AS qty, SUM(amount) AS total FROM pandit_bookings WHERE paid_at BETWEEN ? AND ? GROUP BY service_name ORDER BY total DESC LIMIT 15', $r),
            'tax' => (float)DB::val('SELECT COALESCE(SUM(tax),0) FROM orders WHERE paid_at BETWEEN ? AND ?', $r), 'fee' => (float)DB::val("SELECT COALESCE(SUM(commission),0) FROM commission_records WHERE created_at BETWEEN ? AND ? AND status <> 'reversed'", $r),
            'new' => (int)DB::val('SELECT COUNT(*) FROM users WHERE role_id = 2 AND created_at BETWEEN ? AND ?', $r),
        ]);
    }
}
