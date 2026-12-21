<?php
namespace App\Controllers;

use App\Core\{Auth, DB, HttpError, RateLimit, UserError};
use App\Services\{Catalog, Notify, Shipping};

class Site
{
    public function home(): void
    {
        $sections = [];
        foreach (DB::all('SELECT * FROM home_sections WHERE status = 1 ORDER BY sort_order, id') as $s) {
            $n = max(1, (int)$s['item_limit']);
            $s['items'] = match ($s['type']) {
                'categories' => array_slice(Catalog::children(null), 0, $n),
                'bestsellers' => Catalog::products('p.is_bestseller = 1 OR p.sales_count > 0', [], 'p.sales_count DESC, p.is_bestseller DESC, p.id DESC', $n),
                'featured' => Catalog::products('p.is_featured = 1', [], 'p.updated_at DESC', $n),
                'new_arrivals' => Catalog::products('p.is_new = 1', [], 'p.id DESC', $n),
                'category_products' => $s['category_id'] ? Catalog::products('p.category_id IN (' . implode(',', Catalog::descendants((int)$s['category_id'])) . ')', [], 'p.is_featured DESC, p.sales_count DESC, p.id DESC', $n) : [],
                'poojas' => DB::all('SELECT * FROM pooja_services WHERE status = 1 ORDER BY is_popular DESC, sort_order, name LIMIT ' . $n),
                'pandits' => Marketplace::pandits('p.is_featured = 1', [], $n),
                'reviews' => DB::all("SELECT r.*, u.name, COALESCE(p.name, 'Pandit booking') AS item FROM reviews r JOIN users u ON u.id = r.user_id LEFT JOIN products p ON p.id = r.product_id WHERE r.status = 'approved' AND r.comment <> '' ORDER BY r.rating DESC, r.id DESC LIMIT $n"),
                default => [],
            };
            // Sections that need records stay hidden until there are some.
            if (!$s['items'] && !in_array($s['type'], ['book_pandit', 'why_us', 'founder', 'newsletter', 'custom'], true)) { continue; }
            $s['link'] = $s['type'] === 'category_products' ? 'category/' . (Catalog::cats()[$s['category_id']]['slug'] ?? '') : '';
            $sections[] = $s;
        }
        view('site/home', [
            'title' => setting('seo_title', setting('site_name')), 'full_title' => true, 'description' => setting('seo_description'),
            'banners' => DB::all('SELECT * FROM banners WHERE status = 1 ORDER BY sort_order, id'), 'sections' => $sections, 'home' => true,
        ]);
    }

    /** Shared product listing with search, filters and sorting. */
    private function listing(array $o, ?array $ids = null): void
    {
        $vis = Catalog::visibleIds();
        $ids = $ids === null ? $vis : array_values(array_intersect($ids, $vis));
        $w = ['p.status = 1', 'p.category_id IN (' . (implode(',', $ids) ?: '0') . ')'];
        $p = [];
        if ($q = get('q')) {
            foreach (array_slice(preg_split('/\s+/', $q), 0, 5) as $word) {
                $like = '%' . addcslashes($word, '%_\\') . '%';
                $w[] = '(p.name LIKE ? OR p.short_description LIKE ? OR p.sku LIKE ? OR EXISTS (SELECT 1 FROM product_categories c WHERE c.id = p.category_id AND c.name LIKE ?))';
                array_push($p, $like, $like, $like, $like);
            }
        }
        foreach (['min' => '>=', 'max' => '<='] as $k => $op) { if (is_numeric(get($k))) { $w[] = "p.selling_price $op ?"; $p[] = (float)get($k); } }
        if (in_array(get('type'), ['physical', 'digital', 'service'], true)) { $w[] = 'p.type = ?'; $p[] = get('type'); }
        if (get('stock')) { $w[] = "(p.type <> 'physical' OR p.stock > 0 OR EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.status = 1 AND v.stock > 0))"; }
        if (get('show') === 'new') { $w[] = 'p.is_new = 1'; } elseif (get('show') === 'best') { $w[] = 'p.is_bestseller = 1'; } elseif (get('show') === 'offers') { $w[] = 'p.regular_price > p.selling_price'; }
        $order = ['price' => 'p.selling_price', 'price-desc' => 'p.selling_price DESC', 'new' => 'p.id DESC', 'rating' => 'p.rating_avg DESC, p.rating_count DESC'][get('sort')] ?? 'p.is_featured DESC, p.sales_count DESC, p.id DESC';
        view('site/shop', $o + ['list' => DB::paginate(Catalog::CARD, 'products p WHERE ' . implode(' AND ', $w), $p, $order, 16), 'noindex' => $q || get('sort') || get('min') || get('max')]);
    }

