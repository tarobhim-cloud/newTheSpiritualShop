<?php
namespace App\Controllers;

use App\Core\{DB, HttpError, Upload, UserError};
use App\Services\Catalog;

/**
 * One list and one form for every simple record type.
 * Field: name => [label, type, options]. Options: req, help, max, choices, folder, default.
 */
class AdminCrud
{
    public static function types(): array
    {
        $seo = ['seo_title' => ['SEO title', 'text'], 'meta_description' => ['Meta description', 'textarea', ['max' => 300, 'rows' => 2]]];
        $tail = ['sort_order' => ['Display order', 'number', ['help' => 'Lower numbers come first.']], 'status' => ['Active', 'bool', ['default' => 1]]];
        return [
            'categories' => ['table' => 'product_categories', 'one' => 'Category', 'many' => 'Product categories', 'tree' => true, 'slug' => 'name', 'order' => 'sort_order, name', 'public' => 'category/',
                'intro' => 'Create any number of categories. Choose a parent to make a subcategory, at any depth.',
                'cols' => ['image' => 'Image', 'name' => 'Name', 'products' => 'Products', 'sort_order' => 'Order', 'status' => 'Status'],
                'extra' => '(SELECT COUNT(*) FROM products p WHERE p.category_id = t.id) AS products',
                'fields' => ['name' => ['Category name', 'text', ['req' => 1, 'max' => 120]], 'parent_id' => ['Parent category', 'tree', ['table' => 'product_categories', 'empty' => 'None (main category)']], 'image' => ['Image', 'image', ['folder' => 'categories']], 'description' => ['Description', 'textarea']] + $seo + $tail],
            'pandit-categories' => ['table' => 'pandit_categories', 'one' => 'Pandit category', 'many' => 'Pandit categories', 'tree' => true, 'slug' => 'name', 'order' => 'sort_order, name', 'public' => null,
                'cols' => ['image' => 'Image', 'name' => 'Name', 'services' => 'Services', 'sort_order' => 'Order', 'status' => 'Status'], 'extra' => '(SELECT COUNT(*) FROM pooja_services p WHERE p.category_id = t.id) AS services',
                'fields' => ['name' => ['Category name', 'text', ['req' => 1, 'max' => 120]], 'parent_id' => ['Parent category', 'tree', ['table' => 'pandit_categories', 'empty' => 'None (main category)']], 'image' => ['Image', 'image', ['folder' => 'categories']], 'description' => ['Description', 'textarea']] + $tail],
            'services' => ['table' => 'pooja_services', 'one' => 'Pooja service', 'many' => 'Pooja services', 'slug' => 'name', 'order' => 'sort_order, name', 'public' => 'pooja-services/', 'search' => 'name',
                'cols' => ['image' => 'Image', 'name' => 'Name', 'starting_price' => 'From', 'duration_minutes' => 'Minutes', 'pandits' => 'Pandits', 'status' => 'Status'], 'extra' => '(SELECT COUNT(*) FROM pandit_services p WHERE p.service_id = t.id) AS pandits',
                'fields' => ['name' => ['Service name', 'text', ['req' => 1, 'max' => 150]], 'category_id' => ['Pandit category', 'tree', ['table' => 'pandit_categories', 'req' => 1]], 'image' => ['Image', 'image', ['folder' => 'categories']], 'description' => ['Description', 'html'],
                    'duration_minutes' => ['Estimated duration (minutes)', 'number', ['req' => 1, 'min' => 15, 'default' => 120]], 'starting_price' => ['Starting price (₹)', 'money', ['help' => 'Shown on listings. The customer pays the chosen pandit’s own charge.']],
                    'required_samagri' => ['Required samagri', 'textarea', ['help' => 'One item per line.']], 'service_type' => ['Service type', 'select', ['choices' => ['at_home' => 'At the customer’s home', 'online' => 'Online', 'temple' => 'At a temple']]],
                    'opt_pandit_samagri' => ['Pandit can provide samagri', 'bool', ['default' => 1]], 'opt_customer_samagri' => ['Customer can provide samagri', 'bool', ['default' => 1]], 'opt_shop_samagri' => ['Customer can buy samagri from the shop', 'bool', ['default' => 1]],
                    '_products' => ['Recommended products', 'products', ['help' => 'Offered on the booking page. Hold Ctrl (Cmd on Mac) to choose several.']], '_pandits' => ['Available pandits', 'pandits', ['help' => 'Pandits offering this service, at the starting price. Set individual charges on each pandit’s page.']], 'is_popular' => ['Show as popular pooja', 'bool']] + $tail],
            'banners' => ['table' => 'banners', 'one' => 'Banner', 'many' => 'Homepage banners', 'order' => 'sort_order, id',
                'cols' => ['image' => 'Image', 'title' => 'Title', 'cta_text' => 'Button', 'sort_order' => 'Order', 'status' => 'Status'],
                'fields' => ['title' => ['Title', 'text', ['req' => 1, 'max' => 150]], 'subtitle' => ['Text', 'textarea', ['max' => 300, 'rows' => 2]], 'image' => ['Image', 'image', ['folder' => 'banners', 'help' => 'Square or portrait works best, about 900 × 900 px.']], 'cta_text' => ['Button text', 'text', ['max' => 40]], 'cta_link' => ['Button link', 'text', ['help' => 'For example: shop, pandit-ji or category/havan-samagri']],
                    'cta2_text' => ['Second button text', 'text', ['max' => 40]], 'cta2_link' => ['Second button link', 'text'], 'theme' => ['Colour', 'select', ['choices' => ['maroon' => 'Maroon', 'cream' => 'Cream', 'green' => 'Green', 'gold' => 'Gold']]]] + $tail],
            'home-sections' => ['table' => 'home_sections', 'one' => 'Homepage section', 'many' => 'Homepage sections', 'order' => 'sort_order, id',
                'intro' => 'Sections appear in display order. A section with nothing to show, such as reviews before the first one is approved, stays hidden.',
                'cols' => ['title' => 'Title', 'type' => 'Type', 'item_limit' => 'Items', 'sort_order' => 'Order', 'status' => 'Status'],
                'fields' => ['type' => ['Section type', 'select', ['choices' => ['categories' => 'Shop by category', 'bestsellers' => 'Best selling products', 'featured' => 'Featured products', 'new_arrivals' => 'New arrivals', 'category_products' => 'Products from one category', 'poojas' => 'Pooja services', 'book_pandit' => 'Book a Pandit panel', 'pandits' => 'Featured pandits', 'reviews' => 'Customer reviews', 'why_us' => 'Why choose us', 'founder' => 'Meet the founder', 'newsletter' => 'Newsletter', 'custom' => 'Custom text']]],
                    'title' => ['Title', 'text', ['max' => 150]], 'subtitle' => ['Subtitle', 'text', ['max' => 300]], 'category_id' => ['Category', 'tree', ['table' => 'product_categories', 'empty' => 'Not used', 'help' => 'Only for “Products from one category”.']], 'item_limit' => ['Number of items', 'number', ['default' => 8, 'min' => 1, 'maxv' => 24]],
                    'content' => ['Text', 'html', ['help' => 'Used by “Custom text”. For “Why choose us”, use a list with one point per line.']]] + $tail],
            'coupons' => ['table' => 'coupons', 'one' => 'Coupon', 'many' => 'Coupons', 'order' => 'id DESC', 'upper' => 'code',
                'cols' => ['code' => 'Code', 'type' => 'Type', 'value' => 'Value', 'used' => 'Used', 'ends_on' => 'Ends', 'status' => 'Status'], 'extra' => "(SELECT COUNT(*) FROM orders o WHERE o.coupon_code = t.code AND o.status <> 'cancelled') AS used",
                'fields' => ['code' => ['Coupon code', 'text', ['req' => 1, 'max' => 40]], 'type' => ['Discount type', 'select', ['choices' => ['percent' => 'Percentage', 'fixed' => 'Fixed amount (₹)']]], 'value' => ['Discount value', 'money', ['req' => 1]], 'min_order' => ['Minimum order (₹)', 'money'], 'max_discount' => ['Maximum discount (₹)', 'money', ['help' => '0 means no limit.']],
                    'usage_limit' => ['Total uses allowed', 'number', ['help' => '0 means no limit.']], 'per_user' => ['Uses per customer', 'number', ['help' => '0 means no limit.']], 'starts_on' => ['Starts on', 'date'], 'ends_on' => ['Ends on', 'date'], 'status' => ['Active', 'bool', ['default' => 1]]]],
            'pincodes' => ['table' => 'pincode_rules', 'one' => 'PIN code rule', 'many' => 'Delivery PIN codes', 'order' => 'pincode_prefix',
                'intro' => 'Delivery is open everywhere unless a rule blocks it. A rule can cover one PIN code (226010) or a whole region by its first digits (226). The longest match wins.',
                'cols' => ['pincode_prefix' => 'PIN code', 'applies_to' => 'Applies to', 'rule' => 'Rule', 'extra_charge' => 'Extra charge', 'note' => 'Note', 'status' => 'Status'],
                'fields' => ['pincode_prefix' => ['PIN code or first digits', 'text', ['req' => 1, 'max' => 6, 'pattern' => '/^[1-9]\d{0,5}$/']], 'applies_to' => ['Applies to', 'select', ['choices' => ['all' => 'All products', 'plants' => 'Live plants only']]], 'rule' => ['Rule', 'select', ['choices' => ['block' => 'Do not deliver', 'allow' => 'Deliver, with the extra charge below']]], 'extra_charge' => ['Extra charge (₹)', 'money'], 'note' => ['Note for customers', 'text'], 'status' => ['Active', 'bool', ['default' => 1]]]],
            'faqs' => ['table' => 'faqs', 'one' => 'Question', 'many' => 'FAQ', 'order' => 'sort_order, id', 'cols' => ['question' => 'Question', 'sort_order' => 'Order', 'status' => 'Status'],
                'fields' => ['question' => ['Question', 'text', ['req' => 1, 'max' => 255]], 'answer' => ['Answer', 'textarea', ['req' => 1]]] + $tail],
            'commission-rules' => ['table' => 'commission_rules', 'one' => 'Commission rule', 'many' => 'Commission rules', 'order' => "FIELD(scope,'global','service','pandit'), id",
                'intro' => 'A rule for a pandit is used first, then a rule for the service, then the general rule. The rule is applied when a booking is completed.',
                'cols' => ['scope' => 'Applies to', 'target' => 'Name', 'type' => 'Type', 'value' => 'Value', 'status' => 'Status'], 'extra' => "COALESCE((SELECT name FROM pooja_services s WHERE s.id = t.service_id), (SELECT u.name FROM pandits p JOIN users u ON u.id = p.user_id WHERE p.id = t.pandit_id), 'All bookings') AS target",
                'fields' => ['scope' => ['Applies to', 'select', ['choices' => ['global' => 'All bookings', 'service' => 'One pooja service', 'pandit' => 'One pandit']]], 'service_id' => ['Pooja service', 'ref', ['sql' => 'SELECT id, name FROM pooja_services ORDER BY name', 'help' => 'Only for a service rule.']], 'pandit_id' => ['Pandit', 'ref', ['sql' => 'SELECT p.id, u.name FROM pandits p JOIN users u ON u.id = p.user_id ORDER BY u.name', 'help' => 'Only for a pandit rule.']],
                    'type' => ['Commission type', 'select', ['choices' => ['percent' => 'Percentage of the booking', 'fixed' => 'Fixed amount (₹)']]], 'value' => ['Value', 'money', ['req' => 1]], 'status' => ['Active', 'bool', ['default' => 1]]]],
        ];
    }

