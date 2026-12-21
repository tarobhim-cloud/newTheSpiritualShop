<?php
namespace App\Core;

use App\Services\{Bookings, Cart, Catalog, Orders};

/**
 * Hands a page to the React app (source in frontend/, built files in assets/app/).
 * First visit: an HTML shell with the page data inside it. Later visits send the header X-Spa and get only the data as JSON.
 *
 * Everything sent here can be read in the browser. Public, customer and pandit pages therefore send
 * only the fields named in FIELDS; admin pages send everything except the names in HIDDEN.
 */
class Page
{
    private const CARD = 'id name slug type regular_price selling_price stock is_new rating_avg rating_count image variant_count variant_min variant_stock ';
    private const PAN = 'id name slug photo is_demo city experience_years rating_avg rating_count specialization from_price ';
    private const SVC = 'id name slug image duration_minutes starting_price price category_id ';
    private const REV = 'rating title comment name created_at ';
    private const HIST = 'status note created_at ';
    private const ADDR = 'id label name phone address city state pincode is_default ';
    private const REFUND = 'refund_no amount status created_at admin_note order_no booking_no ';
    private const PAGES = 'rows total page pages ';
    private const CART = 'items key qty price line stock short product variant name slug image type subtotal discount coupon coupon_error tax tax_included shipping needs_shipping ship_error ship_note total ';
    private const PBOOK = 'booking_no service_name name booking_date start_time city status amount ';