    public function shop(): void
    {
        $q = get('q');
        $this->listing(['title' => $q ? "Search: $q" : 'Shop', 'heading' => $q ? "Results for “{$q}”" : 'Shop everything for pooja', 'description' => 'Pooja samagri, havan samagri, festival products, spiritual gifts, plants and party supplies from ' . setting('site_name') . '.', 'cat' => null, 'subs' => Catalog::children(null)]);
    }

    public function categories(): void { view('site/categories', ['title' => 'All categories', 'description' => 'Browse every category at ' . setting('site_name') . '.', 'crumbs' => [['All categories', '']]]); }

    public function category(string $slug): void
    {
        $c = DB::row('SELECT * FROM product_categories WHERE slug = ?', [$slug]);
        if (!$c || !in_array((int)$c['id'], Catalog::visibleIds(), true)) { throw new HttpError('This category is not available.', 404); }
        $trail = Catalog::trail((int)$c['id']);
        $crumbs = array_map(fn($t) => [$t['name'], (int)$t['id'] === (int)$c['id'] ? '' : 'category/' . $t['slug']], $trail);
        $subs = Catalog::children((int)$c['id']) ?: ($c['parent_id'] ? Catalog::children((int)$c['parent_id']) : []);
        $this->listing(['title' => $c['seo_title'] ?: $c['name'], 'description' => $c['meta_description'] ?: strip_tags((string)$c['description']), 'heading' => $c['name'], 'cat' => $c, 'subs' => $subs, 'crumbs' => $crumbs, 'canonical' => 'category/' . $c['slug']], Catalog::descendants((int)$c['id']));
    }

    /** Festival, plants, birthday and gift stores. Admin chooses which category each one shows. */
    public function collection(string $key): void
    {
        $id = in_array($key, ['festival', 'plants', 'party', 'gifts'], true) ? (int)setting('collection_' . $key) : 0;
        $slug = $id ? (Catalog::cats()[$id]['slug'] ?? '') : '';
        if (!$slug) { throw new HttpError('This collection is not available yet.', 404); }
        redirect('category/' . $slug);
    }

    public function product(string $slug): void
    {
        $p = DB::row('SELECT * FROM products WHERE slug = ?', [$slug]);
        if (!$p || ((!$p['status'] || !in_array((int)$p['category_id'], Catalog::visibleIds(), true)) && !Auth::is('admin'))) { throw new HttpError('This product is not available any more.', 404); }
        $images = DB::all('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order, id', [$p['id']]);
        $trail = Catalog::trail((int)$p['category_id']);
        view('site/product', [
            'title' => $p['seo_title'] ?: $p['name'], 'description' => $p['meta_description'] ?: $p['short_description'], 'p' => $p, 'images' => $images, 'og_image' => $images[0]['path'] ?? '',
            'variants' => DB::all('SELECT * FROM product_variants WHERE product_id = ? AND status = 1 ORDER BY sort_order, id', [$p['id']]),
            'attrs' => json_decode((string)$p['attributes'], true) ?: [],
            'reviews' => DB::all("SELECT r.*, u.name FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.product_id = ? AND r.status = 'approved' ORDER BY r.id DESC LIMIT 20", [$p['id']]),
            'related' => Catalog::products('p.category_id = ? AND p.id <> ?', [$p['category_id'], $p['id']], 'p.sales_count DESC, p.id DESC', 4) ?: Catalog::products('p.category_id IN (' . implode(',', Catalog::descendants((int)($trail[0]['id'] ?? 0))) . ') AND p.id <> ?', [$p['id']], 'p.sales_count DESC, p.id DESC', 4),
            'can_review' => Auth::is('customer') && Customer::boughtProduct(Auth::id(), (int)$p['id']),
            'wished' => Auth::is('customer') && DB::val('SELECT 1 FROM wishlists WHERE user_id = ? AND product_id = ?', [Auth::id(), $p['id']]),
            'crumbs' => array_merge(array_map(fn($t) => [$t['name'], 'category/' . $t['slug']], $trail), [[$p['name'], '']]), 'canonical' => 'product/' . $p['slug'],
        ]);
    }