    private function def(string $type): array
    {
        $d = self::types()[$type] ?? throw new HttpError('Page not found.', 404);
        return $d + ['type' => $type];
    }

    public function index(string $type): void
    {
        $d = $this->def($type);
        $extra = isset($d['extra']) ? ', ' . $d['extra'] : '';
        $d['title'] = $d['many'];
        if (!empty($d['tree'])) { // whole tree on one page, children under parents
            $all = array_column(DB::all("SELECT t.*$extra FROM {$d['table']} t ORDER BY {$d['order']}"), null, 'id');
            $rows = [];
            $walk = function ($parent, $depth) use (&$walk, &$rows, $all) { foreach ($all as $r) { if ((int)$r['parent_id'] === $parent) { $rows[] = $r + ['_depth' => $depth]; $walk((int)$r['id'], $depth + 1); } } };
            $walk(0, 0);
            if ($q = mb_strtolower(get('q'))) { $rows = array_values(array_filter($rows, fn($r) => str_contains(mb_strtolower($r['name']), $q))); }
            $list = ['rows' => $rows, 'total' => count($rows), 'page' => 1, 'pages' => 1];
        } else {
            $w = '1 = 1';
            $p = [];
            if (($q = get('q')) && isset($d['search'])) { $w = "t.{$d['search']} LIKE ?"; $p[] = '%' . addcslashes($q, '%_\\') . '%'; }
            $list = DB::paginate("t.*$extra", "{$d['table']} t WHERE $w", $p, $d['order'], 30);
        }
        Admin::page('crud-list', $d['many'], ['d' => $d, 'list' => $list]);
    }

