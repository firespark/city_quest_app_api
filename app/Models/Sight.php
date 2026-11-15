<?php

namespace App\Models;

use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

class Sight extends Model
{
    protected $guarded = [];
    protected $touches = ['quest'];

    public function quest()
    {
        return $this->belongsTo(Quest::class);
    }

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }


    public function getQuestTitle()
    {
        if ($this->quest != null) {
            return $this->quest->title;
        }

        return '';
    }


    public function getImage()
    {
        if ($this->image == null) {
            return URL::to('/') . '/img/the-blurred.jpg';
        }
        return URL::to('/') . '/img' . $this->image;
    }



    public static function checkStep($step, $quest_id)
    {

        $is_step = static::select('id')->where('quest_id', '=', $quest_id)->where('step', '=', $step)->first();


        if ($is_step) {
            $max_step = static::select('step')->where('quest_id', '=', $quest_id)->max('step');
            return ++$max_step;
        }

        return $step;

    }


    public function checkAnswer($answer, $answerNumber)
    {
        $data['inputResults'] = array_fill(0, count($answer), 0);
        $errors = 0;

        $answerStr = ($answerNumber == 1) ? $this->answer1 : $this->answer2;

        $answerArr = explode('|', $answerStr);

        if (!empty($answerArr)) {
            foreach ($answerArr as $key => $arr) {

                $rawStr = mb_strtolower(str_replace(['-', 'ё'], ['', 'е'], $arr));
                $strArr = explode(',', $rawStr);

                $correct = 0;

                foreach ($answer as $answer_key => $answer_value) {

                    if ($data['inputResults'][$answer_key] == 1)
                        continue;

                    $userVal = trim($answer_value);
                    $cleanUserAnswer = mb_strtolower(str_replace(['-', 'ё'], ['', 'е'], $userVal));

                    if (in_array($cleanUserAnswer, $strArr)) {
                        $correct = 1;
                        $data['inputResults'][$answer_key] = 1;
                        unset($answerArr[$key]);
                        break;
                    }
                }

                if (!$correct) {
                    $errors++;
                }
            }
        }

        $data['errors'] = $errors;

        return $data;
    }

    public function getAnswerStr($answer)
    {
        $str = '';
        $answerArr = explode('|', $answer);

        if (!empty($answerArr)) {
            foreach ($answerArr as $arr) {
                $strArr = explode(',', $arr);

                $str .= $strArr[0] . ' ';

            }


        }
        return trim($str);
    }


    public function getMaxStep($quest_id)
    {
        return $this->select('step')->where('quest_id', '=', $quest_id)->max('step');
    }

    public function getInputsNumber($taskNumber)
    {

        switch ($taskNumber) {
            case 1:
                return count(explode('|', $this->answer1));
                break;

            case 2:
                return count(explode('|', $this->answer2));
                break;


            default:
                return 0;
                break;
        }


    }

    public function getUserFriendlyAnswer($answerNumber)
    {

        switch ($answerNumber) {
            case 1:
                $arrs = explode('|', $this->answer1);
                break;

            case 2:
                $arrs = explode('|', $this->answer2);
                break;


            default:
                return null;
                break;
        }

        if (empty($arrs))
            return null;

        $answer = '';

        foreach ($arrs as $arr) {
            $arr_item = explode(',', $arr);
            $answer .= ' ' . $arr_item[0];
        }

        return (trim($answer));

    }

    public function makeSightData($status, $mode)
    {

        $data = [];
        $data['title'] = ((($status == 1 || $status == 2) && ($mode == 1 || $mode == 2)) || (($status == 2) && ($mode == 3 || $mode == 4))) ? $this->title : null;

        $data['image'] = ((($status == 1 || $status == 2) && ($mode == 1 || $mode == 2 || $mode == 3)) || ($status == 2 && $mode == 4)) ? $this->getImage() : null;

        $data['content'] = ((($status == 1 || $status == 2) && ($mode == 1 || $mode == 2)) || (($status == 2) && ($mode == 3 || $mode == 4))) ? $this->getPs() : null;

        $data['address'] = ((($status == 1 || $status == 2) && $mode == 1) || (($status == 2) && ($mode == 2 || $mode == 3 || $mode == 4))) ? $this->address : null;

        $data['latitude'] = ((($status == 1 || $status == 2) && $mode == 1) || (($status == 2) && ($mode == 2 || $mode == 3 || $mode == 4))) ? $this->latitude : null;

        $data['longitude'] = ((($status == 1 || $status == 2) && $mode == 1) || (($status == 2) && ($mode == 2 || $mode == 3 || $mode == 4))) ? $this->longitude : null;


        $data['answer1'] = ($status == 1 || $status == 2) ? $this->getUserFriendlyAnswer(1) : null;
        $data['answer2'] = ($status == 2) ? $this->getUserFriendlyAnswer(2) : null;

        $data['inputs1'] = $this->getInputsNumber(1);
        $data['inputs2'] = ($status == 1 || $status == 2) ? $this->getInputsNumber(2) : null;

        return $data;

    }

    public function getArPoint($status)
    {
        if ($status != 1 && $status != 2) {
            return null;
        }

        if (!is_numeric($this->latitude) || !is_numeric($this->longitude)
            || abs((float) $this->latitude) > 90 || abs((float) $this->longitude) > 180) {
            return null;
        }

        return [
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'activationRadius' => 10,
            'direction' => 90,
            'elevationAngle' => 20,
            'text' => $this->getUserFriendlyAnswer(2),
        ];
    }

    public function getPs()
    {
        $content = str_replace('<p>', '', $this->description);
        //$content = str_replace('</p>', '', $content);

        //return $content;

        $arr = explode('</p>', $content);

        return $arr;
    }



}