    /** Customers pick single items to make their own pooja kit. */
    public function buildKit(): void
    {
        $id = (int)setting('kit_category');
        $w = "p.type = 'physical' AND p.is_plant = 0 AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.status = 1) AND p.stock > 0";
        $items = Catalog::products($w . ($id ? ' AND p.category_id IN (' . implode(',', Catalog::descendants($id)) . ')' : ''), [], 'p.name', 60);
        view('site/build-kit', ['title' => 'Build your own pooja kit', 'description' => 'Choose only the samagri you need and make your own pooja kit.', 'items' => $items, 'crumbs' => [['Build your own kit', '']]]);
    }

    public function panchang(): void { view('site/panchang', ['title' => 'Aaj ka Panchang aur Hindu calendar', 'description' => 'Aaj ki tithi, nakshatra, yog, karan, suryoday aur suryast, Lucknow ke liye.', 'crumbs' => [['Panchang', '']]]); }

    private function content(string $slug): array
    {
        $p = DB::row('SELECT * FROM pages WHERE slug = ?', [$slug]);
        if (!$p) { throw new HttpError('This page is not available.', 404); }
        return $p;
    }

    public function about(): void { $p = $this->content('about-us'); view('site/about', ['title' => $p['seo_title'] ?: $p['title'], 'description' => $p['meta_description'], 'page' => $p, 'crumbs' => [['About us', '']]]); }

    public function page(string $slug): void
    {
        if ($slug === 'about-us') { redirect('about'); }
        $p = $this->content($slug);
        view('site/page', ['title' => $p['seo_title'] ?: $p['title'], 'description' => $p['meta_description'], 'page' => $p, 'crumbs' => [[$p['title'], '']]]);
    }

    public function contact(): void { view('site/contact', ['title' => 'Contact us', 'description' => 'Call, WhatsApp or write to ' . setting('site_name') . '.', 'crumbs' => [['Contact us', '']]]); }

    public function contactSend(): void
    {
        if (post('website') !== '') { flash('success', 'Thank you.'); redirect('contact'); } // hidden field only bots fill in
        RateLimit::guard('contact', 5, 3600);
        $d = ['name' => need('name', 'Name', 120), 'email' => need_email(), 'phone' => post('phone') !== '' ? clean_phone(post('phone')) : '', 'subject' => post('subject', '', 190), 'message' => need('message', 'Message', 4000)];
        DB::insert('contact_messages', $d);
        \App\Services\Supabase::save('contact', $d, ['subject' => $d['subject']]);
        Notify::admins('New enquiry from ' . $d['name'], mb_substr($d['message'], 0, 400), 'admin/messages');
        flash('success', 'Dhanyavaad! Your message has reached us. We will reply soon.');
        redirect('contact');
    }

    public function faq(): void { view('site/faq', ['title' => 'Frequently asked questions', 'description' => 'Answers about orders, delivery, downloads, pandit booking and refunds.', 'faqs' => DB::all('SELECT * FROM faqs WHERE status = 1 ORDER BY sort_order, id'), 'crumbs' => [['FAQ', '']]]); }

    public function track(): void { view('site/track', ['title' => 'Track your order', 'crumbs' => [['Track order', '']], 'o' => null]); }

