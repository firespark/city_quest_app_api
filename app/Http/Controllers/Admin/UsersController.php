<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Models\Quest;
use App\Models\UserQuest;
use App\Http\Controllers\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;



class UsersController extends Controller
{

    public function index(Request $request)
    {
        $profileId = $request->validate(['profile_id' => ['nullable', 'integer', 'min:1']])['profile_id'] ?? null;
        $users = User::with(['purchasedQuests' => fn ($query) => $query->paid(), 'games'])
            ->when($profileId !== null, fn ($query) => $query->whereKey($profileId))
            ->paginate(30)->withQueryString();

        return view('admin.users.index', compact('users', 'profileId'));
    }

    public function create()
    {
        return view('admin.users.create');
    }


    public function store(Request $request)
    {
        $this->validate($request, [
            'name' => 'required',
            'email' => 'required|email|unique:users',
            'role' => 'required|in:0,1',
            'password' => 'required|min:6|confirmed',
        ]);

        $user = User::add($request->all());
        $user->role = $request->get('role');
        $user->save();

        return redirect()->route('admin.users.edit', $user->id)->with('status', 'Пользователь успешно создан');
    }


    public function edit($id)
    {
        $user = User::findOrFail($id);
        $quests = Quest::paid()->with('city')->get();
        $userQuests = $user->purchasedQuests()->paid()->pluck('quests.id')->all();

        return view('admin.users.edit', compact('user', 'quests', 'userQuests'));
    }

    public function grantQuest(Request $request, $id)
    {
        $validated = $request->validate([
            'quest_id' => [
                'required', 'integer',
                Rule::exists('quests', 'id')->where('paid', 1)->where('published', 1)
                    ->where('coming_soon', 0)->whereNull('deleted_at'),
            ],
        ]);

        DB::transaction(function () use ($id, $validated) {
            $user = User::where('active', 1)->where(function ($query) {
                $query->whereNotNull('email')->orWhereNotNull('vk_id')->orWhereNotNull('yandex_id');
            })->lockForUpdate()->findOrFail($id);
            $user->purchasedQuests()->syncWithoutDetaching([$validated['quest_id']]);
        });

        return redirect()->route('admin.users.edit', $id)->with('success', 'Доступ к квесту открыт.');
    }


    public function update(Request $request, $id)
    {
        $rules = [
            'name' => 'required',
            'role' => 'required|in:0,1',
            'quests' => ['sometimes', 'array'],
            'quests.*' => ['integer', 'distinct', Rule::exists('quests', 'id')->where('paid', 1)->whereNull('deleted_at')],
        ];

        if ($request->filled('password')) {
            $rules['password'] = 'required|min:6|confirmed';
        }

        $validated = $request->validate($rules);

        DB::transaction(function () use ($id, $validated) {
            $user = User::lockForUpdate()->findOrFail($id);
            $user->name = $validated['name'];
            $user->role = $validated['role'];

            if (isset($validated['password'])) {
                $user->password = bcrypt($validated['password']);
            }
            $user->save();

            $selected = $validated['quests'] ?? [];
            UserQuest::where('user_id', $id)
                ->whereIn('quest_id', Quest::paid()->select('id'))
                ->whereNotIn('quest_id', $selected)
                ->delete();
            $user->purchasedQuests()->syncWithoutDetaching($selected);
        });

        return redirect()->route('admin.users.edit', $id)->with('status', 'Данные обновлены');
    }


    public function destroy($id)
    {
        User::find($id)->remove();


        return redirect()->route('admin.users.index');
    }
}
