<?php

namespace App\Http\Controllers\Api;

use App\Models\Gameitem;
use App\Models\User;
use App\Models\Quest;
use App\Models\Sight;
use App\Models\Game;
use App\Http\Controllers\Controller;
use App\Services\QuestAnswer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mail;

class GamesController extends ApiController
{


    public function get(Request $request, $quest_id)
    {
        $user_id = User::autoriseUserByToken($request);
        $user = User::find($user_id);

        if ($user) {

            if (!$user->hasQuestAccess($quest_id)) {
                $this->response->setStatus(402);
                $this->response->setError('Этот тур необходимо приобрести');
                return $this->response->responseData();
            }

            $game = Game::where('user_id', $user->id)
                ->where('quest_id', $quest_id)
                ->first();

            if (!$game) {
                $quest = Quest::select('skips_number', 'hints_number')->where('id', $quest_id)->first();

                if (!empty($quest)) {
                    $game = new Game;
                    $game->user_id = $user->id;
                    $game->quest_id = $quest_id;
                    $game->step = 0;
                    $game->skips_number = $quest->skips_number;
                    $game->hints_number = $quest->hints_number;
                    $game->mode_id = 1;
                    $game->format_id = 1;
                    $game->save();
                }
            }

            $data = $game->getData($quest_id, $user_id);
            $this->response->setData($data);
            $this->response->toggleSuccess();
        } else {
            $this->response->setStatus(401);
        }

        return $this->response->responseData();
    }



    public function next(Request $request, $quest_id)
    {
        $user_id = User::autoriseUserByToken($request);
        if (!$user_id) {
            $this->response->setStatus(401);
            return $this->response->responseData();
        }

        return DB::transaction(function () use ($request, $quest_id, $user_id) {
            $game = Game::where('user_id', $user_id)
                ->where('quest_id', $quest_id)
                ->lockForUpdate()
                ->first();
            if (!$game) {
                $this->response->setStatus(404);
                return $this->response->responseData();
            }
            if ($game->clampStep()) {
                $this->response->setStatus(409);
                $this->response->setError('Маршрут изменился. Перезагрузи приложение, чтобы продолжить с последней доступной достопримечательности.');
                return $this->response->responseData();
            }
            if ((int) $game->status !== 2) {
                $this->response->setStatus(403);
                return $this->response->responseData();
            }

            $isTour = (int) $game->format_id === 2;
            $atLastSight = $game->is_finish($quest_id, $game->step, $game->status);
            if ($request->isMethod('post')
                && (!$isTour || !$atLastSight || filter_var($request->input('step'), FILTER_VALIDATE_INT) !== (int) $game->step)) {
                $this->response->setStatus(409);
                $this->response->setError('Заверши экскурсию с последней доступной точки маршрута.');
                return $this->response->responseData();
            }

            if ($isTour) {
                if ($atLastSight) {
                    if (!$game->finished) {
                        $game->finished = 1;
                        $game->save();
                    }
                } else {
                    $game->step = Sight::where('quest_id', $quest_id)->where('step', '>', $game->step)
                        ->orderBy('step')->value('step') ?? $game->step;
                    $game->save();
                }
            } elseif (!$atLastSight) {
                $game->updateStatus();
            }

            $this->response->setData($game->getData($quest_id, $user_id, null, $atLastSight));
            $this->response->toggleSuccess();
            return $this->response->responseData();
        });
    }

    public function checkAnswer(Request $request, $quest_id)
    {
        $quest_answer = $request->get('quest_answer');
        $answerNumber = $request->get('answer_number');
        if (is_array($quest_answer) && $quest_answer && in_array($answerNumber, [1, 2, '1', '2'], true)) {
            $task_number = (int) $answerNumber - 1;

            $user_id = User::autoriseUserByToken($request);

            if ($user_id) {

                $game = Game::where('user_id', $user_id)
                    ->where('quest_id', $quest_id)
                    ->first();

                if (!empty($game)) {
                if ($game->clampStep()) {
                    $this->response->setStatus(409);
                    $this->response->setError('Маршрут изменился. Перезагрузи приложение, чтобы продолжить с последней доступной достопримечательности.');
                    return $this->response->responseData();
                }


                    $sight = Sight::where('quest_id', $quest_id)->where('step', $game->step)->first();

                    if (!empty($sight)) {

                        $answerData = $sight->checkAnswer($quest_answer, $answerNumber);

                        if (!$answerData['errors'] && $game->status == $task_number) {
                            $game->updateStatus();
                            $game->hint = 0;
                        }

                        $data = $game->getData($quest_id, $user_id);
                        $data['inputResults'] = $answerData['inputResults'];
                        $data['errors'] = $answerData['errors'];

                        $this->response->setData($data);

                        $this->response->toggleSuccess();


                    } else {
                        $this->response->setStatus(404);
                        $this->response->setError('Достопримечательность не найдена');
                    }
                } else {
                    $this->response->setStatus(404);
                }
            } else {
                $this->response->setStatus(401);
            }
        } else {
            $this->response->setError('Неправильный ответ');
        }

        return $this->response->responseData();


    }