    public function create(string $type): void { $d = $this->def($type); Admin::page('crud-form', 'Add ' . lcfirst($d['one']), ['d' => $d, 'r' => ['parent_id' => (int)get('parent')], 'id' => 0]); }

    public function edit(string $type, string $id): void
    {
        $d = $this->def($type);
        $r = DB::row("SELECT * FROM {$d['table']} WHERE id = ?", [(int)$id]) ?? throw new HttpError('Record not found.', 404);
        Admin::page('crud-form', 'Edit ' . lcfirst($d['one']), ['d' => $d, 'r' => $r, 'id' => (int)$id]);
    }

    public function save(string $type): void
    {
        $d = $this->def($type);
        $id = (int)post('id');
        $old = $id ? (DB::row("SELECT * FROM {$d['table']} WHERE id = ?", [$id]) ?? throw new HttpError('Record not found.', 404)) : null;
        $data = [];
        $drop = '';
        foreach ($d['fields'] as $f => $def) {
            [$label, $t] = $def;
            $o = $def[2] ?? [];
            if (!empty($o['req']) && post($f) === '') { throw new UserError("Please fill in: $label."); }
            switch ($t) {
                case 'products': case 'pandits': break;
                case 'bool': $data[$f] = post($f) ? 1 : 0; break;
                case 'number':
                    $v = post($f, '0') === '' ? 0 : post($f, '0');
                    if (!preg_match('/^-?\d{1,6}$/', (string)$v) || (isset($o['min']) && $v < $o['min']) || (isset($o['maxv']) && $v > $o['maxv'])) { throw new UserError("Please check: $label."); }
                    $data[$f] = (int)$v;
                    if ($f !== 'sort_order' && $v < 0) { throw new UserError("$label cannot be negative."); }
                    break;
                case 'money': $data[$f] = amount($f, $label); break;
                case 'date': $data[$f] = preg_match('/^\d{4}-\d\d-\d\d$/', post($f)) ? post($f) : null; break;
                case 'select': if (!isset($o['choices'][post($f)])) { throw new UserError("Please choose: $label."); } $data[$f] = post($f); break;
                case 'tree':
                    $v = (int)post($f) ?: null;
                    if ($v && !isset(Catalog::cats($o['table'], false)[$v])) { throw new UserError("Please choose: $label."); }
                    if ($f === 'parent_id' && $id && $v && in_array($v, Catalog::descendants($id, $o['table'], false), true)) { throw new UserError('A category cannot be placed inside itself.'); }
                    $data[$f] = $v;
                    break;
                case 'ref': $data[$f] = (int)post($f) ?: null; break;
                case 'image':
                    if (Upload::has($f)) { $data[$f] = Upload::image($_FILES[$f], $o['folder']); $drop = $old[$f] ?? ''; }
                    elseif (post($f . '_remove')) { $data[$f] = ''; $drop = $old[$f] ?? ''; }
                    break;
                case 'html': $data[$f] = clean_html(post($f)); break;
                default:
                    $v = post($f, '', $o['max'] ?? ($t === 'textarea' ? 20000 : 190));
                    if (isset($o['pattern']) && !preg_match($o['pattern'], $v)) { throw new UserError("Please check: $label."); }
                    $data[$f] = $v;
            }
        }
        if (isset($d['upper'])) { $data[$d['upper']] = strtoupper(preg_replace('/\s+/', '', $data[$d['upper']])); }
        if ($type === 'coupons' && $data['type'] === 'percent' && ($data['value'] <= 0 || $data['value'] > 100)) { throw new UserError('A percentage must be between 1 and 100.'); }
        if ($type === 'commission-rules') {
            if ($data['type'] === 'percent' && $data['value'] > 100) { throw new UserError('A percentage cannot be over 100.'); }
            foreach (['service', 'pandit'] as $s) { if ($data['scope'] === $s && !$data[$s . '_id']) { throw new UserError("Please choose the $s for this rule."); } if ($data['scope'] !== $s) { $data[$s . '_id'] = null; } }
        }
        if (isset($d['slug']) && (!$old || post('slug') !== '')) { $data['slug'] = unique_slug($d['table'], post('slug') ?: $data[$d['slug']], $id); }
        try {
            DB::tx(function () use ($d, $data, &$id) {
                if ($id) { DB::update($d['table'], $data, 'id = ?', [$id]); } else { $id = DB::insert($d['table'], $data); }
                if (isset($d['fields']['_products'])) {
                    DB::run('DELETE FROM service_products WHERE service_id = ?', [$id]);
                    foreach (array_unique(array_map('intval', (array)($_POST['_products'] ?? []))) as $p) { if (DB::val('SELECT 1 FROM products WHERE id = ?', [$p])) { DB::insert('service_products', ['service_id' => $id, 'product_id' => $p]); } }
                }
                if (isset($d['fields']['_pandits'])) {
                    $want = array_unique(array_map('intval', (array)($_POST['_pandits'] ?? [])));
                    foreach (DB::col('SELECT pandit_id FROM pandit_services WHERE service_id = ?', [$id]) as $p) { if (!in_array((int)$p, $want, true)) { DB::run('DELETE FROM pandit_services WHERE service_id = ? AND pandit_id = ?', [$id, $p]); } }
                    foreach ($want as $p) { if (DB::val('SELECT 1 FROM pandits WHERE id = ?', [$p])) { DB::run('INSERT IGNORE INTO pandit_services (pandit_id, service_id, price) VALUES (?, ?, ?)', [$p, $id, max(1, $data['starting_price'])]); } }
                }
            });
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') { throw new UserError('That name or code is already in use.'); }
            throw $e;
        }
        if ($drop) { Upload::delete($drop); }
        audit($old ? 'update' : 'create', $type, $id, (string)($data['name'] ?? $data['title'] ?? $data['code'] ?? ''));
        flash('success', $d['one'] . ' saved.');
        redirect('admin/manage/' . $type);
    }

