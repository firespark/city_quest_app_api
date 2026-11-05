<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Models\UnverifiedEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;



class AuthController extends ApiController
{
    
    public function login(Request $request)
    {

        $token = $request->bearerToken();

        if($token)
        {
            $api_token = hash('sha256', $token);

            $email = $request->get('email');
            $password = $request->get('password');
            
            if( $email && $password ) 
            {
                $user = User::select('id', 'password', 'token', 'logged_in')
                    ->where('email', $email)->where('active', 1)->first();

                if ($user && Hash::check($password, $user->password))
                {
                    
                    $user->logged_in = 1;
                    $user->token = $api_token;

                    if($user->save())
                    {

                        $this->response->toggleSuccess();

                    }
                    else
                    {
                        $this->response->setStatus(500);
                    }



                }
                else
                {
                    $this->response->setError('Неправильный Email или Пароль');
                }
                
            }

            else
            {
                $this->response->setError('Не все данные переданы');
            }
        }
        else
        {
            $this->response->setStatus(401);
        }

        return $this->response->responseData();
    } 

    private function verifyGoogleIdToken($idToken)
    {
        if (!is_string($idToken) || $idToken === '' || strlen($idToken) > 16384) {
            return ['success' => false, 'data' => null];
        }
        try {
            // Google verifies the signature; claims are additionally bound to our clients.
            $response = \Illuminate\Support\Facades\Http::acceptJson()
                ->withOptions(['connect_timeout' => 5])->timeout(10)
                ->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $idToken]);
            $data = $response->json();
            if (!$response->successful() || !is_array($data)) return ['success' => false, 'data' => null];
            $webClient = (string) config('social.google_web_client_id');
            $mobileClient = (string) config('social.google_presenter_id');
            $audience = $data['aud'] ?? '';
            $presenter = $data['azp'] ?? $audience;
            $validClient = $webClient !== ''
                ? $audience === $webClient && in_array($presenter, array_filter([$webClient, $mobileClient]), true)
                : $mobileClient !== '' && $presenter === $mobileClient;
            $valid = $validClient
                && in_array($data['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)
                && (int) ($data['exp'] ?? 0) > time()
                && in_array($data['email_verified'] ?? false, [true, 'true'], true)
                && is_string($data['sub'] ?? null) && $data['sub'] !== ''
                && is_string($data['email'] ?? null) && filter_var($data['email'], FILTER_VALIDATE_EMAIL);
            return ['success' => (bool) $valid, 'data' => $valid ? $data : null];
        } catch (\Throwable $e) {
            return ['success' => false, 'data' => null];
        }
    }

    private function verifyGoogleAccessToken($accessToken)
    {
        $clientId = (string) config('social.google_web_client_id');
        if ($clientId === '' || !is_string($accessToken) || $accessToken === '' || strlen($accessToken) > 16384) {
            return ['success' => false, 'data' => null];
        }
        try {
            $response = \Illuminate\Support\Facades\Http::acceptJson()
                ->withOptions(['connect_timeout' => 5, 'query' => ['access_token' => $accessToken]])->timeout(10)
                ->post('https://www.googleapis.com/oauth2/v2/tokeninfo');
            $info = $response->json();
            if (!$response->successful() || !is_array($info)
                || ($info['audience'] ?? '') !== $clientId || ($info['issued_to'] ?? '') !== $clientId
                || (int) ($info['expires_in'] ?? 0) <= 0
                || !in_array($info['verified_email'] ?? false, [true, 'true'], true)) {
                return ['success' => false, 'data' => null];
            }
            $profile = \Illuminate\Support\Facades\Http::acceptJson()->withToken($accessToken)
                ->withOptions(['connect_timeout' => 5])->timeout(10)
                ->get('https://www.googleapis.com/oauth2/v2/userinfo');
            $data = $profile->json();
            $valid = $profile->successful() && is_array($data)
                && is_string($data['id'] ?? null) && $data['id'] !== ''
                && $data['id'] === ($info['user_id'] ?? null)
                && in_array($data['verified_email'] ?? false, [true, 'true'], true)
                && is_string($data['email'] ?? null) && filter_var($data['email'], FILTER_VALIDATE_EMAIL)
                && $data['email'] === ($info['email'] ?? null);
            return ['success' => (bool) $valid, 'data' => $valid ? $data : null];
        } catch (\Throwable $e) {
            return ['success' => false, 'data' => null];
        }
    }

    public function loginGoogle(Request $request)
    {
        $token = $request->bearerToken();
        $idToken = $request->get('idToken');
        $accessToken = $request->get('accessToken');
        $success = false;

        if ($token && ($idToken || $accessToken)) {
            $result = $idToken ? $this->verifyGoogleIdToken($idToken) : $this->verifyGoogleAccessToken($accessToken);
            if ($result['success']) {
                $email = $result['data']['email'];
                $name = $result['data']['name'] ?? '';
                $apiToken = hash('sha256', $token);
                $user = User::where('email', $email)->first();
                if ($user && (int) $user->active !== 1) {
                    $this->response->setStatus(401);
                    $this->response->setError('Ошибка валидации пользователя');
                    return $this->response->responseData();
                }

                if ($user) {
                    User::where('token', $apiToken)->where('id', '!=', $user->id)
                        ->whereNull('email')->whereNull('vk_id')->whereNull('yandex_id')->delete();
                    User::where('token', $apiToken)->where('id', '!=', $user->id)
                        ->update(['token' => hash('sha256', random_bytes(32)), 'logged_in' => 0]);
                } else {
                    $user = User::where('token', $apiToken)->where('active', 1)->first();
                    if (!$user) {
                        $user = new User;
                        $user->password = bcrypt(Str::random(10) . time());
                        $user->active = 1;
                    }
                }

                $user->token = $apiToken;
                $user->email = $email;
                $user->logged_in = 1;
                if ($name) $user->name = $name;
                if ($user->save()) {
                    $success = true;
                    $this->response->toggleSuccess();
                }
            }
        }

        if (!$success) {
            $this->response->setStatus(401);
            $this->response->setError('Ошибка валидации пользователя');
        }
        return $this->response->responseData();
    }

