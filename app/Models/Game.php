<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Game extends Model
{

    public function quest()
    {
        return $this->belongsTo(Quest::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function mode()
    {
        return $this->belongsTo(Mode::class);
    }

    public function gameitems()
    {
        return $this->hasMany(Gameitem::class);
    }

    protected static function boot()
    {
        parent::boot();

        static::deleting(function ($game) {
            $game->gameitems()->delete();
        });
    }

    public function getData($quest_id, $user_id, $level = null)
    {
        $game = static::where('user_id', $user_id)->where('quest_id', $quest_id)->first();

        $quest = Quest::select(
            'title',
            'city_id',
            'skips_number',
            'hints_number',
            'finish',
            'ar', 'tour_enabled', 'hints_purchase_enabled', 'skips_purchase_enabled'
        )->where('id', $quest_id)->first();

        $steps = Sight::where('quest_id', $quest_id)->orderBy('step')->pluck('step')->map(function ($step) { return (int) $step; })->all();
        $levels = count($steps);

        $data['quest_title'] = $quest->title;
        $data['quest_city_id'] = $quest->city_id;
        $data['quest_city'] = $quest->getCityTitle();
        $data['levels'] = $levels;
        $data['step_numbers'] = $steps;
        $data['ar'] = (bool) $quest->ar;
        $data['ar_point'] = null;
        // Quest settings determine whether an extra is offered; game counters are the remaining balance.
        $data['quest_hints_number'] = (int) $quest->hints_number;
        $data['quest_skips_number'] = (int) $quest->skips_number;
        $data['tour_enabled'] = (bool) $quest->tour_enabled;
        $data['hints_purchase_enabled'] = (bool) $quest->hints_purchase_enabled;
        $data['skips_purchase_enabled'] = (bool) $quest->skips_purchase_enabled;


        if (!empty($game)) {
            $game->clampStep();

            if ($game->step == 0) {
                $data['step'] = 0;
                $data['step_total'] = 0;
                $data['status'] = 0;
                $data['format_id'] = $game->format_id;
                $data['mode_id'] = $game->mode_id;
                $data['skips_number'] = $game->skips_number;
                $data['hints_number'] = $game->hints_number;

                $data['sight_title'] = null;
                $data['sight_image'] = null;
                $data['sight_content'] = null;
                $data['finish'] = false;
                $data['is_level'] = 0;
                $data['show_hint'] = false;
                $data['show_skip'] = false;

                return $data;
            }


            $step = ($level && $level < $game->step) ? $level : $game->step;
            if (!in_array((int) $step, $steps, true)) {
                $previous = array_values(array_filter($steps, function ($candidate) use ($step) { return $candidate <= $step; }));
                $step = $previous ? end($previous) : reset($steps);
            }
            $status = ($level && $level < $game->step) ? 2 : $game->status;

            if ($game->finished == 1) {
                $is_finished = true;

                // $anySight = Sight::where('quest_id', $quest_id)->first();
                // if ($anySight) {
                //     $max_step = $anySight->getMaxStep($quest_id);
                //     $step = $max_step;
                // }
            } else {
                $is_finished = static::is_finish($quest_id, $step, $status);
            }

            $mode = Mode::select('title')->where('id', $game->mode_id)->first();

            $sight = Sight::where('quest_id', $quest_id)->where('step', $step)->first();
            $data['ar_point'] = $quest->ar ? $sight->getArPoint($status) : null;
            $sightData = $sight->makeSightData($status, $game->mode_id);
            $tasksData = Task::getTasks($sight->id, $status);

            $max_step = $sight->getMaxStep($quest_id);

            if ($is_finished && $step == $max_step) {
                // Reaching the finish completes the game; the finish button only navigates away.
                if (!$game->finished && (int) $step === (int) $game->step && (int) $game->status === 2) {
                    $game->finished = 1;
                    $game->save();
                }
                $data['step'] = $step;
                $data['step_total'] = $game->step;
                $data['status'] = $status;
                $data['skips_number'] = $game->skips_number;
                $data['hints_number'] = $game->hints_number;
                $data['format_id'] = $game->format_id;
                $data['mode_id'] = $game->mode_id;
                $data['mode_text'] = $mode->title;

                $data['sight_title'] = $sightData['title'];
                $data['sight_image'] = $sightData['image'];
                $data['sight_content'] = $sightData['content'];
                $data['sight_address'] = $sightData['address'];
                $data['sight_latitude'] = $sightData['latitude'];
                $data['sight_longitude'] = $sightData['longitude'];
                $data['answer1'] = $sightData['answer1'];
                $data['answer2'] = $sightData['answer2'];

                $data['sight_hint1'] = null;
                $data['sight_hint2'] = null;
                $data['show_hint'] = false;
                $data['show_skip'] = false;

                $data['task1'] = $tasksData['task1'];
                $data['task2'] = $tasksData['task2'];

                $data['finish'] = true;
                $data['finish_content'] = static::getPs($quest->finish);

                $data['is_level'] = 0;
            } else {

                $gameItem = Gameitem::where('game_id', $game->id)->where('step', $step)->first();
                $sightData = $sight->makeSightData($status, $game->mode_id);
                $tasksData = Task::getTasks($sight->id, $status);
                $hintsData = Task::getHints($gameItem, $game, $status, $sight->id);

                $data['step'] = $step;
                $data['step_total'] = $game->step;
                $data['status'] = $status;
                $data['skips_number'] = $game->skips_number;
                $data['hints_number'] = $game->hints_number;
                $data['format_id'] = $game->format_id;
                $data['mode_id'] = $game->mode_id;
                $data['mode_text'] = $mode->title;

                $data['sight_title'] = $sightData['title'];
                $data['sight_image'] = $sightData['image'];
                $data['sight_content'] = $sightData['content'];
                $data['sight_address'] = $sightData['address'];
                $data['sight_latitude'] = $sightData['latitude'];
                $data['sight_longitude'] = $sightData['longitude'];
                $data['answer1'] = $sightData['answer1'];
                $data['answer2'] = $sightData['answer2'];
                $data['inputs1'] = $sightData['inputs1'];
                $data['inputs2'] = $sightData['inputs2'];

                $data['sight_hint1'] = $hintsData['sight_hint1'];
                $data['sight_hint2'] = $hintsData['sight_hint2'];
                $data['show_hint'] = ($game->hints_number < 1) ? false : $hintsData['show_hint'];
                $data['show_skip'] = ($game->skips_number < 1) ? false : $hintsData['show_skip'];

                $data['task1'] = $tasksData['task1'];
                $data['task2'] = $tasksData['task2'];

                $data['finish'] = false;

                $data['is_level'] = ($level && $level < $game->step) ? 1 : 0;
            }

        } else {
            $data['step'] = 0;
            $data['step_total'] = 0;
            $data['status'] = 0;
            $data['skips_number'] = $quest->skips_number;
            $data['hints_number'] = $quest->hints_number;
            $data['format_id'] = 1;
            $data['mode_id'] = 1;
            $data['mode_text'] = null;

            $data['sight_title'] = null;
            $data['sight_image'] = null;
            $data['sight_content'] = null;
            $data['sight_address'] = null;
            $data['sight_latitude'] = null;
            $data['sight_longitude'] = null;
            $data['answer1'] = null;
            $data['answer2'] = null;

            $data['sight_hint1'] = null;
            $data['sight_hint2'] = null;
            $data['show_hint'] = false;
            $data['show_skip'] = false;

            $data['task1'] = null;
            $data['task2'] = null;

            $data['finish'] = false;

            $data['is_level'] = 0;
        }

        return $data;
    }



    public function clampStep(): bool
    {
        if ((int) $this->step <= 0) return false;
        $max = (int) Sight::where('quest_id', $this->quest_id)->max('step');
        $target = min((int) $this->step, $max);
        if ($target > 0 && !Sight::where('quest_id', $this->quest_id)->where('step', $target)->exists()) {
            $target = (int) (Sight::where('quest_id', $this->quest_id)->where('step', '<=', $target)->max('step')
                ?: Sight::where('quest_id', $this->quest_id)->min('step'));
        }
        if ($target === (int) $this->step) return false;
        $this->step = $target;
        $this->status = $target > 0 && ($this->finished || (int) $this->format_id === 2) ? 2 : 0;
        if ($target === 0) $this->finished = 0;
        $this->save();
        return true;
    }

    public function updateStatus()
    {

        switch ($this->status) {
            case 0:
                $this->status = 1;
                $this->save();
                break;

            case 1:
                $this->status = 2;
                $this->save();
                break;

            case 2:
                $this->status = 0;
                $this->step = Sight::where('quest_id', $this->quest_id)->where('step', '>', $this->step)
                    ->orderBy('step')->value('step') ?? $this->step;
                $this->save();
                break;

        }


    }

    public static function is_finish($quest_id, $step, $status)
    {
        $max_step = (new Sight)->getMaxStep($quest_id);

        return $step == $max_step && $status == 2;
    }


    public static function getPs($content)
    {
        $content = str_replace('<p>', '', $content);
        $content = str_replace('<br>', '</p>', $content);

        return explode('</p>', $content);
    }

}