    public function action(string $type): void
    {
        $d = $this->def($type);
        $ids = array_filter(array_map('intval', (array)($_POST['ids'] ?? [post('id')])));
        if (!$ids) { throw new UserError('Please select at least one row.'); }
        $in = implode(',', $ids);
        switch (post('action')) {
            case 'on': case 'off': DB::update($d['table'], ['status' => post('action') === 'on' ? 1 : 0], "id IN ($in)"); flash('success', 'Updated.'); break;
            case 'delete':
                $imgs = isset($d['fields']['image']) ? DB::col("SELECT image FROM {$d['table']} WHERE id IN ($in)") : [];
                try { DB::run("DELETE FROM {$d['table']} WHERE id IN ($in)"); } catch (\PDOException $e) {
                    if ($e->getCode() !== '23000') { throw $e; }
                    throw new UserError(['categories' => 'This category still has products or subcategories. Move or delete them first, or deactivate the category.', 'pandit-categories' => 'This category still has services or subcategories. Move them first, or deactivate it.', 'services' => 'This service has bookings, which must be kept. Deactivate it instead.'][$type] ?? 'This record is in use and cannot be deleted. Deactivate it instead.');
                }
                array_map([Upload::class, 'delete'], $imgs);
                flash('success', 'Deleted.');
                break;
            default: throw new UserError('Please choose an action.');
        }
        audit(post('action'), $type, $in);
        redirect('admin/manage/' . $type);
    }
}
