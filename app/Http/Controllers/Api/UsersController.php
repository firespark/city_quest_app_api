<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Models\Mode;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class UsersController extends ApiController
{
    public function get(Request $request)
    {
        $token = $request->bearerToken();

        if($token)
        {
            $api_token = hash('sha256', $token);
            
            $user = User::select('id', 'name', 'email', 'vk_id', 'yandex_id', 'notes')
                ->where('token', $api_token)
                ->where(function ($query) {
                    $query->whereNotNull('email')
                        ->orWhereNotNull('vk_id')
                        ->orWhereNotNull('yandex_id');
                })
                ->where('active', 1)
                ->first();


            if($user)
            {
                $data['id'] = $user->id;
                $data['name'] = $user->name;
                $data['email'] = $user->email;
                $data['vk_id'] = $user->vk_id;
                $data['yandex_id'] = $user->yandex_id;
                $data['notes'] = $user->notes;

                $this->response->setData($data);
                $this->response->toggleSuccess();
            }
            else
            {
                $this->response->setStatus(401);
                $this->response->setError('Пожалуйста, авторизуйся');
            }
        }
        else
        {
            $this->response->setStatus(401);
        }

        return $this->response->responseData();
    }

    public function saveName(Request $request)
    {
        $token = $request->bearerToken();

        if($token)
        {
            $api_token = hash('sha256', $token);
            
            $user = User::select('id', 'name')
                ->where('token', $api_token)
                ->where(function ($query) {
                    $query->whereNotNull('email')
                        ->orWhereNotNull('vk_id')
                        ->orWhereNotNull('yandex_id');
                })
                ->where('active', 1)
                ->first();

            if($user)
            {
                $name = $request->input('name');
                $validator = Validator::make(['name' => is_string($name) ? trim($name) : $name], [
                    'name' => ['required', 'string', 'max:60'],
                ], [
                    'name.required' => 'Введи имя',
                    'name.string' => 'Введи имя текстом',
                    'name.max' => 'Имя должно быть не длиннее 60 символов',
                ]);
                if ($validator->fails()) {
                    $this->response->setStatus(422);
                    $this->response->setError($validator->errors()->first('name'));
                    return $this->response->responseData();
                }

                $user->name = $validator->validated()['name'];

                if($user->save()) {
                    $this->response->toggleSuccess();
                } else {
                    $this->response->setStatus(500);
                }
            }
            else {
                $this->response->setStatus(401);
            }
        }
        else {
            $this->response->setStatus(401);
        }

        return $this->response->responseData();
    }

    public function saveNotes(Request $request)
    {
        $token = $request->bearerToken();

        if($token)
        {
            $api_token = hash('sha256', $token);
            
            $user = User::select('id', 'notes')
                ->where('token', $api_token)
                ->where(function ($query) {
                    $query->whereNotNull('email')
                        ->orWhereNotNull('vk_id')
                        ->orWhereNotNull('yandex_id');
                })
                ->where('active', 1)
                ->first();

            if($user)
            {
                $user->notes = $request->get('notes');

                if($user->save()) {
                    $this->response->toggleSuccess();
                } else {
                    $this->response->setStatus(500);
                }
            }
            else {
                $this->response->setStatus(401);
            }
        }
        else {
            $this->response->setStatus(401);
        }

        return $this->response->responseData();
    }

    public function savePassword(Request $request)
    {
        $token = $request->bearerToken();

        if($token)
        {
            $api_token = hash('sha256', $token);
            
            $user = User::select('id', 'password')
                ->where('token', $api_token)
                ->whereNotNull('email')
                ->where('active', 1)
                ->first();

            if($user)
            {
                $password = $request->get('password');
                $user->password = bcrypt($password);

                if($user->save()) {
                    $this->response->toggleSuccess();
                } else {
                    $this->response->setStatus(500);
                }
            }
            else {
                $this->response->setStatus(401);
            }
        }
        else {
            $this->response->setStatus(401);
        }

        return $this->response->responseData();
    }

    public function testDelete()
    {
        $users = User::all();
        foreach ($users as $user) {
            $user->delete(); 
        }
    }

    public function getStatus(Request $request)
    {
        $token = $request->bearerToken();
        $status = 1;

        if($token)
        {
            $api_token = hash('sha256', $token);
            
            $user = User::select('id')->where('token', $api_token)->where('active', 1)->first();

            if($user)
            {
                $games = $user->games()->where('finished',1)->get();
               
                if ($games->isNotEmpty()){
                    $modes_arr = [];
                    foreach ($games as $game) {
                        if (isset($modes_arr[$game->mode_id])){
                            $modes_arr[$game->mode_id] = $modes_arr[$game->mode_id] + 1;
                        }
                        else {
                            $modes_arr[$game->mode_id] = 1;
                        }
                    }
                    if (!empty($modes_arr)){
                        $max_value = max($modes_arr);
                        $keys_with_max_value = array_keys($modes_arr, $max_value);
                        $max_key = max($keys_with_max_value);
                        $status = $max_key;
                    }
                }

                $mode = Mode::select('title')->where('id', $status)->first();
                if ($mode) 
                {
                    $this->response->setData($mode->title);
                    $this->response->toggleSuccess();
                }
                else {
                    $this->response->setStatus(401);
                }
            }
            else {
                $this->response->setStatus(401);
            }
        }
        else {
            $this->response->setStatus(401);
        }

        return $this->response->responseData();
    }
}
