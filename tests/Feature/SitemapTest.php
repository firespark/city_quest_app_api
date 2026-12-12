<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Quest;
use App\Models\Sight;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'session.driver' => 'array',
            'sitemap.site_url' => 'https://example.test',
            'sitemap.manifest_path' => sys_get_temp_dir() . '/missing-site-manifest-' . uniqid() . '.json',
        ]);
        DB::purge('sqlite');
        Carbon::setTestNow('2026-11-04T12:00:00Z');

        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->nullable();
            $table->boolean('published')->default(false);
            $table->timestamps();
        });
        Schema::create('quests', function (Blueprint $table) {
            $table->softDeletes();
            $table->id();
            $table->unsignedBigInteger('city_id');
            $table->string('slug')->nullable();
            $table->boolean('published')->default(false);
            $table->boolean('coming_soon')->default(false);
            $table->boolean('featured')->default(false);
            $table->timestamps();
        });
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->boolean('published')->default(false);
            $table->timestamps();
        });
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('sights', function (Blueprint $table) {
            $table->softDeletes();
            $table->id();
            $table->unsignedBigInteger('quest_id');
            $table->timestamps();
        });

        DB::table('cities')->insert([
            ['id' => 1, 'slug' => 'city', 'published' => 1, 'created_at' => '2026-10-01 10:00:00', 'updated_at' => '2026-11-01 10:00:00'],
            ['id' => 2, 'slug' => 'hidden-city', 'published' => 0, 'created_at' => null, 'updated_at' => null],
            ['id' => 3, 'slug' => 'auth', 'published' => 1, 'created_at' => null, 'updated_at' => null],
            ['id' => 4, 'slug' => '', 'published' => 1, 'created_at' => null, 'updated_at' => null],
            ['id' => 5, 'slug' => 'INDEX.PHP', 'published' => 1, 'created_at' => null, 'updated_at' => null],
        ]);
        DB::table('quests')->insert([
            ['id' => 1, 'city_id' => 1, 'slug' => 'quest', 'published' => 1, 'coming_soon' => 0, 'updated_at' => '2026-11-02 10:00:00'],
            ['id' => 2, 'city_id' => 1, 'slug' => 'soon', 'published' => 0, 'coming_soon' => 1, 'updated_at' => '2026-11-03 10:00:00'],
            ['id' => 3, 'city_id' => 1, 'slug' => 'draft', 'published' => 0, 'coming_soon' => 0, 'updated_at' => null],
            ['id' => 4, 'city_id' => 2, 'slug' => 'hidden-parent', 'published' => 1, 'coming_soon' => 0, 'updated_at' => null],
            ['id' => 5, 'city_id' => 1, 'slug' => 'city', 'published' => 1, 'coming_soon' => 0, 'updated_at' => null],
            ['id' => 6, 'city_id' => 1, 'slug' => 'кот & дом', 'published' => 1, 'coming_soon' => 0, 'updated_at' => null],
        ]);
        DB::table('pages')->insert([['id' => 1], ['id' => 2]]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    public function test_restricted_test_quests_are_not_in_the_public_sitemap(): void
    {
        config(['quest_access.restricted_ids' => [1], 'quest_access.allowed_user_ids' => [61, 124]]);
        $response = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringNotContainsString('<loc>https://example.test/quest</loc>', $response->getContent());
        $this->assertStringContainsString('<loc>https://example.test/soon</loc>', $response->getContent());
    }

    private function entries(string $xml): array
    {
        $document = simplexml_load_string($xml);
        $this->assertNotFalse($document);
        $document->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $entries = [];
        foreach ($document->xpath('//s:url') as $node) {
            $children = $node->children('http://www.sitemaps.org/schemas/sitemap/0.9');
            $loc = (string) $children->loc;
            $this->assertArrayNotHasKey($loc, $entries, 'Duplicate sitemap URL');
            $entries[$loc] = isset($children->lastmod) ? (string) $children->lastmod : null;
        }
        return $entries;
    }

    public function test_only_public_pages_and_available_announcements_are_listed(): void
    {
        $response = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringContainsString('application/xml', $response->headers->get('Content-Type'));
        $entries = $this->entries($response->getContent());
        foreach (['/', '/about', '/how-play', '/contacts', '/user-agreement', '/privacy-policy', '/city', '/quest', '/soon', '/' . rawurlencode('кот & дом')] as $path) {
            $this->assertArrayHasKey('https://example.test' . $path, $entries);
        }
        foreach (['/profile', '/settings', '/auth', '/password-reset', '/purchase', '/draft', '/hidden-city', '/hidden-parent', '/404', '/INDEX.PHP', '/index.php', '/index.html', '/index.htm'] as $path) {
            $this->assertArrayNotHasKey('https://example.test' . $path, $entries);
        }
        $this->assertNull($entries['https://example.test/about']);
        $this->assertNull($entries['https://example.test/how-play']);
        $this->assertSame('2026-11-03T10:00:00+00:00', $entries['https://example.test/city']);
    }

    public function test_content_changes_and_deletions_are_reflected_without_a_build(): void
    {
        $before = $this->get('/sitemap.xml')->assertOk();
        $this->withHeader('If-None-Match', $before->headers->get('ETag'))->get('/sitemap.xml')->assertStatus(304);
        Quest::findOrFail(1)->update(['slug' => 'new-quest']);
        $updated = $this->get('/sitemap.xml')->assertOk();
        $entries = $this->entries($updated->getContent());
        $this->assertArrayNotHasKey('https://example.test/quest', $entries);
        $this->assertSame('2026-11-04T12:00:00+00:00', $entries['https://example.test/new-quest']);
        $this->assertSame('2026-11-04T12:00:00+00:00', $entries['https://example.test/city']);

        Carbon::setTestNow('2026-11-05T12:00:00Z');
        Quest::findOrFail(1)->delete();
        $entries = $this->entries($this->get('/sitemap.xml')->assertOk()->getContent());
        $this->assertArrayNotHasKey('https://example.test/new-quest', $entries);
        $this->assertSame('2026-11-05T12:00:00+00:00', $entries['https://example.test/city']);
        $this->assertNotEquals($before->headers->get('ETag'), $updated->headers->get('ETag'));
    }

    public function test_sight_changes_update_the_quest_and_city_dates(): void
    {
        Sight::create(['quest_id' => 1]);
        $this->assertSame(Carbon::now()->timestamp, Quest::findOrFail(1)->updated_at->timestamp);
        $this->assertSame(Carbon::now()->timestamp, City::findOrFail(1)->updated_at->timestamp);
    }

    public function test_request_time_does_not_replace_content_dates(): void
    {
        $first = $this->get('/sitemap.xml')->assertOk()->getContent();
        Carbon::setTestNow('2027-01-01T12:00:00Z');
        $this->assertSame($first, $this->get('/sitemap.xml')->assertOk()->getContent());
    }

    public function test_draft_edits_do_not_change_public_city_dates(): void
    {
        $before = City::findOrFail(1)->updated_at->timestamp;
        Quest::findOrFail(3)->update(['slug' => 'edited-draft']);
        $this->assertSame($before, City::findOrFail(1)->updated_at->timestamp);
        Quest::findOrFail(1)->update(['published' => false]);
        $this->assertSame(Carbon::now()->timestamp, City::findOrFail(1)->updated_at->timestamp);
        $entries = $this->entries($this->get('/sitemap.xml')->assertOk()->getContent());
        $this->assertArrayNotHasKey('https://example.test/quest', $entries);
    }

    public function test_robot_file_uses_the_configured_canonical_domain(): void
    {
        $response = $this->get('/robots.txt')->assertOk();
        $this->assertStringContainsString('Sitemap: https://example.test/sitemap.xml', $response->getContent());
        $this->assertStringContainsString('text/plain', $response->headers->get('Content-Type'));
    }

    public function test_manifest_routes_and_source_dates_are_used(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'site-manifest-');
        try {
            file_put_contents($file, json_encode([
                'siteUrl' => 'https://configured.example',
                'reservedPaths' => ['/auth'],
                'pages' => [['key' => 'CONTACTS', 'path' => '/new-contacts', 'lastmod' => '2026-09-01T00:00:00Z']],
            ]));
            config(['sitemap.site_url' => null, 'sitemap.manifest_path' => $file]);
            $entries = $this->entries($this->get('/sitemap.xml')->assertOk()->getContent());
            $this->assertSame('2026-09-01T00:00:00+00:00', $entries['https://configured.example/new-contacts']);
            $this->assertArrayNotHasKey('https://configured.example/contacts', $entries);
        } finally {
            unlink($file);
        }
    }
}