    /** page => [prop => field names allowed at any depth, or true for plain values and simple lists]. Props not listed are not sent. */
    private const FIELDS = [
        'site/home' => ['banners' => 'id title subtitle theme cta_text cta_link cta2_text cta2_link image', 'sections' => 'subtitle link html items comment rating item title ' . self::CARD . self::PAN . self::SVC],
        'site/shop' => ['heading' => true, 'intro' => true, 'cat' => 'id', 'subs' => 'id name slug', 'list' => self::PAGES . self::CARD],
        'site/categories' => ['cats' => 'name slug image text kids'],
        'site/product' => ['p' => 'id name slug type sku short_description regular_price selling_price stock low_stock gst_rate status video_url download_limit shipping_info packaging_note weight_grams length_cm width_cm height_cm rating_avg rating_count html', 'images' => 'path alt', 'variants' => 'id name regular_price selling_price stock', 'attrs' => true, 'reviews' => self::REV, 'related' => self::CARD, 'can_review' => true, 'wished' => true, 'link' => true],
        'site/build-kit' => ['items' => self::CARD],
        'site/panchang' => [], 'site/contact' => [],
        'site/about' => ['page' => 'title html'], 'site/page' => ['page' => 'title html updated_at'],
        'site/faq' => ['faqs' => 'question answer'],
        'site/error' => ['code' => true, 'message' => true],
        'site/cart' => ['t' => self::CART],
        'site/checkout' => ['t' => self::CART, 'addresses' => self::ADDR, 'u' => 'name phone email', 'form_key' => true, 'can_pay' => true],
        'site/pay' => ['r' => 'no pay service_name booking_date start_time hold_expires_at', 'last' => 'status gateway_message', 'gateways' => 'gateway environment', 'purpose' => true, 'hold' => true],
        'site/pay-now' => ['pay' => true],
        'site/pay-wait' => ['no' => true, 'purpose' => true, 'payment_no' => true],
        'site/track' => ['o' => 'order_no status courier tracking_no tracking_url', 'history' => self::HIST],
        'site/pandit-ji' => ['cats' => 'id name', 'services' => self::SVC, 'pandits' => self::PAN],
        'site/find-pandit' => ['services' => 'id name', 'tree' => true, 'list' => self::PAGES . self::PAN],
        'site/pandit' => ['p' => self::PAN . 'state service_areas languages qualification bio', 'services' => self::SVC, 'cats' => true, 'days' => 'weekday start_time end_time', 'reviews' => self::REV],
        'site/services' => ['cats' => 'id name', 'services' => self::SVC],
        'site/service' => ['s' => self::SVC . 'service_type html samagri', 'products' => self::CARD, 'pandits' => self::PAN],
        'site/book' => ['cats' => 'id name', 'cat' => true, 'services' => self::SVC, 'service' => 'id name', 'pandits' => self::PAN, 'pan' => true],
        'site/book-details' => ['p' => self::PAN, 's' => self::SVC . 'service_type samagri opt_pandit_samagri opt_customer_samagri opt_shop_samagri', 'addresses' => self::ADDR, 'products' => self::CARD, 'blocked' => true, 'u' => 'name phone email', 'form_key' => true, 'min' => true, 'max' => true, 'hold' => true],
        'site/invoice' => ['o' => 'order_no paid_at created_at name address city state pincode phone gst_number subtotal discount coupon_code shipping tax tax_included total', 'items' => 'name variant_name hsn_code price qty discount gst_rate total', 'seller' => true],
        'auth/login' => ['role' => true], 'auth/register' => [], 'auth/forgot' => [],
        'auth/reset' => ['r' => 'name', 'token' => true],
        'auth/register-pandit' => ['cats' => 'id name', 'services' => 'id name starting_price'],
        'customer/index' => ['stats' => true, 'orders' => 'order_no created_at status total', 'bookings' => 'booking_no service_name pandit booking_date start_time status'],
        'customer/profile' => ['u' => 'name phone email', 'c' => 'gst_number'],
        'customer/orders' => ['list' => self::PAGES . 'order_no items created_at status total'],
        'customer/order' => ['o' => 'order_no status payment_status total subtotal discount shipping tax tax_included paid_at needs_shipping name address city state pincode phone courier tracking_no tracking_url', 'items' => 'name slug variant_name download_id dl_status price qty', 'history' => self::HIST, 'refunds' => self::REFUND, 'can_cancel' => true, 'can_refund' => true],
        'customer/downloads' => ['rows' => 'id name image order_no downloads max_downloads expires_at state'],
        'customer/bookings' => ['list' => self::PAGES . 'booking_no service_name pandit booking_date start_time status amount'],
        'customer/booking' => ['b' => 'booking_no service_name status payment_status hold_expires_at amount proposed_date proposed_time booking_date start_time end_time samagri_option address city state pincode instructions pandit pandit_slug pandit_phone', 'history' => self::HIST, 'refunds' => self::REFUND, 'review' => 'rating status comment', 'products' => self::CARD, 'can_cancel' => true],
        'customer/payments' => ['list' => self::PAGES . 'payment_no gateway_payment_id order_no booking_no created_at gateway method status amount', 'refunds' => self::REFUND],
        'customer/wishlist' => ['items' => self::CARD],
        'customer/addresses' => ['rows' => self::ADDR, 'edit' => self::ADDR, 'u' => 'name phone'],
        'customer/reviews' => ['rows' => 'rating status product pandit comment', 'todo' => 'name slug'],
        'customer/support' => ['rows' => 'subject status created_at message reply'],
        'pandit/index' => ['slug' => true, 'stats' => true, 'next' => self::PBOOK],
        'pandit/profile' => ['u' => 'name phone', 'me' => 'photo whatsapp experience_years address city state pincode languages specialization qualification service_areas bio', 'cats' => 'id name', 'mine' => true, 'payout' => 'holder bank ifsc upi account_end'],
        'pandit/services' => ['services' => 'id name starting_price price'],
        'pandit/availability' => ['avail' => true, 'month' => true, 'blocked' => true, 'booked' => true],
        'pandit/bookings' => ['heading' => true, 'list' => self::PAGES . self::PBOOK],
        'pandit/booking' => ['b' => self::PBOOK . 'end_time proposed_date proposed_time phone address state pincode samagri_option instructions service_id', 'samagri' => true, 'open' => true, 'can' => true, 'pandit_id' => true, 'history' => self::HIST, 'earning' => 'pandit_earning status'],
        'pandit/customers' => ['rows' => 'name phone city n last'],
        'pandit/earnings' => ['sum' => 'total fee earn paid', 'list' => self::PAGES . 'booking_no service_name booking_date booking_amount commission rule_text pandit_earning status'],
        'pandit/payouts' => ['rows' => 'payout_no paid_at created_at method reference status amount'],
        'pandit/reviews' => ['rows' => self::REV],
        'pandit/documents' => ['rows' => 'id doc_type original_name created_at status'],
        'shared/notifications' => ['list' => self::PAGES . 'id read_at link title body created_at'],
    ];

    /** Never sent, even to an admin. */
    private const HIDDEN = '/^(password_hash|session_version|session_id|checkout_key|token_hash|payout_details|secret_enc|webhook_secret_enc|digital_file|table|extra|order|sql|pattern)$/';

    private const SITE = ['site_name', 'phone', 'whatsapp', 'tagline', 'announcement', 'facebook', 'instagram', 'youtube', 'linkedin', 'contact_email', 'address', 'hours', 'founder', 'founder_role', 'founder_quote', 'founder_photo', 'prices_include_gst'];

