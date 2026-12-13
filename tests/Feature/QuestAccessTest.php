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
            $table->string('name')->nullable(); $table->boolean('notes')->default(false);
            $table->timestamps();
        });
        Schema::create('countries', function (Blueprint $table) { $table->id(); $table->string('title'); });
        Schema::create('cities', function (Blueprint $table) {
            $table->id(); $table->integer('country_id'); $table->string('title'); $table->string('slug');
            $table->boolean('published')->default(true);
            $table->timestamps();
        });
        Schema::create('quests', function (Blueprint $table) {
            $table->softDeletes();
            $table->timestamps();
            $table->text('finish_question')->nullable();
            $table->string('finish_answer')->nullable();
            $table->boolean('tour_enabled')->default(true);
            $table->boolean('hints_purchase_enabled')->default(true);
            $table->boolean('skips_purchase_enabled')->default(true);
            $table->id(); $table->integer('city_id'); $table->string('title'); $table->string('slug');
            $table->integer('order_number')->default(0); $table->boolean('paid')->default(false);
            $table->boolean('published')->default(true); $table->boolean('coming_soon')->default(false);
            $table->boolean('featured')->default(true);
            $table->integer('skips_number')->default(3); $table->integer('hints_number')->default(3);
            foreach (['image', 'content', 'content2', 'start_point', 'end_point', 'finish',
                'coming_soon_banner_icon', 'coming_soon_additional_image', 'coming_soon_gallery'] as $name) $table->text($name)->nullable();
            for ($i = 1; $i <= 3; $i++) {
                $table->text('coming_soon_step_' . $i . '_title')->nullable();
                $table->text('coming_soon_step_' . $i . '_text')->nullable();
            }
        });
        Schema::create('sights', function (Blueprint $table) { $table->softDeletes(); $table->id(); $table->integer('quest_id'); });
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

    public function test_admin_can_trash_and_restore_a_quest_with_existing_purchases_and_games(): void
    {
        $this->requestAs(7, 'GET', '/quests/get/2')->assertJsonPath('success', 1);

        $this->actingAs(User::find(7))->delete('/admin/quests/2')->assertRedirect(route('admin.quests.index'));
        $this->assertSoftDeleted('quests', ['id' => 2]);
        $this->get('/admin/quests/trash')->assertOk()->assertSee('Public quest');
        $this->get('/admin/quests/2/edit')->assertNotFound();
        $this->requestAs(7, 'GET', '/quests/get/2')->assertJsonPath('success', 0);
        $this->requestAs(7, 'GET', '/games/get/2')->assertJsonPath('status', 404);
        $this->assertDatabaseHas('user_quests', ['quest_id' => 2, 'user_id' => 7]);
        $this->assertDatabaseHas('games', ['quest_id' => 2, 'user_id' => 7]);

        $this->patch('/admin/quests/2/restore')->assertRedirect(route('admin.quests.trash'));
        $this->assertDatabaseHas('quests', ['id' => 2, 'deleted_at' => null, 'published' => true]);
        $this->requestAs(7, 'GET', '/quests/get/2')->assertJsonPath('success', 1);
    }

    public function test_manual_purchase_grants_access_to_the_selected_vk_profile_without_email(): void
    {
        DB::table('quests')->where('id', 2)->update(['paid' => true]);
        DB::table('users')->where('id', 61)->update(['email' => null, 'vk_id' => '12345', 'name' => 'VK buyer']);
        DB::table('user_quests')->where('user_id', 61)->where('quest_id', 2)->delete();

        $this->requestAs(61, 'GET', '/users/get')
            ->assertJsonPath('success', 1)->assertJsonPath('data.id', 61)->assertJsonPath('data.email', null);
        $this->requestAs(61, 'GET', '/quests/bySlug/public-quest')
            ->assertJsonPath('data.is_auth', true)->assertJsonPath('data.available', false);

        $grant = route('admin.users.grantQuest', 61);
        $this->actingAs(User::find(61))->post($grant, ['quest_id' => 2])->assertNotFound();
        $this->assertDatabaseMissing('user_quests', ['user_id' => 61, 'quest_id' => 2]);

        $this->actingAs(User::find(7))->get(route('admin.users.index', ['profile_id' => 61]))
            ->assertOk()->assertSee('VK buyer')->assertDontSee('test124@example.test');
        $this->get(route('admin.users.edit', 61))->assertOk()->assertSee('Выдать доступ');
        $this->post($grant, ['quest_id' => 999999])->assertSessionHasErrors('quest_id');
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->post($grant, ['quest_id' => 2])->assertRedirect(route('admin.users.edit', 61))
                ->assertSessionHas('success', 'Доступ к квесту открыт.');
        }

        $this->assertDatabaseHas('user_quests', ['user_id' => 61, 'quest_id' => 999999]);
        $this->assertSame(1, DB::table('user_quests')->where('user_id', 61)->where('quest_id', 2)->count());
        $this->requestAs(61, 'GET', '/quests/bySlug/public-quest')->assertJsonPath('data.available', true);
        $this->assertContains(2, array_column($this->requestAs(61, 'GET', '/quests/purchased')->json('data'), 'id'));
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

    public function test_admin_lists_only_paid_quests_and_preserves_hidden_access_records(): void
    {
        DB::table('quests')->where('id', 2)->update(['paid' => true]);
        DB::table('quests')->insert(['id' => 53, 'city_id' => 1, 'title' => 'Парк Мзиури', 'slug' => 'tbilisi-trip1']);
        DB::table('user_quests')->insert(['user_id' => 61, 'quest_id' => 53]);
        $this->actingAs(User::find(7))->get(route('admin.users.index', ['profile_id' => 61]))
            ->assertOk()->assertSee('Public quest')->assertDontSee('Парк Мзиури');
        $url = route('admin.users.edit', 61);
        $this->get($url)->assertOk()->assertSee('Public quest')->assertDontSee('Парк Мзиури');
        $purchased = $this->requestAs(61, 'GET', '/quests/purchased')->assertJsonPath('success', 1);
        $this->assertSame([2], array_column($purchased->json('data'), 'id'));

        $this->put(route('admin.users.update', 61), [
            'name' => 'Test user', 'role' => 0, 'quests' => [53],
        ])->assertSessionHasErrors('quests.0');

        $this->put(route('admin.users.update', 61), [
            'name' => 'Test user', 'role' => 0,
        ])->assertRedirect($url);
        $this->assertDatabaseMissing('user_quests', ['user_id' => 61, 'quest_id' => 2]);
        $this->assertDatabaseHas('user_quests', ['user_id' => 61, 'quest_id' => 53]);
    }

    public function test_profile_name_is_trimmed_and_rejects_names_over_sixty_characters(): void
    {
        $name = str_repeat('я', 60);
        $this->requestAs(61, 'POST', '/users/saveName', ['name' => " $name "])
            ->assertJsonPath('success', 1);
        $this->requestAs(61, 'POST', '/users/saveName', ['name' => $name . 'я'])
            ->assertJsonPath('status', 422);
        $this->assertDatabaseHas('users', ['id' => 61, 'name' => $name]);
    }

    public function test_old_games_and_existing_purchases_do_not_bypass_list_restrictions(): void
    {
        DB::table('quests')->update(['paid' => true]);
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
            foreach (['next', 'checkAnswer', 'getSkip', 'setFormat', 'reset', 'buy-extras'] as $action) {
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

    public function test_admin_always_requires_both_finish_fields_including_announcements(): void
    {
        $controller = new \App\Http\Controllers\Admin\QuestsController;
        $rules = (new \ReflectionMethod($controller, 'questRules'))->invoke($controller);
        $base = ['title' => 'New quest', 'slug' => 'new-quest'];

        $enabled = validator($base, $rules);
        $this->assertTrue($enabled->errors()->has('finish_question'));
        $this->assertTrue($enabled->errors()->has('finish_answer'));

        $announcement = validator($base + ['finish_question' => 'Загадка', 'finish_answer' => 'Ответ',
            'coming_soon' => '1', 'coming_soon_step_1_title' => 'Первые шаги'], $rules)->validate();
        $this->assertSame('Первые шаги', $announcement['coming_soon_step_1_title']);

        $finish = validator($base + ['finish_question' => 'Загадка',
            'finish_answer' => 'Ответ', 'coming_soon' => '0', 'coming_soon_step_1_title' => 'Скрыто'], $rules)->validate();
        $this->assertSame('Ответ', $finish['finish_answer']);
        $this->assertArrayNotHasKey('coming_soon_step_1_title', $finish);
    }

    public function test_admin_form_has_independent_finish_and_announcement_fieldsets(): void
    {
        $quest = new Quest(['finish_question' => 'Загадка',
            'finish_answer' => 'Ответ', 'coming_soon' => false]);
        $html = view('admin.quests.partials.fields', ['quest' => $quest, 'cities' => []])->render();
        $this->assertStringNotContainsString('name="finish_question_enabled"', $html);
        $this->assertStringNotContainsString('name="ar"', $html);
        $this->assertStringContainsString('name="finish_question"', $html);
        $this->assertMatchesRegularExpression('/<fieldset id="comingSoonFields"\s+hidden disabled\s*>/', $html);
        $this->assertArrayNotHasKey('finish_answer', $quest->toArray());
    }

    public function test_allowlist_does_not_make_paid_quests_free(): void
    {
        DB::table('quests')->where('id', 999999)->update(['paid' => true]);
        DB::table('user_quests')->where('user_id', 61)->delete();
        $this->assertFalse(User::find(61)->hasQuestAccess(999999));
        $this->requestAs(61, 'GET', '/quests/get/999999')->assertJsonPath('success', 1)->assertJsonPath('data.available', false);
    }
}
