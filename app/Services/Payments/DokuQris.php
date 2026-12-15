<?php
namespace App\Services\Payments;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

final class DokuQris
{
    private const BASE = 'https://api-sandbox.doku.com';
    public static function ready(): bool
    {
        return config('doku.enabled') && filled(config('doku.client_id')) && filled(config('doku.secret_key')) && filled(config('doku.merchant_id')) && filled(config('doku.terminal_id')) && preg_match('/^\d{5}$/', (string) config('doku.postal_code')) && is_readable((string) config('doku.private_key_path'));
    }
    public static function json(array $body): string
    {
        return json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
    public static function sign(string $path, string $token, string $body, string $time, string $secret): string
    {
        return base64_encode(hash_hmac('sha512', 'POST:'.$path.':'.$token.':'.hash('sha256', $body).':'.$time, $secret, true));
    }
    public static function notificationSignature(string $client, string $id, string $time, string $path, string $raw, string $secret): string
    {
        $text = "Client-Id:$client\nRequest-Id:$id\nRequest-Timestamp:$time\nRequest-Target:$path\nDigest:".base64_encode(hash('sha256', $raw, true));
        return 'HMACSHA256='.base64_encode(hash_hmac('sha256', $text, $secret, true));
    }
    public function token(): string
    {
        $client = (string) config('doku.client_id');
        $key = 'doku:b2b:'.hash('sha256', $client.'|'.config('doku.secret_key'));
        if ($token = Cache::get($key)) return $token;
        $time = now()->utc()->format('Y-m-d\TH:i:s\Z');
        $pem = file_get_contents(config('doku.private_key_path'));
        $private = openssl_pkey_get_private($pem);
        if (!$private || !openssl_sign($client.'|'.$time, $signature, $private, OPENSSL_ALGO_SHA256)) throw new RuntimeException('Invalid merchant RSA key');
        $r = Http::connectTimeout(5)->timeout(15)->acceptJson()->withHeaders(['X-CLIENT-KEY'=>$client,'X-TIMESTAMP'=>$time,'X-SIGNATURE'=>base64_encode($signature)])->post(self::BASE.'/authorization/v1/access-token/b2b',['grantType'=>'client_credentials']);
        $d = $r->json();
        if (!$r->successful() || (string)($d['responseCode'] ?? '') !== '2007300' || empty($d['accessToken'])) throw new RuntimeException('DOKU token rejected');
        Cache::put($key, $d['accessToken'], max(1,min(840,(int)($d['expiresIn'] ?? 900)-30)));
        return $d['accessToken'];
    }
    private function call(string $path, array $data): array
    {
        if (!self::ready()) throw new RuntimeException('DOKU not configured');
        $token = $this->token(); $time = now()->utc()->format('Y-m-d\TH:i:s\Z'); $body = self::json($data);
        $id = ''; for ($i=0;$i<32;$i++) $id .= (string) random_int($i===0?1:0,9);
        $r = Http::connectTimeout(5)->timeout(20)->acceptJson()->withHeaders(['X-PARTNER-ID'=>config('doku.client_id'),'X-EXTERNAL-ID'=>$id,'X-TIMESTAMP'=>$time,'X-SIGNATURE'=>self::sign($path,$token,$body,$time,config('doku.secret_key')),'CHANNEL-ID'=>'H2H'])->withToken($token)->withBody($body,'application/json')->post(self::BASE.$path);
        $d = $r->json();
        if (!$r->successful() || !is_array($d) || !str_starts_with((string)($d['responseCode']??''),'200')) throw new RuntimeException('DOKU request not confirmed');
        return $d;
    }
    public function generate(string $ref, int $amount, string $expiry): array
    {
        return $this->call('/snap-adapter/b2b/v1.0/qr/qr-mpm-generate', ['partnerReferenceNo'=>$ref,'amount'=>['value'=>$amount.'.00','currency'=>'IDR'],'merchantId'=>(string)config('doku.merchant_id'),'terminalId'=>(string)config('doku.terminal_id'),'validityPeriod'=>$expiry,'additionalInfo'=>['postalCode'=>(string)config('doku.postal_code'),'feeType'=>'1']]);
    }
    public function query(string $ref, string $remote): array
    {
        return $this->call('/snap-adapter/b2b/v1.0/qr/qr-mpm-query',['originalReferenceNo'=>$remote,'originalPartnerReferenceNo'=>$ref,'serviceCode'=>'47','merchantId'=>(string)config('doku.merchant_id')]);
    }
}
