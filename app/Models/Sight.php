<?php

namespace App\Models;

use App\Services\QuestAnswer;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;

class Sight extends Model
{
    use SoftDeletes;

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

        $sights = static::withTrashed()->where('quest_id', $quest_id);


        if ((clone $sights)->where('step', $step)->exists()) {
            return $sights->max('step') + 1;
        }

        return $step;

    }


    public function checkAnswer($answer, $answerNumber)
    {
        $expected = $answerNumber == 1 ? $this->answer1 : $this->answer2;
        return QuestAnswer::check($answer, (string) $expected);
    }


    public function getMaxStep($quest_id)
    {
        return $this->select('step')->where('quest_id', '=', $quest_id)->max('step');
    }

    public function getInputsNumber($taskNumber)
    {
        switch ($taskNumber) {
            case 1:
                return QuestAnswer::countFields((string) $this->answer1);
            case 2:
                return QuestAnswer::countFields((string) $this->answer2);
            default:
                return 0;
        }
    }

    public function getUserFriendlyAnswer($answerNumber)
    {
        switch ($answerNumber) {
            case 1:
                return QuestAnswer::display((string) $this->answer1);
            case 2:
                return QuestAnswer::display((string) $this->answer2);
            default:
                return null;
        }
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

        return [
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'activationRadius' => 10,
            'direction' => 90,
            'elevationAngle' => 20,
            'text' => $this->getUserFriendlyAnswer(2),
            'instruction' => $this->ar_instruction,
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
