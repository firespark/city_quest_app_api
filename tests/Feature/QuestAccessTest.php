<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\GamesController;
use App\Models\Quest;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class QuestAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'quest_access.restricted_ids' => [999999],
            'quest_access.allowed_user_ids' => [61, 124],
        ]);
        DB::purge('sqlite');
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('token'); $table->boolean('active')->default(true);
            $table->integer('role')->default(0); $table->string('email')->nullable();
            $table->string('vk_id')->nullable(); $table->string('yandex_id')->nullable();
        });
        Schema::create('countries', function (Blueprint $table) { $table->id(); $table->string('title'); });
        Schema::create('cities', function (Blueprint $table) {
            $table->id(); $table->integer('country_id'); $table->string('title'); $table->string('slug');
            $table->boolean('published')->default(true);
        });
        Schema::create('quests', function (Blueprint $table) {
            $table->boolean('tour_enabled')->default(true);
            $table->boolean('hints_purchase_enabled')->default(true);
            $table->boolean('skips_purchase_enabled')->default(true);
            $table->id(); $table->integer('city_id'); $table->string('title'); $table->string('slug');
            $table->integer('order_number')->default(0); $table->boolean('paid')->default(false);
            $table->boolean('published')->default(true); $table->boolean('coming_soon')->default(false);
            $table->boolean('featured')->default(true); $table->boolean('ar')->default(true);
            $table->integer('skips_number')->default(3); $table->integer('hints_number')->default(3);
            foreach (['image', 'content', 'content2', 'start_point', 'end_point', 'finish',
                'coming_soon_banner_icon', 'coming_soon_additional_image', 'coming_soon_gallery'] as $name) $table->text($name)->nullable();
            for ($i = 1; $i <= 3; $i++) {
                $table->text('coming_soon_step_' . $i . '_title')->nullable();
                $table->text('coming_soon_step_' . $i . '_text')->nullable();
            }
        });
        Schema::create('sights', function (Blueprint $table) { $table->id(); $table->integer('quest_id'); });
        Schema::create('modes', function (Blueprint $table) { $table->id(); $table->string('title'); });
        Schema::create('games', function (Blueprint $table) {
            $table->id(); $table->integer('user_id'); $table->integer('quest_id');
            $table->integer('step')->default(0); $table->integer('status')->default(0);
            $table->integer('mode_id')->default(1); $table->integer('format_id')->default(1);
            $table->boolean('finished')->default(false);
            $table->integer('skips_number')->default(3); $table->integer('hints_number')->default(3);
        });
        Schema::create('user_quests', function (Blueprint $table) { $table->integer('user_id'); $table->integer('quest_id'); });
        DB::table('countries')->insert(['id' => 1, 'title' => 'Test country']);
        DB::table('cities')->insert(['id' => 1, 'country_id' => 1, 'title' => 'Test city', 'slug' => 'city']);
        DB::table('modes')->insert(['id' => 1, 'title' => 'Game']);
        DB::table('quests')->insert([
            ['id' => 999999, 'city_id' => 1, 'title' => 'Closed test', 'slug' => 'closed-test'],
            ['id' => 2, 'city_id' => 1, 'title' => 'Public quest', 'slug' => 'public-quest'],
        ]);
        foreach ([7, 61, 124] as $id) {
            DB::table('users')->insert(['id' => $id, 'token' => hash('sha256', 'quest-access-' . $id),
                'role' => $id === 7 ? 1 : 0, 'email' => 'test' . $id . '@example.test']);
            foreach ([999999, 2] as $quest) {
                DB::table('games')->insert(['user_id' => $id, 'quest_id' => $quest]);
                DB::table('user_quests')->insert(['user_id' => $id, 'quest_id' => $quest]);
            }
        }
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function requestAs($userId, string $method, string $path, array $body = [])
    {
        foreach (app('router')->getRoutes() as $route) $route->controller = null;
        return $this->withHeader('Authorization', $userId ? 'Bearer quest-access-' . $userId : '')
            ->json($method, '/api' . $path, $body);
    }

    public function test_city_and_featured_lists_hide_closed_quests_from_guests_and_other_users(): void
    {
        foreach ([null, 7, 61, 124] as $userId) {
            foreach (['/quests/all/1', '/quests/featured'] as $path) {
                $response = $this->requestAs($userId, 'GET', $path)->assertOk()->assertJsonPath('success', 1);
                $ids = array_column($response->json('data'), 'id');
                $this->assertContains(2, $ids);
                $this->assertSame(in_array($userId, [61, 124], true), in_array(999999, $ids));
            }
        }
    }

    public function test_direct_id_and_slug_urls_are_only_available_to_allowed_accounts(): void
    {
        foreach ([null, 7, 61, 124] as $userId) {
            foreach (['/quests/get/999999', '/quests/bySlug/closed-test'] as $path) {
                $response = $this->requestAs($userId, 'GET', $path)->assertOk();
                if (in_array($userId, [61, 124], true)) $response->assertJsonPath('success', 1)->assertJsonPath('data.id', 999999);
                else $response->assertJsonPath('success', 0)->assertJsonPath('status', 404)->assertJsonPath('data', []);
            }
            $this->requestAs($userId, 'GET', '/quests/get/2')->assertJsonPath('success', 1);
        }
    }

    public function test_old_games_and_existing_purchases_do_not_bypass_list_restrictions(): void
    {
        foreach ([false, true] as $finished) {
            DB::table('games')->update(['finished' => $finished]);
            foreach ([7, 61, 124] as $userId) {
                foreach ([$finished ? '/quests/done' : '/quests/opened', '/quests/purchased'] as $path) {
                    $ids = array_column($this->requestAs($userId, 'GET', $path)->assertJsonPath('success', 1)->json('data'), 'id');
                    $this->assertContains(2, $ids);
                    $this->assertSame($userId !== 7, in_array(999999, $ids));
                }
            }
        }
    }

    public function test_all_game_routes_reject_other_users_without_mutating_the_game(): void
    {
        $before = DB::table('games')->get()->toArray();
        foreach ([null, 7] as $userId) {
            foreach (['get', 'next', 'getHint', 'getLevel'] as $action) {
                $path = '/games/' . $action . '/999999' . ($action === 'getLevel' ? '/1' : '');
                $this->requestAs($userId, 'GET', $path)->assertJsonPath('success', 0)->assertJsonPath('status', 404);
            }
            foreach (['checkAnswer', 'getSkip', 'setFormat', 'reset', 'buy-extras'] as $action) {
                $this->requestAs($userId, 'POST', '/games/' . $action . '/999999', [
                    'user_id' => 61, 'email' => 'fireleit@gmail.com', 'format_id' => 2,
                    'quest_answer' => ['word'], 'answer_number' => 2,
                ])->assertJsonPath('success', 0)->assertJsonPath('status', 404);
            }
        }
        $this->assertEquals($before, DB::table('games')->get()->toArray());
        $this->assertSame(3, DB::table('users')->count());
        foreach ([61, 124] as $userId) {
            $this->requestAs($userId, 'GET', '/games/get/999999')->assertJsonPath('success', 1)->assertJsonPath('data.step', 0);
        }
    }

    public function test_disabled_accounts_cannot_access_the_restricted_game(): void
    {
        DB::table('users')->where('id', 61)->update(['active' => false]);
        $this->requestAs(61, 'GET', '/games/get/999999')->assertJsonPath('success', 0)->assertJsonPath('status', 404);
    }

    public function test_purchase_routes_cannot_grant_access_to_a_closed_quest(): void
    {
        Http::fake();
        $this->requestAs(7, 'POST', '/quests/buy', ['quest_id' => 999999, 'store' => 'rustore', 'invoice_id' => 'fake'])
            ->assertStatus(404)->assertJsonPath('success', 0);
        $request = Request::create('/api/games/buy-extras/999999', 'POST', ['type' => 'hints']);
        $request->headers->set('Authorization', 'Bearer quest-access-7');
        $result = app(GamesController::class)->buyExtras($request, 999999);
        $this->assertSame(0, $result['success']);
        $this->assertSame(404, $result['status']);
        Http::assertNothingSent();
        $this->assertSame(6, DB::table('user_quests')->count());
    }

    public function test_visibility_and_play_access_change_with_configuration(): void
    {
        $this->assertFalse(User::find(7)->hasQuestAccess(999999));
        $this->assertTrue(User::find(61)->hasQuestAccess(999999));
        config(['quest_access.allowed_user_ids' => [7]]);
        $this->assertTrue(User::find(7)->hasQuestAccess(999999));
        $this->requestAs(61, 'GET', '/quests/get/999999')->assertJsonPath('status', 404);
        config(['quest_access.restricted_ids' => []]);
        $this->requestAs(null, 'GET', '/quests/get/999999')->assertJsonPath('success', 1);
        $this->assertTrue(Quest::isVisibleToUser(999999));
    }

    public function test_allowlist_does_not_make_paid_quests_free(): void
    {
        DB::table('quests')->where('id', 999999)->update(['paid' => true]);
        DB::table('user_quests')->where('user_id', 61)->delete();
        $this->assertFalse(User::find(61)->hasQuestAccess(999999));
        $this->requestAs(61, 'GET', '/quests/get/999999')->assertJsonPath('success', 1)->assertJsonPath('data.available', false);
    }
}
