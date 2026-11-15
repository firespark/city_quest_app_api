<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'session.driver' => 'array',
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
    }

    public function test_authenticated_admin_login_redirects_to_the_dashboard(): void
    {
        $admin = new User;
        $admin->setRawAttributes(['id' => 61, 'role' => 1, 'email' => 'admin@example.test']);
        $this->actingAs($admin)->get('/admin_login')->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertViewIs('admin.dashboard');
    }

    public function test_guests_still_see_the_login_form(): void
    {
        $this->get('/admin_login')->assertOk()->assertViewIs('auth.login');
    }

    public function test_an_authenticated_regular_user_is_not_granted_admin_access(): void
    {
        $user = new User;
        $user->setRawAttributes(['id' => 124, 'role' => 0]);
        $this->actingAs($user)->get('/admin')->assertNotFound();
    }
}
