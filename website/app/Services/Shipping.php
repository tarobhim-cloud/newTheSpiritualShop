<?php
namespace App\Services;

use App\Core\DB;

class Shipping
{
    /** The most specific rule for a PIN code, e.g. 226010 beats 226. */
    public static function rule(string $pin, string $for): ?array
    {
        return $pin === '' ? null : DB::row("SELECT * FROM pincode_rules WHERE status = 1 AND applies_to = ? AND ? LIKE CONCAT(pincode_prefix, '%') ORDER BY LENGTH(pincode_prefix) DESC LIMIT 1", [$for, $pin]);
    }

    /** @return array{needed:bool,charge:float,error:string,note:string} */
    public static function quote(array $items, float $value, string $pin): array
    {
        $phys = array_filter($items, fn($i) => $i['product']['type'] === 'physical');
        if (!$phys) { return ['needed' => false, 'charge' => 0.0, 'error' => '', 'note' => '']; }
        $plants = array_filter($phys, fn($i) => $i['product']['is_plant']);
        $free = (float)setting('free_shipping_over', '0');
        $charge = $free > 0 && $value >= $free ? 0.0 : (float)setting('shipping_fee', '0');
        $kg = array_sum(array_map(fn($i) => $i['product']['weight_grams'] * $i['qty'], $phys)) / 1000;
        if ($charge > 0 && $kg > 1) { $charge += ceil($kg - 1) * (float)setting('shipping_per_kg', '0'); }
        foreach ($phys as $i) { $charge += (float)$i['product']['extra_shipping'] * $i['qty']; }
        if ($plants) { $charge += (float)setting('plant_shipping_fee', '0'); }
        $error = $note = '';
        if ($pin !== '') {
            $all = self::rule($pin, 'all');
            if ($all && $all['rule'] === 'block') { $error = "We do not deliver to PIN code $pin yet." . ($all['note'] ? ' ' . $all['note'] : ''); }
            elseif ($all) { $charge += (float)$all['extra_charge']; $note = $all['note']; }
            if ($plants && !$error) {
                $r = self::rule($pin, 'plants');
                if (($r && $r['rule'] === 'block') || (!$r && setting('plants_allowed_only', '0') === '1')) {
                    $error = "Live plants cannot be delivered to PIN code $pin. Please remove: " . implode(', ', array_map(fn($i) => $i['product']['name'], $plants)) . '.';
                } elseif ($r) { $charge += (float)$r['extra_charge']; $note = trim($note . ' ' . $r['note']); }
            }
        }
        return ['needed' => true, 'charge' => round($charge, 2), 'error' => $error, 'note' => $note];
    }
}
