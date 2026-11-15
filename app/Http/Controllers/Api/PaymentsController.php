<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Quest;
use App\Models\Game;
use App\Services\GooglePlayBilling;

class PaymentsController extends Controller
{
    public function status()
    {
        return response()->json(['success' => 1, 'data' => [
            'google' => app(GooglePlayBilling::class)->ready(),
            'rustore' => (bool) (config('rustore.key_id') && config('rustore.private_key')
                && config('rustore.app_id') && Schema::hasTable('ru_store_purchases')),
        ]]);
    }

    public function googleIntent(Request $request, GooglePlayBilling $billing)
    {
        if (!$billing->ready()) return response()->json(['success' => 0, 'error' => 'Покупки через Google Play пока не настроены'], 503);
        $userId = User::autoriseUserByToken($request);
        $purpose = $request->input('purpose');
        $target = filter_var($request->input('target_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$userId) return response()->json(['success' => 0, 'error' => 'Пользователь не авторизован'], 401);
        $user = User::find($userId);
        if (!$user->email && !$user->vk_id && !$user->yandex_id) {
            return response()->json(['success' => 0, 'error' => 'Для покупки войди в свой аккаунт']);
        }
        if (!is_string($purpose) || !in_array($purpose, ['quest', 'hints', 'skips'], true) || !$target) {
            return response()->json(['success' => 0, 'error' => 'Неверные данные покупки'], 400);
        }
        if (!Quest::isVisibleToUser($target, $userId)) {
            return response()->json(['success' => 0, 'error' => 'Квест не найден'], 404);
        }
        if ($purpose === 'quest') {
            $quest = Quest::find($target);
            if (!$quest || !$quest->paid || !$quest->published || $user->hasQuestAccess($target)) {
                return response()->json(['success' => 0, 'error' => 'Квест недоступен для покупки'], 400);
            }
        } else {
            if (!Game::where('user_id', $userId)->where('quest_id', $target)->exists()) {
                return response()->json(['success' => 0, 'error' => 'Игра не найдена'], 404);
            }
            $quest = Quest::find($target);
            if (!$quest || !$quest->canPurchaseExtra($purpose)) {
                return response()->json(['success' => 0, 'error' => 'Покупка дополнительных подсказок или пропусков отключена для этого квеста'], 403);
            }
        }
        return response()->json(['success' => 1, 'data' => $billing->createIntent($userId, $purpose, $target)]);
    }

    public function googleComplete(Request $request, GooglePlayBilling $billing)
    {
        if (!$billing->ready()) return response()->json(['success' => 0, 'error' => 'Покупки через Google Play пока не настроены'], 503);
        $userId = User::autoriseUserByToken($request);
        if (!$userId) return response()->json(['success' => 0, 'error' => 'Пользователь не авторизован'], 401);
        $intentId = $request->input('intent_id');
        $intent = is_string($intentId) ? DB::table('google_play_purchase_intents')
            ->where('id', $intentId)->where('user_id', $userId)->first() : null;
        if (!$intent) return response()->json(['success' => 0, 'error' => 'Покупка не найдена для этого аккаунта'], 400);
        if (!Quest::isVisibleToUser($intent->target_id, $userId)) {
            return response()->json(['success' => 0, 'error' => 'Квест не найден'], 404);
        }
        // Reuse the same entitlement code as the ordinary purchase routes.
        // Google verification additionally binds the receipt to this intent, user, product and target.
        $request->merge(['store' => 'google', 'invoice_id' => null, 'token' => null,
            'quest_id' => $intent->target_id, 'type' => $intent->purpose]);
        $result = $intent->purpose === 'quest'
            ? app(QuestsController::class)->buy($request)
            : app(GamesController::class)->buyExtras($request, $intent->target_id);
        $body = $result instanceof \Illuminate\Http\JsonResponse ? $result->getData(true) : $result;
        $body['purchase_context'] = ['purpose' => $intent->purpose, 'target_id' => $intent->target_id];
        return response()->json($body);
    }
}
