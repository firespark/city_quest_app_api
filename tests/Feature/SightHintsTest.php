<?php

namespace Tests\Feature;

use App\Http\Middleware\AdminMiddleware;
use App\Models\Sight;
use App\Models\Task;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SightHintsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // These fixtures use only an in-memory database, never the project database.
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('sqlite');
        $this->withoutMiddleware(AdminMiddleware::class);
        Schema::create('quests', function (Blueprint $table) {
            $table->softDeletes();
            $table->id(); $table->string('title'); $table->timestamps();
        });
        Schema::create('sights', function (Blueprint $table) {
            $table->softDeletes();
            $table->id(); $table->integer('quest_id'); $table->integer('step'); $table->string('title');
            $table->string('answer1'); $table->string('answer2');
            $table->text('answer2_explanation')->nullable();
            $table->text('description'); $table->string('address');
            $table->string('latitude'); $table->string('longitude');
            $table->text('ar_instruction')->nullable(); $table->string('image')->nullable();
            $table->timestamps();
        });
        Schema::create('tasks', function (Blueprint $table) {
            $table->id(); $table->integer('quest_id'); $table->integer('sight_id'); $table->integer('type');
            $table->text('text')->nullable(); $table->string('image')->nullable(); $table->timestamps();
        });
        DB::table('quests')->insert(['id' => 1, 'title' => 'Test quest']);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function payload(array $changes = []): array
    {
        return array_replace([
            'title' => 'Test sight', 'quest_id' => 1, 'step' => 1,
            'answer1' => 'Дом', 'answer2' => 'Кот', 'description' => 'Description',
            'address' => 'Address', 'latitude' => '41.7', 'longitude' => '44.8', 'image' => '',
            'task1_text' => ['Question one'], 'task1_image' => [],
        ], $changes);
    }

    private function createSight(array $changes = []): Sight
    {
        $this->post('/admin/sights', $this->payload($changes))->assertSessionHasNoErrors()->assertRedirect();
        return Sight::orderByDesc('id')->firstOrFail();
    }

    private function updatePayload(Sight $sight, array $changes = []): array
    {
        return $this->payload(array_replace([
            'task1_id' => [Task::where('sight_id', $sight->id)->where('type', 1)->value('id')],
        ], $changes));
    }

    public function test_admin_saves_sights_without_any_hint_fields(): void
    {
        $sight = $this->createSight();
        $this->put("/admin/sights/{$sight->id}", $this->updatePayload($sight, ['answer2' => 'Новый ответ']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('новый ответ', $sight->fresh()->answer2);
        $this->assertSame([1], Task::where('sight_id', $sight->id)->pluck('type')->all());
    }

    public function test_admin_neither_renders_nor_processes_legacy_hint_fields(): void
    {
        $fields = ['hint1_enabled' => '1', 'hint1_text' => 'Old hint', 'hint2_enabled' => '1', 'hint2_image' => '/old.png'];
        $sight = $this->createSight($fields);
        $this->assertSame(0, Task::whereIn('type', [3, 4])->count());

        $hint = Task::create([
            'quest_id' => 1, 'sight_id' => $sight->id, 'type' => 3, 'text' => 'Existing legacy hint',
        ]);
        foreach (['/admin/sights/create/1', "/admin/sights/{$sight->id}/edit"] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Кастомная подсказка')->assertDontSee('Existing legacy hint');
        }
        $this->put("/admin/sights/{$sight->id}", $this->updatePayload($sight, $fields))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, Task::whereIn('type', [3, 4])->count());
        $this->assertSame('Existing legacy hint', $hint->fresh()->text);
    }

    public function test_second_answer_explanation_can_be_added_edited_and_cleared(): void
    {
        $sight = $this->createSight(['answer2_explanation' => 'Объяснение ответа']);
        $this->assertSame('Объяснение ответа', $sight->answer2_explanation);
        $this->get("/admin/sights/{$sight->id}/edit")->assertOk()->assertSee('Объяснение ответа');
        $this->put("/admin/sights/{$sight->id}", $this->updatePayload($sight, ['answer2_explanation' => 'Новый текст']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Новый текст', $sight->fresh()->answer2_explanation);
        $this->put("/admin/sights/{$sight->id}", $this->updatePayload($sight, ['answer2_explanation' => '']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNull($sight->fresh()->answer2_explanation);
    }

    public function test_required_ar_coordinates_are_validated_when_adding_a_sight(): void
    {
        foreach ([['latitude' => ''], ['longitude' => ''], ['latitude' => '91'], ['longitude' => '-181'], ['latitude' => 'text']] as $invalid) {
            $this->postJson('/admin/sights', $this->payload($invalid))->assertStatus(422)
                ->assertJsonValidationErrors(array_keys($invalid));
        }
        $this->assertSame(0, Sight::count());
    }

    public function test_optional_question_two_can_be_created_edited_deleted_and_added_again(): void
    {
        $sight = $this->createSight(['task2_text' => 'Текст вопроса', 'task2_image' => '/question.png']);
        $other = $this->createSight(['task2_text' => 'Другой вопрос']);
        $query = fn () => Task::where('sight_id', $sight->id)->where('type', 2);
        $id = $query()->value('id');
        $this->get("/admin/sights/{$sight->id}/edit")->assertOk()->assertSee('Текст вопроса')->assertSee('/question.png');
        $this->put("/admin/sights/{$sight->id}", $this->updatePayload($sight, ['task2_text' => 'Новый вопрос']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($id, $query()->value('id'));
        $this->assertSame('Новый вопрос', $query()->value('text'));
        $this->assertNull($query()->value('image'));
        $this->put("/admin/sights/{$sight->id}", $this->updatePayload($sight, ['task2_text' => ' ', 'task2_image' => '']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(0, $query()->count());
        $this->assertSame('Другой вопрос', Task::where('sight_id', $other->id)->where('type', 2)->value('text'));
        $this->put("/admin/sights/{$sight->id}", $this->updatePayload($sight, ['task2_image' => '/image-only.png']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('/image-only.png', $query()->value('image'));
        $this->assertNull($query()->value('text'));
        $this->assertSame(1, $query()->count());
    }

}
