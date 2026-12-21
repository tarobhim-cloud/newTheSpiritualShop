<?php
namespace App\Controllers;

use App\Core\{Auth, Crypto, DB, HttpError, Upload, UserError};
use App\Services\{Gateway, Mailer, Notify, Settings};

class AdminSettings
{
    /** tab => [title, [key => [label, type, help/choices]]] */
    public static function tabs(): array
    {
        return [
            'general' => ['Store and contact', [
                'site_name' => ['Website name', 'text'], 'tagline' => ['Tagline', 'text'], 'announcement' => ['Announcement bar', 'text', 'Shown at the top of every page. Leave empty to hide.'], 'logo' => ['Logo', 'image', 'Leave as it is to use the supplied logo.'],
                'phone' => ['Mobile number', 'text'], 'whatsapp' => ['WhatsApp number', 'text'], 'contact_email' => ['Public email', 'email'], 'admin_email' => ['Email for admin alerts', 'email'], 'address' => ['Business address', 'textarea'], 'hours' => ['Working hours', 'text'],
                'facebook' => ['Facebook link', 'url'], 'instagram' => ['Instagram link', 'url'], 'youtube' => ['YouTube link', 'url'], 'linkedin' => ['LinkedIn link', 'url'],
                'founder' => ['Founder name', 'text'], 'founder_role' => ['Founder expertise', 'text'], 'founder_quote' => ['Founder quote', 'textarea'], 'founder_photo' => ['Founder photo', 'image'],
            ]],
            'store' => ['Shipping, tax and bookings', [
                'shipping_fee' => ['Standard shipping (₹)', 'number'], 'free_shipping_over' => ['Free shipping on orders over (₹)', 'number', '0 switches this off.'], 'shipping_per_kg' => ['Charge for each extra kg (₹)', 'number', 'Added after the first kilogram.'],
                'plant_shipping_fee' => ['Extra charge for live plants (₹)', 'number', 'Added once per order that contains a plant.'], 'plants_allowed_only' => ['Deliver plants only to PIN codes with an “allow” rule', 'bool'], 'return_days' => ['Days a refund can be requested after delivery', 'number'],
                'prices_include_gst' => ['Product prices already include GST', 'bool'], 'gstin' => ['Your GSTIN', 'text', 'Printed on invoices. Leave empty if you are not registered.'], 'store_state' => ['Your state', 'state', 'Decides CGST + SGST or IGST on invoices.'], 'invoice_note' => ['Invoice footer note', 'text'],
                'booking_lead_hours' => ['Hours of notice for a booking', 'number'], 'booking_window_days' => ['Days ahead a booking can be made', 'number'], 'booking_buffer_minutes' => ['Travel gap between bookings (minutes)', 'number'],
                'collection_festival' => ['Festival store category', 'category'], 'collection_plants' => ['Plants store category', 'category'], 'collection_party' => ['Birthday and party store category', 'category'], 'collection_gifts' => ['Spiritual gifts store category', 'category'], 'kit_category' => ['Category for “Build your own kit”', 'category', 'Leave empty to offer items from every category.'],
            ]],
            'alerts' => ['Email and alerts', [
                'mail_method' => ['Send email with', 'select', ['smtp' => 'SMTP (recommended)', 'php' => 'The server’s own mail()']], 'smtp_host' => ['SMTP server', 'text', 'Hostinger: smtp.hostinger.com. cPanel: mail.yourdomain.com'], 'smtp_port' => ['Port', 'number', '465 for SSL, 587 for TLS.'],
                'smtp_encryption' => ['Encryption', 'select', ['ssl' => 'SSL', 'tls' => 'TLS (STARTTLS)', 'none' => 'None']], 'smtp_user' => ['Username (full email address)', 'text'], 'smtp_pass' => ['Password', 'secret'], 'mail_from' => ['Send from', 'email', 'Usually the same as the username.'],
                'whatsapp_enabled' => ['Also send WhatsApp messages', 'bool'], 'whatsapp_phone_id' => ['WhatsApp phone number ID', 'text', 'From Meta for Developers, WhatsApp Cloud API.'], 'whatsapp_token' => ['WhatsApp access token', 'secret'], 'whatsapp_template' => ['Template name', 'text', 'An approved template whose body has one variable, {{1}}.'], 'whatsapp_lang' => ['Template language code', 'text', 'For example en or en_US.'], 'whatsapp_api_version' => ['Graph API version', 'text'],
            ]],
            'supabase' => ['Supabase', [
                'supabase_enabled' => ['Save a copy of every form in Supabase', 'bool'], 'supabase_url' => ['Project URL', 'url', 'Supabase, Project Settings, Data API. Looks like https://abcd.supabase.co'], 'supabase_key' => ['Publishable key', 'secret', 'Supabase, Project Settings, API Keys. Starts with sb_publishable_. Do not use the secret key.'],
            ]],
            'seo' => ['SEO', [
                'seo_title' => ['Homepage title', 'text'], 'seo_description' => ['Homepage description', 'textarea'], 'seo_index' => ['Let search engines list this website', 'bool'], 'og_image' => ['Sharing image', 'image', 'Shown when a link is shared. 1200 × 630 px works best.'], 'google_verify' => ['Google Search Console code', 'text', 'Only the content value of the meta tag.'],
            ]],
        ];
    }

