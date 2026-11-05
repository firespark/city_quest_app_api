<?php

namespace App\Http\Controllers\Api;

use App\Models\Response;
use App\Models\RuStorePurchase;
use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ApiController extends Controller
{
    public $response;

    public function __construct()
    {
        $this->response = new Response;
    }

    
    protected function verifyPurchase($paymentReference, $store, $expectedProductId = null, $userId = null, $purpose = null, $targetId = null)
    {
        if (!is_string($paymentReference) || $paymentReference === '' || strlen($paymentReference) > 16384
            || !is_string($store) || !is_string($expectedProductId) || $expectedProductId === '') {
            return false;
        }

        if ($store === 'rustore') {
            return $this->verifyRuStore($paymentReference, $expectedProductId);
        }

        if ($store === 'google') {
            if (!$userId || !is_string($expectedProductId) || !is_string($purpose) || !$targetId) return false;
            return app(\App\Services\GooglePlayBilling::class)->verify(
                $paymentReference, $expectedProductId, $userId, $purpose, (int) $targetId
            );
        }

        return false;
    }

    private function verifyRuStore($invoiceId, $expectedProductId)
    {
        $keyId = config('rustore.key_id');
        $privateKeyRaw = config('rustore.private_key');
        $expectedAppId = (string) config('rustore.app_id');

        if (!$keyId || !$privateKeyRaw || $expectedAppId === '') {
            Log::error('RuStore: Не заданы ключи в .env');
            return false;
        }

        try {
            $publicToken = $this->getRuStorePublicToken($keyId, $privateKeyRaw);
            if (!$publicToken) {
                return false;
            }

            $body = null;
            $attempts = [];
            $sandbox = config('rustore.environment') === 'sandbox';
            $environments = [[
                'name' => $sandbox ? 'sandbox' : 'production',
                'path' => $sandbox ? 'public/sandbox' : 'public',
            ]];

            foreach ($environments as $environment) {
                $url = "https://public-api.rustore.ru/{$environment['path']}/v2/invoices/"
                    . rawurlencode((string) $invoiceId);
                $response = Http::withHeaders([
                    'Public-Token' => $publicToken,
                    'Accept' => 'application/json',
                ])->timeout(15)->get($url);
                $data = $response->json();

                $attempts[] = [
                    'environment' => $environment['name'],
                    'http_status' => $response->status(),
                    'code' => is_array($data) ? ($data['code'] ?? null) : null,
                    'message' => is_array($data) ? ($data['message'] ?? null) : null,
                ];

                if (
                    $response->successful()
                    && is_array($data)
                    && strtoupper((string) ($data['code'] ?? '')) === 'OK'
                    && is_array($data['body'] ?? null)
                ) {
                    $body = $data['body'];
                    break;
                }
            }

            if (!$body) {
                Log::error('RuStore API: ошибка проверки покупки', [
                    'invoice_id' => (string) $invoiceId,
                    'attempts' => $attempts,
                ]);
                return false;
            }

            $returnedInvoiceId = (string) ($body['invoiceId'] ?? '');
            $status = strtoupper((string) ($body['invoiceStatus'] ?? ''));
            $appId = (string) ($body['appId'] ?? '');
            $productId = $body['order']['itemCode'] ?? null;

            if ($returnedInvoiceId !== (string) $invoiceId) {
                Log::warning('RuStore: invoiceId в ответе не совпадает с запрошенным', [
                    'requested_invoice_id' => (string) $invoiceId,
                    'returned_invoice_id' => $returnedInvoiceId,
                ]);
                return false;
            }

            if ($status !== 'CONFIRMED') {
                Log::warning('RuStore: покупка не находится в финальном успешном статусе', [
                    'invoice_id' => (string) $invoiceId,
                    'status' => $status,
                ]);
                return false;
            }

            if ($expectedAppId !== '' && $appId !== $expectedAppId) {
                Log::warning('RuStore: покупка относится к другому приложению', [
                    'invoice_id' => (string) $invoiceId,
                    'app_id' => $appId,
                ]);
                return false;
            }

            if ($expectedProductId && (!is_string($productId) || !hash_equals($expectedProductId, $productId))) {
                Log::warning('RuStore: код купленного продукта не совпадает с ожидаемым', [
                    'invoice_id' => (string) $invoiceId,
                    'expected_product_id' => $expectedProductId,
                    'returned_product_id' => $productId,
                ]);
                return false;
            }

            return [
                'store' => 'rustore',
                'invoice_id' => $returnedInvoiceId,
                'purchase_id' => isset($body['purchaseId']) ? (string) $body['purchaseId'] : null,
                'order_id' => isset($body['order']['orderId']) ? (string) $body['order']['orderId'] : null,
                'product_id' => $productId,
                'status' => $status,
            ];
        } catch (\Throwable $e) {
            Log::error('RuStore Verification Exception: ' . $e->getMessage());
            return false;
        }
    }

    private function getRuStorePublicToken($keyId, $privateKeyRaw)
    {
        $timestamp = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->format('Y-m-d\TH:i:s.vP');
        $privateKey = $this->formatRuStorePrivateKey($privateKeyRaw);
        $signature = '';

        if (!openssl_sign((string) $keyId . $timestamp, $signature, $privateKey, OPENSSL_ALGO_SHA512)) {
            Log::error('RuStore: не удалось сформировать подпись запроса авторизации');
            return false;
        }

        $response = Http::acceptJson()
            ->timeout(15)
            ->post('https://public-api.rustore.ru/public/auth/', [
                'keyId' => (string) $keyId,
                'timestamp' => $timestamp,
                'signature' => base64_encode($signature),
            ]);

        $data = $response->json();
        if (!$response->successful() || !is_array($data) || strtoupper((string) ($data['code'] ?? '')) !== 'OK') {
            Log::error('RuStore API: ошибка получения Public-Token', [
                'http_status' => $response->status(),
                'code' => is_array($data) ? ($data['code'] ?? null) : null,
                'message' => is_array($data) ? ($data['message'] ?? null) : null,
            ]);
            return false;
        }

        return $data['body']['jwe'] ?? false;
    }

    private function formatRuStorePrivateKey($privateKeyRaw)
    {
        $privateKey = trim(str_replace('\n', "\n", $privateKeyRaw));
        if (strpos($privateKey, '-----BEGIN') !== false) {
            return $privateKey;
        }

        $decodedKey = base64_decode(preg_replace('/\s+/', '', $privateKey), true);
        if ($decodedKey === false) {
            throw new \RuntimeException('Приватный ключ RuStore не является корректным Base64');
        }

        return "-----BEGIN PRIVATE KEY-----\n"
            . chunk_split(base64_encode($decodedKey), 64, "\n")
            . "-----END PRIVATE KEY-----";
    }

    protected function fulfillVerifiedPurchase(array $purchase, $userId, $purpose, $targetId, callable $fulfill)
    {
        if (($purchase['store'] ?? null) === 'google') {
            return app(\App\Services\GooglePlayBilling::class)->grant($purchase, $userId, $purpose, (int) $targetId, $fulfill);
        }
        if (($purchase['store'] ?? null) !== 'rustore') {
            $fulfill();
            return 'processed';
        }

        try {
            return DB::transaction(function () use ($purchase, $userId, $purpose, $targetId, $fulfill) {
                $existing = RuStorePurchase::where('invoice_id', $purchase['invoice_id'])
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    return $this->samePurchaseFulfillment($existing, $purchase, $userId, $purpose, $targetId)
                        ? 'already_processed'
                        : 'conflict';
                }

                $record = RuStorePurchase::create([
                    'invoice_id' => $purchase['invoice_id'],
                    'purchase_id' => $purchase['purchase_id'],
                    'order_id' => $purchase['order_id'],
                    'user_id' => $userId,
                    'product_id' => $purchase['product_id'],
                    'purpose' => $purpose,
                    'target_id' => $targetId,
                    'status' => $purchase['status'],
                ]);

                $fulfill();

                $record->processed_at = now();
                $record->save();

                return 'processed';
            });
        } catch (QueryException $e) {
            $existing = RuStorePurchase::where('invoice_id', $purchase['invoice_id'])
                ->first();

            if (!$existing) {
                throw $e;
            }

            return $this->samePurchaseFulfillment($existing, $purchase, $userId, $purpose, $targetId)
                ? 'already_processed'
                : 'conflict';
        }
    }

    private function samePurchaseFulfillment($existing, array $purchase, $userId, $purpose, $targetId)
    {
        return (string) $existing->user_id === (string) $userId
            && (string) $existing->product_id === (string) $purchase['product_id']
            && (string) $existing->purpose === (string) $purpose
            && (string) $existing->target_id === (string) $targetId;
    }
}