    public function checkFinishAnswer(Request $request, $quest_id)
    {
        $user = User::find(User::autoriseUserByToken($request));
        if (!$user) {
            $this->response->setStatus(401);
            return $this->response->responseData();
        }
        if (!$user->hasQuestAccess($quest_id)) {
            $this->response->setStatus(402);
            $this->response->setError('Этот тур необходимо приобрести');
            return $this->response->responseData();
        }

        return DB::transaction(function () use ($request, $quest_id, $user) {
            $game = Game::where('user_id', $user->id)->where('quest_id', $quest_id)->lockForUpdate()->first();
            if (!$game) {
                $this->response->setStatus(404);
                return $this->response->responseData();
            }

            $quest = Quest::findOrFail($quest_id);
            if ((int) $game->format_id === 2 || $game->clampStep() || (int) $game->step < 1
                || !$game->is_finish($quest_id, $game->step, $game->status)) {
                $this->response->setStatus(403);
                return $this->response->responseData();
            }

            if (!$game->finished) {
                $answers = $request->input('quest_answer');
                if (!is_array($answers)) {
                    $legacyAnswer = $request->input('answer');
                    $answers = is_string($legacyAnswer) ? [$legacyAnswer] : [];
                }
                $result = QuestAnswer::check($answers, (string) $quest->finish_answer);
                if ($result['errors']) {
                    $this->response->setData($result);
                    $this->response->toggleSuccess();
                    return $this->response->responseData();
                }
                $game->finished = 1;
                $game->save();
            }

            $this->response->setData($game->getData($quest_id, $user->id));
            $this->response->toggleSuccess();
            return $this->response->responseData();
        });
    }

    public function getHint(Request $request, $quest_id)
    {
        $user_id = User::autoriseUserByToken($request);

        if ($user_id) {

            $game = Game::where('user_id', $user_id)->where('quest_id', $quest_id)->first();

            if (!empty($game)) {
                if ($game->clampStep()) {
                    $this->response->setStatus(409);
                    $this->response->setError('Маршрут изменился. Перезагрузи приложение, чтобы продолжить с последней доступной достопримечательности.');
                    return $this->response->responseData();
                }

                $sight = Sight::select('id')->where('quest_id', $quest_id)->where('step', $game->step)->first();

                if (!empty($sight)) {
                    $gameItem = Gameitem::where('game_id', $game->id)->where('step', $game->step)->first();

                    if (!$gameItem) {
                        $gameItem = new Gameitem;

                        $gameItem->game_id = $game->id;
                        $gameItem->step = $game->step;
                    }


                    if (
                        ($gameItem->hint1 && ($game->status == 0)) ||
                        ($gameItem->hint2 && ($game->status == 1))
                    ) {
                        $this->response->setError('Подсказка уже использована.');
                    } elseif ($game->hints_number < 1) {
                        $this->response->setError('Подсказок больше нет.');
                    } else {
                        switch ($game->status) {
                            case 0:
                                $gameItem->hint1 = 1;
                                break;

                            case 1:
                                $gameItem->hint2 = 1;
                                break;
                        }

                        $game->hints_number--;


                        if ($game->save() && $gameItem->save()) {
                            $data = $game->getData($quest_id, $user_id);

                            $this->response->setData($data);
                            $this->response->toggleSuccess();

                        } else {
                            $this->response->setStatus(500);
                        }
                    }
                } else {
                    $this->response->setStatus(404);
                    $this->response->setError('Достопримечательность не найдена');
                }
            } else {
                $this->response->setStatus(404);
            }

        } else {
            $this->response->setStatus(401);
        }

        return $this->response->responseData();
    }

    public function sendSkip($comment, $question_num, $quest_id, $step)
    {

        if ($comment) {
            $sight = Sight::select('title')->where('quest_id', $quest_id)->where('step', $step)->first();
            $quest = Quest::select('title')->where('id', $quest_id)->first();
            $send_message = 'Квест-тур: ' . $quest->title . '<br>';
            $send_message .= 'Достопримечательность: ' . $sight->title . '<br>';
            $send_message .= 'Вопрос номер: ' . $question_num . '<br>';
            $send_message .= 'Комментарий: ' . $comment . '<br>';

            Mail::send([], [], function ($message) use ($send_message) {
                $message->to(env('MAIL_TO_ADDRESS'));
                $message->subject('Гагара Тур приложение. Отчёт о пропуске задания.');
                $message->setBody($send_message, 'text/html');
            });

        }

    }

