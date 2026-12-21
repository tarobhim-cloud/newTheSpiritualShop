<?php
namespace App\Controllers;

use App\Core\{Auth, DB, RateLimit, Upload, UserError};
use App\Services\{Catalog, Notify};

/** Sign in, registration and password recovery for all three roles. */
class Account
{
    private function form(string $role): void
    {
        if ($u = Auth::user()) {
            if ($u['role'] === $role) { redirect(Auth::home($role)); }
        }
        view('auth/login', ['title' => ['admin' => 'Admin login', 'pandit' => 'Pandit Ji login'][$role] ?? 'Login', 'noindex' => true, 'role' => $role]);
    }

    private function enter(string $role): void
    {
        $u = Auth::attempt(post('email'), $_POST['password'] ?? '', $role);
        $to = $_SESSION['intended'] ?? '';
        unset($_SESSION['intended'], $_SESSION['old']);
        redirect($role === 'customer' && $to === '' && !empty($_SESSION['cart']) ? 'cart' : ($to ?: Auth::home($role)));
    }

    public function login(): void { $this->form('customer'); }
    public function loginDo(): void { $this->enter('customer'); }
    public function loginPandit(): void { $this->form('pandit'); }
    public function loginPanditDo(): void { $this->enter('pandit'); }
    public function loginAdmin(): void { $this->form('admin'); }
    public function loginAdminDo(): void { $this->enter('admin'); }

    public function logout(): void
    {
        $role = Auth::user()['role'] ?? 'customer';
        Auth::logout();
        flash('success', 'You are logged out.');
        redirect($role === 'customer' ? '' : Auth::loginPath($role));
    }

    public function register(): void { if (Auth::is('customer')) { redirect('account'); } view('auth/register', ['title' => 'Create your account', 'noindex' => true]); }

