<?php
namespace App\Controllers;

use App\Core\{Auth, DB, HttpError, UserError};
use App\Services\{Bookings, Catalog, Gateway};

/** Public pandit directory and booking. */
class Marketplace
{
    private const LIVE = "p.status = 'approved' AND p.is_visible = 1 AND u.status = 'active'";

    public static function pandits(string $where, array $params, int $limit): array
    {
        return DB::all('SELECT p.*, u.name, (SELECT MIN(price) FROM pandit_services s WHERE s.pandit_id = p.id AND s.status = 1) AS from_price FROM pandits p JOIN users u ON u.id = p.user_id WHERE ' . self::LIVE . " AND ($where) ORDER BY p.is_featured DESC, p.rating_avg DESC, p.id LIMIT $limit", $params);
    }

    public function index(): void
    {
        view('site/pandit-ji', [
            'title' => 'Book Pandit Ji for pooja at home', 'description' => 'Find and book Pandit Ji for Griha Pravesh, Satyanarayan Katha, havan, vivah and more.', 'crumbs' => [['Pandit Ji', '']],
            'cats' => Catalog::children(null, 'pandit_categories'), 'services' => DB::all('SELECT * FROM pooja_services WHERE status = 1 AND is_popular = 1 ORDER BY sort_order, name LIMIT 8'), 'pandits' => self::pandits('1 = 1', [], 4),
        ]);
    }

    public function find(): void
    {
        $w = [self::LIVE];
        $p = [];
        if ($c = (int)get('category')) { $w[] = 'EXISTS (SELECT 1 FROM pandit_category_map m WHERE m.pandit_id = p.id AND m.category_id IN (' . implode(',', Catalog::descendants($c, 'pandit_categories')) . '))'; }
        if ($s = (int)get('service')) { $w[] = 'EXISTS (SELECT 1 FROM pandit_services s WHERE s.pandit_id = p.id AND s.status = 1 AND s.service_id = ?)'; $p[] = $s; }
        if ($city = get('city')) { $w[] = '(p.city LIKE ? OR p.service_areas LIKE ? OR p.pincode = ?)'; $l = '%' . addcslashes($city, '%_\\') . '%'; array_push($p, $l, $l, $city); }
        if ($lang = get('language')) { $w[] = 'p.languages LIKE ?'; $p[] = '%' . addcslashes($lang, '%_\\') . '%'; }
        view('site/find-pandit', [
            'title' => 'Find a Pandit', 'description' => 'Search verified Pandit Ji by city, language and pooja.', 'crumbs' => [['Pandit Ji', 'pandit-ji'], ['Find a Pandit', '']],
            'list' => DB::paginate('p.*, u.name, (SELECT MIN(price) FROM pandit_services s WHERE s.pandit_id = p.id AND s.status = 1) AS from_price', 'pandits p JOIN users u ON u.id = p.user_id WHERE ' . implode(' AND ', $w), $p, 'p.is_featured DESC, p.rating_avg DESC, p.id', 12),
            'services' => DB::all('SELECT id, name FROM pooja_services WHERE status = 1 ORDER BY name'),
        ]);
    }

    public function profile(string $slug): void
    {
        $p = self::pandits('p.slug = ?', [$slug], 1)[0] ?? null;
        if (!$p) { throw new HttpError('This pandit profile is not available.', 404); }
        view('site/pandit', [
            'title' => $p['name'] . ', Pandit Ji in ' . $p['city'], 'description' => mb_substr(strip_tags((string)$p['bio']), 0, 160), 'crumbs' => [['Pandit Ji', 'pandit-ji'], ['Find a Pandit', 'find-pandit'], [$p['name'], '']], 'p' => $p, 'noindex' => (bool)$p['is_demo'],
            'services' => DB::all('SELECT s.*, ps.price FROM pandit_services ps JOIN pooja_services s ON s.id = ps.service_id WHERE ps.pandit_id = ? AND ps.status = 1 AND s.status = 1 ORDER BY s.sort_order, s.name', [$p['id']]),
            'cats' => DB::col('SELECT c.name FROM pandit_category_map m JOIN pandit_categories c ON c.id = m.category_id WHERE m.pandit_id = ? AND c.status = 1 ORDER BY c.sort_order', [$p['id']]),
            'days' => DB::all('SELECT * FROM pandit_availability WHERE pandit_id = ? ORDER BY weekday, start_time', [$p['id']]),
            'reviews' => DB::all("SELECT r.*, u.name FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.pandit_id = ? AND r.status = 'approved' ORDER BY r.id DESC LIMIT 20", [$p['id']]),
        ]);
    }

