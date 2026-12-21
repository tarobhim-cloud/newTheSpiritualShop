<?php
namespace App\Services;

use App\Core\{Auth, DB, UserError};

class Commission
{
    /** A pandit rule beats a service rule, which beats the general rule. */
    public static function ruleFor(int $panditId, int $serviceId): array
    {
        return DB::row("SELECT * FROM commission_rules WHERE status = 1 AND ((scope = 'pandit' AND pandit_id = ?) OR (scope = 'service' AND service_id = ?) OR scope = 'global') ORDER BY FIELD(scope, 'pandit', 'service', 'global'), id DESC LIMIT 1", [$panditId, $serviceId])
            ?? ['scope' => 'none', 'type' => 'percent', 'value' => 0];
    }

    public static function record(array $b): void
    {
        $r = self::ruleFor((int)$b['pandit_id'], (int)$b['service_id']);
        $amt = (float)$b['amount'];
        $c = round(min($amt, $r['type'] === 'percent' ? $amt * $r['value'] / 100 : (float)$r['value']), 2);
        DB::run('INSERT IGNORE INTO commission_records (booking_id, pandit_id, booking_amount, rule_text, commission, pandit_earning) VALUES (?, ?, ?, ?, ?, ?)', [
            $b['id'], $b['pandit_id'], $amt, ($r['type'] === 'percent' ? rtrim(rtrim((string)$r['value'], '0'), '.') . '%' : money($r['value']) . ' fixed') . " ({$r['scope']})", $c, round($amt - $c, 2),
        ]);
    }

    /** Groups all pending earnings of a pandit into one payout. No money is moved here. */
    public static function createPayout(int $panditId, string $note): int
    {
        return DB::tx(function () use ($panditId, $note) {
            $rows = DB::all("SELECT id, pandit_earning FROM commission_records WHERE pandit_id = ? AND status = 'pending' FOR UPDATE", [$panditId]);
            if (!$rows) { throw new UserError('This pandit has no pending earnings.'); }
            $id = DB::insert('payout_records', ['payout_no' => ref_no('PO'), 'pandit_id' => $panditId, 'amount' => round(array_sum(array_column($rows, 'pandit_earning')), 2), 'note' => $note, 'created_by' => Auth::id() ?: null]);
            DB::update('commission_records', ['status' => 'in_payout', 'payout_id' => $id], 'id IN (' . implode(',', array_column($rows, 'id')) . ')');
            return $id;
        });
    }

    public static function closePayout(int $id, bool $paid, string $method, string $reference): void
    {
        DB::tx(function () use ($id, $paid, $method, $reference) {
            $p = DB::row("SELECT o.*, d.user_id FROM payout_records o JOIN pandits d ON d.id = o.pandit_id WHERE o.id = ? AND o.status = 'pending' FOR UPDATE", [$id]);
            if (!$p) { throw new UserError('This payout is already closed.'); }
            DB::update('payout_records', $paid ? ['status' => 'paid', 'paid_at' => now(), 'method' => $method, 'reference' => $reference] : ['status' => 'cancelled'], 'id = ?', [$id]);
            DB::update('commission_records', $paid ? ['status' => 'paid'] : ['status' => 'pending', 'payout_id' => null], "payout_id = ? AND status = 'in_payout'", [$id]);
            if ($paid) { Notify::user((int)$p['user_id'], 'Payout sent: ' . money($p['amount']), "Payout {$p['payout_no']} was paid by $method." . ($reference ? " Reference: $reference." : ''), 'pandit/payouts'); }
        });
    }
}