    /** Validates the shared fields and creates the user row. */
    public static function newUser(string $role, string $password): int
    {
        $d = ['role_id' => Auth::ROLES[$role], 'name' => need('name', 'Full name', 120), 'phone' => clean_phone(post('phone')), 'email' => need_email()];
        if (DB::val('SELECT id FROM users WHERE email = ?', [$d['email']])) { throw new UserError('An account with this email already exists. Please log in or use another email.'); }
        Auth::checkPassword($password);
        return DB::insert('users', $d + ['password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
    }

    private static function newPassword(): string
    {
        $p = (string)($_POST['password'] ?? '');
        if ($p !== (string)($_POST['password_confirm'] ?? '')) { throw new UserError('The two passwords do not match.'); }
        return $p;
    }

    public function registerDo(): void
    {
        RateLimit::guard('register', 8, 3600);
        if (!post('agree')) { throw new UserError('Please accept the terms and privacy policy.'); }
        $id = DB::tx(function () {
            $id = self::newUser('customer', self::newPassword());
            DB::insert('customers', ['user_id' => $id]);
            return $id;
        });
        $u = DB::row('SELECT * FROM users WHERE id = ?', [$id]);
        Auth::login($u);
        Notify::user($id, 'Welcome to ' . setting('site_name'), 'Your account is ready. You can shop, book Pandit Ji and find your downloads in one place.', 'account');
        \App\Services\Supabase::save('customer_registration', $u);
        Notify::admins('New customer', $u['name'] . ' has registered.', 'admin/customers/' . $id);
        $to = $_SESSION['intended'] ?? (!empty($_SESSION['cart']) ? 'cart' : 'account');
        unset($_SESSION['intended'], $_SESSION['old']);
        flash('success', 'Welcome, ' . $u['name'] . '! Your account is ready.');
        redirect($to);
    }

    public function registerPandit(): void
    {
        view('auth/register-pandit', ['title' => 'Become a Pandit partner', 'description' => 'Register as Pandit Ji on ' . setting('site_name') . ' and receive pooja bookings.', 'crumbs' => [['Pandit Ji', 'pandit-ji'], ['Registration', '']],
            'services' => DB::all('SELECT id, name, starting_price FROM pooja_services WHERE status = 1 ORDER BY sort_order, name'), 'cats' => Catalog::cats('pandit_categories')]);
    }

    public function registerPanditDo(): void
    {
        RateLimit::guard('register', 8, 3600);
        if (!post('agree')) { throw new UserError('Please accept the terms and privacy policy.'); }
        if (!Upload::has('photo')) { throw new UserError('Please add your profile photo.'); }
        $docs = Upload::many('documents');
        if (!$docs) { throw new UserError('Please upload at least one identity document.'); }
        DB::tx(function () use ($docs) {
            $uid = self::newUser('pandit', self::newPassword());
            $pid = DB::insert('pandits', ['user_id' => $uid, 'slug' => unique_slug('pandits', post('name')), 'status' => 'pending', 'photo' => Upload::image($_FILES['photo'], 'pandits', 800)] + Pandit::profileInput());
            Pandit::saveCategories($pid);
            Pandit::saveServices($pid);
            Pandit::saveAvailability($pid);
            foreach (array_slice($docs, 0, 5) as $f) { DB::insert('pandit_documents', ['pandit_id' => $pid, 'doc_type' => post('doc_type', 'Identity proof', 60), 'path' => Upload::private($f, 'documents', 8), 'original_name' => mb_substr($f['name'], 0, 190)]); }
            Notify::user($uid, 'Application received', 'Pranam! We have received your registration. Our team will check your profile and documents, and you will hear from us by email.', 'pandit');
            Notify::admins('New pandit application', post('name') . ' from ' . post('city') . ' has applied.', 'admin/pandits/edit/' . $pid);
        });
        $services = DB::pairs('SELECT s.name, ps.price FROM pandit_services ps JOIN pooja_services s ON s.id = ps.service_id JOIN pandits p ON p.id = ps.pandit_id JOIN users u ON u.id = p.user_id WHERE u.email = ?', [need_email()]);
        \App\Services\Supabase::save('pandit_registration', ['name' => post('name'), 'email' => need_email(), 'phone' => clean_phone(post('phone')), 'message' => post('bio')], array_diff_key(Pandit::profileInput(), ['bio' => 1]) + ['services' => $services]);
        unset($_SESSION['old']);
        flash('success', 'Your application has been sent. You can log in to see its status.');
        redirect('pandit/login');
    }

    public function forgot(): void { view('auth/forgot', ['title' => 'Forgot password', 'noindex' => true]); }

    public function forgotDo(): void
    {
        RateLimit::guard('forgot', 5, 3600);
        $u = DB::row("SELECT * FROM users WHERE email = ? AND status = 'active'", [need_email()]);
        if ($u) { Notify::email($u['email'], 'Reset your password', "Namaste {$u['name']},\n\nUse the button below to choose a new password. The link works for 1 hour. If you did not ask for this, you can ignore this email.", Auth::resetLink((int)$u['id'], 1), 'Choose a new password'); }
        unset($_SESSION['old']);
        flash('success', 'If that email has an account, a reset link is on its way. Please check your spam folder too.');
        redirect('forgot-password');
    }

    private function token(string $t): array
    {
        $r = DB::row("SELECT r.*, u.name, u.role_id FROM password_resets r JOIN users u ON u.id = r.user_id AND u.status = 'active' WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > ?", [hash('sha256', $t), now()]);
        if (!$r) { flash('error', 'This link has expired or was already used. Please ask for a new one.'); redirect('forgot-password'); }
        return $r;
    }

    public function reset(string $token): void { view('auth/reset', ['title' => 'Choose a password', 'noindex' => true, 'r' => $this->token($token), 'token' => $token]); }

    public function resetDo(string $token): void
    {
        $r = $this->token($token);
        Auth::setPassword((int)$r['user_id'], self::newPassword());
        DB::update('password_resets', ['used_at' => now()], 'id = ?', [$r['id']]);
        flash('success', 'Your new password is saved. Please log in.');
        redirect(Auth::loginPath(array_search((int)$r['role_id'], Auth::ROLES, true)));
    }
}
