<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    private const EMAIL = 'recovery@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'mail.default' => 'array',
            'mail.from' => ['address' => 'quest@example.test', 'name' => 'Гагара Квест'],
            'mail.contacts_to' => 'contacts@example.test',
        ]);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email')->nullable();
            $table->string('password');
            $table->string('token')->nullable();
            $table->string('name')->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('logged_in')->default(false);
            $table->timestamps();
        });
        Schema::create('unverified_emails', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->integer('code');
            $table->timestamps();
        });
        DB::table('users')->insert(['email' => self::EMAIL, 'password' => bcrypt('old-password')]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function authRequest(string $action, array $body)
    {
        foreach (app('router')->getRoutes() as $route) $route->controller = null;

        return $this->withToken('recovery-test-session')->postJson('/api/auth/' . $action, $body);
    }

    public function test_reset_sends_the_saved_code_and_consumes_it_after_changing_the_password(): void
    {
        $this->authRequest('sendPasswordReset', ['email' => ' ' . self::EMAIL . ' '])->assertJsonPath('success', 1);
        $code = DB::table('unverified_emails')->where('email', self::EMAIL)->value('code');
        $messages = Mail::mailer()->getSwiftMailer()->getTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertArrayHasKey(self::EMAIL, $messages->first()->getTo());
        $this->assertSame(['quest@example.test' => 'Гагара Квест'], $messages->first()->getFrom());
        $this->assertSame('quest@example.test', $messages->first()->getReturnPath());
        $this->assertStringContainsString((string) $code, $messages->first()->getBody());
        $this->assertStringContainsString('Код действует 40 минут.', $messages->first()->getBody());

        DB::table('unverified_emails')->where('email', self::EMAIL)->update(['created_at' => now()->subMinutes(39)]);
        $this->authRequest('checkCode', ['email' => self::EMAIL, 'code' => (string) $code])->assertJsonPath('success', 1);
        $body = ['email' => self::EMAIL, 'code' => (string) $code, 'password' => 'new-password'];
        $this->authRequest('changePassword', $body)->assertJsonPath('success', 1);
        $this->assertTrue(Hash::check('new-password', DB::table('users')->value('password')));
        $this->assertDatabaseMissing('unverified_emails', ['email' => self::EMAIL]);
        $this->authRequest('changePassword', $body)->assertJsonPath('success', 0);
        $this->authRequest('login', $body)->assertJsonPath('success', 1);
    }

    public function test_transport_failure_is_reported_and_keeps_the_previously_delivered_code(): void
    {
        DB::table('unverified_emails')->insert(['email' => self::EMAIL, 'code' => 3142, 'created_at' => now()]);
        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive('send')->once()->andThrow(new \Swift_TransportException('SMTP failed'));
        Mail::shouldReceive('mailer')->once()->andReturn($mailer);

        $this->authRequest('sendPasswordReset', ['email' => self::EMAIL])
            ->assertJsonPath('success', 0)->assertJsonPath('status', 500)
            ->assertJsonPath('error', 'Не удалось отправить код на почту. Попробуй позже.');
        $this->assertDatabaseCount('unverified_emails', 1);
        $this->assertDatabaseHas('unverified_emails', ['email' => self::EMAIL, 'code' => 3142]);
    }

    public function test_a_rejected_registration_email_does_not_leave_a_working_code(): void
    {
        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive('send')->once();
        $mailer->shouldReceive('failures')->once()->andReturn(['signup@example.test']);
        Mail::shouldReceive('mailer')->once()->andReturn($mailer);

        $this->authRequest('sendCode', ['email' => 'signup@example.test'])
            ->assertJsonPath('success', 0)->assertJsonPath('status', 500);
        $this->assertDatabaseCount('unverified_emails', 0);
    }

    public function test_registration_sends_a_code_that_can_still_create_an_account(): void
    {
        $email = 'signup@example.test';
        $this->authRequest('sendCode', ['email' => $email])->assertJsonPath('success', 1);
        $code = DB::table('unverified_emails')->where('email', $email)->value('code');
        $messages = Mail::mailer()->getSwiftMailer()->getTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertArrayHasKey($email, $messages->first()->getTo());
        $this->assertSame(['quest@example.test' => 'Гагара Квест'], $messages->first()->getFrom());
        $this->assertSame('Код доступа · Гагара Квест', $messages->first()->getSubject());

        $this->authRequest('checkCode', ['email' => $email, 'code' => $code])->assertJsonPath('success', 1);
        $this->assertDatabaseHas('users', ['email' => $email, 'active' => true]);
    }

    public function test_contact_and_both_auth_emails_use_the_same_configured_sender(): void
    {
        $this->postJson('/api/contacts/send', [
            'name' => 'Tester', 'email' => 'test@example.test', 'message' => 'Test message',
        ])->assertJsonPath('success', 1);
        $this->authRequest('sendCode', ['email' => 'signup@example.test'])->assertJsonPath('success', 1);
        $this->authRequest('sendPasswordReset', ['email' => self::EMAIL])->assertJsonPath('success', 1);

        $messages = Mail::mailer()->getSwiftMailer()->getTransport()->messages();
        $this->assertCount(3, $messages);
        foreach ($messages as $message) {
            $this->assertSame(['quest@example.test' => 'Гагара Квест'], $message->getFrom());
            $this->assertSame('quest@example.test', $message->getReturnPath());
        }
        $this->assertSame('text/html', $messages[0]->getContentType());
        $this->assertSame('text/plain', $messages[1]->getContentType());
        $this->assertSame('text/plain', $messages[2]->getContentType());
    }

    public function test_expired_codes_and_blocked_accounts_cannot_reset_a_password(): void
    {
        DB::table('unverified_emails')->insert(['email' => self::EMAIL, 'code' => 3142, 'created_at' => now()->subMinutes(41)]);
        $body = ['email' => self::EMAIL, 'code' => '3142', 'password' => 'new-password'];
        $this->authRequest('checkCode', $body)->assertJsonPath('success', 0);
        $this->authRequest('changePassword', $body)->assertJsonPath('success', 0);

        DB::table('unverified_emails')->update(['created_at' => now()]);
        DB::table('users')->update(['active' => false]);
        $this->authRequest('sendPasswordReset', $body)->assertJsonPath('success', 0);
        $this->authRequest('checkCode', $body)->assertJsonPath('success', 0);
        $this->authRequest('changePassword', $body)->assertJsonPath('success', 0);
        $this->assertFalse((bool) DB::table('users')->value('active'));
        $this->assertTrue(Hash::check('old-password', DB::table('users')->value('password')));
    }
}