    /** Data-only visits made by the app itself. */
    public static function isSpa(): bool { return ($_SERVER['HTTP_X_SPA'] ?? '') === '1'; }

    public static function send(string $name, array $d, string $area): void
    {
        $name = preg_replace('~^[a-z]+/\.\./~', '', $name);
        $area = $area === 'panel' ? $d['area'] : $area;
        $site = setting('site_name', 'The Spiritual Shop');
        $title = !empty($d['full_title']) ? $d['title'] : ($d['title'] ?? 'Invoice') . " | $site";
        $props = self::props($name, $d);
        $page = ['page' => $name, 'area' => $area, 'title' => $title, 'props' => $props, 'shared' => self::shared($area, $d)];
        header('Vary: X-Spa');
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_THROW_ON_ERROR;
        if (self::isSpa()) {
            header('X-Spa: 1');
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($page, $flags);
            return;
        }
        echo self::shell($name, $area, $d, $title, $props, json_encode($page, $flags));
    }

    /* ---------- Data for each page ---------- */

    private static function lines(?string $s): array { return array_values(array_filter(array_map('trim', explode("\n", (string)$s)))); }
    private static function kids(array $a): array { return array_values($a); }

    /** Category tree as a flat list with depth, for select boxes. */
    private static function tree(string $table): array
    {
        $out = [];
        $walk = function (?int $parent, int $depth) use (&$walk, &$out, $table) {
            foreach (Catalog::children($parent, $table, false) as $c) { $out[] = [(int)$c['id'], $c['name'], $depth, $c['status'] ? 0 : 1]; $walk((int)$c['id'], $depth + 1); }
        };
        $walk(null, 0);
        return $out;
    }

