<?php
namespace App\Controllers;

use App\Core\{DB, HttpError, Upload, UserError};
use App\Services\{Catalog, Orders};

class AdminProducts
{
    private function filter(): array
    {
        $w = ['1 = 1'];
        $p = [];
        if ($q = get('q')) { $l = '%' . addcslashes($q, '%_\\') . '%'; $w[] = '(p.name LIKE ? OR p.sku LIKE ?)'; array_push($p, $l, $l); }
        if ($c = (int)get('category')) { $w[] = 'p.category_id IN (' . implode(',', Catalog::descendants($c, 'product_categories', false)) . ')'; }
        if (in_array(get('type'), ['physical', 'digital', 'service'], true)) { $w[] = 'p.type = ?'; $p[] = get('type'); }
        if (get('status') !== '') { $w[] = 'p.status = ?'; $p[] = (int)get('status'); }
        if (get('low')) { $w[] = "p.type = 'physical' AND (p.stock <= p.low_stock OR EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.stock <= p.low_stock))"; }
        return [implode(' AND ', $w), $p];
    }

    public function index(): void
    {
        [$w, $p] = $this->filter();
        Admin::page('products', 'Products', ['list' => DB::paginate(Catalog::CARD . ', p.sku, p.status, p.is_featured, p.is_sample, p.sales_count, c.name AS category', "products p JOIN product_categories c ON c.id = p.category_id WHERE $w", $p, 'p.id DESC', 25)]);
    }

    public function create(): void { Admin::page('product-form', 'Add new product', ['p' => ['id' => 0, 'type' => in_array(get('type'), ['digital', 'service'], true) ? get('type') : 'physical', 'status' => 1, 'low_stock' => 5, 'is_new' => 1], 'images' => [], 'variants' => [], 'attrs' => []]); }

    public function edit(string $id): void
    {
        $p = DB::row('SELECT * FROM products WHERE id = ?', [(int)$id]) ?? throw new HttpError('Product not found.', 404);
        Admin::page('product-form', 'Edit product', ['p' => $p, 'images' => DB::all('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order, id', [$p['id']]), 'variants' => DB::all('SELECT * FROM product_variants WHERE product_id = ? ORDER BY sort_order, id', [$p['id']]), 'attrs' => json_decode((string)$p['attributes'], true) ?: []]);
    }