    public function services(): void
    {
        view('site/services', ['title' => 'Pooja services', 'description' => 'Pooja services with duration, samagri and starting price.', 'crumbs' => [['Pandit Ji', 'pandit-ji'], ['Pooja services', '']],
            'cats' => Catalog::cats('pandit_categories'), 'services' => DB::all('SELECT s.* FROM pooja_services s JOIN pandit_categories c ON c.id = s.category_id AND c.status = 1 WHERE s.status = 1 ORDER BY c.sort_order, s.sort_order, s.name')]);
    }

    public function service(string $slug): void
    {
        $s = DB::row('SELECT s.*, c.name AS category FROM pooja_services s JOIN pandit_categories c ON c.id = s.category_id WHERE s.slug = ? AND s.status = 1', [$slug]);
        if (!$s) { throw new HttpError('This pooja service is not available.', 404); }
        view('site/service', ['title' => $s['name'] . ': book Pandit Ji', 'description' => mb_substr(strip_tags((string)$s['description']), 0, 160), 'crumbs' => [['Pandit Ji', 'pandit-ji'], ['Pooja services', 'pooja-services'], [$s['name'], '']], 's' => $s,
            'products' => self::samagri((int)$s['id']), 'pandits' => self::pandits('EXISTS (SELECT 1 FROM pandit_services x WHERE x.pandit_id = p.id AND x.service_id = ? AND x.status = 1)', [$s['id']], 8)]);
    }

    /** Products the admin recommends for a pooja. */
    public static function samagri(int $serviceId): array
    {
        return Catalog::products('p.id IN (SELECT product_id FROM service_products WHERE service_id = ?)', [$serviceId], 'p.name', 24);
    }

    private function choice(int $panditId, int $serviceId): array
    {
        $p = self::pandits('p.id = ?', [$panditId], 1)[0] ?? null;
        $s = DB::row('SELECT s.*, ps.price FROM pooja_services s JOIN pandit_services ps ON ps.service_id = s.id AND ps.pandit_id = ? AND ps.status = 1 WHERE s.id = ? AND s.status = 1', [$panditId, $serviceId]);
        return [$p, $s];
    }

    /** Step by step: category, service, pandit, then date and details. */
    public function book(): void
    {
        $cat = (int)get('category');
        $svc = (int)get('service');
        $pan = (int)get('pandit');
        $d = ['title' => 'Book a Pandit', 'description' => 'Choose a pooja, a Pandit Ji, and a date that suits you.', 'crumbs' => [['Pandit Ji', 'pandit-ji'], ['Book a Pandit', '']], 'noindex' => (bool)$_GET];
        if ($svc && $pan) {
            [$p, $s] = $this->choice($pan, $svc);
            if ($p && $s) {
                $_SESSION['book_key'] = bin2hex(random_bytes(16));
                $addr = Auth::is('customer') ? DB::all('SELECT * FROM shipping_addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC', [Auth::id()]) : [];
                view('site/book-details', $d + ['p' => $p, 's' => $s, 'addresses' => $addr, 'products' => self::samagri($svc), 'blocked' => self::blocked($p)]);
                return;
            }
            flash('info', 'That Pandit Ji does not offer this pooja now. Please choose another.');
        }
        $service = $svc ? DB::row('SELECT * FROM pooja_services WHERE id = ? AND status = 1', [$svc]) : null;
        if (!$service && $pan && !$svc) { // came from a profile: choose one of that pandit's services
            $services = DB::all('SELECT s.*, ps.price AS starting_price FROM pandit_services ps JOIN pooja_services s ON s.id = ps.service_id WHERE ps.pandit_id = ? AND ps.status = 1 AND s.status = 1 ORDER BY s.name', [$pan]);
        } else {
            $services = DB::all('SELECT * FROM pooja_services WHERE status = 1' . ($cat ? ' AND category_id IN (' . implode(',', Catalog::descendants($cat, 'pandit_categories')) . ')' : '') . ' ORDER BY is_popular DESC, sort_order, name');
        }
        $pandits = $service ? DB::all('SELECT p.*, u.name, ps.price AS from_price FROM pandits p JOIN users u ON u.id = p.user_id JOIN pandit_services ps ON ps.pandit_id = p.id AND ps.status = 1 AND ps.service_id = ? WHERE ' . self::LIVE . ' ORDER BY p.is_featured DESC, p.rating_avg DESC, ps.price', [$svc]) : [];
        view('site/book', $d + ['cats' => Catalog::children(null, 'pandit_categories'), 'cat' => $cat, 'services' => $services, 'service' => $service, 'pandits' => $pandits, 'pan' => $pan]);
    }

