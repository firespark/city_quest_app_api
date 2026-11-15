<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Models\Game;
use App\Models\Quest;
use App\Models\Country;
use Illuminate\Http\Request;

class QuestsController extends ApiController
{
    public function index($city_id, Request $request)
    {
        $user_id = User::autoriseUserByToken($request);
        $user = User::with('purchasedQuests')->find($user_id);
        $purchased_ids = $user
            ? $user->purchasedQuests->pluck('id')->toArray()
            : [];

        $quests = Quest::select('id', 'title', 'image', 'paid', 'slug', 'coming_soon', 'ar')
            ->visibleTo($user_id)
            ->where('city_id', $city_id)
            ->when(!$user || $user->role != 1, function ($query) {
                return $query->where('published', 1);
            })
            ->orderBy('order_number', 'asc')
            ->withCount('sights')
            ->get();

        $game_data = $user
            ? Game::select('quest_id', 'finished')->where('user_id', $user->id)->get()
            : collect();

        $data = [];

        foreach ($quests as $quest) {
            $status = null;

            foreach ($game_data as $game) {
                if ($game->quest_id == $quest->id) {
                    $status = $game->finished ? 'finished' : 'in_progress';
                }
            }

            $available = !$quest->paid || in_array($quest->id, $purchased_ids);

            $data[] = [
                'id' => $quest->id,
                'title' => $quest->title,
                'image' => $quest->getImage(),
                'sights_count' => $quest->sights_count,
                'status' => $status,
                'paid' => (bool) $quest->paid,
                'available' => $available,
                'coming_soon' => (bool) $quest->coming_soon,
                'ar' => (bool) $quest->ar,
                'slug' => $quest->slug,
            ];
        }

        $this->response->setData($data);
        $this->response->toggleSuccess();

        return $this->response->responseData();
    }

    public function featured(Request $request)
    {
        $user = null;
        $purchased_ids = [];
        $country_id = $request->get('country_id');

        if ($request->header('Authorization')) {
            $user_id = User::autoriseUserByToken($request);
            $user = User::with('purchasedQuests')->find($user_id);

            if ($user) {
                $purchased_ids = $user->purchasedQuests->pluck('id')->toArray();
            }
        }

        $quests = Quest::select(
            'quests.id',
            'quests.title',
            'quests.image',
            'quests.paid',
            'quests.slug',
            'quests.coming_soon',
            'quests.ar',
            'cities.title as city_title',
            'cities.slug as city_slug'
        )
            ->visibleTo($user->id ?? null)
            ->join('cities', 'quests.city_id', '=', 'cities.id')
            ->where('quests.featured', 1)
            ->when($country_id, function ($query) use ($country_id) {
                return $query->where('cities.country_id', $country_id);
            })
            ->when(!$user || $user->role != 1, function ($query) {
                return $query->where('quests.published', 1);
            })
            ->orderBy('quests.order_number', 'asc')
            ->orderBy('quests.id', 'asc')
            ->withCount('sights')
            ->get();

        $game_data = $user
            ? Game::select('quest_id', 'finished')->where('user_id', $user->id)->get()
            : collect();

        $data = [];

        foreach ($quests as $quest) {
            $status = null;

            foreach ($game_data as $game) {
                if ($game->quest_id == $quest->id) {
                    $status = $game->finished ? 'finished' : 'in_progress';
                }
            }

            $available = !$quest->paid || in_array($quest->id, $purchased_ids);

            $data[] = [
                'id' => $quest->id,
                'city' => $quest->city_title,
                'city_slug' => $quest->city_slug,
                'title' => $quest->title,
                'image' => $quest->getImage(),
                'sights_count' => $quest->sights_count,
                'status' => $status,
                'paid' => (bool) $quest->paid,
                'available' => $available,
                'coming_soon' => (bool) $quest->coming_soon,
                'ar' => (bool) $quest->ar,
                'slug' => $quest->slug,
            ];
        }

        $this->response->setData($data);
        $this->response->toggleSuccess();

        return $this->response->responseData();
    }

