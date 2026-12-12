<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Quest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SightsMapController extends Controller
{
    public function index()
    {
        return response()->view('admin.sights.map')->header('Cache-Control', 'private, no-store');
    }

    public function data()
    {
        $cities = City::select('id', 'slug', 'title')->orderBy('title')
            ->with(['quests' => function ($query) {
                $query->select('id', 'city_id', 'title')->orderBy('id')
                    ->with(['sights' => function ($query) {
                        $query->select('id', 'quest_id', 'step', 'title', 'address', 'latitude', 'longitude')
                            ->orderBy('step')->orderBy('id');
                    }]);
            }])->get()->map(function ($city) {
                return [
                    'id' => $city->id,
                    'slug' => $city->slug,
                    'title' => $city->title,
                    'quests' => $city->quests->map(function ($quest) {
                        return [
                            'id' => $quest->id,
                            'title' => $quest->title,
                            'sights' => $quest->sights->map(function ($sight) {
                                return [
                                    'id' => $sight->id,
                                    'step' => $sight->step,
                                    'title' => $sight->title,
                                    'address' => $sight->address,
                                ] + $this->coordinates($sight);
                            })->values(),
                        ];
                    })->values(),
                ];
            })->values();

        return response()->json($cities)->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'quest_id' => ['required', 'integer', 'min:1'],
            'changes' => ['required', 'array', 'min:1', 'max:1000'],
            'changes.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'changes.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'changes.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'changes.*.coordinate_version' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return DB::transaction(function () use ($data) {
            $quest = Quest::lockForUpdate()->findOrFail($data['quest_id']);
            $sights = $quest->sights()->whereIn('id', array_column($data['changes'], 'id'))
                ->lockForUpdate()->get()->keyBy('id');

            if ($sights->count() !== count($data['changes'])) {
                throw ValidationException::withMessages([
                    'changes' => 'Часть достопримечательностей удалена или относится к другому квесту. Обновите карту.',
                ]);
            }

            // Check every original value before writing any part of the batch.
            foreach ($data['changes'] as $change) {
                $sight = $sights[$change['id']];
                $current = $this->coordinates($sight);
                if ($current['coordinate_version'] !== $change['coordinate_version']) {
                    return response()->json([
                        'message' => 'Координаты «' . $sight->title . '» уже изменены. Обновите карту перед сохранением.',
                    ], 409);
                }
            }

            $saved = [];
            foreach ($data['changes'] as $change) {
                $sight = $sights[$change['id']];
                $sight->latitude = number_format((float) $change['latitude'], 7, '.', '');
                $sight->longitude = number_format((float) $change['longitude'], 7, '.', '');
                $sight->save();
                $saved[] = ['id' => $sight->id] + $this->coordinates($sight);
            }

            return response()->json(['message' => 'Координаты сохранены.', 'sights' => $saved])
                ->header('Cache-Control', 'private, no-store');
        });
    }

    private function coordinates($sight): array
    {
        $coordinates = [
            'latitude' => $sight->latitude === null ? null : (string) $sight->latitude,
            'longitude' => $sight->longitude === null ? null : (string) $sight->longitude,
        ];
        $coordinates['coordinate_version'] = hash('sha256', json_encode($coordinates));

        return $coordinates;
    }
}
