<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\Sight;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ArGameTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Isolated in-memory fixtures; never connect to the project's database.
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('sqlite');
        Schema::create('quests', function (Blueprint $table) {
            $table->boolean('tour_enabled')->default(true);
            $table->boolean('hints_purchase_enabled')->default(true);
            $table->boolean('skips_purchase_enabled')->default(true);
            $table->id(); $table->string('title'); $table->integer('city_id')->nullable();
            $table->boolean('ar')->default(false); $table->boolean('paid')->default(false);
            $table->integer('skips_number')->default(3); $table->integer('hints_number')->default(3);
            $table->text('finish')->nullable();
        });
        Schema::create('games', function (Blueprint $table) {
            $table->id(); $table->integer('quest_id'); $table->integer('user_id');
            $table->integer('step')->default(1); $table->integer('status')->default(0);
            $table->integer('format_id')->default(1); $table->integer('mode_id')->default(1);
            $table->integer('skips_number')->default(3); $table->integer('hints_number')->default(3);
            $table->integer('hint')->default(0); $table->integer('finished')->default(0);
            $table->timestamps();
        });
        Schema::create('sights', function (Blueprint $table) {
            $table->id(); $table->integer('quest_id'); $table->integer('step'); $table->string('title');
            $table->string('answer1'); $table->string('answer2');
            $table->string('latitude')->nullable(); $table->string('longitude')->nullable();
            $table->string('image')->nullable(); $table->string('address')->nullable();
            $table->text('description')->nullable();
        });
        Schema::create('modes', function (Blueprint $table) { $table->id(); $table->string('title'); });
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('token'); $table->boolean('active'); $table->integer('role')->default(0);
        });
        Schema::create('gameitems', function (Blueprint $table) {
            $table->id(); $table->integer('game_id'); $table->integer('step');
            $table->integer('hint1')->default(0); $table->integer('hint2')->default(0);
            $table->integer('skip1')->default(0); $table->integer('skip2')->default(0);
            $table->text('skip_comment_1')->nullable(); $table->text('skip_comment_2')->nullable();
            $table->timestamps();
        });
        Schema::create('tasks', function (Blueprint $table) {
            $table->id(); $table->integer('sight_id'); $table->integer('type');
            $table->text('text')->nullable(); $table->string('image')->nullable();
            $table->integer('image_width')->nullable(); $table->integer('image_height')->nullable();
        });
        DB::table('quests')->insert(['id' => 1, 'title' => 'AR quest', 'ar' => true]);
        DB::table('games')->insert(['id' => 1, 'quest_id' => 1, 'user_id' => 1]);
        DB::table('users')->insert(['id' => 1, 'token' => hash('sha256', 'ar-test-user'), 'active' => true]);
        DB::table('modes')->insert(['id' => 1, 'title' => 'Game']);
        DB::table('sights')->insert([
            ['id' => 1, 'quest_id' => 1, 'step' => 1, 'title' => 'First', 'answer1' => 'башня', 'answer2' => 'фонарь,светильник', 'latitude' => '42.1', 'longitude' => '45.2'],
            ['id' => 2, 'quest_id' => 1, 'step' => 2, 'title' => 'Second', 'answer1' => 'мост', 'answer2' => 'кот|дом', 'latitude' => '41.8', 'longitude' => '44.9'],
        ]);
        DB::table('tasks')->insert(['sight_id' => 1, 'type' => 2, 'text' => 'Original second question']);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function data(): array { return (new Game)->getData(1, 1); }

    public function test_quest_extra_limits_are_separate_from_the_remaining_game_balance(): void
    {
        DB::table('quests')->update(['hints_number' => 0, 'skips_number' => 5]);
        DB::table('games')->update(['hints_number' => 3, 'skips_number' => 0]);
        $data = $this->data();
        $this->assertSame(0, $data['quest_hints_number']);
        $this->assertSame(5, $data['quest_skips_number']);
        $this->assertEquals(3, $data['hints_number']);
        $this->assertEquals(0, $data['skips_number']);

        DB::table('quests')->update(['hints_number' => 4, 'skips_number' => 0]);
        DB::table('games')->update(['hints_number' => 0, 'skips_number' => 3]);
        $data = $this->data();
        $this->assertSame(4, $data['quest_hints_number']);
        $this->assertSame(0, $data['quest_skips_number']);
        $this->assertEquals(0, $data['hints_number']);
        $this->assertEquals(3, $data['skips_number']);
    }

    public function test_quest_extra_limits_are_present_before_start_and_in_completed_game_responses(): void
    {
        DB::table('quests')->update(['hints_number' => 0, 'skips_number' => 2]);
        foreach ([[0, 0, 0], [1, 1, 0], [2, 2, 1]] as [$step, $status, $finished]) {
            DB::table('games')->update(['step' => $step, 'status' => $status, 'finished' => $finished]);
            $data = $this->data();
            $this->assertSame(0, $data['quest_hints_number']);
            $this->assertSame(2, $data['quest_skips_number']);
        }
    }

    public function test_deleted_sights_clamp_and_save_an_open_game_to_the_last_available_step(): void
    {
        DB::table('games')->update(['step' => 8, 'status' => 1]);
        $this->withToken('ar-test-user')->getJson('/api/games/get/1')->assertOk()
            ->assertJsonPath('success', 1)->assertJsonPath('data.step', 2)->assertJsonPath('data.status', 0);
        $this->assertEquals(2, Game::find(1)->step);
        $this->assertEquals(0, Game::find(1)->status);
    }

    public function test_reaching_the_finish_saves_completion_without_a_separate_next_request(): void
    {
        DB::table('games')->update(['step' => 2, 'status' => 1]);
        $this->withToken('ar-test-user')->postJson('/api/games/checkAnswer/1', [
            'answer_number' => 2, 'quest_answer' => ['кот', 'дом'],
        ])->assertJsonPath('success', 1)->assertJsonPath('data.finish', true);
        $this->assertEquals(1, Game::find(1)->finished);
    }

    public function test_stale_game_actions_cannot_apply_to_a_different_sight_after_clamping(): void
    {
        foreach (['next', 'checkAnswer', 'getHint', 'getSkip'] as $action) {
            DB::table('games')->update(['step' => 9, 'status' => 1]);
            $body = ['quest_answer' => ['дом', 'кот'], 'answer_number' => 2, 'reason_id' => 1];
            $method = in_array($action, ['checkAnswer', 'getSkip']) ? 'postJson' : 'getJson';
            $this->withToken('ar-test-user')->{$method}('/api/games/' . $action . '/1', $method === 'postJson' ? $body : [])
                ->assertOk()->assertJsonPath('success', 0)->assertJsonPath('status', 409);
            $this->assertEquals(2, Game::find(1)->step);
            $this->assertEquals(0, Game::find(1)->status);
            $this->assertEquals(3, Game::find(1)->hints_number);
            $this->assertEquals(3, Game::find(1)->skips_number);
        }
    }

    public function test_route_with_deleted_middle_steps_can_still_advance_and_finish(): void
    {
        DB::table('sights')->where('id', 2)->update(['step' => 3]);
        DB::table('games')->update(['step' => 1, 'status' => 2]);
        $this->withToken('ar-test-user')->getJson('/api/games/next/1')->assertJsonPath('success', 1)
            ->assertJsonPath('data.step', 3)->assertJsonPath('data.step_numbers', [1, 3]);
        DB::table('games')->update(['status' => 2]);
        foreach (app('router')->getRoutes() as $route) $route->controller = null;
        $this->getJson('/api/games/next/1')->assertJsonPath('success', 1)->assertJsonPath('data.finish', true);
        $this->assertEquals(1, Game::find(1)->finished);
    }

    public function test_disabling_excursions_prevents_starting_a_tour_without_changing_progress(): void
    {
        DB::table('quests')->update(['tour_enabled' => false]);
        DB::table('games')->update(['step' => 0]);
        $this->withToken('ar-test-user')->postJson('/api/games/setFormat/1', ['format_id' => 2])
            ->assertJsonPath('success', 0)->assertJsonPath('status', 403);
        $this->assertEquals(0, Game::find(1)->step);
        $this->assertFalse($this->data()['tour_enabled']);
    }

    public function test_disabled_extra_purchases_do_not_disable_the_initial_allowance(): void
    {
        DB::table('quests')->update(['hints_purchase_enabled' => false, 'skips_purchase_enabled' => false]);
        $data = $this->data();
        $this->assertFalse($data['hints_purchase_enabled']);
        $this->assertFalse($data['skips_purchase_enabled']);
        $this->withToken('ar-test-user')->getJson('/api/games/getHint/1')->assertJsonPath('success', 1)
            ->assertJsonPath('data.hints_number', 2);
        $this->postJson('/api/games/getSkip/1', ['reason_id' => 1])->assertJsonPath('success', 1)
            ->assertJsonPath('data.skips_number', 2);
        foreach (['hints', 'skips'] as $type) {
            $this->postJson('/api/games/buy-extras/1', ['type' => $type, 'store' => 'rustore', 'invoice_id' => 'not-charged'])
                ->assertJsonPath('success', 0)->assertJsonPath('status', 403);
        }
        $this->assertEquals(2, Game::find(1)->hints_number);
        $this->assertEquals(2, Game::find(1)->skips_number);
    }

    public function test_admin_settings_preserve_unsubmitted_values_and_accept_unchecked_boxes(): void
    {
        $controller = new \App\Http\Controllers\Admin\QuestsController;
        $method = new \ReflectionMethod($controller, 'questData');
        $method->setAccessible(true);
        $settings = ['tour_enabled', 'hints_purchase_enabled', 'skips_purchase_enabled'];
        $request = \Illuminate\Http\Request::create('/', 'POST', array_fill_keys($settings, '0'));
        $data = $method->invoke($controller, $request, ['title' => 'Test', 'slug' => 'test'], false);
        foreach ($settings as $setting) $this->assertFalse($data[$setting]);
        $request = \Illuminate\Http\Request::create('/', 'POST');
        $data = $method->invoke($controller, $request, ['title' => 'Test', 'slug' => 'test'], false);
        foreach ($settings as $setting) $this->assertArrayNotHasKey($setting, $data);
    }

    public function test_ar_inscription_is_not_sent_before_question_two(): void
    {
        $data = $this->data();
        $this->assertTrue($data['ar']);
        $this->assertNull($data['ar_point']);
        $this->assertNull($data['answer2']);
        $this->assertNull($data['task2']);
        DB::table('games')->update(['step' => 0]);
        $this->assertNull($this->data()['ar_point']);
    }

    public function test_first_sight_uses_its_saved_coordinates_and_the_existing_answer(): void
    {
        DB::table('games')->update(['status' => 1]);
        $data = $this->data();
        $this->assertSame(42.1, $data['ar_point']['latitude']);
        $this->assertSame(45.2, $data['ar_point']['longitude']);
        $this->assertSame(10, $data['ar_point']['activationRadius']);
        $this->assertArrayNotHasKey('testLocation', $data['ar_point']);
        $this->assertSame('фонарь', $data['ar_point']['text']);
        $this->assertNull($data['answer2']);
        $this->assertEquals(1, $data['inputs2']);
        $this->assertSame('42.1', Sight::find(1)->latitude);
        $this->assertSame('45.2', Sight::find(1)->longitude);
        DB::table('sights')->where('id', 1)->update(['latitude' => '41.8', 'longitude' => '44.9']);
        $this->assertSame(41.8, $this->data()['ar_point']['latitude']);
        $this->assertSame(44.9, $this->data()['ar_point']['longitude']);
    }

    public function test_other_sights_use_saved_coordinates_and_support_multiple_answer_fields(): void
    {
        DB::table('games')->update(['step' => 2, 'status' => 1]);
        $data = $this->data();
        $this->assertSame(41.8, $data['ar_point']['latitude']);
        $this->assertSame(44.9, $data['ar_point']['longitude']);
        $this->assertArrayNotHasKey('testLocation', $data['ar_point']);
        $this->assertSame('кот дом', $data['ar_point']['text']);
        $this->assertEquals(2, $data['inputs2']);
        DB::table('sights')->where('id', 2)->update(['latitude' => null]);
        $this->assertNull($this->data()['ar_point']);
    }

    public function test_non_ar_quests_keep_the_original_second_question(): void
    {
        DB::table('games')->update(['status' => 1]);
        DB::table('quests')->update(['ar' => false]);
        $data = $this->data();
        $this->assertFalse($data['ar']);
        $this->assertNull($data['ar_point']);
        $this->assertSame(['Original second question'], $data['task2']['tasks'][0]['text']);
    }

    public function test_regular_answer_checking_and_progression_are_preserved(): void
    {
        $this->withToken('ar-test-user')->postJson('/api/games/checkAnswer/1', [
            'quest_answer' => ['башня'], 'answer_number' => 1,
        ])->assertOk()->assertJsonPath('success', 1)->assertJsonPath('data.ar_point.text', 'фонарь');
        $this->assertEquals(1, Game::find(1)->status);
        $this->withToken('ar-test-user')->postJson('/api/games/checkAnswer/1', [
            'quest_answer' => ['wrong'], 'answer_number' => 2,
        ])->assertOk()->assertJsonPath('data.errors', 1);
        $this->assertEquals(1, Game::find(1)->status);
        $this->withToken('ar-test-user')->postJson('/api/games/checkAnswer/1', [
            'quest_answer' => ['светильник'], 'answer_number' => 2,
        ])->assertOk()->assertJsonPath('data.errors', 0)->assertJsonPath('data.answer2', 'фонарь');
        $this->assertEquals(2, Game::find(1)->status);
        $this->withToken('ar-test-user')->getJson('/api/games/next/1')->assertOk()->assertJsonPath('data.step', 2)->assertJsonPath('data.ar_point', null);
        $this->assertEquals(0, Game::find(1)->status);
    }

    public function test_legacy_client_still_receives_the_original_question_two_for_an_ar_quest(): void
    {
        DB::table('games')->update(['status' => 1]);
        DB::table('tasks')->where('type', 2)->update([
            'image' => '/test/question-two.jpg', 'image_width' => 640, 'image_height' => 480,
        ]);
        DB::table('tasks')->insert(['sight_id' => 1, 'type' => 4, 'text' => 'Original second hint']);

        // Old clients send only their bearer token, without AR headers, location or version fields.
        $this->withToken('ar-test-user')->getJson('/api/games/get/1')->assertOk()
            ->assertJsonPath('success', 1)->assertJsonPath('data.status', 1)
            ->assertJsonPath('data.task2.template', 1)
            ->assertJsonPath('data.task2.tasks.0.text', ['Original second question'])
            ->assertJsonPath('data.task2.tasks.0.image', url('/img/test/question-two.jpg'))
            ->assertJsonPath('data.task2.tasks.0.image_width', 640)
            ->assertJsonPath('data.task2.tasks.0.image_height', 480)
            ->assertJsonPath('data.inputs2', 1)->assertJsonPath('data.answer2', null)
            ->assertJsonPath('data.sight_latitude', '42.1')->assertJsonPath('data.sight_longitude', '45.2');

        $this->getJson('/api/games/getHint/1')->assertOk()->assertJsonPath('success', 1)
            ->assertJsonPath('data.sight_hint2.text', ['Original second hint'])
            ->assertJsonPath('data.hints_number', 2)
            ->assertJsonPath('data.task2.tasks.0.text', ['Original second question']);

        $this->postJson('/api/games/checkAnswer/1', ['quest_answer' => ['светильник'], 'answer_number' => 2])
            ->assertOk()->assertJsonPath('success', 1)->assertJsonPath('data.errors', 0)
            ->assertJsonPath('data.status', 2)->assertJsonPath('data.answer2', 'фонарь')
            ->assertJsonPath('data.task2.tasks.0.text', ['Original second question']);
        $this->getJson('/api/games/next/1')->assertOk()->assertJsonPath('success', 1)
            ->assertJsonPath('data.step', 2)->assertJsonPath('data.status', 0);
    }

    public function test_ar_does_not_change_any_legacy_game_fields_at_any_question_stage(): void
    {
        foreach ([[1, 0], [1, 1], [1, 2], [2, 2]] as [$step, $status]) {
            DB::table('games')->update(['step' => $step, 'status' => $status]);
            DB::table('quests')->update(['ar' => false]);
            $ordinary = $this->data();
            DB::table('quests')->update(['ar' => true]);
            $ar = $this->data();
            unset($ordinary['ar'], $ordinary['ar_point'], $ar['ar'], $ar['ar_point']);
            $this->assertSame($ordinary, $ar, "Legacy fields changed at step {$step}, status {$status}");
        }
    }

    public function test_legacy_client_can_skip_question_two_without_ar_or_location_data(): void
    {
        DB::table('games')->update(['status' => 1]);
        $this->withToken('ar-test-user')->postJson('/api/games/getSkip/1', ['reason_id' => 1])
            ->assertOk()->assertJsonPath('success', 1)->assertJsonPath('data.status', 2)
            ->assertJsonPath('data.skips_number', 2)->assertJsonPath('data.answer2', 'фонарь')
            ->assertJsonPath('data.task2.tasks.0.text', ['Original second question']);
    }

    public function test_tour_format_and_completed_step_review_keep_their_existing_flow(): void
    {
        DB::table('games')->update(['status' => 2, 'format_id' => 2]);
        $data = $this->data();
        $this->assertEquals(2, $data['format_id']);
        $this->assertEquals(2, $data['status']);
        $this->assertSame('фонарь', $data['answer2']);
        $this->withToken('ar-test-user')->getJson('/api/games/next/1')->assertOk()->assertJsonPath('data.step', 2)->assertJsonPath('data.status', 2);
    }

    /** @dataProvider initialFormats */
    public function test_format_can_be_selected_before_starting($format, $status): void
    {
        DB::table('games')->update(['step' => 0]);
        $this->withToken('ar-test-user')->postJson('/api/games/setFormat/1', ['format_id' => $format])
            ->assertOk()->assertJsonPath('success', 1)->assertJsonPath('data.step', 1)
            ->assertJsonPath('data.format_id', $format)->assertJsonPath('data.status', $status);
        $this->assertEquals(3, Game::find(1)->hints_number);
        $this->assertEquals(3, Game::find(1)->skips_number);
    }

    public function initialFormats(): array { return [[1, 0], [2, 2]]; }

    public function test_active_or_finished_game_format_cannot_be_changed_or_reset(): void
    {
        DB::table('gameitems')->insert(['game_id' => 1, 'step' => 1, 'hint1' => 1, 'skip1' => 2]);
        foreach ([[1, 0, 1, 0], [1, 1, 1, 0], [2, 1, 1, 0], [2, 2, 2, 1]] as [$step, $status, $format, $finished]) {
            DB::table('games')->update(['step' => $step, 'status' => $status, 'format_id' => $format, 'finished' => $finished]);
            $before = DB::table('games')->first();
            $this->withToken('ar-test-user')->postJson('/api/games/setFormat/1', ['format_id' => $format === 1 ? 2 : 1])
                ->assertOk()->assertJsonPath('success', 0)->assertJsonPath('status', 403);
            $this->assertEquals($before, DB::table('games')->first());
            $this->assertEquals(2, DB::table('gameitems')->value('skip1'));
            $this->assertEquals(1, DB::table('gameitems')->value('hint1'));
        }
    }

    public function test_invalid_formats_cannot_start_a_game(): void
    {
        DB::table('games')->update(['step' => 0]);
        foreach ([0, 3, '2oops', [], null] as $format) {
            $this->withToken('ar-test-user')->postJson('/api/games/setFormat/1', ['format_id' => $format])
                ->assertOk()->assertJsonPath('success', 0);
            $this->assertEquals(0, Game::find(1)->step);
        }
    }
}