    public function get($id, Request $request)
    {
        $user_id = User::autoriseUserByToken($request);
        $user = User::find($user_id);

        $quest = Quest::with('city')
            ->visibleTo($user_id)
            ->select(
                'id', 'title', 'image', 'content', 'content2', 'city_id',
                'paid', 'start_point', 'end_point', 'slug', 'published', 'coming_soon', 'ar',
                'coming_soon_banner_icon', 'coming_soon_additional_image',
                'coming_soon_step_1_title', 'coming_soon_step_1_text',
                'coming_soon_step_2_title', 'coming_soon_step_2_text',
                'coming_soon_step_3_title', 'coming_soon_step_3_text',
                'coming_soon_gallery'
            )
            ->where('id', $id)
            ->when(!$user || $user->role != 1, function ($query) {
                return $query->where(function ($q) {
                    $q->where('published', 1)
                        ->orWhere('coming_soon', 1);
                });
            })
            ->withCount('sights')
            ->first();

        if (!$quest) {
            $this->response->setStatus(404);
            return $this->response->responseData();
        }

        $data = $this->formatQuestDetails($quest, $user);

        if ($quest->coming_soon) {
            $data = array_merge($data, $this->formatComingSoon($quest));
        }

        $this->response->setData($data);
        $this->response->toggleSuccess();

        return $this->response->responseData();
    }

    private function formatQuestDetails(Quest $quest, ?User $user): array
    {
        $status = null;
        $available = !$quest->paid;

        if ($user) {
            $game = Game::where('user_id', $user->id)
                ->where('quest_id', $quest->id)
                ->first();

            if ($game) {
                $status = $game->finished ? 'finished' : 'in_progress';
            }

            if ($quest->paid) {
                $available = $user->purchasedQuests()
                    ->where('quest_id', $quest->id)
                    ->exists();
            }
        }

        return [
            'id' => $quest->id,
            'title' => $quest->title,
            'image' => $quest->getImage(),
            'content' => $quest->getPs($quest->content),
            'content2' => $quest->getPs($quest->content2),
            'city_id' => $quest->city_id,
            'city' => $quest->city->title,
            'city_slug' => $quest->city->slug,
            'start_point' => $quest->start_point,
            'end_point' => $quest->end_point,
            'paid' => (bool) $quest->paid,
            'coming_soon' => (bool) $quest->coming_soon,
            'ar' => (bool) $quest->ar,
            'published' => (bool) $quest->published,
            'city_published' => (bool) $quest->city->published,
            'available' => $available,
            'sights_count' => $quest->sights_count,
            'status' => $status,
            'is_auth' => (bool) ($user && ($user->email || $user->vk_id || $user->yandex_id)),
            'slug' => $quest->slug,
        ];
    }

    private function formatComingSoon(Quest $quest): array
    {
        return [
            'coming_soon_banner_icon' => $quest->coming_soon_banner_icon
                ? $quest->getImage($quest->coming_soon_banner_icon)
                : null,

            'coming_soon_additional_image' => $quest->coming_soon_additional_image
                ? $quest->getImage($quest->coming_soon_additional_image)
                : null,

            'coming_soon_steps' => $this->formatComingSoonSteps($quest),
            'coming_soon_gallery' => $this->formatComingSoonGallery($quest),
        ];
    }

    private function formatComingSoonSteps(Quest $quest): array
    {
        $steps = [];

        for ($i = 1; $i <= 3; $i++) {
            $title = trim((string) $quest->{"coming_soon_step_{$i}_title"});
            $description = trim((string) $quest->{"coming_soon_step_{$i}_text"});

            if ($title === '' && $description === '') {
                continue;
            }

            $steps[] = [
                'number' => $i,
                'title' => $title,
                'description' => $description,
            ];
        }

        return $steps;
    }

    private function formatComingSoonGallery(Quest $quest): array
    {
        $photos = [];
        $paths = preg_split('/\r\n|\r|\n/', (string) $quest->coming_soon_gallery) ?: [];

        foreach ($paths as $path) {
            $path = trim($path);

            if ($path !== '') {
                $photos[] = ['src' => $quest->getImage($path)];
            }
        }

        return $photos;
    }

    public function bySlug($slug, Request $request)
    {
        $quest = Quest::select('id')
            ->where('slug', $slug)
            ->first();

        if (!$quest) {
            $this->response->setStatus(404);
            return $this->response->responseData();
        }

        return $this->get($quest->id, $request);
    }

