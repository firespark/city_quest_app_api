<?php

namespace App\Http\Controllers\Admin;

use App\Models\City;
use App\Models\Quest;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class QuestsController extends Controller
{
    public function index()
    {
        $perpage = 20;
        $quests = Quest::orderBy('id', 'desc')->paginate($perpage);

        return view('admin.quests.index', compact('quests'));
    }

    public function city($city_id)
    {
        $perpage = 20;
        $city = City::findOrFail($city_id);

        $quests = Quest::where('city_id', $city_id)
            ->orderBy('order_number', 'asc')
            ->paginate($perpage);

        return view('admin.quests.index', compact('quests', 'city'));
    }

    public function create()
    {
        $quest = new Quest();
        $cities = City::pluck('id', 'title')->all();

        return view('admin.quests.create', compact('quest', 'cities'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->questRules());
        $quest = Quest::create($this->questData($request, $validated, true));

        return redirect()
            ->route('admin.quests.edit', $quest->id)
            ->with('success', 'Квест успешно создан!');
    }

    public function edit($id)
    {
        $quest = Quest::findOrFail($id);
        $cities = City::pluck('id', 'title')->all();
        $city = City::find($quest->city_id);

        return view('admin.quests.edit', compact('quest', 'cities', 'city'));
    }

    public function update(Request $request, $id)
    {
        $quest = Quest::findOrFail($id);
        $validated = $request->validate($this->questRules((int) $quest->id));

        $quest->update($this->questData($request, $validated, false));

        return redirect()
            ->route('admin.quests.edit', $quest->id)
            ->with('success', 'Квест успешно обновлен!');
    }

    public function destroy($id)
    {
        $quest = Quest::findOrFail($id);
        $quest->delete();

        return redirect()->route('admin.quests.index')->with('success', 'Квест перемещён в корзину.');
    }

    public function trash()
    {
        $items = Quest::onlyTrashed()->with('city')->latest('deleted_at')->orderByDesc('id')->paginate(20);

        return view('admin.trash', ['items' => $items, 'section' => 'quests', 'title' => 'Корзина квестов']);
    }

    public function restore($id)
    {
        Quest::onlyTrashed()->findOrFail($id)->restore();

        return redirect()->route('admin.quests.trash')->with('success', 'Квест восстановлен.');
    }

    private function questRules(?int $exceptId = null): array
    {
        $slugRule = 'required|string|max:255|unique:quests,slug';

        if ($exceptId !== null) {
            $slugRule .= ',' . $exceptId;
        }

        return [
            'title' => 'required|string|max:255',
            'slug' => $slugRule,
            'order_number' => 'nullable|integer',
            'content' => 'nullable|string',
            'content2' => 'nullable|string',
            'image' => 'nullable|string',
            'city_id' => 'nullable|integer',
            'finish' => 'nullable|string',
            'start_point' => 'nullable|string|max:255',
            'end_point' => 'nullable|string|max:255',
            'skips_number' => 'nullable|integer',
            'hints_number' => 'nullable|integer',
            'tour_enabled' => 'sometimes|boolean',
            'hints_purchase_enabled' => 'sometimes|boolean',
            'skips_purchase_enabled' => 'sometimes|boolean',
            'finish_question' => 'required|string',
            'finish_answer' => ['required', 'string', 'max:255', 'regex:/[^\s-]/u'],

            'coming_soon' => 'sometimes|boolean',
            'coming_soon_banner_icon' => 'exclude_unless:coming_soon,1|nullable|string|max:255',
            'coming_soon_additional_image' => 'exclude_unless:coming_soon,1|nullable|string|max:255',
            'coming_soon_step_1_title' => 'exclude_unless:coming_soon,1|nullable|string|max:255',
            'coming_soon_step_1_text' => 'exclude_unless:coming_soon,1|nullable|string',
            'coming_soon_step_2_title' => 'exclude_unless:coming_soon,1|nullable|string|max:255',
            'coming_soon_step_2_text' => 'exclude_unless:coming_soon,1|nullable|string',
            'coming_soon_step_3_title' => 'exclude_unless:coming_soon,1|nullable|string|max:255',
            'coming_soon_step_3_text' => 'exclude_unless:coming_soon,1|nullable|string',
            'coming_soon_gallery' => 'exclude_unless:coming_soon,1|nullable|string',
        ];
    }

    private function questData(Request $request, array $validated, bool $creating): array
    {
        $data = [
            'title' => $validated['title'],
            'slug' => $validated['slug'],
            'order_number' => $validated['order_number'] ?? 0,
            'content' => $validated['content'] ?? null,
            'content2' => $validated['content2'] ?? null,
            'image' => $validated['image'] ?? null,
            'city_id' => $validated['city_id'] ?? 0,
            'finish' => $validated['finish'] ?? null,
            'start_point' => $validated['start_point'] ?? null,
            'end_point' => $validated['end_point'] ?? null,
            'skips_number' => $validated['skips_number'] ?? ($creating ? 3 : 0),
            'hints_number' => $validated['hints_number'] ?? ($creating ? 3 : 0),

            'featured' => $request->boolean('featured'),
            'published' => $request->boolean('published'),
            'paid' => $request->boolean('paid'),
            'coming_soon' => $request->boolean('coming_soon'),
        ];
        foreach ($validated as $field => $value) {
            if ($field === 'finish_question' || $field === 'finish_answer' || str_starts_with($field, 'coming_soon_')) {
                $data[$field] = $value;
            }
        }
        foreach (['tour_enabled', 'hints_purchase_enabled', 'skips_purchase_enabled'] as $setting) {
            if ($request->has($setting)) $data[$setting] = $request->boolean($setting);
            elseif ($creating) $data[$setting] = true;
        }
        return $data;
    }
}
