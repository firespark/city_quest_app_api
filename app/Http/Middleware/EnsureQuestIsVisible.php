<?php

namespace App\Http\Middleware;

use App\Models\Quest;
use App\Models\Response;
use App\Models\User;
use Closure;

class EnsureQuestIsVisible
{
    public function handle($request, Closure $next)
    {
        $questId = $request->route('quest_id') ?? $request->route('id');
        if (!Quest::isVisibleToUser($questId)) {
            // Read the existing authenticated account; never create a guest account here.
            $token = $request->bearerToken();
            $userId = $token ? User::where('token', hash('sha256', $token))
                ->where('active', 1)->value('id') : null;
            if (!Quest::isVisibleToUser($questId, $userId)) {
                $response = new Response;
                $response->setStatus(404);
                $response->setError('Квест не найден');
                return response()->json($response->responseData());
            }
        }
        return $next($request);
    }
}