    public function trackFind(): void
    {
        RateLimit::guard('track', 15, 900);
        $email = need_email();
        $no = strtoupper(need('order_no', 'Order number', 30));
        $o = DB::row('SELECT * FROM orders WHERE order_no = ? AND email = ?', [$no, $email]);
        if (!$o) { throw new UserError('We could not find an order with that number and email.'); }
        view('site/track', ['title' => 'Track your order', 'crumbs' => [['Track order', '']], 'o' => $o, 'noindex' => true, 'history' => DB::all("SELECT * FROM status_history WHERE entity = 'order' AND entity_id = ? ORDER BY id", [$o['id']])]);
    }

    public function newsletter(): void
    {
        RateLimit::guard('newsletter', 5, 3600);
        $email = need_email();
        if (DB::run('INSERT IGNORE INTO newsletter_subscribers (email) VALUES (?)', [$email])->rowCount()) { \App\Services\Supabase::save('newsletter', ['email' => $email]); }
        flash('success', 'You are on the list. We will write before each festival.');
        back();
    }

    public function pincode(string $pin): void
    {
        if (!preg_match('/^[1-9]\d{5}$/', $pin)) { json(['ok' => false, 'error' => 'Please enter a valid 6-digit PIN code.'], 422); }
        $p = DB::row('SELECT * FROM products WHERE id = ?', [(int)get('product')]);
        $q = Shipping::quote($p ? [['product' => $p, 'qty' => 1]] : [], (float)($p['selling_price'] ?? 0), $pin);
        json(['ok' => $q['error'] === '', 'message' => $q['error'] ?: 'Delivery is available to ' . $pin . '. Shipping: ' . ($q['charge'] > 0 ? money($q['charge']) : 'free') . '.' . ($q['note'] ? ' ' . $q['note'] : '')]);
    }

    public function sitemap(): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        $u = [['', null], ['shop', null], ['categories', null], ['pandit-ji', null], ['find-pandit', null], ['pooja-services', null], ['build-kit', null], ['panchang', null], ['about', null], ['contact', null], ['faq', null]];
        $vis = implode(',', Catalog::visibleIds()) ?: '0';
        foreach (DB::all("SELECT slug, updated_at FROM product_categories WHERE id IN ($vis)") as $r) { $u[] = ['category/' . $r['slug'], $r['updated_at']]; }
        foreach (DB::all("SELECT slug, updated_at FROM products WHERE status = 1 AND category_id IN ($vis) LIMIT 40000") as $r) { $u[] = ['product/' . $r['slug'], $r['updated_at']]; }
        foreach (DB::all('SELECT slug FROM pooja_services WHERE status = 1') as $r) { $u[] = ['pooja-services/' . $r['slug'], null]; }
        foreach (DB::all("SELECT slug, updated_at FROM pandits WHERE status = 'approved' AND is_visible = 1 AND is_demo = 0") as $r) { $u[] = ['pandits/' . $r['slug'], $r['updated_at']]; }
        foreach (DB::all("SELECT slug, updated_at FROM pages WHERE slug <> 'about-us'") as $r) { $u[] = ['page/' . $r['slug'], $r['updated_at']]; }
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($u as [$path, $mod]) { echo '<url><loc>' . e(abs_url($path)) . '</loc>' . ($mod ? '<lastmod>' . date('Y-m-d', strtotime($mod)) . '</lastmod>' : '') . "</url>\n"; }
        echo '</urlset>';
    }

    public function robots(): void
    {
        header('Content-Type: text/plain');
        $b = base_path();
        echo setting('seo_index', '1') === '1' ? "User-agent: *\nDisallow: $b/admin\nDisallow: $b/account\nDisallow: $b/pandit/\nDisallow: $b/cart\nDisallow: $b/checkout\nDisallow: $b/pay/\nDisallow: $b/payment/\nDisallow: $b/install/\n\nSitemap: " . abs_url('sitemap.xml') . "\n" : "User-agent: *\nDisallow: /\n";
    }
}
