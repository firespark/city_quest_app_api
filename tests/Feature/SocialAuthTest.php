<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SocialAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'social.google_web_client_id' => 'web.google.test',
            'social.google_app_web_client_id' => null,
            'social.google_presenter_id' => 'android.google.test',
            'social.vk_client_id' => '111', 'social.vk_web_client_id' => '222',
            'social.yandex_client_id' => 'native-yandex', 'social.yandex_web_client_id' => 'web-yandex',
        ]);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('token')->nullable();
            $table->string('vk_id')->nullable();
            $table->string('yandex_id')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('logged_in')->default(false);
            $table->timestamps();
        });
    }

    private function google(array $overrides = []): void
    {
        Http::fake(['https://oauth2.googleapis.com/tokeninfo*' => Http::response(array_merge([
            'aud' => 'web.google.test', 'azp' => 'web.google.test', 'iss' => 'https://accounts.google.com',
            'exp' => time() + 3600, 'email_verified' => 'true', 'email' => 'visitor@example.test',
            'sub' => '123456', 'name' => 'Посетитель',
        ], $overrides))]);
    }

    private function login(string $provider, array $body)
    {
        // Each production HTTP request constructs a fresh response/controller.
        foreach (app('router')->getRoutes() as $route) $route->controller = null;
        return $this->withHeader('Authorization', 'Bearer browser-token')->postJson('/api/auth/login' . $provider, $body);
    }

    public function test_google_web_and_native_presenters_use_the_same_account(): void
    {
        $this->google();
        $this->login('Google', ['idToken' => 'signed-test-token'])->assertJsonPath('success', 1);
        $id = DB::table('users')->value('id');
        $this->assertDatabaseHas('users', ['id' => $id, 'email' => 'visitor@example.test', 'logged_in' => 1]);
        $this->getJson('/api/users/get')->assertJsonPath('success', 1)->assertJsonPath('data.email', 'visitor@example.test');

        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->google(['azp' => 'android.google.test']);
        $this->login('Google', ['idToken' => 'native-test-token'])->assertJsonPath('success', 1);
        $this->assertSame(1, DB::table('users')->count());
        $this->assertSame($id, DB::table('users')->value('id'));
    }

    public function test_separate_app_web_client_and_browser_client_use_the_same_account(): void
    {
        config(['social.google_app_web_client_id' => 'app-web.google.test']);
        $this->google();
        $this->login('Google', ['idToken' => 'browser-token'])->assertJsonPath('success', 1);
        $id = DB::table('users')->value('id');

        foreach (['app-web.google.test', 'android.google.test'] as $presenter) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            $this->google(['aud' => 'app-web.google.test', 'azp' => $presenter]);
            $this->login('Google', ['idToken' => 'app-token'])->assertJsonPath('success', 1);
            $this->assertSame(1, DB::table('users')->count());
            $this->assertSame($id, DB::table('users')->value('id'));
        }
    }

    /** @dataProvider invalidSeparateAppClaims */
    public function test_separate_app_client_rejects_foreign_audiences_and_presenters(array $claims): void
    {
        config(['social.google_app_web_client_id' => 'app-web.google.test']);
        $this->google($claims);
        $this->login('Google', ['idToken' => 'untrusted-token'])->assertJsonPath('success', 0);
        $this->assertSame(0, DB::table('users')->count());
    }

    public function invalidSeparateAppClaims(): array
    {
        return [
            [['aud' => 'foreign.google', 'azp' => 'android.google.test']],
            [['aud' => 'app-web.google.test', 'azp' => 'foreign.google']],
            [['aud' => 'app-web.google.test', 'azp' => 'web.google.test']],
            [['aud' => 'web.google.test', 'azp' => 'app-web.google.test']],
        ];
    }

    /** @dataProvider invalidGoogleClaims */
    public function test_google_rejects_untrusted_claims(array $claims): void
    {
        $this->google($claims);
        $this->login('Google', ['idToken' => 'bad-token'])->assertJsonPath('success', 0)->assertJsonPath('status', 401);
        $this->assertSame(0, DB::table('users')->count());
    }

    public function invalidGoogleClaims(): array
    {
        return [
            [['aud' => 'foreign.google']], [['azp' => 'foreign.google']], [['iss' => 'https://attacker.test']],
            [['exp' => 1]], [['email_verified' => 'false']], [['sub' => '']], [['email' => 'not-an-email']],
        ];
    }

    public function test_google_does_not_login_without_a_bearer_or_reactivate_a_blocked_user(): void
    {
        $this->google();
        $this->postJson('/api/auth/loginGoogle', ['idToken' => 'token'])->assertJsonPath('success', 0);
        Http::assertNothingSent();
        DB::table('users')->insert(['email' => 'visitor@example.test', 'active' => 0]);
        $this->login('Google', ['idToken' => 'token'])->assertJsonPath('success', 0);
        $this->assertSame(1, DB::table('users')->count());
        $this->assertDatabaseHas('users', ['email' => 'visitor@example.test', 'active' => 0]);
    }

    public function test_switching_google_accounts_preserves_the_previous_social_account(): void
    {
        $this->google();
        $previous = DB::table('users')->insertGetId(['vk_id' => '99', 'token' => hash('sha256', 'browser-token'), 'logged_in' => 1]);
        $target = DB::table('users')->insertGetId(['email' => 'visitor@example.test']);
        $this->login('Google', ['idToken' => 'token'])->assertJsonPath('success', 1);
        $this->assertDatabaseHas('users', ['id' => $previous, 'vk_id' => '99', 'logged_in' => 0]);
        $this->assertDatabaseHas('users', ['id' => $target, 'token' => hash('sha256', 'browser-token')]);
        $this->assertSame(1, DB::table('users')->where('token', hash('sha256', 'browser-token'))->count());
    }

    public function test_vk_web_login_and_native_login_use_the_configured_client(): void
    {
        Http::fake(['https://id.vk.ru/oauth2/user_info*' => Http::response(['user' => ['user_id' => '123', 'first_name' => 'Имя', 'last_name' => 'Фамилия']])]);
        $this->login('Vk', ['accessToken' => 'vk-token', 'clientId' => '222'])->assertJsonPath('success', 1);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'client_id=222') && $request['access_token'] === 'vk-token');
        $this->assertDatabaseHas('users', ['vk_id' => '123', 'logged_in' => 1]);
        $this->login('Vk', ['accessToken' => 'native-token'])->assertJsonPath('success', 1);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'client_id=111'));
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_yandex_checks_the_client_of_the_validated_token(): void
    {
        Http::fake(['https://login.yandex.ru/info*' => Http::response(['id' => '456', 'client_id' => 'web-yandex', 'display_name' => 'Имя'])]);
        $this->login('Yandex', ['accessToken' => 'yandex-token', 'clientId' => 'web-yandex'])->assertJsonPath('success', 1);
        $this->assertDatabaseHas('users', ['yandex_id' => '456', 'logged_in' => 1]);
        $this->login('Yandex', ['accessToken' => 'other', 'clientId' => 'native-yandex'])->assertJsonPath('success', 0);
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_foreign_client_and_malformed_token_are_rejected_before_contacting_a_provider(): void
    {
        Http::fake();
        $this->login('Vk', ['accessToken' => 'token', 'clientId' => 'attacker'])->assertJsonPath('success', 0);
        $this->login('Yandex', ['accessToken' => ['bad'], 'clientId' => 'web-yandex'])->assertJsonPath('success', 0);
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('users')->count());
    }

    public function test_google_web_access_token_requires_matching_client_and_verified_profile(): void
    {
        config(['social.google_app_web_client_id' => 'app-web.google.test']);
        Http::fake([
            'https://www.googleapis.com/oauth2/v2/tokeninfo*' => Http::response([
                'audience' => 'web.google.test', 'issued_to' => 'web.google.test', 'expires_in' => 3600,
                'user_id' => '123', 'email' => 'visitor@example.test', 'verified_email' => true,
            ]),
            'https://www.googleapis.com/oauth2/v2/userinfo' => Http::response([
                'id' => '123', 'email' => 'visitor@example.test', 'verified_email' => true, 'name' => 'Посетитель',
            ]),
        ]);
        $this->login('Google', ['accessToken' => 'browser-google-token'])->assertJsonPath('success', 1);
        $this->assertDatabaseHas('users', ['email' => 'visitor@example.test', 'logged_in' => 1]);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/tokeninfo?access_token=browser-google-token') && $request->method() === 'POST');
        Http::assertSent(fn ($request) => str_contains($request->url(), '/userinfo') && $request->hasHeader('Authorization', 'Bearer browser-google-token'));
    }

    /** @dataProvider invalidGoogleAccessClaims */
    public function test_google_web_access_token_rejects_untrusted_clients_and_profiles(array $info, array $profile): void
    {
        Http::fake([
            'https://www.googleapis.com/oauth2/v2/tokeninfo*' => Http::response(array_merge([
                'audience' => 'web.google.test', 'issued_to' => 'web.google.test', 'expires_in' => 3600,
                'user_id' => '123', 'email' => 'visitor@example.test', 'verified_email' => true,
            ], $info)),
            'https://www.googleapis.com/oauth2/v2/userinfo' => Http::response(array_merge([
                'id' => '123', 'email' => 'visitor@example.test', 'verified_email' => true,
            ], $profile)),
        ]);
        $this->login('Google', ['accessToken' => 'untrusted-token'])->assertJsonPath('success', 0);
        $this->assertSame(0, DB::table('users')->count());
    }

    public function invalidGoogleAccessClaims(): array
    {
        return [
            [['audience' => 'other-app'], []], [['issued_to' => 'other-app'], []], [['expires_in' => 0], []],
            [['verified_email' => false], []], [[], ['id' => 'other-user']], [[], ['verified_email' => false]],
            [[], ['email' => 'other@example.test']],
        ];
    }
}
