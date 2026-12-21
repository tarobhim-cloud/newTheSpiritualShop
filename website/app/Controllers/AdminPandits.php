<?php
namespace App\Controllers;

use App\Core\{Auth, Crypto, DB, HttpError, Upload, UserError};
use App\Services\{Bookings, Catalog, Commission, Notify, Refunds};

/** Pandits, bookings, commission and payouts. */
class AdminPandits
{
    private const STATUSES = ['pending', 'under_review', 'approved', 'rejected', 'suspended'];

    public function index(): void
    {
        $w = ['1 = 1'];
        $p = [];
        if ($q = get('q')) { $l = '%' . addcslashes($q, '%_\\') . '%'; $w[] = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR p.city LIKE ?)'; array_push($p, $l, $l, $l, $l); }
        if (in_array(get('status'), self::STATUSES, true)) { $w[] = 'p.status = ?'; $p[] = get('status'); }
        Admin::page('pandits', 'Pandits', ['list' => DB::paginate("p.*, u.name, u.email, u.phone, (SELECT COUNT(*) FROM pandit_bookings b WHERE b.pandit_id = p.id AND b.paid_at IS NOT NULL) AS bookings, (SELECT COALESCE(SUM(pandit_earning),0) FROM commission_records c WHERE c.pandit_id = p.id AND c.status <> 'reversed') AS earned", 'pandits p JOIN users u ON u.id = p.user_id WHERE ' . implode(' AND ', $w), $p, "FIELD(p.status,'pending','under_review','approved','suspended','rejected'), p.id DESC", 25), 'counts' => DB::pairs('SELECT status, COUNT(*) FROM pandits GROUP BY status')]);
    }

    private function shared(int $id): array
    {
        return ['cats' => Catalog::cats('pandit_categories', false), 'mine' => DB::col('SELECT category_id FROM pandit_category_map WHERE pandit_id = ?', [$id]), 'services' => DB::all('SELECT s.id, s.name, s.starting_price, ps.price FROM pooja_services s LEFT JOIN pandit_services ps ON ps.service_id = s.id AND ps.pandit_id = ? ORDER BY s.sort_order, s.name', [$id]), 'avail' => Pandit::availabilityOf($id)];
    }

    public function create(): void { Admin::page('pandit-form', 'Add new pandit', ['p' => ['id' => 0, 'status' => 'approved', 'is_visible' => 1], 'payout' => [], 'docs' => []] + $this->shared(0)); }

    private function get(int $id): array { return DB::row('SELECT p.*, u.name, u.email, u.phone, u.status AS user_status, u.last_login_at FROM pandits p JOIN users u ON u.id = p.user_id WHERE p.id = ?', [$id]) ?? throw new HttpError('Pandit not found.', 404); }

    public function edit(string $id): void
    {
        $p = $this->get((int)$id);
        if ($p['status'] === 'pending') { DB::update('pandits', ['status' => 'under_review'], 'id = ?', [$p['id']]); $p['status'] = 'under_review'; }
        Admin::page('pandit-form', $p['name'], ['p' => $p, 'payout' => json_decode(Crypto::decrypt($p['payout_details']), true) ?: [], 'docs' => DB::all('SELECT * FROM pandit_documents WHERE pandit_id = ?', [$p['id']]),
            'bookings' => DB::all('SELECT * FROM pandit_bookings WHERE pandit_id = ? AND paid_at IS NOT NULL ORDER BY booking_date DESC LIMIT 20', [$p['id']]), 'money' => DB::row("SELECT COALESCE(SUM(pandit_earning),0) AS earned, COALESCE(SUM(IF(status IN ('pending','in_payout'), pandit_earning, 0)),0) AS due FROM commission_records WHERE pandit_id = ? AND status <> 'reversed'", [$p['id']])] + $this->shared((int)$p['id']));
    }