    public function save(): void
    {
        $id = (int)post('id');
        $old = $id ? (DB::row('SELECT * FROM products WHERE id = ?', [$id]) ?? throw new HttpError('Product not found.', 404)) : null;
        $type = post('type');
        if (!in_array($type, ['physical', 'digital', 'service'], true)) { throw new UserError('Please choose the product type.'); }
        $cat = (int)post('category_id');
        if (!isset(Catalog::cats('product_categories', false)[$cat])) { throw new UserError('Please choose a category.'); }
        $sell = amount('selling_price', 'Selling price');
        $reg = amount('regular_price', 'Regular price') ?: $sell;
        if ($reg < $sell) { throw new UserError('The regular price cannot be lower than the selling price.'); }
        $gst = amount('gst_rate', 'GST rate');
        if ($gst > 50) { throw new UserError('Please check the GST rate.'); }
        $attrs = [];
        foreach ((array)($_POST['attr_name'] ?? []) as $i => $n) { $n = trim((string)$n); $v = trim((string)($_POST['attr_value'][$i] ?? '')); if ($n !== '' && $v !== '') { $attrs[mb_substr($n, 0, 80)] = mb_substr($v, 0, 500); } }
        $video = post('video_url', '', 255);
        if ($video !== '' && !preg_match('~^https://~', $video)) { throw new UserError('The video link must start with https://'); }
        $int = fn(string $k) => max(0, min(9999999, (int)post($k, '0')));
        $d = [
            'category_id' => $cat, 'name' => need('name', 'Product name'), 'type' => $type, 'short_description' => post('short_description', '', 400), 'description' => clean_html(post('description')), 'video_url' => $video,
            'regular_price' => $reg, 'selling_price' => $sell, 'gst_rate' => $gst, 'hsn_code' => post('hsn_code', '', 20), 'low_stock' => $int('low_stock'), 'weight_grams' => $int('weight_grams'),
            'length_cm' => amount('length_cm', 'Length'), 'width_cm' => amount('width_cm', 'Width'), 'height_cm' => amount('height_cm', 'Height'), 'attributes' => json_encode($attrs, JSON_UNESCAPED_UNICODE),
            'shipping_info' => post('shipping_info', '', 400), 'packaging_note' => post('packaging_note', '', 255), 'extra_shipping' => amount('extra_shipping', 'Extra shipping'), 'is_plant' => $type === 'physical' && post('is_plant') ? 1 : 0,
            'digital_name' => post('digital_name', '', 190), 'download_limit' => $int('download_limit'), 'download_days' => $int('download_days'),
            'is_featured' => post('is_featured') ? 1 : 0, 'is_bestseller' => post('is_bestseller') ? 1 : 0, 'is_new' => post('is_new') ? 1 : 0, 'status' => post('status') ? 1 : 0,
            'seo_title' => post('seo_title', '', 190), 'meta_description' => post('meta_description', '', 300),
        ];
        $d['slug'] = unique_slug('products', post('slug') ?: $d['name'], $id);
        $d['sku'] = strtoupper(post('sku', '', 60)) ?: ($old['sku'] ?? 'TSS-' . strtoupper(bin2hex(random_bytes(3))));
        if (DB::val('SELECT 1 FROM products WHERE sku = ? AND id <> ?', [$d['sku'], $id])) { throw new UserError('Another product already uses this SKU.'); }
        if ($type === 'digital') {
            if (Upload::has('digital_file')) {
                $d['digital_file'] = Upload::private($_FILES['digital_file'], 'digital', 200, true);
                if ($d['digital_name'] === '' || $d['digital_name'] === ($old['digital_name'] ?? '')) { $d['digital_name'] = mb_substr(basename($_FILES['digital_file']['name']), 0, 190); }
            } elseif (empty($old['digital_file']) && $d['status']) { throw new UserError('Please upload the file customers will download, or save the product as inactive for now.'); }
        }
        $files = Upload::many('images');
        $saved = [];
        foreach (array_slice($files, 0, 12) as $f) { $saved[] = Upload::image($f, 'products'); }

        $stock = max(0, (int)post('stock', '0'));
        $gone = [];
        DB::tx(function () use (&$id, $old, $d, $saved, $stock, $type, &$gone) {
            if ($id) { DB::update('products', $d, 'id = ?', [$id]); } else { $id = DB::insert('products', $d); }
            $cur = (int)($old['stock'] ?? 0);
            // Move stock by the change the admin made, so sales made while the form was open are kept.
            $seen = $old ? (int)post('stock_seen', (string)$cur) : 0;
            if ($type === 'physical' && $stock !== $seen) { Orders::moveStock($id, null, max($stock - $seen, -$cur), $old ? 'manual edit' : 'opening stock', '', true); }
            $n = (int)DB::val('SELECT COALESCE(MAX(sort_order), 0) FROM product_images WHERE product_id = ?', [$id]);
            foreach (DB::all('SELECT * FROM product_images WHERE product_id = ?', [$id]) as $img) {
                if (in_array((string)$img['id'], (array)($_POST['remove_images'] ?? []), true)) { DB::run('DELETE FROM product_images WHERE id = ?', [$img['id']]); $gone[] = $img['path']; continue; }
                DB::update('product_images', ['sort_order' => (int)($_POST['image_order'][$img['id']] ?? $img['sort_order']), 'alt' => mb_substr((string)($_POST['image_alt'][$img['id']] ?? $img['alt']), 0, 190)], 'id = ?', [$img['id']]);
            }
            foreach ($saved as $path) { DB::insert('product_images', ['product_id' => $id, 'path' => $path, 'alt' => $d['name'], 'sort_order' => ++$n]); }
            $this->saveVariants($id);
        });
        foreach ($gone as $g) { if (!DB::val('SELECT 1 FROM product_images WHERE path = ?', [$g])) { Upload::delete($g); } }
        if (!empty($d['digital_file']) && !empty($old['digital_file']) && !DB::val('SELECT 1 FROM products WHERE digital_file = ?', [$old['digital_file']])) { @unlink(DATA . '/storage/' . $old['digital_file']); }
        audit($old ? 'update' : 'create', 'product', $id, $d['name']);
        flash('success', 'Product saved.');
        redirect(post('again') ? 'admin/products/new' : 'admin/products/edit/' . $id);
    }

