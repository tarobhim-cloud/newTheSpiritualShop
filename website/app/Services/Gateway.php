<?php
namespace App\Services;

use App\Core\{Crypto, DB, UserError};

/** Shared parts of the two payment gateways. */
abstract class Gateway
{
    protected array $cfg;
    protected string $env;

    public function __construct(array $cfg, ?string $env = null)
    {
        $this->cfg = $cfg;
        $this->env = $env ?: $cfg['environment'];
    }

    public static function make(string $name, ?string $env = null): self
    {
        $c = DB::row('SELECT * FROM payment_gateway_settings WHERE gateway = ?', [$name]);
        if (!$c) { throw new UserError('Unknown payment method.'); }
        return $name === 'razorpay' ? new Razorpay($c, $env) : new Cashfree($c, $env);
    }

    /** Gateways customers can use now, primary first. */
    public static function active(): array
    {
        return array_filter(DB::all('SELECT gateway, environment, is_primary, app_id, secret_enc FROM payment_gateway_settings WHERE enabled = 1 ORDER BY is_primary DESC, gateway'), fn($g) => $g['app_id'] !== '' && $g['secret_enc']);
    }

    public static function isLive(): bool { foreach (self::active() as $g) { if ($g['environment'] === 'production') { return true; } } return false; }

    protected function secret(): string { return Crypto::decrypt($this->cfg['secret_enc']); }

    /** @return array{0:int,1:array,2:string} status code (0 = no answer), decoded body, error text */
    protected function http(string $method, string $url, array $headers, ?array $body = null, ?string $basic = null): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 25,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'Content-Type: application/json'], $headers),
        ]);
        if ($basic !== null) { curl_setopt($ch, CURLOPT_USERPWD, $basic); }
        if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES)); }
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = $res === false ? 'No answer from the payment gateway: ' . curl_error($ch) : '';
        curl_close($ch);
        $data = json_decode((string)$res, true);
        return [$res === false ? 0 : $code, is_array($data) ? $data : [], $err];
    }

    /** Creates the gateway order. Returns ['order_id' => ..., 'session' => ...]. */
    abstract public function create(array $payment, array $who, string $returnUrl, string $notifyUrl): array;
    /** Asks the gateway for the truth. status: paid, pending, failed or closed. */
    abstract public function fetch(array $payment): array;
    /** Returns ['status' => initiated|refunded|failed|unknown, 'id' => ..., 'message' => ...]. */
    abstract public function refund(array $payment, array $refund): array;
    abstract public function refundStatus(array $payment, array $refund): array;
    /** Returns [ok, message] for the admin's Test connection button. */
    abstract public function test(): array;
    /** Checks a webhook against its signature. Returns null when it is not genuine. */
    abstract public function webhook(string $raw, array $h): ?array;
}