    public function index(): void
    {
        $tabs = self::tabs();
        $t = isset($tabs[get('tab')]) || get('tab') === 'samples' ? get('tab') : 'general';
        Admin::page('settings', 'Website settings', ['tabs' => $tabs, 't' => $t, 'samples' => ['products' => DB::val('SELECT COUNT(*) FROM products WHERE is_sample = 1'), 'pandits' => DB::val('SELECT COUNT(*) FROM pandits WHERE is_demo = 1')], 'queue' => DB::pairs('SELECT status, COUNT(*) FROM message_queue GROUP BY status'), 'waiting' => \App\Services\Supabase::waiting()]);
    }

    public function save(): void
    {
        $tab = post('tab');
        $fields = self::tabs()[$tab][1] ?? throw new HttpError('Page not found.', 404);
        $old = [];
        foreach ($fields as $k => $f) {
            $v = post($k);
            switch ($f[1]) {
                case 'image':
                    if (Upload::has($k)) { $path = Upload::image($_FILES[$k], 'site'); $old[] = setting($k); Settings::set($k, $path); }
                    elseif (post($k . '_remove')) { $old[] = setting($k); Settings::set($k, ''); }
                    continue 2;
                case 'secret': if ($v !== '') { Settings::set($k, $v); } continue 2; // empty keeps the saved one
                case 'bool': $v = $v ? '1' : '0'; break;
                case 'number': if ($v !== '' && (!is_numeric($v) || $v < 0)) { throw new UserError($f[0] . ' must be a number.'); } $v = $v === '' ? '0' : $v; break;
                case 'email': if ($v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) { throw new UserError($f[0] . ' is not a valid email.'); } break;
                case 'url': if ($v !== '' && !preg_match('~^https?://~i', $v)) { throw new UserError($f[0] . ' must start with https://'); } break;
                case 'select': if (!isset($f[2][$v])) { throw new UserError('Please choose: ' . $f[0]); } break;
                case 'state': if ($v !== '' && !in_array($v, STATES, true)) { $v = ''; } break;
            }
            Settings::set($k, $v);
        }
        array_map([Upload::class, 'delete'], $old);
        audit('update', 'settings', $tab);
        flash('success', 'Settings saved.');
        if ($tab === 'alerts' && post('test')) {
            try {
                if (setting('admin_email') === '') { throw new \RuntimeException('Add “Email for admin alerts” under Store and contact first.'); }
                Mailer::send(setting('admin_email'), 'Test email from ' . setting('site_name'), partial('email/message', ['subject' => 'Email is working', 'text' => 'This is a test email from your website. Order confirmations and password resets will now be sent.', 'url' => '', 'button' => '']));
                flash('success', 'Test email sent to ' . setting('admin_email') . '.');
            } catch (\Throwable $e) { flash('error', 'Test email failed. ' . $e->getMessage()); }
        }
        if ($tab === 'supabase' && post('test')) {
            try { \App\Services\Supabase::test(); flash('success', 'Connected. A row marked connection_test is now in your form_submissions table.'); }
            catch (\Throwable $e) { flash('error', 'Test failed. ' . $e->getMessage()); }
        }
        redirect('admin/settings?tab=' . $tab);
    }

    public function gateways(): void
    {
        $g = array_column(DB::all('SELECT * FROM payment_gateway_settings'), null, 'gateway');
        foreach ($g as &$x) { $x['secret_mask'] = Crypto::mask(Crypto::decrypt($x['secret_enc'])); $x['hook_mask'] = Crypto::mask(Crypto::decrypt($x['webhook_secret_enc'])); unset($x['secret_enc'], $x['webhook_secret_enc']); }
        unset($x);
        Admin::page('gateways', 'Payment gateway', ['g' => $g, 'stats' => DB::row("SELECT COUNT(*) AS n, SUM(created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)) AS week FROM cashfree_webhook_events")]);
    }