    public function checkEmail(Request $request)
    {
        $email = $request->get('email');

        if($email) {

            $user = User::select('id', 'active')
                    ->where('email', $email)->first();
            if($user)
            {
                if($user->active == 1)
                {
                    $this->response->setData(['email_exists' => 1]); 
                    $this->response->toggleSuccess();
                }
                else
                {
                    $this->response->setError('Пользователь заблокирован');
                }
                
            }
            else
            {
                $this->response->setData(['email_exists' => 0]); 
                $this->response->toggleSuccess();
            }
        }
        else
        {
            $this->response->setError('Не передан емейл');
        }
        return $this->response->responseData();

        
    }

    public function sendCode(Request $request)
    {
        $email = $request->get('email');

        if ($email)
        {
            $user = User::select('id')
                    ->where('email', $email)->first();

            if($user) {
                $this->response->setError('Такой пользователь уже существует');
            }
            else {
                $unverifiedEmail = new UnverifiedEmail;
                $unverifiedEmail->email = $email;
                $code = rand(1000, 9999);
                $unverifiedEmail->code = $code;

                if($unverifiedEmail->save())
                {
                    mail($email, 'Код доступа Гагара Тур', 'Код: ' . $code);

                    $this->response->toggleSuccess();

                }
                else
                {
                    $this->response->setStatus(500);
                }
            }

        }
        else 
        {
            $this->response->setError('Не передан емейл');
        } 
            
       
        return $this->response->responseData();

        
    }

    public function sendPasswordReset(Request $request)
    {
        $email = $request->get('email');

        if ($email)
        {
            $user = User::select('id')
                    ->where('email', $email)->first();

            if(!$user) {
                $this->response->setError('Пользователь не найден');
            }
            else {
                $unverifiedEmail = new UnverifiedEmail;
                $unverifiedEmail->email = $email;
                $code = rand(1000, 9999);
                $unverifiedEmail->code = $code;

                if($unverifiedEmail->save())
                {
                    mail($email, 'Код доступа Гагара Тур', 'Код: ' . $code);

                    $this->response->toggleSuccess();

                }
                else
                {
                    $this->response->setStatus(500);
                }
            }

        }
        else 
        {
            $this->response->setError('Не передан емейл');
        } 
            
       
        return $this->response->responseData();

        
    }

    public function checkCode(Request $request)
    {
        $code = $request->get('code');
        $email = $request->get('email');
        $token = $request->bearerToken();
        $api_token = hash('sha256', $token);

        if($code)
        {
            try {
                $unverifiedId = UnverifiedEmail::select('id')
                        ->where('email', $email)->where('code', $code)->first();
                if($unverifiedId)
                {
                    $realUser = User::where('email', $email)->first();

                    if ($realUser) {
                        $this->response->toggleSuccess();
                    } 
                    else 
                    {
                        $user = User::select('id', 'password', 'token', 'name', 'email')
                        ->where('token', $api_token)->first();

                        if(!$user) {
                            $user = new User;
                            $user->token = $api_token;
                            $user->active = 1;
                        }

                        $user->email = $email;
                        $user->name = substr($email, 0, strpos($email, '@'));
                        
                        $user->password = bcrypt($user->createToken());

                        if($user->save())
                        {
                            $this->response->toggleSuccess();
                        }
                        else
                        {
                            $this->response->setStatus(500);
                        }
                    }
                }
                else
                {
                    $this->response->setError('Неправильный код');
                }
            } 
            catch (\Exception $e) {
                $this->response->setError('Произшла ошибка');
            }
        }
        else
        {
            $this->response->setError('Не передан код');
        }
        
        return $this->response->responseData();
    }

    public function changePassword(Request $request)
    {
        $code = $request->get('code');
        $email = $request->get('email');
        $password = $request->get('password');
        
        if( $password && $email ) 
        {
            if(strlen($password) >= 8) {
                $unverifiedId = UnverifiedEmail::select('id')->where('email', $email)->where('code', $code)->first();
                $user = User::select('id', 'password', 'active', 'logged_in')->where('email', $email)->first();
                if ($user && $unverifiedId)
                {
                    UnverifiedEmail::where('email', $email)->delete();
                    $user->password = bcrypt($password);
                    $user->active = 1;
                    $user->logged_in = 1;

            
                    if($user->save())
                    {
                        
                        $this->response->toggleSuccess();

                    }
                    else
                    {
                        $this->response->setStatus(500);
                    }

                }
                else
                {
                    $this->response->setError('Неправильный Код доступа');
                }
            }
            else
            {
                $this->response->setError('Пароль должен состоять минимум из 8 символов');
            }
            
        }

        else
        {
            $this->response->setError('Не все данные переданы');
        }
        

        return $this->response->responseData();
    }




}
