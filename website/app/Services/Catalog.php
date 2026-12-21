<?php
namespace App\Services;

use App\Core\DB;

/** Category trees and product listing queries. */
class Catalog
{
    private static array $cache = [];
    public const CARD = 'p.id, p.name, p.slug, p.type, p.is_plant, p.short_description, p.regular_price, p.selling_price, p.stock, p.is_new, p.is_bestseller, p.rating_avg, p.rating_count, p.category_id,
        (SELECT path FROM product_images i WHERE i.product_id = p.id ORDER BY i.sort_order, i.id LIMIT 1) AS image,
        (SELECT COUNT(*) FROM product_variants v WHERE v.product_id = p.id AND v.status = 1) AS variant_count,
        (SELECT MIN(v.selling_price) FROM product_variants v WHERE v.product_id = p.id AND v.status = 1) AS variant_min,
        (SELECT SUM(v.stock) FROM product_variants v WHERE v.product_id = p.id AND v.status = 1) AS variant_stock';

    /** All rows of a category table keyed by id, in display order. */
    public static function cats(string $table = 'product_categories', bool $activeOnly = true): array
    {
        return self::$cache[$table . (int)$activeOnly] ??= array_column(DB::all("SELECT * FROM `$table`" . ($activeOnly ? ' WHERE status = 1' : '') . ' ORDER BY sort_order, name'), null, 'id');
    }

    /** Children of a category. A child of a hidden parent stays hidden. */
    public static function children(?int $parent, string $table = 'product_categories', bool $activeOnly = true): array
    {
        return array_filter(self::cats($table, $activeOnly), fn($c) => (int)$c['parent_id'] === (int)$parent);
    }

    /** The category and everything below it. */
    public static function descendants(int $id, string $table = 'product_categories', bool $activeOnly = true): array
    {
        $ids = [$id];
        for ($i = 0; $i < count($ids); $i++) {
            foreach (self::children($ids[$i], $table, $activeOnly) as $c) { if (!in_array((int)$c['id'], $ids, true)) { $ids[] = (int)$c['id']; } }
        }
        return $ids;
    }

    public static function trail(int $id, string $table = 'product_categories'): array
    {
        $all = self::cats($table, false);
        $out = [];
        while ($id && isset($all[$id]) && count($out) < 20) { array_unshift($out, $all[$id]); $id = (int)$all[$id]['parent_id']; }
        return $out;
    }

    /** <option> list with nesting shown by indent. */
    public static function options(string $table, $selected = 0, int $exclude = 0): string
    {
        $walk = function (?int $parent, int $depth) use (&$walk, $table, $selected, $exclude) {
            $o = '';
            foreach (self::children($parent, $table, false) as $c) {
                if ($exclude && (int)$c['id'] === $exclude) { continue; }
                $o .= '<option value="' . $c['id'] . '"' . ((int)$c['id'] === (int)$selected ? ' selected' : '') . '>' . str_repeat('&nbsp;&nbsp;&nbsp;', $depth) . ($depth ? '&#8627; ' : '') . e($c['name']) . ($c['status'] ? '' : ' (hidden)') . '</option>' . $walk((int)$c['id'], $depth + 1);
            }
            return $o;
        };
        return $walk(null, 0);
    }

    public static function visibleIds(): array
    {
        return self::$cache['vis'] ??= array_slice(self::descendants(0), 1);
    }

    /** Products for a home section or related list. */
    public static function products(string $where, array $p, string $order, int $limit): array
    {
        $ids = implode(',', array_map('intval', self::visibleIds())) ?: '0';
        return DB::all('SELECT ' . self::CARD . " FROM products p WHERE p.status = 1 AND p.category_id IN ($ids) AND ($where) ORDER BY $order LIMIT $limit", $p);
    }

    /** Lowest price and stock for a card row, allowing for variants. */
    public static function priceOf(array $p): float { return (float)($p['variant_count'] > 0 ? $p['variant_min'] : $p['selling_price']); }
    public static function inStock(array $p): bool { return $p['type'] !== 'physical' || (int)($p['variant_count'] > 0 ? $p['variant_stock'] : $p['stock']) > 0; }
}