    private static function props(string $name, array $d): array
    {
        $u = Auth::user() ?? [];
        switch ($name) {
            case 'site/about': case 'site/page': $d['page']['html'] = rich($d['page']['body']); break;
            case 'site/home': foreach ($d['sections'] as &$s) { $s['html'] = clean_html((string)$s['content']); } unset($s); break;
            case 'site/shop': $d['intro'] = trim(strip_tags((string)($d['cat']['description'] ?? ''))); break;
            case 'site/categories':
                $d['cats'] = array_map(fn($c) => ['name' => $c['name'], 'slug' => $c['slug'], 'image' => $c['image'], 'text' => strip_tags((string)$c['description']), 'kids' => self::kids(Catalog::children((int)$c['id']))], self::kids(Catalog::children(null)));
                break;
            case 'site/product':
                $d['p']['html'] = rich($d['p']['description']);
                $d['attrs'] = array_map(fn($k) => [(string)$k, (string)$d['attrs'][$k]], array_keys($d['attrs']));
                $d['wished'] = (bool)$d['wished'];
                $d['link'] = abs_url('product/' . $d['p']['slug']);
                break;
            case 'site/checkout': $d['form_key'] = $_SESSION['checkout_key']; $d['can_pay'] = $d['t']['total'] <= 0 || (bool)$d['gateways']; break;
            case 'site/pay': $d['hold'] = Orders::HOLD_MINUTES; $d['gateways'] = array_values($d['gateways']); break;
            case 'site/pay-now': // only what the gateway's own script needs
                $p = $d['p']; $r = $d['r'];
                $d['pay'] = ['gateway' => $p['gateway'], 'mode' => $p['environment'] === 'production' ? 'production' : 'sandbox', 'session' => $p['session_id'], 'key' => $d['key'], 'order' => $p['gateway_order_id'], 'payment_no' => $p['payment_no'], 'purpose' => $d['purpose'], 'no' => $r['no'], 'name' => $r['name'], 'email' => $r['email'], 'phone' => $r['phone']];
                break;
            case 'site/pay-wait': $d['purpose'] = $d['p']['purpose']; $d['payment_no'] = $d['p']['payment_no']; break;
            case 'site/find-pandit': $d['tree'] = self::tree('pandit_categories'); break;
            case 'site/service': $d['s']['html'] = rich($d['s']['description']); $d['s']['samagri'] = self::lines($d['s']['required_samagri']); break;
            case 'site/book-details':
                $d['s']['samagri'] = self::lines($d['s']['required_samagri']);
                $d['u'] = Auth::is('customer') ? $u : null;
                if (!$d['u']) { $_SESSION['intended'] = 'book-pandit?service=' . $d['s']['id'] . '&pandit=' . $d['p']['id']; }
                $d += ['form_key' => $_SESSION['book_key'], 'hold' => Bookings::HOLD_MINUTES, 'min' => date('Y-m-d', time() + (int)setting('booking_lead_hours', '12') * 3600), 'max' => date('Y-m-d', strtotime('+' . (int)setting('booking_window_days', '90') . ' days'))];
                break;
            case 'site/invoice': $d['seller'] = ['state' => setting('store_state'), 'gstin' => setting('gstin'), 'note' => setting('invoice_note')]; break;
            case 'customer/profile': case 'customer/addresses': case 'admin/profile': $d['u'] = array_intersect_key($u, ['name' => 1, 'email' => 1, 'phone' => 1]); break;
            case 'customer/downloads':
                foreach ($d['rows'] as &$r) { $r['state'] = $r['status'] !== 'active' ? 'revoked' : ($r['expires_at'] && $r['expires_at'] < now() ? 'expired' : ($r['max_downloads'] && $r['downloads'] >= $r['max_downloads'] ? 'limit' : ($r['digital_file'] ? 'ok' : 'missing'))); }
                unset($r);
                break;
            case 'customer/booking': // the phone number is private until the booking is accepted
                if (!in_array($d['b']['status'], ['accepted', 'confirmed', 'in_progress'], true)) { $d['b']['pandit_phone'] = ''; }
                $d['can_cancel'] = Bookings::can($d['b'], 'cancelled');
                break;
            case 'pandit/index': $d['slug'] = $d['me']['slug']; break;
            case 'pandit/profile': $d['u'] = $u; $d['payout'] = self::payout($d['payout']); break;
            case 'pandit/bookings': $d['heading'] = $d['title']; break;
            case 'pandit/booking':
                $b = &$d['b'];
                $d['open'] = !in_array($b['status'], ['booking_requested', 'rejected', 'cancelled', 'refund_pending', 'refunded'], true);
                if (!$d['open']) { $b['phone'] = ''; $b['address'] = ''; $b['state'] = ''; }
                $d['samagri'] = self::lines($b['required_samagri'] ?? '');
                $d['pandit_id'] = (int)$d['me']['id'];
                $d['can'] = array_values(array_filter(['accepted', 'in_progress', 'completed', 'rejected'], fn($k) => Bookings::can($b, $k) && !($k === 'accepted' && in_array($b['status'], ['confirmed', 'rescheduled'], true))));
                unset($b);
                break;
            case 'admin/booking': $d['can'] = array_values(array_filter(['confirmed', 'rejected', 'in_progress', 'completed', 'cancelled'], fn($k) => Bookings::can($d['b'], $k))); break;
            case 'admin/orders': $d['statuses'] = Orders::STATUSES; break;
            case 'admin/products': $d['tree'] = self::tree('product_categories'); break;
            case 'admin/product-form':
                $d['tree'] = self::tree('product_categories');
                $d['upload_max'] = ini_get('upload_max_filesize');
                $d['p']['has_file'] = !empty($d['p']['digital_file']);
                $d['attrs'] = array_map(fn($k) => [(string)$k, (string)$d['attrs'][$k]], array_keys($d['attrs']));
                unset($d['p']['attributes']);
                break;
            case 'admin/pandit-form': $d['payout'] = self::payout($d['payout']); foreach ($d['docs'] as &$x) { unset($x['path']); } unset($x); break;
            case 'admin/payouts':
                foreach ($d['due'] as &$x) { $x['bank'] = self::bankText($x['payout_details']); } unset($x);
                foreach ($d['list']['rows'] as &$x) { $x['bank'] = $x['status'] === 'pending' ? self::bankText($x['payout_details']) : ''; } unset($x);
                break;
            case 'admin/gateways': foreach ($d['g'] as $k => &$x) { $x['hook'] = abs_url('webhooks/' . $k); } unset($x); break;
            case 'admin/crud-form': self::crud($d); break;
            case 'admin/settings': self::settings($d); break;
        }
        if (!isset(self::FIELDS[$name])) {
            if (!str_starts_with($name, 'admin/')) { throw new \LogicException("No field list for page $name"); }
            foreach (['title', 'area', 'crumbs'] as $k) { unset($d[$k]); }
            return self::filter($d, null);
        }
        $out = [];
        foreach (self::FIELDS[$name] as $k => $allow) { $out[$k] = is_array($d[$k] ?? null) && $allow !== true ? self::filter($d[$k], array_flip(explode(' ', $allow))) : ($d[$k] ?? null); }
        return $out;
    }

