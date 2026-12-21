<?php
namespace App\Services;

/**
 * Cashfree Payment Gateway, REST API version 2026-01-01.
 * https://www.cashfree.com/docs/api-reference/payments/latest/orders/create
 */
class Cashfree extends Gateway
{
    private function base(): string
    {
        // 'cashfree_test_url' in config.php is only for automated tests against a stand-in server.
        return $GLOBALS['config']['cashfree_test_url'] ?? ($this->env === 'production' ? 'https://api.cashfree.com/pg' : 'https://sandbox.cashfree.com/pg');
    }

    private function call(string $method, string $path, ?array $body = null, string $idem = ''): array
    {
        $h = ['x-client-id: ' . $this->cfg['app_id'], 'x-client-secret: ' . $this->secret(), 'x-api-version: ' . ($this->cfg['api_version'] ?: '2026-01-01')];
        if ($idem !== '') { $h[] = 'x-idempotency-key: ' . $idem; }
        [$code, $data, $err] = $this->http($method, $this->base() . $path, $h, $body);
        return [$code, $data, $err ?: ($code >= 400 ? (string)($data['message'] ?? "Cashfree returned error $code") : '')];
    }

    public function create(array $p, array $who, string $returnUrl, string $notifyUrl): array
    {
        $body = [
            'order_id' => $p['payment_no'],
            'order_amount' => (float)$p['amount'],
            'order_currency' => 'INR',
            'customer_details' => ['customer_id' => 'cust_' . $p['user_id'], 'customer_name' => preg_replace('/[^\p{L}\p{N} .]/u', '', $who['name']) ?: 'Customer', 'customer_email' => $who['email'], 'customer_phone' => $who['phone']],
            'order_meta' => ['return_url' => $returnUrl],
            'order_expiry_time' => date('c', time() + 1800),
            'order_note' => $who['note'],
        ];
        if (str_starts_with($notifyUrl, 'https://')) { $body['order_meta']['notify_url'] = $notifyUrl; }
        [$code, $d, $err] = $this->call('POST', '/orders', $body, $p['payment_no']);
        if ($code !== 200 || empty($d['payment_session_id'])) { return ['error' => $err ?: 'Cashfree did not return a payment session.']; }
        return ['order_id' => $d['order_id'], 'session' => $d['payment_session_id']];
    }

    private static function method($m): string { return is_array($m) ? (string)array_key_first($m) : (string)$m; }

    public function fetch(array $p): array
    {
        $id = rawurlencode($p['gateway_order_id']);
        [$code, $o, $err] = $this->call('GET', "/orders/$id");
        if ($code !== 200) { return ['status' => 'pending', 'message' => $err, 'unreachable' => true]; }
        [$c2, $list] = $this->call('GET', "/orders/$id/payments");
        $tx = [];
        foreach ($c2 === 200 ? $list : [] as $t) {
            if (!is_array($t) || empty($t['cf_payment_id'])) { continue; }
            $tx[] = ['id' => (string)$t['cf_payment_id'], 'status' => (string)($t['payment_status'] ?? ''), 'amount' => (float)($t['payment_amount'] ?? 0), 'method' => (string)($t['payment_group'] ?? '') ?: self::method($t['payment_method'] ?? ''), 'ref' => (string)($t['bank_reference'] ?? ''), 'message' => (string)($t['payment_message'] ?? ''), 'time' => (string)($t['payment_completion_time'] ?? $t['payment_time'] ?? '')];
        }
        $r = ['status' => 'pending', 'amount' => (float)($o['order_amount'] ?? 0), 'currency' => (string)($o['order_currency'] ?? 'INR'), 'cf_order_id' => (string)($o['cf_order_id'] ?? ''), 'transactions' => $tx, 'message' => ''];
        $ok = array_values(array_filter($tx, fn($t) => $t['status'] === 'SUCCESS'))[0] ?? null;
        $state = $o['order_status'] ?? '';
        if ($state === 'PAID') {
            return array_merge($r, ['status' => 'paid', 'payment_id' => $ok['id'] ?? '', 'method' => $ok['method'] ?? '', 'reference' => $ok['ref'] ?? '']);
        }
        if (in_array($state, ['EXPIRED', 'TERMINATED', 'TERMINATION_REQUESTED'], true)) { return array_merge($r, ['status' => 'closed', 'message' => 'The payment link expired.']); }
        usort($tx, fn($a, $b) => strcmp($b['time'], $a['time']) ?: strcmp($b['id'], $a['id']));
        $open = array_filter($tx, fn($t) => in_array($t['status'], ['PENDING', 'NOT_ATTEMPTED', 'FLAGGED'], true));
        if (!$open && $tx && in_array($tx[0]['status'], ['FAILED', 'USER_DROPPED', 'CANCELLED', 'VOID'], true)) {
            return array_merge($r, ['status' => 'failed', 'message' => $tx[0]['message'] ?: 'The payment did not go through.', 'method' => $tx[0]['method']]);
        }
        return $r;
    }

    private static function refundState(int $code, array $d, string $err): array
    {
        if ($code === 0 || $code >= 500) { return ['status' => 'unknown', 'message' => $err]; }
        if ($code >= 400) { return ['status' => 'failed', 'message' => $err, 'missing' => $code === 404]; }
        $s = $d['refund_status'] ?? '';
        return ['status' => $s === 'SUCCESS' ? 'refunded' : (in_array($s, ['CANCELLED', 'FAILED'], true) ? 'failed' : 'initiated'), 'id' => (string)($d['cf_refund_id'] ?? ''), 'message' => (string)($d['status_description'] ?? $s)];
    }

    public function refund(array $p, array $r): array
    {
        return self::refundState(...$this->call('POST', '/orders/' . rawurlencode($p['gateway_order_id']) . '/refunds', [
            'refund_amount' => (float)$r['amount'], 'refund_id' => $r['refund_no'], 'refund_note' => mb_substr(preg_replace('/[^\w .,-]/', '', $r['reason']) ?: 'Refund', 0, 100),
        ], $r['refund_no']));
    }

    public function refundStatus(array $p, array $r): array
    {
        return self::refundState(...$this->call('GET', '/orders/' . rawurlencode($p['gateway_order_id']) . '/refunds/' . rawurlencode($r['refund_no'])));
    }

    public function test(): array
    {
        [$code, , $err] = $this->call('GET', '/orders/tss_connection_test');
        if (in_array($code, [200, 404], true)) { return [true, 'Connected. Cashfree accepted these ' . $this->env . ' keys.']; }
        if (in_array($code, [401, 403], true)) { return [false, 'Cashfree rejected these keys. Check the App ID, the secret and that they match the ' . $this->env . ' environment.']; }
        return [false, $err ?: "Unexpected answer ($code)."];
    }

    /** signature = base64(HMAC-SHA256(timestamp + raw body, client secret)) */
    public function webhook(string $raw, array $h): ?array
    {
        $ts = $h['x-webhook-timestamp'] ?? '';
        $sig = $h['x-webhook-signature'] ?? '';
        $secret = $this->secret();
        if ($secret === '' || $ts === '' || $sig === '' || !hash_equals(base64_encode(hash_hmac('sha256', $ts . $raw, $secret, true)), $sig)) { return null; }
        $d = json_decode($raw, true);
        if (!is_array($d)) { return null; }
        $x = $d['data'] ?? [];
        return ['type' => (string)($d['type'] ?? ''), 'order_id' => (string)($x['order']['order_id'] ?? $x['refund']['order_id'] ?? ''), 'refund_no' => (string)($x['refund']['refund_id'] ?? '')];
    }
}