    public function gatewaySave(): void
    {
        $name = post('gateway');
        $cur = DB::row('SELECT * FROM payment_gateway_settings WHERE gateway = ?', [$name]) ?? throw new HttpError('Page not found.', 404);
        $d = ['environment' => post('environment') === 'production' ? 'production' : 'sandbox', 'app_id' => post('app_id', '', 190), 'enabled' => post('enabled') ? 1 : 0];
        if (post('secret') !== '') { $d['secret_enc'] = Crypto::encrypt(post('secret')); }
        if (post('webhook_secret') !== '') { $d['webhook_secret_enc'] = Crypto::encrypt(post('webhook_secret')); }
        if ($name === 'cashfree') {
            $v = post('api_version', '2026-01-01');
            if (!preg_match('/^20\d\d-\d\d-\d\d$/', $v)) { throw new UserError('The API version is a date, for example 2026-01-01.'); }
            $d['api_version'] = $v;
        }
        if ($d['enabled'] && ($d['app_id'] === '' || !($d['secret_enc'] ?? $cur['secret_enc']))) { throw new UserError('Please enter both keys before switching the gateway on.'); }
        DB::update('payment_gateway_settings', $d, 'gateway = ?', [$name]);
        if (post('is_primary')) { DB::run('UPDATE payment_gateway_settings SET is_primary = (gateway = ?)', [$name]); }
        audit('update', 'payment gateway', $name, $d['environment'] . ($d['enabled'] ? ', on' : ', off') . (isset($d['secret_enc']) ? ', secret changed' : ''));
        flash('success', label($name) . ' settings saved.');
        if (post('test')) {
            [$ok, $msg] = Gateway::make($name)->test();
            DB::update('payment_gateway_settings', ['last_test_at' => now(), 'last_test_result' => ($ok ? 'OK: ' : 'Failed: ') . mb_substr($msg, 0, 240)], 'gateway = ?', [$name]);
            flash($ok ? 'success' : 'error', $msg);
        }
        redirect('admin/payment-gateway');
    }

    public function pages(): void { Admin::page('pages', 'Pages and policies', ['rows' => DB::all('SELECT * FROM pages ORDER BY id')]); }
    public function page(string $id): void { $p = DB::row('SELECT * FROM pages WHERE id = ?', [(int)$id]) ?? throw new HttpError('Page not found.', 404); Admin::page('page-form', 'Edit: ' . $p['title'], ['p' => $p]); }

    public function pageSave(string $id): void
    {
        DB::update('pages', ['title' => need('title', 'Title', 150), 'body' => clean_html(need('body', 'Content', 200000)), 'seo_title' => post('seo_title', '', 190), 'meta_description' => post('meta_description', '', 300)], 'id = ?', [(int)$id]);
        audit('update', 'page', $id, post('title'));
        flash('success', 'Page saved.');
        redirect('admin/pages');
    }

    public function profile(): void { Admin::page('profile', 'My account'); }

    public function profileSave(): void
    {
        if (post('action') === 'password') { audit('password change'); Customer::changePassword(); }
        $email = need_email();
        if (!password_verify((string)($_POST['current'] ?? ''), Auth::user()['password_hash'])) { throw new UserError('Your current password is not correct.'); }
        if (DB::val('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, Auth::id()])) { throw new UserError('Another account already uses that email.'); }
        DB::update('users', ['name' => need('name', 'Name', 120), 'email' => $email, 'phone' => post('phone') !== '' ? clean_phone(post('phone')) : ''], 'id = ?', [Auth::id()]);
        audit('update', 'admin profile', Auth::id());
        flash('success', 'Your account is saved.');
        redirect('admin/profile');
    }

    /** Clears the sample catalogue and demo pandits. Anything with an order or booking is hidden instead. */
    public function removeSamples(): void
    {
        DB::tx(function () {
            DB::run('DELETE FROM products WHERE is_sample = 1 AND id NOT IN (SELECT product_id FROM order_items WHERE product_id IS NOT NULL)');
            DB::update('products', ['status' => 0, 'is_sample' => 0], 'is_sample = 1');
            DB::run('DELETE u FROM users u JOIN pandits p ON p.user_id = u.id WHERE p.is_demo = 1 AND p.id NOT IN (SELECT pandit_id FROM pandit_bookings)');
            DB::run("UPDATE pandits p JOIN users u ON u.id = p.user_id SET p.is_visible = 0, p.is_demo = 0, p.status = 'suspended', u.status = 'inactive' WHERE p.is_demo = 1");
        });
        audit('remove samples');
        flash('success', 'Sample products and demo pandits have been removed.');
        redirect('admin/settings?tab=samples');
    }
}