    /** Keeps allowed names (or drops hidden ones) at every depth. Rows keyed by id become lists, so their order survives. */
    private static function filter(array $a, ?array $allow): array
    {
        $out = [];
        $list = true;
        foreach ($a as $k => $v) {
            if (is_string($k)) {
                $list = false;
                if ($allow === null ? preg_match(self::HIDDEN, $k) : !isset($allow[$k])) { continue; }
            }
            $out[$k] = is_array($v) && $k !== 'avail' ? self::filter($v, $allow) : $v;
        }
        return $list ? array_values($out) : $out;
    }

    private static function payout(array $p): array
    {
        return ['holder' => $p['holder'] ?? '', 'bank' => $p['bank'] ?? '', 'ifsc' => $p['ifsc'] ?? '', 'upi' => $p['upi'] ?? '', 'account_end' => !empty($p['account']) ? substr($p['account'], -4) : ''];
    }

    private static function bankText(?string $enc): string
    {
        $d = json_decode(Crypto::decrypt($enc), true) ?: [];
        return implode(', ', array_filter([$d['holder'] ?? '', $d['bank'] ?? '', !empty($d['account']) ? 'A/c ' . $d['account'] : '', !empty($d['ifsc']) ? 'IFSC ' . $d['ifsc'] : '', !empty($d['upi']) ? 'UPI ' . $d['upi'] : '']));
    }

    /** Turns the database-backed choices of a record form into plain lists. */
    private static function crud(array &$d): void
    {
        $id = $d['id'];
        $pairs = fn(array $a) => array_map(fn($k) => [$k, $a[$k]], array_keys($a));
        foreach ($d['d']['fields'] as &$f) {
            $o = $f[2] ?? [];
            switch ($f[1]) {
                case 'tree': $o['choices'] = self::tree($o['table']); break;
                case 'ref': $o['choices'] = $pairs(DB::pairs($o['sql'])); break;
                case 'select': $o['choices'] = $pairs($o['choices']); break;
                case 'products':
                    $o['choices'] = $pairs(DB::pairs("SELECT id, name FROM products WHERE type = 'physical' ORDER BY name"));
                    $o['chosen'] = $id ? DB::col('SELECT product_id FROM service_products WHERE service_id = ?', [$id]) : [];
                    break;
                case 'pandits':
                    $o['choices'] = $pairs(DB::pairs("SELECT p.id, u.name FROM pandits p JOIN users u ON u.id = p.user_id WHERE p.status = 'approved' ORDER BY u.name"));
                    $o['chosen'] = $id ? DB::col('SELECT pandit_id FROM pandit_services WHERE service_id = ?', [$id]) : [];
                    break;
            }
            $f = ['label' => $f[0], 'type' => $f[1]] + array_intersect_key($o, array_flip(['req', 'help', 'max', 'rows', 'default', 'empty', 'choices', 'chosen']));
        }
        unset($f);
        $d['heading'] = $d['title'];
    }

    /** Labels for every tab, but values only for the open one. Secrets are reported as saved or not. */
    private static function settings(array &$d): void
    {
        $fields = [];
        foreach ($d['tabs'][$d['t']][1] ?? [] as $k => $f) {
            $x = ['name' => $k, 'label' => $f[0], 'type' => $f[1], 'help' => is_string($f[2] ?? null) ? $f[2] : ''];
            if ($f[1] === 'secret') { $x['saved'] = setting($k) !== ''; } else { $x['value'] = setting($k); }
            if ($f[1] === 'select') { $x['choices'] = array_map(fn($a) => [$a, $f[2][$a]], array_keys($f[2])); }
            if ($f[1] === 'category') { $x['choices'] = self::tree('product_categories'); }
            $fields[] = $x;
        }
        $d = ['fields' => $fields, 't' => $d['t'], 'tabs' => array_map(fn($k) => [$k, $d['tabs'][$k][0]], array_keys($d['tabs'])), 'samples' => $d['samples'], 'failed' => (int)($d['queue']['failed'] ?? 0), 'waiting' => $d['waiting']];
    }

    /* ---------- Data every page needs ---------- */