    /** Demo profiles can be booked only while payments are in test mode, so nobody pays for a sample. */
    private static function blocked(array $p): string
    {
        if ($p['is_demo'] && Gateway::isLive()) { return 'This is a demo profile, so it cannot be booked. Please choose another Pandit Ji.'; }
        return Gateway::active() ? '' : 'Online booking opens soon. Please call us to book this pooja.';
    }

    public function slots(): void
    {
        [$p, $s] = $this->choice((int)get('pandit'), (int)get('service'));
        if (!$p || !$s) { json(['ok' => false, 'error' => 'Not available.'], 404); }
        // A pandit moving a booking may overlap its own current time.
        $own = get('booking') !== '' && Auth::is('pandit') ? (int)DB::val('SELECT b.id FROM pandit_bookings b JOIN pandits p ON p.id = b.pandit_id WHERE b.booking_no = ? AND p.user_id = ?', [get('booking'), Auth::id()]) : 0;
        json(['ok' => true, 'slots' => array_map(fn($t) => ['value' => $t, 'label' => dt($t, 'g:i A')], Bookings::slots((int)$p['id'], (int)$s['duration_minutes'], get('date'), $own, !$own))]);
    }

    public function store(): void
    {
        [$p, $s] = $this->choice((int)post('pandit'), (int)post('service'));
        if (!$p || !$s) { throw new UserError('That Pandit Ji does not offer this pooja now.'); }
        if ($m = self::blocked($p)) { throw new UserError($m); }
        $key = post('key');
        if (!preg_match('/^[a-f0-9]{32}$/', $key)) { throw new UserError('Please reload the page and try again.'); }
        $opt = post('samagri');
        if (!in_array($opt, ['pandit', 'customer', 'shop'], true) || !$s["opt_{$opt}_samagri"]) { throw new UserError('Please choose who will bring the samagri.'); }
        $home = $s['service_type'] !== 'online';
        $d = [
            'samagri_option' => $opt, 'name' => need('name', 'Name', 120), 'phone' => clean_phone(post('phone')), 'email' => need_email(), 'instructions' => post('instructions', '', 1000),
            'address' => $home ? need('address', 'Ceremony address', 400) : post('address', '', 400), 'city' => $home ? need('city', 'City', 80) : post('city', '', 80),
            'state' => $home ? need_state() : '', 'pincode' => $home ? need_pin() : '',
        ];
        if (!post('agree')) { throw new UserError('Please accept the terms and the cancellation policy.'); }
        $b = Bookings::create(Auth::user(), $p, $s, (float)$s['price'], post('date'), post('time'), $d, $key);
        \App\Services\Supabase::save('pandit_booking', ['message' => $d['instructions'], 'reference' => $b['booking_no']] + $d, ['service' => $s['name'], 'pandit' => $p['name'] ?? '', 'date' => post('date'), 'time' => post('time'), 'amount' => (float)$s['price']] + array_diff_key($d, array_flip(['name', 'phone', 'email', 'instructions'])));
        redirect('pay/booking/' . $b['booking_no']);
    }
}
