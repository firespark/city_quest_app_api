<?php

namespace Tests\Feature;

use App\Models\Sight;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SightsMapTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ]);
        DB::purge('sqlite');
        Schema::create('cities', function (Blueprint $table) {
            $table->id(); $table->string('slug'); $table->string('title'); $table->timestamps();
        });
        Schema::create('quests', function (Blueprint $table) {
            $table->id(); $table->integer('city_id'); $table->string('title');
            $table->boolean('published')->default(false); $table->boolean('coming_soon')->default(false);
            $table->softDeletes(); $table->timestamps();
        });
        Schema::create('sights', function (Blueprint $table) {
            $table->id(); $table->integer('quest_id'); $table->integer('step'); $table->string('title');
            $table->string('address'); $table->string('latitude')->nullable(); $table->string('longitude')->nullable();
            $table->text('description')->nullable(); $table->string('answer1')->nullable(); $table->string('answer2')->nullable();
            $table->text('answer2_explanation')->nullable(); $table->text('ar_instruction')->nullable(); $table->string('image')->nullable();
            $table->softDeletes(); $table->timestamps();
        });
        Schema::create('tasks', function (Blueprint $table) {
            $table->id(); $table->integer('sight_id'); $table->integer('quest_id'); $table->integer('type');
            $table->text('text')->nullable(); $table->string('image')->nullable(); $table->timestamps();
        });
        DB::table('cities')->insert([
            ['id' => 1, 'slug' => 'tbilisi', 'title' => 'Тбилиси'],
            ['id' => 2, 'slug' => 'yerevan', 'title' => 'Ереван'],
        ]);
        DB::table('quests')->insert([
            ['id' => 1, 'city_id' => 1, 'title' => 'Первый квест', 'published' => 1],
            ['id' => 2, 'city_id' => 2, 'title' => 'Второй квест', 'published' => 0],
        ]);
        foreach ([1 => 1, 2 => 1, 3 => 2] as $id => $quest) {
            DB::table('sights')->insert([
                'id' => $id, 'quest_id' => $quest, 'step' => $id, 'title' => 'Точка ' . $id,
                'address' => 'Тестовый адрес', 'latitude' => '41.7000000', 'longitude' => '44.8000000',
                'description' => 'Описание остаётся прежним', 'answer1' => 'первый', 'answer2' => 'второй',
            ]);
        }
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function admin(): self
    {
        $this->actingAs((new User())->forceFill(['id' => 1, 'role' => 1]));
        return $this;
    }

    private function change(int $id, array $overrides = []): array
    {
        $sight = Sight::findOrFail($id);
        $original = ['latitude' => $sight->latitude, 'longitude' => $sight->longitude];
        return array_replace([
            'id' => $id, 'latitude' => '41.7123456', 'longitude' => '44.8123456',
            'coordinate_version' => hash('sha256', json_encode($original)),
        ], $overrides);
    }

    public function test_all_map_endpoints_are_admin_only(): void
    {
        $this->get('/admin/sights-map')->assertNotFound();
        $this->getJson('/admin/sights-map/data')->assertNotFound();
        $this->patchJson('/admin/sights-map/coordinates', [])->assertNotFound();
        $this->actingAs((new User())->forceFill(['id' => 2, 'role' => 0]));
        $this->get('/admin/sights-map')->assertNotFound();
        $this->getJson('/admin/sights-map/data')->assertNotFound();
        $this->patchJson('/admin/sights-map/coordinates', [])->assertNotFound();
    }

    public function test_catalog_includes_drafts_and_excludes_deleted_quests_and_sights(): void
    {
        DB::table('quests')->insert(['id' => 4, 'city_id' => 1, 'title' => 'Удалённый квест', 'deleted_at' => now()]);
        DB::table('sights')->insert([
            'id' => 4, 'quest_id' => 4, 'step' => 1, 'title' => 'Из удалённого квеста', 'address' => '',
        ]);
        DB::table('sights')->where('id', 2)->update(['deleted_at' => now()]);
        $response = $this->admin()->getJson('/admin/sights-map/data')->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $quests = collect($response->json())->pluck('quests')->flatten(1);
        $this->assertSame([2, 1], $quests->pluck('id')->all());
        $sights = $quests->pluck('sights')->flatten(1);
        $this->assertSame([3, 1], $sights->pluck('id')->all());
        $this->assertSame(64, strlen($sights->first()['coordinate_version']));
        $this->assertSame('41.7000000', $sights->first()['latitude']);
    }

    public function test_menu_and_form_links_open_the_map_with_the_required_context(): void
    {
        $this->admin()->get('/admin/sights-map?quest=2&sight=3')->assertOk()
            ->assertSee('Карта достопримечательностей')->assertSee('Сохранить координаты')
            ->assertSee('data-catalog-url=', false)->assertSee('data-csrf-token=', false);
        $this->get('/admin/sights/create/1')->assertOk()
            ->assertSee('/admin/sights-map?city=tbilisi', false)->assertSee('Открыть на карте');
        $this->get('/admin/sights/3/edit')->assertOk()
            ->assertSee('/admin/sights-map?quest=2&amp;sight=3', false)->assertSee('data-sight-id="3"', false);
    }

    public function test_saving_updates_only_coordinates_in_the_selected_quest_and_catalog(): void
    {
        $this->admin()->patchJson('/admin/sights-map/coordinates', [
            'quest_id' => 1, 'changes' => [$this->change(1), $this->change(2)],
        ])->assertOk()->assertJsonCount(2, 'sights')->assertJsonPath('sights.0.latitude', '41.7123456');
        $this->assertSame('44.8123456', Sight::find(1)->longitude);
        $this->assertSame('Описание остаётся прежним', Sight::find(1)->description);
        $this->assertSame('второй', Sight::find(1)->answer2);
        $this->assertSame('Тестовый адрес', Sight::find(1)->address);
        $this->assertSame('41.7000000', Sight::find(3)->latitude);
        $catalog = $this->getJson('/admin/sights-map/data')->assertOk()->json();
        $saved = collect($catalog)->pluck('quests')->flatten(1)->pluck('sights')->flatten(1)->firstWhere('id', 1);
        $this->assertSame('41.7123456', $saved['latitude']);
        $this->assertSame($this->change(1)['coordinate_version'], $saved['coordinate_version']);
    }

    public function test_a_stale_point_prevents_the_entire_batch_from_being_saved(): void
    {
        $changes = [$this->change(1), $this->change(2)];
        DB::table('sights')->where('id', 2)->update(['longitude' => '44.9999999']);
        $this->admin()->patchJson('/admin/sights-map/coordinates', ['quest_id' => 1, 'changes' => $changes])
            ->assertStatus(409)->assertJsonPath('message', 'Координаты «Точка 2» уже изменены. Обновите карту перед сохранением.');
        $this->assertSame('41.7000000', Sight::find(1)->latitude);
        $this->assertSame('44.9999999', Sight::find(2)->longitude);
    }

    public function test_points_from_other_quests_or_deleted_points_cannot_be_changed(): void
    {
        $this->admin()->patchJson('/admin/sights-map/coordinates', [
            'quest_id' => 1, 'changes' => [$this->change(1), $this->change(3)],
        ])->assertUnprocessable()->assertJsonValidationErrors('changes');
        $change = $this->change(2);
        DB::table('sights')->where('id', 2)->update(['deleted_at' => now()]);
        $this->patchJson('/admin/sights-map/coordinates', ['quest_id' => 1, 'changes' => [$change]])
            ->assertUnprocessable();
        $this->assertSame('41.7000000', Sight::find(1)->latitude);
        $this->assertSame('41.7000000', Sight::find(3)->latitude);
    }

    public function test_coordinate_bounds_ids_and_version_are_validated(): void
    {
        $this->admin();
        foreach ([['latitude' => 91], ['longitude' => -181], ['latitude' => 'NaN'], ['coordinate_version' => '']] as $invalid) {
            $field = array_key_first($invalid);
            $this->patchJson('/admin/sights-map/coordinates', ['quest_id' => 1, 'changes' => [$this->change(1, $invalid)]])
                ->assertUnprocessable()->assertJsonValidationErrors('changes.0.' . $field);
        }
        $change = $this->change(1);
        $this->patchJson('/admin/sights-map/coordinates', ['quest_id' => 1, 'changes' => [$change, $change]])
            ->assertUnprocessable();
        $this->patchJson('/admin/sights-map/coordinates', ['quest_id' => 1, 'changes' => []])->assertUnprocessable();
        $this->assertSame('41.7000000', Sight::find(1)->latitude);
    }

    public function test_a_point_without_coordinates_can_be_placed_on_the_map(): void
    {
        DB::table('sights')->where('id', 1)->update(['latitude' => null, 'longitude' => '']);
        $this->admin()->patchJson('/admin/sights-map/coordinates', [
            'quest_id' => 1, 'changes' => [$this->change(1)],
        ])->assertOk();
        $this->assertSame('41.7123456', Sight::find(1)->latitude);
        $this->assertSame('44.8123456', Sight::find(1)->longitude);
    }
}