    public function done(Request $request)
    {
        $user_id = User::autoriseUserByToken($request);
        $data = [];

        if ($user_id) {
            $games = Game::select('quest_id', 'step', 'mode_id')
                ->where('user_id', $user_id)
                ->where('finished', 1)
                ->get();

            foreach ($games as $game) {
                $quest = Quest::with('city.country')
                    ->visibleTo($user_id)
                    ->select('id', 'title', 'image', 'city_id', 'paid', 'slug', 'ar')
                    ->where('id', $game->quest_id)
                    ->first();

                if ($quest) {
                    $questData = $quest->getData($game->step, $game->mode_id);
                    $questData['paid'] = (bool) $quest->paid;
                    $questData['available'] = true;
                    $questData['country_title'] = $quest->city->country->title ?? 'Другие';
                    $data[] = $questData;
                }
            }

            $this->response->toggleSuccess();
        } else {
            $this->response->setStatus(401);
        }

        $this->response->setData($data);
        return $this->response->responseData();
    }

    public function opened(Request $request)
    {
        $user_id = User::autoriseUserByToken($request);
        $data = [];

        if ($user_id) {
            $games = Game::select('quest_id', 'step', 'mode_id')
                ->where('user_id', $user_id)
                ->where('finished', 0)
                ->get();

            foreach ($games as $game) {
                $quest = Quest::with('city.country')
                    ->visibleTo($user_id)
                    ->select('id', 'title', 'image', 'city_id', 'paid', 'slug', 'ar')
                    ->where('id', $game->quest_id)
                    ->first();

                if ($quest) {
                    $questData = $quest->getData($game->step, $game->mode_id);
                    $questData['paid'] = (bool) $quest->paid;
                    $questData['available'] = true;
                    $questData['country_title'] = $quest->city->country->title ?? 'Другие';
                    $data[] = $questData;
                }
            }

            $this->response->toggleSuccess();
        } else {
            $this->response->setStatus(401);
        }

        $this->response->setData($data);
        return $this->response->responseData();
    }

    public function purchased(Request $request)
    {
        $user_id = User::autoriseUserByToken($request);
        $data = [];

        if ($user_id) {
            $user = User::find($user_id);

            if ($user) {
                $quests = $user->purchasedQuests()
                    ->visibleTo($user_id)
                    ->with('city')
                    ->select('quests.id', 'quests.title', 'quests.image', 'quests.city_id', 'quests.slug', 'quests.ar')
                    ->get();

                foreach ($quests as $quest) {
                    $data[] = [
                        'id' => $quest->id,
                        'title' => $quest->title,
                        'image' => $quest->getImage(),
                        'city' => $quest->city->title ?? '',
                        'slug' => $quest->slug,
                        'ar' => (bool) $quest->ar,
                    ];
                }
            }

            $this->response->toggleSuccess();
        } else {
            $this->response->setStatus(401);
        }

        $this->response->setData($data);
        return $this->response->responseData();
    }

    public function buy(Request $request)
    {
        $user_id = User::autoriseUserByToken($request);

        if (!$user_id) {
            return response()->json([
                'success' => 0,
                'error' => 'Пользователь не авторизован',
            ], 401);
        }

        $quest_id = (int) $request->get('quest_id');
        $quest = Quest::visibleTo($user_id)->find($quest_id);

        if (!$quest) {
            return response()->json([
                'success' => 0,
                'error' => 'Квест не найден',
            ], 404);
        }

        $paymentReference = $request->get('invoice_id') ?: $request->get('purchase_token') ?: $request->get('token');
        $store = $request->get('store');

        $purchase = $this->verifyPurchase(
            $paymentReference,
            $store,
            config(($store === 'google' ? 'google_play' : 'rustore') . '.products.quest'),
            $user_id, 'quest', $quest_id
        );

        if (!$purchase) {
            return response()->json([
                'success' => 0,
                'error' => 'Некорректный токен оплаты или ошибка проверки',
            ]);
        }

        $user = User::find($user_id);
        $fulfillment = $this->fulfillVerifiedPurchase(
            $purchase,
            $user_id,
            'quest',
            $quest_id,
            function () use ($user, $quest_id) {
                $user->purchasedQuests()->syncWithoutDetaching([$quest_id]);
            }
        );

        if ($fulfillment === 'conflict') {
            return response()->json([
                'success' => 0,
                'error' => 'Эта покупка уже была использована',
            ]);
        }

        return response()->json(['success' => 1]);
    }

    private function getCountryId(Request $request)
    {
        $country_id = $request->get('country_id');

        if (!$country_id) {
            $defaultCountry = Country::where('published', 1)->first();
            $country_id = $defaultCountry ? $defaultCountry->id : 0;
        }

        return $country_id;
    }
}