    public function getSkip(Request $request, $quest_id)
    {
        $user_id = User::autoriseUserByToken($request);

        if ($user_id) {

            $game = Game::where('user_id', $user_id)->where('quest_id', $quest_id)->first();

            if (!empty($game)) {
                if ($game->clampStep()) {
                    $this->response->setStatus(409);
                    $this->response->setError('Маршрут изменился. Перезагрузи приложение, чтобы продолжить с последней доступной достопримечательности.');
                    return $this->response->responseData();
                }


                $gameItem = Gameitem::where('game_id', $game->id)->where('step', $game->step)->first();

                if (!$gameItem) {
                    $gameItem = new Gameitem;

                    $gameItem->game_id = $game->id;
                    $gameItem->step = $game->step;
                }


                if (
                    ($gameItem->skip1 && ($game->status == 0)) ||
                    ($gameItem->skip2 && ($game->status == 1))
                ) {
                    $this->response->setError('Пропуск уже использован.');
                } elseif ($game->skips_number < 1) {
                    $this->response->setError('Пропусков больше нет.');
                } else {
                    $reason_id = $request->get('reason_id');
                    $comment = $request->get('comment');

                    if ($reason_id == 3) {
                        $this->sendSkip($comment, $game->status + 1, $quest_id, $game->step);
                    }

                    switch ($game->status) {
                        case 0:
                            $gameItem->skip1 = $reason_id;
                            $gameItem->skip_comment_1 = $comment;
                            $game->status = 1;
                            break;

                        case 1:
                            $gameItem->skip2 = $reason_id;
                            $gameItem->skip_comment_2 = $comment;
                            $game->status = 2;
                            break;
                    }
                    $game->skips_number--;


                    if ($game->save() && $gameItem->save()) {
                        $data = $game->getData($quest_id, $user_id);

                        $this->response->setData($data);
                        $this->response->toggleSuccess();

                    } else {
                        $this->response->setStatus(500);
                    }
                }

            } else {
                $this->response->setStatus(404);
            }

        } else {
            $this->response->setStatus(401);
        }

        return $this->response->responseData();
    }

    public function reset(Request $request, $quest_id)
    {

        $user_id = User::autoriseUserByToken($request);

        if ($user_id) {

            $game = Game::where('user_id', $user_id)->where('quest_id', $quest_id)->first();

            if (!empty($game)) {

                $game = $game->delete();
                $this->response->toggleSuccess();

            } else {
                $this->response->setStatus(404);
            }

        } else {
            $this->response->setStatus(401);
        }

        return $this->response->responseData();
    }


    /*public function setMode(Request $request, $quest_id)
    {
        $user_id = User::autoriseUserByToken($request);
        $user = User::find($user_id);

        if ($user) {

            if (!$user->hasQuestAccess($quest_id)) {
                $this->response->setStatus(402);
                $this->response->setError('Этот тур необходимо приобрести');
                return $this->response->responseData();
            }

            $quest = Quest::select('skips_number', 'hints_number')->where('id', $quest_id)->first();

            if (!empty($quest)) {

                $game = Game::where('user_id', $user->id)
                    ->where('quest_id', $quest_id)
                    ->first();

                if (!$game) {
                    $game = new Game;
                    $game->user_id = $user->id;
                    $game->quest_id = $quest_id;
                    $game->step = 1;
                    $game->skips_number = $quest->skips_number;
                    $game->hints_number = $quest->hints_number;
                }

                $game->mode_id = $request->get('mode_id');

                if ($game->save()) {
                    $data = $game->getData($quest_id, $user->id);
                    $this->response->setData($data);
                    $this->response->toggleSuccess();
                } else {
                    $this->response->setStatus(500);
                }
            } else {
                $this->response->setStatus(404);
            }
        } else {
            $this->response->setStatus(401);
        }

        return $this->response->responseData();
    }*/

    public function getLevel(Request $request, $quest_id, $level)
    {
        $user_id = User::autoriseUserByToken($request);
        $user = User::find($user_id);

        if ($user) {
            if (!$user->hasQuestAccess($quest_id)) {
                $this->response->setStatus(402);
                $this->response->setError('Этот тур необходимо приобрести');
                return $this->response->responseData();
            }

            $game = Game::where('user_id', $user_id)->where('quest_id', $quest_id)->first();

            if (!$game) {
                $this->response->setStatus(404);
                return $this->response->responseData();
            }

            $data = $game->getData($quest_id, $user_id, $level);

            $this->response->setData($data);
            $this->response->toggleSuccess();
        } else {
            $this->response->setStatus(401);
        }

        return $this->response->responseData();
    }