    public function save(): void
    {
        $id = (int)post('id');
        $old = $id ? $this->get($id) : null;
        $d = Pandit::profileInput() + ['is_visible' => post('is_visible') ? 1 : 0, 'is_featured' => post('is_featured') ? 1 : 0];
        $d['payout_details'] = Pandit::payoutInput($old ? (json_decode(Crypto::decrypt($old['payout_details']), true) ?: []) : []);
        if (Upload::has('photo')) { $d['photo'] = Upload::image($_FILES['photo'], 'pandits', 800); }
        $docs = [];
        foreach (array_slice(Upload::many('documents'), 0, 10) as $f) { $docs[] = ['doc_type' => post('doc_type', 'Identity proof', 60), 'path' => Upload::private($f, 'documents', 8), 'original_name' => mb_substr($f['name'], 0, 190)]; }
        $invite = '';
        DB::tx(function () use (&$id, $old, $d, $docs, &$invite) {
            if ($old) {
                $email = need_email();
                if (DB::val('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $old['user_id']])) { throw new UserError('Another account already uses that email.'); }
                DB::update('users', ['name' => need('name', 'Full name', 120), 'phone' => clean_phone(post('phone')), 'email' => $email], 'id = ?', [$old['user_id']]);
                DB::update('pandits', $d, 'id = ?', [$id]);
            } else {
                $pw = (string)($_POST['password'] ?? '');
                $uid = Account::newUser('pandit', $pw !== '' ? $pw : bin2hex(random_bytes(12)) . 'a1');
                $id = DB::insert('pandits', $d + ['user_id' => $uid, 'slug' => unique_slug('pandits', post('name')), 'status' => in_array(post('status'), self::STATUSES, true) ? post('status') : 'approved']);
                // The password itself is never emailed. The pandit sets their own through a one-time link.
                $invite = Auth::resetLink($uid, 72);
                Notify::email(post('email'), 'Your Pandit Ji account at ' . setting('site_name'), 'Pranam ' . post('name') . " ji,\n\nYour account has been created. Use the button below to choose your password. The link works for 3 days.\n\nAfter that, log in any time at " . abs_url('pandit/login') . ' to see bookings, set your timings and check your earnings.', $invite, 'Activate my account');
            }
            Pandit::saveCategories($id);
            Pandit::saveServices($id);
            Pandit::saveAvailability($id);
            foreach ($docs as $f) { DB::insert('pandit_documents', $f + ['pandit_id' => $id]); }
        });
        if ($old && isset($d['photo'])) { Upload::delete($old['photo']); }
        audit($old ? 'update' : 'create', 'pandit', $id, post('name'));
        unset($_SESSION['old']);
        flash('success', 'Pandit saved.');
        if ($invite) { flash('info', 'Activation link, valid for 3 days. It has been emailed; you can also share it on WhatsApp: ' . $invite); }
        redirect('admin/pandits/edit/' . $id);
    }

    public function action(): void
    {
        $p = $this->get((int)post('id'));
        $a = post('action');
        $note = post('note', '', 400);
        if (in_array($a, self::STATUSES, true)) {
            DB::update('pandits', ['status' => $a, 'status_note' => $note], 'id = ?', [$p['id']]);
            $m = ['approved' => ['Your profile is approved', 'Pranam! Your profile is now live and customers can book you. Please check your services, charges and timings.'], 'rejected' => ['Update on your application', 'We could not approve your profile at this time.'], 'suspended' => ['Your profile is paused', 'Your profile has been paused and is hidden from customers.'], 'under_review' => ['Your profile is being reviewed', 'We are checking your details.']][$a] ?? null;
            if ($m && $a !== $p['status']) { Notify::user((int)$p['user_id'], $m[0], trim($m[1] . ' ' . $note), 'pandit'); }
            flash('success', $p['name'] . ': ' . label($a) . '.');
        } elseif ($a === 'activate' || $a === 'deactivate') {
            DB::run('UPDATE users SET status = ?, session_version = session_version + 1 WHERE id = ?', [$a === 'activate' ? 'active' : 'inactive', $p['user_id']]);
            flash('success', 'Login ' . $a . 'd.');
        } elseif ($a === 'reset') {
            $link = Auth::resetLink((int)$p['user_id'], 72);
            Notify::email($p['email'], 'Choose a new password', "Pranam {$p['name']} ji,\n\nUse the button below to choose a new password. The link works for 3 days.", $link, 'Choose a password');
            flash('success', 'A login link has been emailed.');
            flash('info', 'You can also share this link, valid for 3 days: ' . $link);
        } elseif ($a === 'doc') {
            DB::update('pandit_documents', ['status' => post('doc_status') === 'verified' ? 'verified' : 'rejected'], 'id = ? AND pandit_id = ?', [(int)post('doc'), $p['id']]);
            flash('success', 'Document updated.');
        } elseif ($a === 'delete') {
            if (DB::val('SELECT 1 FROM pandit_bookings WHERE pandit_id = ?', [$p['id']])) { throw new UserError('This pandit has bookings, which must be kept for your accounts. Suspend the profile instead.'); }
            $docs = DB::col('SELECT path FROM pandit_documents WHERE pandit_id = ?', [$p['id']]);
            DB::run('DELETE FROM users WHERE id = ?', [$p['user_id']]);
            foreach ($docs as $f) { @unlink(ROOT . '/storage/' . $f); }
            Upload::delete($p['photo']);
            audit('delete', 'pandit', $p['id'], $p['name']);
            flash('success', 'Pandit deleted.');
            redirect('admin/pandits');
        } else { throw new UserError('Please choose an action.'); }
        audit($a, 'pandit', $p['id'], $note);
        redirect('admin/pandits/edit/' . $p['id']);
    }

    public function document(string $id): void
    {
        $d = DB::row('SELECT * FROM pandit_documents WHERE id = ?', [(int)$id]) ?? throw new HttpError('Document not found.', 404);
        audit('view', 'pandit document', $d['id']);
        Upload::send($d['path'], $d['original_name'], true);
    }

    public function bookings(): void
    {
        $w = ['1 = 1'];
        $p = [];
        if ($q = get('q')) { $l = '%' . addcslashes($q, '%_\\') . '%'; $w[] = '(b.booking_no LIKE ? OR b.name LIKE ? OR b.phone LIKE ? OR pu.name LIKE ? OR b.service_name LIKE ?)'; array_push($p, $l, $l, $l, $l, $l); }
        if (preg_match('/^[a-z_]+$/', get('status'))) { $w[] = 'b.status = ?'; $p[] = get('status'); }
        if (preg_match('/^\d{4}-\d\d-\d\d$/', get('date'))) { $w[] = 'b.booking_date = ?'; $p[] = get('date'); }
        Admin::page('bookings', 'Pooja bookings', ['list' => DB::paginate('b.*, pu.name AS pandit', 'pandit_bookings b JOIN pandits d ON d.id = b.pandit_id JOIN users pu ON pu.id = d.user_id WHERE ' . implode(' AND ', $w), $p, 'b.id DESC', 25), 'counts' => DB::pairs('SELECT status, COUNT(*) FROM pandit_bookings GROUP BY status')]);
    }

    public function booking(string $id): void
    {
        $b = DB::row('SELECT b.*, pu.name AS pandit, pu.phone AS pandit_phone, s.duration_minutes FROM pandit_bookings b JOIN pandits d ON d.id = b.pandit_id JOIN users pu ON pu.id = d.user_id JOIN pooja_services s ON s.id = b.service_id WHERE b.id = ?', [(int)$id]) ?? throw new HttpError('Booking not found.', 404);
        Admin::page('booking', 'Booking ' . $b['booking_no'], ['b' => $b, 'history' => DB::all("SELECT h.*, u.name FROM status_history h LEFT JOIN users u ON u.id = h.user_id WHERE entity = 'booking' AND entity_id = ? ORDER BY h.id", [$b['id']]), 'payments' => DB::all('SELECT * FROM payments WHERE booking_id = ? ORDER BY id DESC', [$b['id']]), 'refunds' => DB::all('SELECT * FROM refunds WHERE booking_id = ? ORDER BY id DESC', [$b['id']]), 'commission' => DB::row('SELECT * FROM commission_records WHERE booking_id = ?', [$b['id']]),
            'pandits' => DB::all("SELECT p.id, u.name, p.city, EXISTS (SELECT 1 FROM pandit_services x WHERE x.pandit_id = p.id AND x.service_id = ?) AS offers FROM pandits p JOIN users u ON u.id = p.user_id WHERE p.status = 'approved' ORDER BY offers DESC, u.name", [$b['service_id']])]);
    }

    public function bookingAct(string $id): void
    {
        $b = DB::row('SELECT * FROM pandit_bookings WHERE id = ?', [(int)$id]) ?? throw new HttpError('Booking not found.', 404);
        $a = post('action');
        if ($a === 'assign') { Bookings::assign((int)$b['id'], (int)post('pandit'), post('date'), substr(post('time'), 0, 5)); flash('success', 'Booking updated and everyone notified.'); }
        elseif ($a === 'refund') {
            $amt = amount('amount', 'Amount');
            if (!in_array($b['payment_status'], ['paid', 'partially_refunded'], true) || $amt <= 0) { throw new UserError('There is no paid amount to refund on this booking.'); }
            Refunds::request('booking', (int)$b['id'], (int)$b['user_id'], $amt, need('reason', 'Reason', 500));
            flash('success', 'Refund request created. Process it below to send the money back.');
            redirect('admin/refunds');
        } else { Bookings::setStatus((int)$b['id'], $a, post('note', '', 300)); flash('success', 'Booking updated: ' . label($a) . '.'); }
        audit($a, 'booking', $b['booking_no']);
        redirect('admin/bookings/view/' . $id);
    }

    public function commissions(): void
    {
        Admin::page('commissions', 'Commission records', ['sum' => DB::row("SELECT COALESCE(SUM(booking_amount),0) AS total, COALESCE(SUM(commission),0) AS fee, COALESCE(SUM(pandit_earning),0) AS earn, COALESCE(SUM(IF(status IN ('pending','in_payout'), pandit_earning, 0)),0) AS due, COALESCE(SUM(IF(status = 'paid', pandit_earning, 0)),0) AS paid FROM commission_records WHERE status <> 'reversed'"),
            'list' => DB::paginate('c.*, b.booking_no, b.service_name, u.name AS pandit', 'commission_records c JOIN pandit_bookings b ON b.id = c.booking_id JOIN pandits p ON p.id = c.pandit_id JOIN users u ON u.id = p.user_id', [], 'c.id DESC', 25)]);
    }

    public function payouts(): void
    {
        Admin::page('payouts', 'Pandit payouts', ['due' => DB::all("SELECT p.id, u.name, COUNT(*) AS n, SUM(c.pandit_earning) AS amount, p.payout_details FROM commission_records c JOIN pandits p ON p.id = c.pandit_id JOIN users u ON u.id = p.user_id WHERE c.status = 'pending' GROUP BY p.id, u.name, p.payout_details ORDER BY amount DESC"),
            'list' => DB::paginate('o.*, u.name AS pandit, p.payout_details', 'payout_records o JOIN pandits p ON p.id = o.pandit_id JOIN users u ON u.id = p.user_id', [], "FIELD(o.status,'pending','paid','cancelled'), o.id DESC", 25)]);
    }

    public function payoutAct(): void
    {
        $a = post('action');
        if ($a === 'create') { $id = Commission::createPayout((int)post('pandit'), post('note', '', 400)); flash('success', 'Payout prepared. Send the money from your bank, then mark it as paid.'); }
        else {
            $id = (int)post('id');
            Commission::closePayout($id, $a === 'paid', $a === 'paid' ? need('method', 'Payment method', 40) : '', $a === 'paid' ? need('reference', 'Transaction reference', 120) : '');
            flash('success', $a === 'paid' ? 'Payout marked as paid.' : 'Payout cancelled. The earnings are pending again.');
        }
        audit('payout ' . $a, 'payout', $id);
        redirect('admin/payouts');
    }

    public function announce(): void { Admin::page('announce', 'Announcement to pandits'); }

    public function announceSend(): void
    {
        $t = need('title', 'Title', 150);
        $m = need('message', 'Message', 600);
        $ids = DB::col("SELECT user_id FROM pandits WHERE status = 'approved' AND is_demo = 0");
        foreach ($ids as $u) { Notify::user((int)$u, $t, $m, 'pandit/notifications', (bool)post('email')); }
        audit('announce', 'pandits', '', $t);
        flash('success', 'Sent to ' . count($ids) . ' pandits.');
        redirect('admin/announce');
    }
}