    private function saveVariants(int $pid): void
    {
        $keep = [];
        foreach ((array)($_POST['v_name'] ?? []) as $i => $name) {
            $name = trim((string)$name);
            if ($name === '') { continue; }
            $g = fn(string $k) => str_replace([',', '₹', ' '], '', (string)($_POST["v_$k"][$i] ?? ''));
            $price = (float)$g('price');
            if (!is_numeric($g('price')) || $price < 0) { throw new UserError("Please enter a price for the option “{$name}”."); }
            $d = ['name' => mb_substr($name, 0, 120), 'sku' => mb_substr($g('sku'), 0, 60), 'selling_price' => $price, 'regular_price' => max($price, (float)$g('regular')), 'status' => 1, 'sort_order' => $i];
            $vid = (int)($_POST['v_id'][$i] ?? 0);
            $stock = max(0, (int)$g('stock'));
            $cur = $vid ? DB::val('SELECT stock FROM product_variants WHERE id = ? AND product_id = ?', [$vid, $pid]) : false;
            if ($cur !== false) { DB::update('product_variants', $d, 'id = ?', [$vid]); $seen = (int)($_POST['v_seen'][$i] ?? $cur); } else { $vid = DB::insert('product_variants', $d + ['product_id' => $pid]); $cur = $seen = 0; }
            if ($stock !== $seen) { Orders::moveStock($pid, $vid, max($stock - $seen, -(int)$cur), 'manual edit', '', true); }
            $keep[] = $vid;
        }
        DB::run('DELETE FROM product_variants WHERE product_id = ?' . ($keep ? ' AND id NOT IN (' . implode(',', $keep) . ')' : ''), [$pid]);
    }

