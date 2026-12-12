<?php

namespace Tests\Feature;

use App\Services\GooglePlayBilling;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GooglePlayBillingTest extends TestCase
{
    private $billing;
    private $intent;
    private $publicKey;
    private static $pem;

    protected function setUp(): void
    {
        parent::setUp();
        if (!self::$pem) {
            $file = tempnam(sys_get_temp_dir(), 'google-test-');
            file_put_contents($file, "[req]\ndistinguished_name = dn\n[dn]\n");
            try {
                $options = ['config' => $file, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
                $key = openssl_pkey_new($options);
                openssl_pkey_export($key, self::$pem, null, $options);
            } finally { unlink($file); }
        }
        $this->publicKey = openssl_pkey_get_details(openssl_pkey_get_private(self::$pem))['key'];
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'cache.default' => 'array', 'app.key' => 'only-a-test-application-key',
            'google_play.enabled' => true, 'google_play.allow_test_purchases' => false,
            'google_play.package_name' => 'com.test.quest',
            'google_play.service_account_email' => 'billing@example.test', 'google_play.private_key' => self::$pem,
            'google_play.products' => ['quest' => 'quest-sku', 'hints' => 'hints-sku', 'skips' => 'skips-sku'],
        ]);
        DB::purge('sqlite');
        require_once database_path('migrations/2026_11_05_000002_create_google_play_purchase_tables.php');
        (new \CreateGooglePlayPurchaseTables)->up();
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('token'); $table->boolean('active'); $table->integer('role')->default(0);
            $table->string('email')->nullable();
        });
        Schema::create('quests', function (Blueprint $table) {
            $table->softDeletes();
            $table->boolean('tour_enabled')->default(true);
            $table->boolean('hints_purchase_enabled')->default(true);
            $table->boolean('skips_purchase_enabled')->default(true);
            $table->integer('hints_number')->default(3); $table->integer('skips_number')->default(3);
            $table->id(); $table->boolean('paid'); $table->boolean('published');
        });
        Schema::create('user_quests', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id'); $table->unsignedBigInteger('quest_id');
            $table->unique(['user_id', 'quest_id']);
        });
        Schema::create('games', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id'); $table->unsignedBigInteger('quest_id');
        });
        DB::table('users')->insert(['id' => 1, 'token' => hash('sha256', 'test-user-token'), 'active' => true, 'email' => 'buyer@example.test']);
        DB::table('quests')->insert(['id' => 5, 'paid' => true, 'published' => true]);
        $this->billing = new GooglePlayBilling;
        $this->intent = $this->billing->createIntent(1, 'quest', 5);
    }

    private function receipt(array $overrides = [], int $httpStatus = 200): void
    {
        $body = array_replace_recursive([
            'purchaseStateContext' => ['purchaseState' => 'PURCHASED'],
            'productLineItem' => [[ 'productId' => 'quest-sku', 'productOfferDetails' => [
                'quantity' => 1, 'refundableQuantity' => 1, 'consumptionState' => 'CONSUMPTION_STATE_YET_TO_BE_CONSUMED',
            ] ]],
            'obfuscatedExternalAccountId' => $this->intent['account_id'],
            'obfuscatedExternalProfileId' => $this->intent['intent_id'], 'orderId' => 'test-order',
        ], $overrides);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'only-test-access', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/com.test.quest/purchases/productsv2/tokens/*' => Http::response($body, $httpStatus),
        ]);
    }

    private function verify(string $token = 'test-receipt')
    {
        return $this->billing->verify($token, 'quest-sku', 1, 'quest', 5);
    }

    public function test_verifies_google_receipt_and_grants_only_once(): void
    {
        $this->receipt();
        $purchase = $this->verify();
        $this->assertIsArray($purchase);
        Http::assertSent(function ($request) {
            if ($request->url() !== 'https://oauth2.googleapis.com/token') return false;
            $claims = JWT::decode($request['assertion'], new Key($this->publicKey, 'RS256'));
            return $claims->iss === 'billing@example.test'
                && $claims->scope === 'https://www.googleapis.com/auth/androidpublisher'
                && $claims->aud === 'https://oauth2.googleapis.com/token';
        });
        Http::assertSent(function ($request) {
            return strpos($request->url(), '/purchases/productsv2/') !== false
                && $request->hasHeader('Authorization', 'Bearer only-test-access');
        });
        $count = 0; $grant = function () use (&$count) { ++$count; };
        $this->assertSame('processed', $this->billing->grant($purchase, 1, 'quest', 5, $grant));
        $this->assertSame('already_processed', $this->billing->grant($purchase, 1, 'quest', 5, $grant));
        $this->assertSame('conflict', $this->billing->grant($purchase, 2, 'quest', 5, $grant));
        $this->assertSame('conflict', $this->billing->grant($purchase, 1, 'quest', 6, $grant));
        $second = $this->verify('another-receipt');
        $this->assertSame('conflict', $this->billing->grant($second, 1, 'quest', 5, $grant));
        $this->assertSame(1, $count);
        $this->assertDatabaseMissing('google_play_purchases', ['token_hash' => 'test-receipt']);
    }

    /** @dataProvider invalidReceipts */
    public function test_rejects_invalid_pending_refunded_and_foreign_receipts(array $overrides): void
    {
        $this->receipt($overrides);
        $this->assertFalse($this->verify());
        $this->assertSame(0, DB::table('google_play_purchases')->count());
    }

    public static function invalidReceipts(): array
    {
        return [
            [['purchaseStateContext' => ['purchaseState' => 'PENDING']]],
            [['purchaseStateContext' => ['purchaseState' => 'CANCELLED']]],
            [['productLineItem' => [['productId' => 'other-sku']]]],
            [['obfuscatedExternalAccountId' => 'another-user']],
            [['obfuscatedExternalProfileId' => str_repeat('a', 32)]],
            [['productLineItem' => [['productOfferDetails' => ['quantity' => 2]]]]],
            [['productLineItem' => [['productOfferDetails' => ['refundableQuantity' => 0]]]]],
            [['productLineItem' => [['productOfferDetails' => ['consumptionState' => 'CONSUMPTION_STATE_CONSUMED']]]]],
            [['testPurchaseContext' => ['fopType' => 'TEST']]],
        ];
    }

    public function test_cannot_use_receipt_for_another_user_or_target(): void
    {
        $this->receipt();
        $this->assertFalse($this->billing->verify('test-receipt', 'quest-sku', 2, 'quest', 5));
        $this->assertFalse($this->billing->verify('test-receipt', 'quest-sku', 1, 'quest', 6));
        $this->assertFalse($this->billing->verify('test-receipt', 'quest-sku', 1, 'hints', 5));
    }

    public function test_consumed_receipt_can_retry_only_after_recorded_fulfillment(): void
    {
        $this->receipt(); $purchase = $this->verify();
        $this->billing->grant($purchase, 1, 'quest', 5, function () {});
        $this->receipt(['productLineItem' => [['productOfferDetails' => ['consumptionState' => 'CONSUMPTION_STATE_CONSUMED']]]]);
        $this->assertIsArray($this->verify());
    }

    public function test_disabled_extra_purchases_cannot_start_a_google_checkout(): void
    {
        DB::table('games')->insert(['user_id' => 1, 'quest_id' => 5]);
        DB::table('quests')->update(['hints_purchase_enabled' => false, 'skips_purchase_enabled' => false]);
        Http::fake();
        foreach (['hints', 'skips'] as $purpose) {
            $this->withToken('test-user-token')->postJson('/api/payments/google/intent', ['purpose' => $purpose, 'target_id' => 5])
                ->assertStatus(403)->assertJsonPath('success', 0);
        }
        $this->assertSame(1, DB::table('google_play_purchase_intents')->count());
        Http::assertNothingSent();
    }

    public function test_disabled_flag_makes_no_google_requests(): void
    {
        config(['google_play.enabled' => false]); Http::fake();
        $this->getJson('/api/payments/status')->assertJsonPath('data.google', false);
        $this->assertFalse($this->verify()); Http::assertNothingSent();
        $this->postJson('/api/payments/google/intent', ['purpose' => 'quest', 'target_id' => 5])->assertStatus(503);
    }

    public function test_api_completes_a_paid_quest_and_retries_without_a_second_grant(): void
    {
        $this->receipt();
        $this->withHeader('Authorization', 'Bearer test-user-token');
        $body = ['purchase_token' => 'test-receipt', 'intent_id' => $this->intent['intent_id']];
        $this->postJson('/api/payments/google/complete', $body)->assertJsonPath('success', 1)->assertJsonPath('purchase_context.purpose', 'quest');
        $this->postJson('/api/payments/google/complete', $body)->assertJsonPath('success', 1);
        $this->assertSame(1, DB::table('user_quests')->count());
        $this->assertSame(1, DB::table('google_play_purchases')->count());
    }

    public function test_api_creates_only_a_valid_purchase_intent(): void
    {
        $this->withHeader('Authorization', 'Bearer test-user-token');
        $this->postJson('/api/payments/google/intent', ['purpose' => 'quest', 'target_id' => 5])
            ->assertJsonPath('success', 1)->assertJsonPath('data.product_id', 'quest-sku');
        $this->postJson('/api/payments/google/intent', ['purpose' => 'other', 'target_id' => 5])->assertStatus(400);
        $this->postJson('/api/payments/google/intent', ['purpose' => 'quest', 'target_id' => 999])->assertStatus(400);
        $this->postJson('/api/payments/google/intent', ['purpose' => 'hints', 'target_id' => 5])->assertStatus(404);
    }

    public function test_failed_google_response_does_not_grant_access(): void
    {
        $this->receipt([], 403);
        $this->assertFalse($this->verify());
        $this->assertSame(0, DB::table('google_play_purchases')->count());
    }

    public function test_guest_cannot_start_a_purchase_bound_only_to_a_temporary_token(): void
    {
        DB::table('users')->where('id', 1)->update(['email' => null]);
        $this->withHeader('Authorization', 'Bearer test-user-token')
            ->postJson('/api/payments/google/intent', ['purpose' => 'quest', 'target_id' => 5])->assertJsonPath('success', 0);
        $this->assertSame(1, DB::table('google_play_purchase_intents')->count());
    }

    public function test_restricted_quests_cannot_be_bought_using_new_or_existing_intents(): void
    {
        config(['quest_access.restricted_ids' => [5], 'quest_access.allowed_user_ids' => [61, 124]]);
        Http::fake();
        $this->withHeader('Authorization', 'Bearer test-user-token');
        foreach (['quest', 'hints', 'skips'] as $purpose) {
            $this->postJson('/api/payments/google/intent', ['purpose' => $purpose, 'target_id' => 5])
                ->assertStatus(404)->assertJsonPath('success', 0);
        }
        $this->postJson('/api/payments/google/complete', [
            'purchase_token' => 'test-receipt', 'intent_id' => $this->intent['intent_id'],
        ])->assertStatus(404)->assertJsonPath('success', 0);
        $this->assertSame(1, DB::table('google_play_purchase_intents')->count());
        $this->assertSame(0, DB::table('user_quests')->count());
        $this->assertSame(0, DB::table('google_play_purchases')->count());
        Http::assertNothingSent();
    }
}