    private static function shared(string $area, array $d): array
    {
        $u = Auth::user();
        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        $s = [
            'csrf' => Csrf::token(), 'flash' => $flash, 'old' => (object)($GLOBALS['old_input'] ?? []), 'user' => $u ? ['name' => $u['name'], 'role' => $u['role']] : null,
            'base' => base_path(), 'path' => App::$path, 'query' => (object)array_filter($_GET, 'is_string'), 'today' => date('Y-m-d'), 'v' => self::bundle()['file'],
            'site' => array_combine(self::SITE, array_map('setting', self::SITE)) + ['logo' => asset(setting('logo', 'assets/img/logo.webp'))],
        ];
        if (in_array($area, ['admin', 'pandit', 'customer'], true)) {
            $s['menu'] = self::menu($area, $u, $d['me'] ?? []);
            if ($area === 'pandit') { $s['pandit'] = ['status' => $d['me']['status'], 'note' => $d['me']['status_note']]; }
        } elseif ($area === 'site') {
            $s += ['cart' => Cart::count(), 'cats' => array_map(fn($c) => ['name' => $c['name'], 'slug' => $c['slug']], self::kids(Catalog::children(null))), 'crumbs' => $d['crumbs'] ?? [], 'home' => !empty($d['home']),
                'collections' => array_values(array_filter(['plants', 'festival', 'party', 'gifts'], fn($k) => setting('collection_' . $k) !== '' && setting('collection_' . $k) !== '0'))];
        }
        return $s;
    }

    private static function menu(string $area, array $u, array $me): array
    {
        $n = fn(string $q, array $p = []) => (int)DB::val("SELECT COUNT(*) FROM $q", $p);
        $unread = $n('notifications WHERE user_id = ? AND read_at IS NULL', [$u['id']]);
        if ($area === 'admin') {
            return [
                ['', [['Dashboard', 'admin', 'speedometer2'], ['Notifications', 'admin/notifications', 'bell', $unread], ['Reports and analytics', 'admin/reports', 'graph-up']]],
                ['Sales', [['Orders', 'admin/orders', 'bag-check', $n("orders WHERE status = 'paid'")], ['Pooja bookings', 'admin/bookings', 'calendar2-heart', $n("pandit_bookings WHERE status = 'rejected'")], ['Payments', 'admin/payments', 'credit-card'], ['Refunds', 'admin/refunds', 'arrow-counterclockwise', $n("refunds WHERE status = 'requested'")], ['Coupons', 'admin/manage/coupons', 'tag']]],
                ['Catalogue', [['Products', 'admin/products', 'box-seam'], ['Add new product', 'admin/products/new', 'plus-circle'], ['Categories', 'admin/manage/categories', 'diagram-3'], ['Inventory', 'admin/inventory', 'boxes'], ['Import products', 'admin/products/import', 'filetype-csv'], ['Download permissions', 'admin/downloads', 'cloud-arrow-down'], ['Delivery PIN codes', 'admin/manage/pincodes', 'truck']]],
                ['Pandit Ji', [['Pandits', 'admin/pandits', 'person-badge', $n("pandits WHERE status IN ('pending','under_review')")], ['Add new pandit', 'admin/pandits/new', 'person-plus'], ['Pooja services', 'admin/manage/services', 'fire'], ['Pandit categories', 'admin/manage/pandit-categories', 'diagram-2'], ['Commission rules', 'admin/manage/commission-rules', 'percent'], ['Commission records', 'admin/commissions', 'receipt'], ['Payouts', 'admin/payouts', 'cash-stack'], ['Announcement', 'admin/announce', 'megaphone']]],
                ['People', [['Customers', 'admin/customers', 'people'], ['Reviews', 'admin/reviews', 'star', $n("reviews WHERE status = 'pending'")], ['Enquiries', 'admin/messages', 'envelope', $n("contact_messages WHERE status = 'new'")], ['Support requests', 'admin/tickets', 'chat-dots', $n("support_tickets WHERE status = 'open'")], ['Subscribers', 'admin/subscribers', 'envelope-heart']]],
                ['Website', [['Homepage banners', 'admin/manage/banners', 'images'], ['Homepage sections', 'admin/manage/home-sections', 'layout-text-window'], ['Pages and policies', 'admin/pages', 'file-text'], ['FAQ', 'admin/manage/faqs', 'question-circle']]],
                ['Settings', [['Payment gateway', 'admin/payment-gateway', 'shield-lock'], ['Website settings', 'admin/settings', 'gear'], ['My account', 'admin/profile', 'person'], ['Audit log', 'admin/audit', 'clock-history']]],
            ];
        }
        if ($area === 'pandit') {
            return [
                ['', [['Dashboard', 'pandit', 'speedometer2'], ['Notifications', 'pandit/notifications', 'bell', $unread]]],
                ['Bookings', [['Booking requests', 'pandit/bookings?view=requests', 'bell', $n("pandit_bookings WHERE pandit_id = ? AND status = 'booking_requested'", [$me['id']])], ['Upcoming', 'pandit/bookings?view=upcoming', 'calendar2-check'], ['Completed', 'pandit/bookings?view=completed', 'check2-circle'], ['All bookings', 'pandit/bookings', 'calendar2-week'], ['Customer details', 'pandit/customers', 'people']]],
                ['My work', [['Availability calendar', 'pandit/availability', 'calendar3'], ['Services and charges', 'pandit/services', 'fire'], ['Reviews', 'pandit/reviews', 'star']]],
                ['Money', [['Earnings', 'pandit/earnings', 'cash-stack'], ['Payout history', 'pandit/payouts', 'bank']]],
                ['Account', [['My profile', 'pandit/profile', 'person'], ['Documents', 'pandit/documents', 'file-earmark-check']]],
            ];
        }
        return [
            ['', [['Dashboard', 'account', 'speedometer2'], ['Notifications', 'account/notifications', 'bell', $unread]]],
            ['Shopping', [['My orders', 'account/orders', 'bag-check'], ['My downloads', 'account/downloads', 'cloud-arrow-down'], ['My wishlist', 'account/wishlist', 'heart'], ['My payments', 'account/payments', 'credit-card']]],
            ['Pandit Ji', [['My pooja bookings', 'account/bookings', 'calendar2-heart'], ['Book a Pandit', 'book-pandit', 'plus-circle']]],
            ['Account', [['My profile', 'account/profile', 'person'], ['My addresses', 'account/addresses', 'geo-alt'], ['My reviews', 'account/reviews', 'star'], ['Help and support', 'account/support', 'chat-dots']]],
        ];
    }