    public function action(): void
    {
        $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [post('id')]))));
        if (!$ids) { throw new UserError('Please select at least one product.'); }
        $in = implode(',', $ids);
        $a = post('action');
        $flags = ['activate' => ['status', 1], 'deactivate' => ['status', 0], 'feature' => ['is_featured', 1], 'unfeature' => ['is_featured', 0], 'best' => ['is_bestseller', 1], 'unbest' => ['is_bestseller', 0]];
        if (isset($flags[$a])) { DB::update('products', [$flags[$a][0] => $flags[$a][1]], "id IN ($in)"); $m = count($ids) . ' updated.'; }
        elseif ($a === 'move') {
            $c = (int)post('category_id');
            if (!isset(Catalog::cats('product_categories', false)[$c])) { throw new UserError('Please choose the category to move to.'); }
            DB::update('products', ['category_id' => $c], "id IN ($in)");
            $m = count($ids) . ' moved.';
        } elseif ($a === 'duplicate') { $new = $this->duplicate($ids[0]); audit('duplicate', 'product', $ids[0]); flash('success', 'Copy created as inactive. Edit it, then activate.'); redirect('admin/products/edit/' . $new); }
        elseif ($a === 'delete') {
            // Past orders keep their own copy of the name and price. Customers who bought a file keep access to it.
            $held = DB::col("SELECT DISTINCT p.name FROM products p JOIN digital_downloads d ON d.product_id = p.id AND d.status = 'active' WHERE p.id IN ($in)");
            if ($held) { throw new UserError('Customers have bought these downloads: ' . implode(', ', $held) . '. Deactivate the product instead, so they keep their files.'); }
            $imgs = DB::col("SELECT path FROM product_images WHERE product_id IN ($in)");
            $files = DB::col("SELECT digital_file FROM products WHERE id IN ($in) AND digital_file <> ''");
            DB::run("DELETE FROM products WHERE id IN ($in)");
            foreach ($imgs as $g) { if (!DB::val('SELECT 1 FROM product_images WHERE path = ?', [$g])) { Upload::delete($g); } }
            foreach ($files as $f) { if (!DB::val('SELECT 1 FROM products WHERE digital_file = ?', [$f])) { @unlink(DATA . '/storage/' . $f); } }
            $m = count($ids) . ' deleted.';
        } else { throw new UserError('Please choose an action.'); }
        audit($a, 'product', $in);
        flash('success', $m);
        back('admin/products');
    }

    private function duplicate(int $id): int
    {
        return DB::tx(function () use ($id) {
            $p = DB::row('SELECT * FROM products WHERE id = ?', [$id]) ?? throw new HttpError('Product not found.', 404);
            unset($p['id'], $p['created_at'], $p['updated_at']);
            $p = ['name' => mb_substr($p['name'], 0, 180) . ' (copy)', 'slug' => unique_slug('products', $p['name'] . ' copy'), 'sku' => 'TSS-' . strtoupper(bin2hex(random_bytes(3))), 'status' => 0, 'sales_count' => 0, 'rating_avg' => 0, 'rating_count' => 0, 'stock' => 0] + $p;
            $new = DB::insert('products', $p);
            foreach (DB::all('SELECT path, alt, sort_order FROM product_images WHERE product_id = ?', [$id]) as $i) { DB::insert('product_images', $i + ['product_id' => $new]); }
            foreach (DB::all('SELECT name, regular_price, selling_price, status, sort_order FROM product_variants WHERE product_id = ?', [$id]) as $v) { DB::insert('product_variants', $v + ['product_id' => $new]); }
            return $new;
        });
    }

    private const CSV = ['sku', 'name', 'type', 'category', 'short_description', 'description', 'regular_price', 'selling_price', 'gst_rate', 'hsn_code', 'stock', 'low_stock', 'weight_grams', 'is_plant', 'is_featured', 'is_bestseller', 'is_new', 'status', 'seo_title', 'meta_description', 'image'];

    public function export(): void
    {
        [$w, $p] = $this->filter();
        $rows = array_map(function ($r) {
            $r['category'] = implode(' > ', array_column(Catalog::trail((int)$r['category_id']), 'name'));
            return array_map(fn($c) => $r[$c] ?? '', self::CSV);
        }, DB::all("SELECT p.*, (SELECT path FROM product_images i WHERE i.product_id = p.id ORDER BY sort_order, id LIMIT 1) AS image FROM products p WHERE $w ORDER BY p.id", $p));
        csv_out('products', self::CSV, $rows);
    }

    public function import(): void { Admin::page('product-import', 'Import products', ['cols' => self::CSV]); }

    public function importDo(): void
    {
        $f = $_FILES['csv'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] > 5 * 1048576) { throw new UserError('Please choose a CSV file under 5 MB.'); }
        $h = fopen($f['tmp_name'], 'r');
        $head = array_map(fn($c) => strtolower(trim((string)preg_replace('/^\xEF\xBB\xBF/', '', (string)$c))), fgetcsv($h, 0, ',', '"', '') ?: []);
        if (array_diff(['name', 'category', 'selling_price'], $head)) { throw new UserError('The first row must have at least these columns: name, category, selling_price.'); }
        [$new, $upd, $bad, $n] = [0, 0, [], 1];
        while (($line = fgetcsv($h, 0, ',', '"', '')) !== false) {
            $n++;
            if ($line === [null] || trim(implode('', $line)) === '') { continue; }
            $r = [];
            foreach ($head as $i => $c) { $v = trim((string)($line[$i] ?? '')); $r[$c] = preg_match("/^'[=+\-@]/", $v) ? substr($v, 1) : $v; }
            try { DB::tx(function () use ($r, &$new, &$upd) { $this->importRow($r) ? $upd++ : $new++; }); }
            catch (UserError $e) { $bad[] = "Row $n: " . $e->getMessage(); }
        }
        fclose($h);
        audit('import', 'product', '', "$new new, $upd updated, " . count($bad) . ' skipped');
        flash('success', "$new products added, $upd updated.");
        if ($bad) { flash('error', implode(' ', array_slice($bad, 0, 8)) . (count($bad) > 8 ? ' And ' . (count($bad) - 8) . ' more.' : '')); }
        redirect('admin/products');
    }

    /** Adds or updates one product by SKU. Missing categories are created. Returns true for an update. */
    private function importRow(array $r): bool
    {
        if ($r['name'] === '' || $r['category'] === '') { throw new UserError('name and category are needed.'); }
        $num = function (string $k, $d = 0) use ($r) { $v = str_replace([',', '₹', ' '], '', $r[$k] ?? ''); if ($v === '') { return $d; } if (!is_numeric($v) || $v < 0) { throw new UserError("$k is not a valid number."); } return (float)$v; };
        $parent = null;
        foreach (array_filter(array_map('trim', explode('>', $r['category']))) as $name) {
            $id = DB::val('SELECT id FROM product_categories WHERE name = ? AND parent_id <=> ?', [$name, $parent]);
            $parent = $id ? (int)$id : DB::insert('product_categories', ['name' => mb_substr($name, 0, 120), 'slug' => unique_slug('product_categories', $name), 'parent_id' => $parent]);
        }
        $old = ($r['sku'] ?? '') !== '' ? DB::row('SELECT * FROM products WHERE sku = ?', [strtoupper($r['sku'])]) : null;
        $sell = $num('selling_price');
        $d = ['category_id' => $parent, 'name' => mb_substr($r['name'], 0, 190), 'selling_price' => $sell, 'regular_price' => max($sell, $num('regular_price', $sell))];
        foreach (['short_description' => 400, 'hsn_code' => 20, 'seo_title' => 190, 'meta_description' => 300] as $c => $max) { if (isset($r[$c])) { $d[$c] = mb_substr($r[$c], 0, $max); } }
        if (isset($r['description'])) { $d['description'] = clean_html($r['description']); }
        if (isset($r['gst_rate'])) { $d['gst_rate'] = min(50, $num('gst_rate')); }
        foreach (['low_stock', 'weight_grams'] as $c) { if (($r[$c] ?? '') !== '') { $d[$c] = (int)$num($c); } }
        foreach (['is_plant', 'is_featured', 'is_bestseller', 'is_new', 'status'] as $c) { if (($r[$c] ?? '') !== '') { $d[$c] = in_array(strtolower($r[$c]), ['1', 'yes', 'true', 'active'], true) ? 1 : 0; } }
        if (in_array($r['type'] ?? '', ['physical', 'digital', 'service'], true)) { $d['type'] = $r['type']; }
        if (($d['type'] ?? $old['type'] ?? '') === 'digital' && empty($old['digital_file'])) { $d['status'] = 0; } // needs its file first
        if ($old) { DB::update('products', $d, 'id = ?', [$old['id']]); $id = (int)$old['id']; }
        else { $id = DB::insert('products', $d + ['sku' => strtoupper($r['sku'] ?? '') ?: 'TSS-' . strtoupper(bin2hex(random_bytes(3))), 'slug' => unique_slug('products', $r['name'])]); }
        if (($r['stock'] ?? '') !== '') { $diff = (int)$num('stock') - (int)($old['stock'] ?? 0); if ($diff) { Orders::moveStock($id, null, $diff, 'csv import', '', true); } }
        if (!$old && preg_match('~^(uploads|assets)/[\w/.-]+$~', $r['image'] ?? '') && !str_contains($r['image'], '..') && is_file((str_starts_with($r['image'], 'uploads/') ? DATA : ROOT) . '/' . $r['image'])) { DB::insert('product_images', ['product_id' => $id, 'path' => $r['image'], 'alt' => $d['name']]); }
        return (bool)$old;
    }

    public function inventory(): void
    {
        $w = "p.type = 'physical'";
        $p = [];
        if ($q = get('q')) { $w .= ' AND (p.name LIKE ? OR p.sku LIKE ?)'; $l = '%' . addcslashes($q, '%_\\') . '%'; $p = [$l, $l]; }
        if (get('low')) { $w .= ' AND COALESCE(v.stock, p.stock) <= p.low_stock'; }
        Admin::page('inventory', 'Inventory', ['list' => DB::paginate('p.id, p.name, p.sku, p.low_stock, v.id AS variant_id, v.name AS variant, COALESCE(v.stock, p.stock) AS stock', "products p LEFT JOIN product_variants v ON v.product_id = p.id WHERE $w", $p, 'COALESCE(v.stock, p.stock), p.name', 40),
            'log' => DB::all('SELECT i.*, p.name, v.name AS variant, u.name AS user FROM product_inventory i JOIN products p ON p.id = i.product_id LEFT JOIN product_variants v ON v.id = i.variant_id LEFT JOIN users u ON u.id = i.user_id ORDER BY i.id DESC LIMIT 25')]);
    }

    public function inventorySave(): void
    {
        $q = (int)post('change');
        if (!$q || abs($q) > 100000) { throw new UserError('Enter how many to add (12) or remove (-3).'); }
        if (!Orders::moveStock((int)post('product'), (int)post('variant') ?: null, $q, post('reason', 'adjustment', 60) ?: 'adjustment')) { throw new UserError('There is not enough stock to remove that many.'); }
        audit('stock', 'product', post('product'), "change $q");
        flash('success', 'Stock updated.');
        back('admin/inventory');
    }

    public function downloads(): void
    {
        $w = '1 = 1';
        $p = [];
        if ($q = get('q')) { $w = '(u.email LIKE ? OR u.name LIKE ? OR i.name LIKE ? OR o.order_no LIKE ?)'; $l = '%' . addcslashes($q, '%_\\') . '%'; $p = [$l, $l, $l, $l]; }
        Admin::page('downloads', 'Download permissions', ['list' => DB::paginate('d.*, u.name AS customer, u.email, i.name, o.order_no, o.id AS order_id', "digital_downloads d JOIN users u ON u.id = d.user_id JOIN order_items i ON i.id = d.order_item_id JOIN orders o ON o.id = i.order_id WHERE $w", $p, 'd.id DESC', 25)]);
    }

    public function downloadsSave(): void
    {
        $id = (int)post('id');
        $exp = post('expires_at');
        DB::update('digital_downloads', ['status' => post('status') === 'revoked' ? 'revoked' : 'active', 'max_downloads' => max(0, (int)post('max_downloads')), 'expires_at' => preg_match('/^\d{4}-\d\d-\d\d$/', $exp) ? $exp . ' 23:59:59' : null], 'id = ?', [$id]);
        if (post('reset')) { DB::update('digital_downloads', ['downloads' => 0], 'id = ?', [$id]); }
        audit('update', 'download', $id, post('status'));
        flash('success', 'Download permission saved.');
        back('admin/downloads');
    }
}
