<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Quest;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FrontendCacheTest extends TestCase
{
    private $html;
    private $manifest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->html = tempnam(sys_get_temp_dir(), 'react-html-');
        $this->manifest = tempnam(sys_get_temp_dir(), 'react-manifest-');
        file_put_contents($this->html, '<!doctype html><html><body><div id="root"></div></body></html>');
        touch($this->html, strtotime('2026-10-31T10:00:00Z'));
        $pages = config('sitemap.pages');
        foreach ($pages as &$page) $page['lastmod'] = '2026-10-30T10:00:00Z';
        unset($page);
        file_put_contents($this->manifest, json_encode(['siteUrl' => 'https://example.test', 'pages' => $pages]));
        touch($this->manifest, strtotime('2026-10-30T10:00:00Z'));
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'frontend.index_path' => $this->html,
            'sitemap.site_url' => null,
            'sitemap.manifest_path' => $this->manifest,
        ]);
        DB::purge('sqlite');
        Carbon::setTestNow('2026-11-04T12:00:00Z');
        foreach (['cities', 'countries'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('slug')->nullable();
                $table->string('title')->nullable();
                $table->boolean('published')->default(true);
                $table->timestamps();
            });
        }
        Schema::create('quests', function (Blueprint $table) {
            $table->softDeletes();
            $table->id();
            $table->unsignedBigInteger('city_id');
            $table->string('slug');
            $table->boolean('published')->default(true);
            $table->boolean('coming_soon')->default(false);
            $table->boolean('featured')->default(false);
            $table->timestamps();
        });
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->text('content')->nullable();
        });
        DB::table('cities')->insert(['id' => 1, 'slug' => 'city', 'updated_at' => '2026-11-01 10:00:00']);
        DB::table('countries')->insert(['id' => 1, 'slug' => 'country', 'updated_at' => '2026-10-01 10:00:00']);
        DB::table('quests')->insert([
            ['id' => 1, 'city_id' => 1, 'slug' => 'quest', 'updated_at' => '2026-11-02 10:00:00', 'published' => true, 'coming_soon' => false],
            ['id' => 2, 'city_id' => 1, 'slug' => 'soon', 'updated_at' => '2026-11-03 10:00:00', 'published' => false, 'coming_soon' => true],
            ['id' => 3, 'city_id' => 1, 'slug' => 'draft', 'updated_at' => null, 'published' => false, 'coming_soon' => false],
        ]);
        DB::table('pages')->insert([['id' => 1, 'content' => 'About'], ['id' => 2, 'content' => 'Rules']]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::disconnect('sqlite');
        unlink($this->html);
        unlink($this->manifest);
        parent::tearDown();
    }

    public function test_public_html_supports_get_and_head_conditional_requests(): void
    {
        foreach (['/', '/contacts', '/user-agreement', '/privacy-policy', '/city', '/quest', '/soon'] as $path) {
            $first = $this->get($path)->assertOk()->assertSee('id="root"', false);
            $date = $first->headers->get('Last-Modified');
            $this->assertNotNull($date, $path);
            $this->assertStringEndsWith('GMT', $date);
            $this->assertStringContainsString('public', $first->headers->get('Cache-Control'));
            $this->assertFalse($first->headers->has('Set-Cookie'));
            $this->assertSame('', $this->withHeader('If-Modified-Since', $date)->get($path)->assertStatus(304)->getContent());
            $this->assertSame('', $this->call('HEAD', $path, [], [], [], ['HTTP_IF_MODIFIED_SINCE' => $date])->assertStatus(304)->getContent());
            $this->withHeader('If-Modified-Since', 'invalid date')->get($path)->assertOk();
            $this->withHeader('If-Modified-Since', 'Wed, 01 Jan 2020 00:00:00 GMT')->get($path)->assertOk();
            $this->flushHeaders();
        }
        $this->assertSame('Mon, 02 Nov 2026 10:00:00 GMT', $this->get('/quest')->headers->get('Last-Modified'));
    }

    public function test_cms_edits_deletions_and_unpublishing_invalidate_previous_dates(): void
    {
        $before = $this->get('/quest')->assertOk();
        $cityBefore = $this->get('/city')->assertOk();
        $contactsBefore = $this->get('/contacts')->assertOk();
        Quest::findOrFail(1)->update(['featured' => true]);
        $updated = $this->withHeader('If-Modified-Since', $before->headers->get('Last-Modified'))->get('/quest')->assertOk();
        $this->assertSame('Wed, 04 Nov 2026 12:00:00 GMT', $updated->headers->get('Last-Modified'));
        $this->assertNotSame($before->headers->get('ETag'), $updated->headers->get('ETag'));
        Quest::findOrFail(1)->delete();
        $this->withHeader('If-Modified-Since', $cityBefore->headers->get('Last-Modified'))->get('/city')->assertOk();
        $this->get('/quest')->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
        City::findOrFail(1)->update(['published' => false]);
        $this->withHeader('If-Modified-Since', $contactsBefore->headers->get('Last-Modified'))->get('/contacts')->assertOk();
    }

    public function test_undated_cms_content_uses_etags_without_inventing_last_modified(): void
    {
        foreach (['/about' => 1, '/how-play' => 2] as $path => $id) {
            $first = $this->get($path)->assertOk();
            $this->assertNull($first->headers->get('Last-Modified'));
            $this->withHeader('If-Modified-Since', 'Tue, 01 Jan 2030 00:00:00 GMT')->get($path)->assertOk();
            $this->assertSame('', $this->withHeader('If-None-Match', $first->headers->get('ETag'))->get($path)->assertStatus(304)->getContent());
            DB::table('pages')->where('id', $id)->update(['content' => 'Updated text']);
            $changed = $this->get($path)->assertOk();
            $this->assertNotSame($first->headers->get('ETag'), $changed->headers->get('ETag'));
            $this->flushHeaders();
        }
    }

    public function test_etags_take_precedence_over_dates_and_build_changes_invalidate_both(): void
    {
        $first = $this->get('/quest')->assertOk();
        $this->withHeaders(['If-None-Match' => '"other"', 'If-Modified-Since' => 'Tue, 01 Jan 2030 00:00:00 GMT'])
            ->get('/quest')->assertOk();
        $this->assertSame('', $this->withHeaders(['If-None-Match' => $first->headers->get('ETag'), 'If-Modified-Since' => 'Wed, 01 Jan 2020 00:00:00 GMT'])
            ->get('/quest')->assertStatus(304)->getContent());
        file_put_contents($this->html, '<!doctype html><html><body>New build<div id="root"></div></body></html>');
        touch($this->html, strtotime('2026-11-04T11:00:00Z'));
        clearstatcache(true, $this->html);
        $this->withHeader('If-Modified-Since', $first->headers->get('Last-Modified'))->get('/quest')->assertOk();
    }

    public function test_private_pages_previews_errors_and_api_are_not_conditionally_cached(): void
    {
        $this->withHeaders(['If-None-Match' => '*', 'If-Modified-Since' => 'Tue, 01 Jan 2030 00:00:00 GMT']);
        foreach (['/profile', '/settings', '/auth', '/password-reset', '/purchase?quest=quest', '/draft'] as $path) {
            $response = $this->get($path)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
            $this->assertNull($response->headers->get('Last-Modified'));
            $this->assertNull($response->headers->get('ETag'));
        }
        $this->get('/not-a-page')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex');
        $this->getJson('/api/not-an-endpoint')->assertNotFound()->assertDontSee('id="root"', false);
        $this->get('/admin/not-a-page')->assertNotFound()->assertDontSee('id="root"', false);
        config(['frontend.index_path' => $this->html . '.missing']);
        $this->get('/contacts')->assertNotFound();
    }

    public function test_bad_future_timestamps_do_not_generate_future_http_dates(): void
    {
        DB::table('cities')->where('id', 1)->update(['updated_at' => '2040-01-01 00:00:00']);
        $response = $this->withHeader('If-Modified-Since', 'Tue, 01 Jan 2030 00:00:00 GMT')->get('/city')->assertOk();
        $this->assertNull($response->headers->get('Last-Modified'));
        $this->assertNotNull($response->headers->get('ETag'));
    }

    private function installOpenGraph(): void
    {
        $meta = function ($title, $robots = 'index, follow') {
            return ['title' => $title, 'description' => 'Описание страницы', 'robots' => $robots];
        };
        $manifest = json_decode(file_get_contents($this->manifest), true);
        $manifest['openGraph'] = [
            'siteName' => 'Гагара Тур', 'type' => 'website', 'locale' => 'ru_RU',
            'image' => ['url' => '/share.png', 'alt' => 'Гагара Тур', 'width' => 1200, 'height' => 630, 'type' => 'image/png'],
        ];
        $manifest['routes'] = [
            ['key' => 'HOME', 'path' => '/', 'meta' => $meta('Главная | Гагара Тур')],
            ['key' => 'CONTACTS', 'path' => '/contacts', 'meta' => $meta('Контакты')],
            ['key' => 'PROFILE', 'path' => '/profile', 'meta' => $meta('Профиль', 'noindex, nofollow')],
            ['key' => 'PURCHASE', 'path' => '/purchase', 'meta' => $meta('Покупка квеста', 'noindex, nofollow')],
            ['key' => 'SLUG', 'path' => '/:slug', 'meta' => $meta('Гагара Тур', 'noindex, nofollow')],
            ['key' => 'NOT_FOUND', 'path' => '*', 'meta' => $meta('Страница не найдена', 'noindex, nofollow')],
        ];
        file_put_contents($this->manifest, json_encode($manifest));
        touch($this->manifest, strtotime('2026-10-30T10:00:00Z'));
        file_put_contents($this->html, '<!doctype html><html lang="ru"><head><meta charset="utf-8">'
            . '<!-- page-meta:start --><title>Build title</title><!-- page-meta:end -->'
            . '</head><body><div id="root"></div></body></html>');
        touch($this->html, strtotime('2026-10-31T10:00:00Z'));
        Schema::table('cities', function (Blueprint $table) {
            $table->text('content')->nullable();
            $table->string('image')->nullable();
        });
        Schema::table('quests', function (Blueprint $table) {
            $table->string('title')->nullable();
            $table->text('content')->nullable();
            $table->string('image')->nullable();
        });
        DB::table('cities')->where('id', 1)->update(['title' => 'Тестовый город', 'content' => '<p>Описание&nbsp;города</p>', 'image' => '/city.jpg']);
        DB::table('quests')->where('id', 1)->update(['title' => 'Квест & "Открытия"', 'content' => '<p>Прогулка &amp; открытия</p>', 'image' => '/quest.webp']);
        DB::table('quests')->where('id', 2)->update(['title' => 'Скоро', 'image' => '/soon.webp']);
        DB::table('quests')->where('id', 3)->update(['title' => 'Секретный черновик', 'content' => 'Секретное описание', 'image' => '/secret.webp']);
    }

    private function readMetadata($response): array
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($response->getContent(), LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $result = [];
        foreach ($document->getElementsByTagName('meta') as $tag) {
            $key = $tag->getAttribute('property') ?: $tag->getAttribute('name');
            if (!$key) continue;
            $this->assertArrayNotHasKey($key, $result, 'Duplicate meta tag');
            $result[$key] = $tag->getAttribute('content');
        }
        $this->assertCount(1, $document->getElementsByTagName('title'));
        $result['title'] = $document->getElementsByTagName('title')->item(0)->textContent;
        $links = (new \DOMXPath($document))->query('//link[@rel="canonical"]');
        $this->assertLessThanOrEqual(1, $links->length);
        $result['canonical'] = $links->length ? $links->item(0)->getAttribute('href') : null;
        return $result;
    }

    public function test_open_graph_is_in_the_raw_html_without_javascript(): void
    {
        $this->installOpenGraph();
        foreach (['/', '/contacts', '/city', '/quest', '/soon'] as $path) {
            $head = $this->readMetadata($this->get($path)->assertOk());
            $this->assertSame('https://example.test' . $path, $head['og:url']);
            $this->assertSame($head['og:url'], $head['canonical']);
            $this->assertSame('website', $head['og:type']);
            $this->assertSame('ru_RU', $head['og:locale']);
            $this->assertNotEmpty($head['og:description']);
            $this->assertNotEmpty($head['og:image:alt']);
            $this->assertSame($head['og:image'], $head['twitter:image']);
        }
        $city = $this->readMetadata($this->get('/city'));
        $this->assertSame('Описание города', $city['og:description']);
        $this->assertSame('https://example.test/img/city.jpg', $city['og:image']);
        $quest = $this->readMetadata($this->get('/quest'));
        $this->assertSame('Квест & "Открытия" | Гагара Тур', $quest['og:title']);
        $this->assertSame('Прогулка & открытия', $quest['og:description']);
        $this->assertArrayNotHasKey('og:image:width', $quest);
        $this->assertArrayNotHasKey('og:image:height', $quest);
        $this->assertSame('Главная | Гагара Тур', $this->readMetadata($this->get('/'))['title']);
    }

    public function test_open_graph_escapes_content_and_does_not_expose_drafts(): void
    {
        $this->installOpenGraph();
        DB::table('quests')->where('id', 1)->update(['title' => '"><script>alert(1)</script>']);
        $response = $this->get('/quest')->assertOk();
        $this->assertStringNotContainsString('<script>', $response->getContent());
        $this->assertStringContainsString('&lt;script&gt;', $response->getContent());
        foreach (['/draft', '/profile', '/purchase', '/missing'] as $path) {
            $response = $this->get($path)->assertStatus($path === '/missing' ? 404 : 200);
            $this->assertStringNotContainsString('Секретный черновик', $response->getContent());
            $this->assertStringNotContainsString('/secret.webp', $response->getContent());
            $head = $this->readMetadata($response);
            $this->assertSame('noindex, nofollow', $head['robots']);
            $this->assertNull($head['canonical']);
        }
    }

    public function test_open_graph_changes_invalidate_http_validators(): void
    {
        $this->installOpenGraph();
        $before = $this->get('/quest')->assertOk();
        Quest::findOrFail(1)->update(['title' => 'Новое название']);
        $updated = $this->withHeader('If-None-Match', $before->headers->get('ETag'))->get('/quest')->assertOk();
        $this->assertSame('Новое название | Гагара Тур', $this->readMetadata($updated)['og:title']);
        $this->assertNotSame($before->headers->get('ETag'), $updated->headers->get('ETag'));
        $this->flushHeaders();
        $contacts = $this->get('/contacts')->assertOk();
        $manifest = json_decode(file_get_contents($this->manifest), true);
        $manifest['routes'][1]['meta']['openGraph']['title'] = 'Новая карточка контактов';
        file_put_contents($this->manifest, json_encode($manifest));
        Carbon::setTestNow('2026-11-04T12:01:00Z');
        touch($this->manifest, strtotime('2026-11-04T12:01:00Z'));
        clearstatcache(true, $this->manifest);
        $response = $this->withHeader('If-Modified-Since', $contacts->headers->get('Last-Modified'))->get('/contacts')->assertOk();
        $this->assertSame('Новая карточка контактов', $this->readMetadata($response)['og:title']);
    }
}
