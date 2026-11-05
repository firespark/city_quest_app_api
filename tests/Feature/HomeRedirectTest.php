<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class HomeRedirectTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'sitemap.site_url' => 'https://example.test',
            'sitemap.manifest_path' => sys_get_temp_dir() . '/missing-site-' . uniqid() . '.json',
            'session.driver' => 'array',
        ]);
    }

    public function test_home_aliases_redirect_to_the_configured_root(): void
    {
        foreach (['/index.php', '/index.php/', '/index.html', '/index.htm', '/INDEX.HTML/', '/%69ndex.php'] as $path) {
            $this->get($path)->assertStatus(301)->assertRedirect('https://example.test/');
            $this->call('HEAD', $path)->assertStatus(301)->assertRedirect('https://example.test/');
        }
    }

    public function test_query_parameters_are_preserved_without_http_downgrade(): void
    {
        $query = 'utm_source=test&value=a%2Bb&value=second';
        $this->get('/index.php/?' . $query)->assertStatus(301)
            ->assertRedirect('https://example.test/?' . $query);
    }

    public function test_other_requests_and_internal_front_controller_dispatch_are_unchanged(): void
    {
        Route::get('/api/home-redirect-test', function (Request $request) {
            return response($request->header('Authorization'));
        });
        $this->withHeader('Authorization', 'Bearer test-token')->get('/api/home-redirect-test')
            ->assertOk()->assertSee('Bearer test-token');
        $this->get('/index.php/api/home-redirect-test')->assertStatus(404);
        $this->post('/index.php')->assertStatus(404);
    }
}
