<?php
namespace App\Services;

use App\Core\Crypto;

/** Razorpay, offered as an optional second gateway. https://razorpay.com/docs/api */
class Razorpay extends Gateway
{
    private function call(string $method, string $path, ?array $body = null): array
    {
        $base = $GLOBALS['config']['razorpay_test_url'] ?? 'https://api.razorpay.com/v1';
        [$code, $d, $err] = $this->http($method, $base . $path, [], $body, $this->cfg['app_id'] . ':' . $this->secret());
        return [$code, $d, $err ?: ($code >= 400 ? (string)($d['error']['description'] ?? "Razorpay returned error $code") : '')];
    }

    private static function paise(float $v): int { return (int)round($v * 100); }

    public function create(array $p, array $who, string $returnUrl, string $notifyUrl): array
    {
        [$code, $d, $err] = $this->call('POST', '/orders', ['amount' => self::paise((float)$p['amount']), 'currency' => 'INR', 'receipt' => $p['payment_no'], 'notes' => ['reference' => $who['note']]]);
        return $code === 200 && !empty($d['id']) ? ['order_id' => $d['id'], 'session' => ''] : ['error' => $err ?: 'Razorpay did not create the order.'];
    }

    public function fetch(array $p): array
    {
        [$code, $d, $err] = $this->call('GET', '/orders/' . rawurlencode($p['gateway_order_id']) . '/payments');
        if ($code !== 200) { return ['status' => 'pending', 'message' => $err, 'unreachable' => true]; }
        $r = ['status' => 'pending', 'transactions' => [], 'message' => '', 'currency' => 'INR'];
        foreach ($d['items'] ?? [] as $t) {
            if (($t['status'] ?? '') === 'authorized') { // accounts set to manual capture
                [$c2, $cap] = $this->call('POST', '/payments/' . rawurlencode($t['id']) . '/capture', ['amount' => (int)$t['amount'], 'currency' => 'INR']);
                if ($c2 === 200) { $t = $cap; }
            }
            // A refunded payment was paid first; the refund itself is tracked separately.
            if (in_array($t['status'] ?? '', ['captured', 'refunded'], true)) {
                return array_merge($r, ['status' => 'paid', 'payment_id' => $t['id'], 'amount' => $t['amount'] / 100, 'method' => (string)($t['method'] ?? ''), 'reference' => (string)($t['acquirer_data']['rrn'] ?? $t['acquirer_data']['bank_transaction_id'] ?? '')]);
            }
            if (($t['status'] ?? '') === 'failed') { $r['status'] = 'failed'; $r['message'] = (string)($t['error_description'] ?? 'The payment did not go through.'); }
        }
        return $r;
    }

    private static function refundState(int $code, array $d, string $err): array
    {
        if ($code === 0 || $code >= 500) { return ['status' => 'unknown', 'message' => $err]; }
        if ($code >= 400) { return ['status' => 'failed', 'message' => $err]; }
        $s = $d['status'] ?? 'pending';
        return ['status' => $s === 'processed' ? 'refunded' : ($s === 'failed' ? 'failed' : 'initiated'), 'id' => (string)($d['id'] ?? ''), 'message' => $s];
    }

    public function refund(array $p, array $r): array
    {
        return self::refundState(...$this->call('POST', '/payments/' . rawurlencode($p['gateway_payment_id']) . '/refund', ['amount' => self::paise((float)$r['amount']), 'receipt' => $r['refund_no'], 'notes' => ['refund_no' => $r['refund_no']]]));
    }

    public function refundStatus(array $p, array $r): array
    {
        if ($r['gateway_refund_id'] !== '') { return self::refundState(...$this->call('GET', '/refunds/' . rawurlencode($r['gateway_refund_id']))); }
        [$code, $d, $err] = $this->call('GET', '/payments/' . rawurlencode($p['gateway_payment_id']) . '/refunds');
        if ($code !== 200) { return ['status' => 'unknown', 'message' => $err]; }
        foreach ($d['items'] ?? [] as $x) { if (($x['notes']['refund_no'] ?? '') === $r['refund_no']) { return self::refundState(200, $x, ''); } }
        return ['status' => 'failed', 'message' => 'Razorpay has no record of this refund.', 'missing' => true];
    }

    public function test(): array
    {
        $live = str_starts_with($this->cfg['app_id'], 'rzp_live_');
        if ($live !== ($this->env === 'production')) { return [false, 'This key is a ' . ($live ? 'live' : 'test') . ' key, but the environment is set to ' . $this->env . '.']; }
        [$code, , $err] = $this->call('GET', '/orders?count=1');
        return $code === 200 ? [true, 'Connected. Razorpay accepted these ' . $this->env . ' keys.'] : [false, $code === 401 ? 'Razorpay rejected these keys.' : ($err ?: "Unexpected answer ($code).")];
    }

    /** Checks the signature Razorpay Checkout hands to the browser. The status is still fetched from the API afterwards. */
    public function checkoutSignature(string $orderId, string $paymentId, string $sig): bool
    {
        return $sig !== '' && hash_equals(hash_hmac('sha256', $orderId . '|' . $paymentId, $this->secret()), $sig);
    }

    public function webhook(string $raw, array $h): ?array
    {
        $secret = Crypto::decrypt($this->cfg['webhook_secret_enc']);
        $sig = $h['x-razorpay-signature'] ?? '';
        if ($secret === '' || $sig === '' || !hash_equals(hash_hmac('sha256', $raw, $secret), $sig)) { return null; }
        $d = json_decode($raw, true);
        if (!is_array($d)) { return null; }
        $p = $d['payload'] ?? [];
        return ['type' => (string)($d['event'] ?? ''), 'order_id' => (string)($p['payment']['entity']['order_id'] ?? $p['order']['entity']['id'] ?? ''), 'refund_no' => (string)($p['refund']['entity']['notes']['refund_no'] ?? '')];
    }
}
