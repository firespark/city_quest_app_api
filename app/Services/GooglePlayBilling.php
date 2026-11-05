<?php

namespace App\Services;

use Firebase\JWT\JWT;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class GooglePlayBilling
{
    private function privateKey(): string
    {
        return trim(str_replace('\\n', "\n", (string) config('google_play.private_key')));
    }

    public function ready(): bool
    {
        $products = config('google_play.products', []);
        if (!config('google_play.enabled') || !class_exists(JWT::class) || !config('app.key')
            || !filter_var(config('google_play.service_account_email'), FILTER_VALIDATE_EMAIL)
            || !preg_match('/^[a-zA-Z0-9_]+(?:\.[a-zA-Z0-9_]+)+$/D', (string) config('google_play.package_name'))
            || count($products) !== 3 || count(array_unique($products)) !== 3) return false;
        foreach ($products as $id) if (!is_string($id) || $id === '' || strlen($id) > 255) return false;
        if ($this->privateKey() === '') return false;
        $key = @openssl_pkey_get_private($this->privateKey());
        $details = $key ? openssl_pkey_get_details($key) : false;
        return $details && $details['type'] === OPENSSL_KEYTYPE_RSA && $details['bits'] >= 2048
            && Schema::hasTable('google_play_purchase_intents') && Schema::hasTable('google_play_purchases');
    }

    public function createIntent($userId, string $purpose, int $targetId): array
    {
        if (!$this->ready() || !isset(config('google_play.products')[$purpose])) {
            throw new \RuntimeException('Покупки через Google Play пока не настроены');
        }
        $id = bin2hex(random_bytes(16));
        $account = hash_hmac('sha256', (string) $userId, config('app.key'));
        $product = config('google_play.products.' . $purpose);
        DB::table('google_play_purchase_intents')->insert([
            'id' => $id, 'user_id' => $userId, 'account_id' => $account,
            'package_name' => config('google_play.package_name'), 'product_id' => $product,
            'purpose' => $purpose, 'target_id' => $targetId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return ['intent_id' => $id, 'account_id' => $account, 'product_id' => $product];
    }

    private function accessToken(): string
    {
        $email = config('google_play.service_account_email');
        $cacheKey = 'google-play-access:' . hash('sha256', $email . $this->privateKey());
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') return $cached;
        $assertion = JWT::encode([
            'iss' => $email, 'scope' => 'https://www.googleapis.com/auth/androidpublisher',
            'aud' => 'https://oauth2.googleapis.com/token', 'iat' => time(), 'exp' => time() + 3600,
        ], $this->privateKey(), 'RS256');
        $response = Http::asForm()->withOptions(['connect_timeout' => 5])->timeout(15)
            ->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $assertion,
            ]);
        $body = $response->json();
        if (!$response->successful() || !is_array($body) || !is_string($body['access_token'] ?? null)
            || $body['access_token'] === '' || (int) ($body['expires_in'] ?? 0) <= 60
            || strcasecmp($body['token_type'] ?? '', 'Bearer') !== 0) {
            throw new \RuntimeException('Google Play API authorization failed');
        }
        Cache::put($cacheKey, $body['access_token'], min(3000, (int) $body['expires_in'] - 60));
        return $body['access_token'];
    }

    public function verify(string $token, string $productId, $userId, string $purpose, int $targetId)
    {
        if (!$this->ready() || $token === '' || strlen($token) > 16384) return false;
        try {
            $package = config('google_play.package_name');
            $response = Http::acceptJson()->withToken($this->accessToken())
                ->withOptions(['connect_timeout' => 5])->timeout(15)
                ->get('https://androidpublisher.googleapis.com/androidpublisher/v3/applications/'
                    . rawurlencode($package) . '/purchases/productsv2/tokens/' . rawurlencode($token));
            $body = $response->json();
            if (!$response->successful() || !is_array($body)
                || ($body['purchaseStateContext']['purchaseState'] ?? '') !== 'PURCHASED'
                || (isset($body['testPurchaseContext']) && !config('google_play.allow_test_purchases'))
                || !is_array($body['productLineItem'] ?? null) || count($body['productLineItem']) !== 1) return false;
            $line = $body['productLineItem'][0];
            $offer = $line['productOfferDetails'] ?? [];
            if (($line['productId'] ?? '') !== $productId
                || (int) ($offer['quantity'] ?? 1) !== 1 || (int) ($offer['refundableQuantity'] ?? 1) !== 1
                || !in_array($offer['consumptionState'] ?? '', [
                    'CONSUMPTION_STATE_YET_TO_BE_CONSUMED', 'CONSUMPTION_STATE_CONSUMED',
                ], true)) return false;
            $intentId = $body['obfuscatedExternalProfileId'] ?? '';
            if (!is_string($intentId) || !preg_match('/^[a-f0-9]{32}$/D', $intentId)) return false;
            $intent = DB::table('google_play_purchase_intents')->where('id', $intentId)->first();
            if (!$intent || (string) $intent->user_id !== (string) $userId
                || $intent->package_name !== $package || $intent->product_id !== $productId
                || $intent->purpose !== $purpose || (int) $intent->target_id !== $targetId
                || !is_string($body['obfuscatedExternalAccountId'] ?? null)
                || !hash_equals($intent->account_id, $body['obfuscatedExternalAccountId'])) return false;
            $tokenHash = hash('sha256', $token);
            if ($offer['consumptionState'] === 'CONSUMPTION_STATE_CONSUMED'
                && !DB::table('google_play_purchases')->where('token_hash', $tokenHash)->exists()) return false;
            return [
                'store' => 'google', 'token_hash' => $tokenHash, 'intent_id' => $intentId,
                'package_name' => $package, 'product_id' => $productId,
                'order_id' => is_string($body['orderId'] ?? null) ? $body['orderId'] : null,
            ];
        } catch (\Throwable $e) {
            // Tokens, private keys, JWT assertions and provider response bodies must not enter logs.
            Log::warning('Google Play: purchase verification failed', ['exception' => get_class($e)]);
            return false;
        }
    }

    public function grant(array $purchase, $userId, string $purpose, int $targetId, callable $fulfill): string
    {
        $matches = function ($existing) use ($purchase, $userId, $purpose, $targetId) {
            return $existing && $existing->token_hash === $purchase['token_hash']
                && $existing->intent_id === $purchase['intent_id']
                && (string) $existing->user_id === (string) $userId
                && $existing->package_name === $purchase['package_name']
                && $existing->product_id === $purchase['product_id']
                && $existing->purpose === $purpose && (int) $existing->target_id === $targetId;
        };
        try {
            return DB::transaction(function () use ($purchase, $userId, $purpose, $targetId, $fulfill, $matches) {
                $intent = DB::table('google_play_purchase_intents')->where('id', $purchase['intent_id'])->lockForUpdate()->first();
                if (!$intent || (string) $intent->user_id !== (string) $userId
                    || $intent->package_name !== $purchase['package_name'] || $intent->product_id !== $purchase['product_id']
                    || $intent->purpose !== $purpose || (int) $intent->target_id !== $targetId) return 'conflict';
                $existing = DB::table('google_play_purchases')->where('token_hash', $purchase['token_hash'])
                    ->orWhere('intent_id', $purchase['intent_id'])->lockForUpdate()->first();
                if ($existing) return $matches($existing) ? 'already_processed' : 'conflict';
                $record = $purchase;
                unset($record['store']);
                DB::table('google_play_purchases')->insert(array_merge($record, [
                    'user_id' => $userId, 'purpose' => $purpose, 'target_id' => $targetId,
                    'processed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]));
                $fulfill();
                return 'processed';
            });
        } catch (QueryException $e) {
            $existing = DB::table('google_play_purchases')->where('token_hash', $purchase['token_hash'])
                ->orWhere('intent_id', $purchase['intent_id'])->first();
            if (!$existing) throw $e;
            return $matches($existing) ? 'already_processed' : 'conflict';
        }
    }
}
