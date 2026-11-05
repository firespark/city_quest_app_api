<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ApiController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PurchaseSafetyTest extends TestCase
{
    private $controller;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'rustore.key_id' => null, 'rustore.private_key' => null,
            'rustore.app_id' => 'test-app', 'rustore.environment' => 'production',
        ]);
        DB::purge('sqlite');
        require_once database_path('migrations/2026_11_05_000001_create_ru_store_purchases_table.php');
        (new \CreateRuStorePurchasesTable)->up();
        $this->controller = new class extends ApiController {
            public function check(...$args) { return $this->verifyPurchase(...$args); }
            public function grant(...$args) { return $this->fulfillVerifiedPurchase(...$args); }
        };
    }

    public function test_unconfigured_stores_cannot_start_real_payments(): void
    {
        $this->getJson('/api/payments/status')->assertJsonPath('data.google', false)->assertJsonPath('data.rustore', false);
        Http::fake();
        $this->assertFalse($this->controller->check('fake-token', 'google', 'quest_ticket'));
        $this->assertFalse($this->controller->check('fake-invoice', 'rustore', 'quest_ticket'));
        $this->assertFalse($this->controller->check(['bad'], 'rustore', 'quest_ticket'));
        Http::assertNothingSent();
        $this->postJson('/api/google-emulator/verify', ['token' => 'anything'])->assertStatus(501)->assertJsonPath('success', 0);
    }

    private function rustore(array $overrides = [], bool $failProduction = false): void
    {
        // Windows PHP may not have an OpenSSL config installed; keep the test self-contained.
        $opensslConfig = tempnam(sys_get_temp_dir(), 'purchase-test-');
        file_put_contents($opensslConfig, "[req]\ndistinguished_name = dn\n[dn]\n");
        try {
            $options = ['config' => $opensslConfig, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
            $key = openssl_pkey_new($options);
            openssl_pkey_export($key, $pem, null, $options);
        } finally {
            unlink($opensslConfig);
        }
        config(['rustore.key_id' => 'test-key', 'rustore.private_key' => $pem]);
        Http::fake([
            'https://public-api.rustore.ru/public/auth/' => Http::response(['code' => 'OK', 'body' => ['jwe' => 'test-public-token']]),
            'https://public-api.rustore.ru/public/v2/invoices/invoice-1' => Http::response(
                ['code' => 'OK', 'body' => array_merge([
                    'invoiceId' => 'invoice-1', 'invoiceStatus' => 'CONFIRMED', 'appId' => 'test-app',
                    'purchaseId' => 'purchase-1', 'order' => ['orderId' => 'order-1', 'itemCode' => 'quest_ticket'],
                ], $overrides)], $failProduction ? 500 : 200),
        ]);
    }

    public function test_rustore_requires_verified_invoice_and_grants_it_once(): void
    {
        $this->rustore();
        $this->getJson('/api/payments/status')->assertJsonPath('data.google', false)->assertJsonPath('data.rustore', true);
        $purchase = $this->controller->check('invoice-1', 'rustore', 'quest_ticket');
        $this->assertSame('quest_ticket', $purchase['product_id']);
        $count = 0;
        $fulfill = function () use (&$count) { ++$count; };
        $this->assertSame('processed', $this->controller->grant($purchase, 1, 'quest', 5, $fulfill));
        $this->assertSame('already_processed', $this->controller->grant($purchase, 1, 'quest', 5, $fulfill));
        $this->assertSame('conflict', $this->controller->grant($purchase, 2, 'quest', 5, $fulfill));
        $this->assertSame('conflict', $this->controller->grant($purchase, 1, 'quest', 6, $fulfill));
        $this->assertSame(1, $count);
    }

    /** @dataProvider invalidInvoices */
    public function test_rustore_rejects_other_products_apps_and_unpaid_invoices(array $overrides): void
    {
        $this->rustore($overrides);
        $this->assertFalse($this->controller->check('invoice-1', 'rustore', 'quest_ticket'));
        $this->assertSame(0, DB::table('ru_store_purchases')->count());
    }

    public static function invalidInvoices(): array
    {
        return [
            [['invoiceId' => 'another-invoice']],
            [['appId' => 'another-app']],
            [['invoiceStatus' => 'CREATED']],
            [['order' => ['itemCode' => 'hints_pack_3']]],
        ];
    }

    public function test_production_never_accepts_a_sandbox_fallback(): void
    {
        $this->rustore([], true);
        $this->assertFalse($this->controller->check('invoice-1', 'rustore', 'quest_ticket'));
        Http::assertSentCount(2);
        Http::assertNotSent(function ($request) { return strpos($request->url(), '/sandbox/') !== false; });
    }

    public function test_missing_app_id_disables_rustore_even_with_keys(): void
    {
        $this->rustore();
        config(['rustore.app_id' => null]);
        $this->getJson('/api/payments/status')->assertJsonPath('data.rustore', false);
        $this->assertFalse($this->controller->check('invoice-1', 'rustore', 'quest_ticket'));
        Http::assertNothingSent();
    }
}
