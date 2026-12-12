<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;

class Quest extends Model
{
    use SoftDeletes;

    protected $guarded = [];
    protected $hidden = ['finish_answer'];
    protected $attributes = ['tour_enabled' => 1, 'hints_purchase_enabled' => 1, 'skips_purchase_enabled' => 1];
    protected $casts = ['tour_enabled' => 'boolean', 'hints_purchase_enabled' => 'boolean', 'skips_purchase_enabled' => 'boolean'];
    protected $touches = ['city'];

    public function canPurchaseExtra(string $type): bool
    {
        return in_array($type, ['hints', 'skips'], true)
            && $this->{$type . '_purchase_enabled'} && (int) $this->{$type . '_number'} > 0;
    }

    public static function isVisibleToUser($questId, $userId = null): bool
    {
        return !in_array((int) $questId, config('quest_access.restricted_ids', []), true)
            || in_array((int) $userId, config('quest_access.allowed_user_ids', []), true);
    }

    public function scopeVisibleTo($query, $userId = null)
    {
        if (!in_array((int) $userId, config('quest_access.allowed_user_ids', []), true)) {
            $query->whereNotIn($this->qualifyColumn('id'), config('quest_access.restricted_ids', []));
        }
        return $query;
    }

    public function scopePaid($query)
    {
        return $query->where($this->qualifyColumn('paid'), 1);
    }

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
