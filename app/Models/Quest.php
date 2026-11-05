<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

class Quest extends Model
{
    protected $guarded = [];
    protected $touches = ['city'];

    public function getTouchedRelations()
    {
        if ($this->published || $this->coming_soon
            || $this->getOriginal('published') || $this->getOriginal('coming_soon')) {
            return parent::getTouchedRelations();
        }
        return [];
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function sights()
    {
        return $this->hasMany(Sight::class);
    }

    public function games()
    {
        return $this->hasMany(Game::class);
    }


    public function getImage(?string $path = null): ?string
    {
        $mainImage = $path === null;
        $image = trim((string) ($path ?? $this->image));

        if ($image === '') {
            return $mainImage
                ? URL::to('/') . '/img/the-blurred.jpg'
                : null;
        }

        return URL::to('/') . '/img/' . ltrim($image, '/');
    }

    public function getCityTitle()
    {
        return $this->city ? $this->city->title : '';
    }

    public function getPs($value)
    {
        if ($value === null) {
            return null;
        }

        return str_replace(['<p>', '</p>'], '', $value);
    }

    public function related()
    {
        return self::where('city_id', $this->city_id)
            ->whereNotIn('id', [$this->id])
            ->get();
    }

    public function getData($step, $mode_id)
    {
        $data = [];

        $levels = Sight::where('quest_id', $this->id)->count();
        $mode = Mode::select('title')->where('id', $mode_id)->first();

        $data['id'] = $this->id;
        $data['quest_title'] = $this->title;
        $data['quest_image'] = $this->getImage();
        $data['city'] = $this->getCityTitle();
        $data['levels'] = $levels;
        $data['step'] = $step;
        $data['mode_id'] = $mode_id;
        $data['mode_text'] = $mode->title;
        $data['slug'] = $this->slug;

        return $data;
    }
}
