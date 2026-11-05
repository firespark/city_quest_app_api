<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class SocialAuthController extends ApiController
{
    public function loginVk(Request $request)
    {
        return $this->loginProvider($request, 'vk');
    }

    public function loginYandex(Request $request)
    {
        return $this->loginProvider($request, 'yandex');
    }

    private function loginProvider(Request $request, string $provider)
    {
        $token = $request->bearerToken();
        $accessToken = $request->get('accessToken');

        if (!$token || !is_string($accessToken) || $accessToken === '' || strlen($accessToken) > 16384) {
            return $this->failure('Не переданы данные для входа', 401);
        }

        $clientId = config('social.' . $provider . '_client_id');
        $webClientId = config('social.' . $provider . '_web_client_id');
        $requestedClientId = $request->get('clientId');
        $allowedClients = array_values(array_filter(array_map('strval', [$clientId, $webClientId])));

        if ($requestedClientId !== null) {
            if (!is_string($requestedClientId) || !in_array($requestedClientId, $allowedClients, true)) {
                return $this->failure('Этот способ входа пока не настроен', 401);
            }
            $clientId = $requestedClientId;
        }

        if (!$clientId) {
            return $this->failure('Этот способ входа пока не настроен', 500);
        }

        try {
            if ($provider === 'vk') {
                $result = Http::acceptJson()->withOptions(['connect_timeout' => 5])->timeout(10)
                    ->asForm()
                    ->post(
                        'https://id.vk.ru/oauth2/user_info?client_id=' . rawurlencode($clientId),
                        ['access_token' => $accessToken]
                    );

                $body = $result->json();
                $profile = is_array($body) ? ($body['user'] ?? null) : null;

                $id = is_array($profile) ? ($profile['user_id'] ?? null) : null;
                $name = is_array($profile)
                    ? trim(($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? ''))
                    : '';
            } else {
                $result = Http::acceptJson()->withOptions(['connect_timeout' => 5])->timeout(10)
                    ->withHeaders([
                        'Authorization' => 'OAuth ' . $accessToken,
                    ])
                    ->get('https://login.yandex.ru/info', [
                        'format' => 'json',
                    ]);

                $body = $result->json();

                if (!is_array($body) || (string) ($body['client_id'] ?? '') !== (string) $clientId) {
                    return $this->failure('Токен не принадлежит этому приложению', 401);
                }

                $id = $body['id'] ?? null;
                $name = $body['display_name'] ?? $body['real_name'] ?? '';
            }

            if (
                !$result->successful()
                || !is_array($body)
                || isset($body['error'])
                || (!is_string($id) && !is_int($id))
                || !preg_match('/^[0-9]{1,64}$/D', (string) $id)
            ) {
                return $this->failure('Не удалось подтвердить аккаунт провайдера', 401);
            }
        } catch (\Throwable $e) {
            return $this->failure('Сервис входа недоступен. Попробуй позже', 500);
        }

        $column = $provider . '_id';
        $apiToken = hash('sha256', $token);

        $user = User::where($column, (string) $id)->first();
        if ($user && (int) $user->active !== 1) {
            return $this->failure('Не удалось выполнить вход', 401);
        }

        if ($user) {
            User::where('token', $apiToken)
                ->where('id', '!=', $user->id)
                ->whereNull('email')
                ->whereNull('vk_id')
                ->whereNull('yandex_id')
                ->delete();
            User::where('token', $apiToken)->where('id', '!=', $user->id)
                ->update(['token' => hash('sha256', random_bytes(32)), 'logged_in' => 0]);

            $user->token = $apiToken;
            $user->logged_in = 1;

            if ($name) {
                $user->name = $name;
            }
        } else {
            $user = User::where('token', $apiToken)
                ->where('active', 1)
                ->first();

            if (!$user) {
                $user = User::add($apiToken);
            }

            $user->$column = (string) $id;
            $user->logged_in = 1;

            if ($name) {
                $user->name = $name;
            }
        }

        if (!$user->save()) {
            return $this->failure('Не удалось выполнить вход', 500);
        }

        $this->response->toggleSuccess();

        return $this->response->responseData();
    }

    private function failure(string $message, int $status)
    {
        $this->response->setStatus($status);
        $this->response->setError($message);

        return $this->response->responseData();
    }
}
