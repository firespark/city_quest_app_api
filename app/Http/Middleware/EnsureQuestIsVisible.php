<?php

namespace App\Http\Middleware;

use App\Models\Quest;
use App\Models\Response;
use App\Models\Sight;
use App\Models\User;
use Closure;

class EnsureQuestIsVisible
{
    public function handle($request, Closure $next)
    {
        $questId = $request->route('quest_id') ?? $request->route('id');
        $userId = null;
        if (!Quest::isVisibleToUser($questId)) {
            // Read the existing authenticated account; never create a guest account here.
            $token = $request->bearerToken();
            $userId = $token ? User::where('token', hash('sha256', $token))
                ->where('active', 1)->value('id') : null;
        }
        if (!Quest::isVisibleToUser($questId, $userId) || !Quest::whereKey($questId)->exists()) {
            return $this->notFound('Квест не найден');
        }

        $sights = Sight::where('quest_id', $questId);
        if (!(clone $sights)->exists() && $sights->onlyTrashed()->exists()) {
            return $this->notFound('В квесте пока нет доступных достопримечательностей');
        }

        return $next($request);
    }

    private function notFound(string $message)
    {
        $response = new Response;
        $response->setStatus(404);
        $response->setError($message);

        return response()->json($response->responseData());
    }
}