    /* ---------- The HTML shell ---------- */

    /** File names of the built app, from Vite's manifest. */
    private static function bundle(): array
    {
        static $b;
        if ($b !== null) { return $b; }
        $m = json_decode((string)@file_get_contents(ROOT . '/assets/app/manifest.json'), true) ?: [];
        return $b = ['all' => $m, 'file' => $m['src/main.jsx']['file'] ?? ''];
    }

    private static function shell(string $name, string $area, array $d, string $title, array $props, string $json): string
    {
        $site = setting('site_name', 'The Spiritual Shop');
        $n = App::$nonce;
        $public = $area === 'site';
        $b = self::bundle();
        if ($b['file'] === '') { log_line('app', 'assets/app/manifest.json is missing. Upload the assets/app folder.'); }
        $h = '<!DOCTYPE html><html lang="en-IN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . e($title) . '</title>';
        $desc = '';
        if ($public) {
            $desc = trim(preg_replace('/\s+/', ' ', strip_tags((string)($d['description'] ?? '')))) ?: setting('seo_description');
            $canon = abs_url($d['canonical'] ?? ltrim(App::$path, '/'));
            $h .= '<meta name="description" content="' . e(mb_substr($desc, 0, 300)) . '">';
            $h .= !empty($d['noindex']) || setting('seo_index', '1') !== '1' ? '<meta name="robots" content="noindex, follow">' : '<link rel="canonical" href="' . e($canon) . '">';
            if ($g = setting('google_verify')) { $h .= '<meta name="google-site-verification" content="' . e($g) . '">'; }
            foreach (['site_name' => $site, 'type' => $name === 'site/product' ? 'product' : 'website', 'title' => $d['title'], 'description' => mb_substr($desc, 0, 200), 'url' => $canon, 'image' => abs_url(($d['og_image'] ?? '') ?: setting('og_image', 'assets/img/og.jpg'))] as $k => $v) { $h .= '<meta property="og:' . $k . '" content="' . e($v) . '">'; }
            $h .= '<meta name="twitter:card" content="summary_large_image">';
            foreach (self::jsonLd($name, $d, $site, $canon) as $x) { $h .= '<script type="application/ld+json" nonce="' . $n . '">' . json_encode($x, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>'; }
        } else {
            $h .= '<meta name="robots" content="noindex, nofollow">';
        }
        $h .= '<meta name="theme-color" content="#8B1A1A"><link rel="icon" href="' . asset('assets/img/favicon.png') . '"><link rel="preload" href="' . url('assets/fonts/mukta-400-latin.woff2') . '" as="font" type="font/woff2" crossorigin>';
        foreach ($area === 'bare' ? ['css/fonts.css'] : ['vendor/bootstrap.min.css', 'vendor/bootstrap-icons.min.css', 'css/fonts.css', 'css/site.css'] as $c) { $h .= '<link rel="stylesheet" href="' . asset("assets/$c") . '">'; }
        if ($area !== 'bare') { $h .= '<link rel="stylesheet" id="panel-css" href="' . asset('assets/css/panel.css') . '"' . ($public ? ' media="not all"' : '') . '>'; }
        $chunk = 'src/pages/' . (str_starts_with($name, 'admin/') ? 'admin' : (preg_match('~^(customer|pandit|shared)/~', $name) ? 'account' : 'shop')) . '.jsx';
        $files = [];
        foreach (['src/main.jsx', $chunk] as $k) { $files[$b['all'][$k]['file'] ?? ''] = 1; foreach ($b['all'][$k]['imports'] ?? [] as $i) { $files[$b['all'][$i]['file'] ?? ''] = 1; } }
        foreach (array_filter(array_keys($files)) as $f) { $h .= '<link rel="modulepreload" href="' . url("assets/app/$f") . '">'; }
        $h .= '<script type="module" src="' . url('assets/app/' . $b['file']) . '"></script></head><body' . ($public || $area === 'bare' ? '' : ' class="panel"') . '><div id="app"></div>';
        $h .= '<noscript><div class="container page"><h1>' . e($d['title'] ?? $title) . '</h1><p>' . e($desc) . '</p><p>Please switch on JavaScript to use this website, or call us on ' . e(setting('phone')) . '.</p>' . ($public ? self::links($props) : '') . '</div></noscript>';
        return $h . '<script type="application/json" id="page">' . $json . '</script></body></html>';
    }

    /** Plain links for visitors and search engines without JavaScript. */
    private static function links(array $props): string
    {
        $o = '';
        foreach (Catalog::children(null) as $c) { $o .= '<li><a href="' . url('category/' . $c['slug']) . '">' . e($c['name']) . '</a></li>'; }
        foreach (['list', 'related', 'items'] as $k) { foreach ($props[$k]['rows'] ?? $props[$k] ?? [] as $p) { if (is_array($p) && isset($p['slug'], $p['selling_price'])) { $o .= '<li><a href="' . url('product/' . $p['slug']) . '">' . e($p['name']) . '</a></li>'; } } }
        return "<ul>$o</ul>";
    }

    /** Structured data for search engines. */
    private static function jsonLd(string $name, array $d, string $site, string $canon): array
    {
        $c = ['@context' => 'https://schema.org'];
        $out = [$c + ['@type' => 'Organization', 'name' => $site, 'url' => abs_url(), 'logo' => abs_url('assets/img/logo.png'), 'founder' => ['@type' => 'Person', 'name' => setting('founder')], 'contactPoint' => ['@type' => 'ContactPoint', 'telephone' => '+91-' . setting('phone'), 'contactType' => 'customer service', 'areaServed' => 'IN'], 'sameAs' => array_values(array_filter([setting('facebook'), setting('instagram'), setting('youtube'), setting('linkedin')]))]];
        if (!empty($d['crumbs'])) {
            $items = [];
            foreach (array_merge([['Home', '/']], $d['crumbs']) as $i => $x) { $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $x[0], 'item' => $x[1] !== '' ? abs_url($x[1]) : $canon]; }
            $out[] = $c + ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
        }
        if ($name === 'site/faq') { $out[] = $c + ['@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['answer']]], $d['faqs'])]; }
        if ($name === 'site/product') {
            $p = $d['p'];
            $phys = $p['type'] === 'physical';
            $v = array_values(array_filter($d['variants'], fn($v) => $v['stock'] > 0 || !$phys))[0] ?? ($d['variants'][0] ?? $p);
            $ld = $c + ['@type' => 'Product', 'name' => $p['name'], 'sku' => $p['sku'], 'description' => $p['short_description'], 'image' => array_map(fn($i) => abs_url($i['path']), $d['images']), 'brand' => ['@type' => 'Brand', 'name' => $site],
                'offers' => ['@type' => 'Offer', 'url' => $canon, 'priceCurrency' => 'INR', 'price' => number_format((float)$v['selling_price'], 2, '.', ''), 'availability' => 'https://schema.org/' . (!$phys || $v['stock'] > 0 ? 'InStock' : 'OutOfStock')]];
            if ($p['rating_count']) { $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => $p['rating_avg'], 'reviewCount' => $p['rating_count']]; }
            $out[] = $ld;
        }
        return $out;
    }
}