    public function setFormat(Request $request, $quest_id)
    {
        $user_id = User::autoriseUserByToken($request);

        if ($user_id) {
            return DB::transaction(function () use ($request, $quest_id, $user_id) {
                $game = Game::where('user_id', $user_id)->where('quest_id', $quest_id)->lockForUpdate()->first();

                if ($game) {

                    if ((int) $game->step !== 0) {
                        $this->response->setStatus(403);
                        $this->response->setError('Формат можно выбрать только перед началом прохождения');
                        return $this->response->responseData();
                    }

                    $format = filter_var($request->input('format_id'), FILTER_VALIDATE_INT);
                    if (!in_array($format, [1, 2], true)) {
                        $this->response->setStatus(403);
                        $this->response->setError('Неверный формат игры');
                        return $this->response->responseData();
                    }

                    $quest = Quest::find($quest_id);
                    if ($format === 2 && !$quest->tour_enabled) {
                        $this->response->setStatus(403);
                        $this->response->setError('Режим экскурсии отключён для этого квеста');
                        return $this->response->responseData();
                    }
                    $firstStep = Sight::where('quest_id', $quest_id)->min('step');
                    if ($firstStep === null) {
                        $this->response->setStatus(404);
                        $this->response->setError('В квесте пока нет достопримечательностей');
                        return $this->response->responseData();
                    }
                    $game->format_id = $format;
                    $game->step = $firstStep;

                    if ($game->format_id == 2) {
                        $game->status = 2;
                    } else {
                        $game->status = 0;
                    }

                    if ($game->save()) {
                        $this->resetGameItemsSkips($game->id);
                        $data = $game->getData($quest_id, $user_id);
                        $this->response->setData($data);
                        $this->response->toggleSuccess();
                    } else {
                        $this->response->setStatus(500);
                    }
                } else {
                    $this->response->setStatus(404);
                }
                return $this->response->responseData();
            });
        } else {
            $this->response->setStatus(401);
        }

        return $this->response->responseData();
    }

    private function resetGameItemsSkips($gameId)
    {
        Gameitem::where('game_id', $gameId)->update([
            'skip1' => 0,
            'skip2' => 0
        ]);
    }

    public function buyExtras(Request $request, $quest_id)
    {
        $user_id = User::autoriseUserByToken($request);

        if (!Quest::isVisibleToUser($quest_id, $user_id)) {
            $this->response->setStatus(404);
            $this->response->setError('Квест не найден');
            return $this->response->responseData();
        }

        if ($user_id) {
            $game = Game::where('user_id', $user_id)->where('quest_id', $quest_id)->first();

            if (!empty($game)) {
                $type = $request->get('type'); // 'hints' или 'skips'
                $store = $request->get('store');
                $catalog = config(($store === 'google' ? 'google_play' : 'rustore') . '.products', []);
                $products = array_intersect_key($catalog, array_flip(['hints', 'skips']));

                if (!is_string($type) || !isset($products[$type])) {
                    $this->response->setStatus(400);
                    $this->response->setError('Неверный тип товара');
                    return $this->response->responseData();
                }

                $quest = Quest::find($quest_id);
                if (!$quest || !$quest->canPurchaseExtra($type)) {
                    $this->response->setStatus(403);
                    $this->response->setError('Покупка дополнительных подсказок или пропусков отключена для этого квеста');
                    return $this->response->responseData();
                }
                $paymentReference = $request->get('invoice_id') ?: $request->get('purchase_token') ?: $request->get('token');
                $purchase = $this->verifyPurchase(
                    $paymentReference,
                    $store,
                    $products[$type], $user_id, $type, $quest_id
                );

                if (!$purchase) {
                    $this->response->setStatus(400);
                    $this->response->setError('Некорректный токен оплаты');
                    return $this->response->responseData();
                }

                $gameId = $game->id;
                $fulfillment = $this->fulfillVerifiedPurchase(
                    $purchase,
                    $user_id,
                    $type,
                    $quest_id,
                    function () use ($gameId, $type) {
                        $lockedGame = Game::where('id', $gameId)->lockForUpdate()->first();
                        if (!$lockedGame) {
                            throw new \RuntimeException('Игра не найдена во время выдачи покупки');
                        }

                        if ($type === 'hints') {
                            $lockedGame->hints_number += 3;
                        } else {
                            $lockedGame->skips_number += 3;
                        }

                        if (!$lockedGame->save()) {
                            throw new \RuntimeException('Не удалось сохранить выданную покупку');
                        }
                    }
                );

                if ($fulfillment === 'conflict') {
                    $this->response->setStatus(409);
                    $this->response->setError('Эта покупка уже была использована');
                    return $this->response->responseData();
                }

                $game = Game::find($gameId);
                if (!$game) {
                    $this->response->setStatus(404);
                    return $this->response->responseData();
                }

                $data = $game->getData($quest_id, $user_id);
                $this->response->setData($data);
                $this->response->toggleSuccess();
            } else {
                $this->response->setStatus(404);
            }
        } else {
            $this->response->setStatus(401);
        }

        return $this->response->responseData();
    }
}
