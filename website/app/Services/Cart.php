<?php
namespace App\Services;

use App\Core\{Auth, DB, UserError};

/** Cart lines live in the session and are mirrored to cart_items for signed-in customers. */
class Cart
{
    private static function lines(): array { return $_SESSION['cart'] ?? []; }

    private static function save(array $lines): void
    {
        $_SESSION['cart'] = $lines;
        if (Auth::is('customer')) { self::persist(Auth::id()); }
    }

    private static function persist(int $uid): void
    {
        DB::run('DELETE FROM cart_items WHERE user_id = ?', [$uid]);
        foreach (self::lines() as $k => $q) {
            [$p, $v] = array_map('intval', explode('-', $k));
            if (DB::val('SELECT 1 FROM products WHERE id = ?', [$p])) { DB::insert('cart_items', ['user_id' => $uid, 'product_id' => $p, 'variant_id' => $v, 'qty' => $q]); }
        }
    }

    public static function mergeOnLogin(int $uid): void
    {
        $lines = self::lines();
        foreach (DB::all('SELECT product_id, variant_id, qty FROM cart_items WHERE user_id = ?', [$uid]) as $r) {
            $lines[$r['product_id'] . '-' . $r['variant_id']] ??= (int)$r['qty'];
        }
        $_SESSION['cart'] = $lines;
        self::persist($uid);
    }

    public static function count(): int { return array_sum(self::lines()); }
    public static function clear(): void { unset($_SESSION['coupon']); self::save([]); }

    public static function add(int $productId, int $variantId, int $qty): string
    {
        $p = DB::row('SELECT * FROM products WHERE id = ? AND status = 1', [$productId]);
        if (!$p) { throw new UserError('This product is not available right now.'); }
        $variants = DB::all('SELECT * FROM product_variants WHERE product_id = ? AND status = 1', [$productId]);
        if ($variants) {
            $v = array_values(array_filter($variants, fn($x) => (int)$x['id'] === $variantId))[0] ?? null;
            if (!$v) { throw new UserError('Please choose an option for ' . $p['name'] . ' first.'); }
        } else { $variantId = 0; }
        $key = "$productId-$variantId";
        $lines = self::lines();
        $new = $p['type'] === 'physical' ? ($lines[$key] ?? 0) + max(1, min(99, $qty)) : 1;
        if ($p['type'] === 'physical') {
            $stock = (int)($variants ? $v['stock'] : $p['stock']);
            if ($stock < 1) { throw new UserError($p['name'] . ' is out of stock.'); }
            if ($new > $stock) { throw new UserError("Only $stock of " . $p['name'] . ' left in stock.'); }
        }
        $lines[$key] = $new;
        self::save($lines);
        return $p['name'];
    }

    public static function set(string $key, int $qty): void
    {
        $lines = self::lines();
        if (!isset($lines[$key])) { return; }
        if ($qty < 1) { unset($lines[$key]); } else { $lines[$key] = min(99, $qty); }
        self::save($lines);
    }

    /** Full line data with live prices. Lines whose product has gone are dropped. */
    public static function items(): array
    {
        $out = [];
        $lines = self::lines();
        $gone = false;
        foreach ($lines as $key => $qty) {
            [$pid, $vid] = array_map('intval', explode('-', $key));
            $p = DB::row('SELECT p.*, (SELECT path FROM product_images i WHERE i.product_id = p.id ORDER BY sort_order, id LIMIT 1) AS image FROM products p WHERE p.id = ? AND p.status = 1', [$pid]);
            $v = $vid ? DB::row('SELECT * FROM product_variants WHERE id = ? AND product_id = ? AND status = 1', [$vid, $pid]) : null;
            if (!$p || ($vid && !$v)) { unset($lines[$key]); $gone = true; continue; }
            $stock = $p['type'] === 'physical' ? (int)($v ? $v['stock'] : $p['stock']) : 9999;
            if ($p['type'] !== 'physical') { $qty = 1; }
            $price = (float)($v ? $v['selling_price'] : $p['selling_price']);
            $out[] = ['key' => $key, 'product' => $p, 'variant' => $v, 'qty' => $qty, 'price' => $price, 'line' => round($price * $qty, 2), 'stock' => $stock, 'short' => $qty > $stock];
        }
        if ($gone) { self::save($lines); }
        return $out;
    }

    /** Checks a coupon and returns [discount, message]. */
    public static function coupon(string $code, float $subtotal, int $userId): array
    {
        $c = DB::row('SELECT * FROM coupons WHERE code = ? AND status = 1', [strtoupper($code)]);
        $today = date('Y-m-d');
        if (!$c || ($c['starts_on'] && $c['starts_on'] > $today)) { throw new UserError('That coupon code is not valid.'); }
        if ($c['ends_on'] && $c['ends_on'] < $today) { throw new UserError('That coupon has expired.'); }
        if ($subtotal < (float)$c['min_order']) { throw new UserError('This coupon needs an order of at least ' . money($c['min_order']) . '.'); }
        $used = "SELECT COUNT(*) FROM orders WHERE coupon_code = ? AND status <> 'cancelled'";
        if ($c['usage_limit'] && DB::val($used, [$c['code']]) >= $c['usage_limit']) { throw new UserError('This coupon has reached its limit.'); }
        if ($c['per_user'] && $userId && DB::val($used . ' AND user_id = ?', [$c['code'], $userId]) >= $c['per_user']) { throw new UserError('You have already used this coupon.'); }
        $d = $c['type'] === 'percent' ? $subtotal * min(100, (float)$c['value']) / 100 : (float)$c['value'];
        if ($c['max_discount'] > 0) { $d = min($d, (float)$c['max_discount']); }
        return [round(min($d, $subtotal), 2), $c['code']];
    }

    /** Server-side totals. The browser never supplies an amount. */
    public static function totals(array $items, string $pincode = '', int $userId = 0): array
    {
        $sub = round(array_sum(array_column($items, 'line')), 2);
        $discount = 0.0;
        $code = '';
        $couponError = '';
        if (!empty($_SESSION['coupon'])) {
            try { [$discount, $code] = self::coupon($_SESSION['coupon'], $sub, $userId); } catch (UserError $e) { $couponError = $e->getMessage(); unset($_SESSION['coupon']); }
        }
        $incl = setting('prices_include_gst', '1') === '1';
        $tax = 0.0;
        $left = $discount;
        $n = count($items);
        foreach ($items as $i => &$it) {
            $share = $i === $n - 1 ? $left : ($sub > 0 ? round($discount * $it['line'] / $sub, 2) : 0);
            $left = round($left - $share, 2);
            $net = $it['line'] - $share;
            $r = (float)$it['product']['gst_rate'];
            $it['discount'] = $share;
            $it['tax'] = round($incl ? $net * $r / (100 + $r) : $net * $r / 100, 2);
            $it['total'] = round($net + ($incl ? 0 : $it['tax']), 2);
            $tax += $it['tax'];
        }
        unset($it);
        $ship = Shipping::quote($items, $sub - $discount, $pincode);
        return [
            'items' => $items, 'subtotal' => $sub, 'discount' => $discount, 'coupon' => $code, 'coupon_error' => $couponError,
            'tax' => round($tax, 2), 'tax_included' => $incl, 'shipping' => $ship['charge'], 'needs_shipping' => $ship['needed'], 'ship_error' => $ship['error'], 'ship_note' => $ship['note'],
            'total' => round($sub - $discount + ($incl ? 0 : $tax) + $ship['charge'], 2),
        ];
    }
}
