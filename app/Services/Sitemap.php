<?php

namespace App\Services;

use App\Models\City;
use App\Models\Country;
use App\Models\Page;
use App\Models\Quest;
use Carbon\Carbon;
use DateTimeInterface;
use InvalidArgumentException;

class Sitemap
{
    /** @var array */
    private $manifest;

    public function __construct()
    {
        $path = config('sitemap.manifest_path');
        $this->manifest = is_file($path)
            ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)
            : [];
    }

    public function siteUrl(): string
    {
        $url = rtrim(config('sitemap.site_url') ?: ($this->manifest['siteUrl'] ?? ''), '/');
        $parts = parse_url($url);
        if (!filter_var($url, FILTER_VALIDATE_URL)
            || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || !empty($parts['path']) || isset($parts['query']) || isset($parts['fragment'])
            || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Set SITE_URL or deploy seo-pages.json with a valid http(s) origin.');
        }
        return $url;
    }

    public function entries(): array
    {
        $site = $this->siteUrl();
        $entries = [];
        $pages = $this->manifest['pages'] ?? config('sitemap.pages');
        $reserved = $this->manifest['reservedPaths'] ?? config('sitemap.reserved_paths');
        $reserved = array_map('strtolower', array_merge($reserved, array_map(function ($name) {
            return '/' . $name;
        }, config('sitemap.home_aliases'))));
        $cities = City::where('published', 1)->whereNotNull('slug')->where('slug', '<>', '')
            ->orderBy('slug')->get(['id', 'slug', 'updated_at', 'created_at']);
        $quests = Quest::whereIn('city_id', $cities->pluck('id'))
            ->visibleTo()
            ->where(function ($query) {
                $query->where('published', 1)->orWhere('coming_soon', 1);
            })
            ->whereNotNull('slug')->where('slug', '<>', '')->orderBy('slug')
            ->get(['id', 'city_id', 'slug', 'published', 'coming_soon', 'featured', 'updated_at', 'created_at']);
        $contentPages = Page::whereIn('id', [1, 2])->get()->keyBy('id');
        $countryDate = Country::where('published', 1)->max('updated_at');
        $cityDates = $cities->mapWithKeys(function ($city) {
            return [$city->id => $city->updated_at ?? $city->created_at];
        });

        $add = function (string $path, ?string $lastmod) use (&$entries, $site) {
            if (!isset($entries[$path])) {
                $entries[$path] = ['loc' => $site . $path];
                if ($lastmod !== null) $entries[$path]['lastmod'] = $lastmod;
            }
        };

        foreach ($pages as $page) {
            $lastmod = $this->latest([$page['lastmod'] ?? null]);
            if (($page['key'] ?? '') === 'HOME') {
                $featuredDates = $quests->filter(function ($quest) {
                    return $quest->published && $quest->featured;
                })->pluck('updated_at')->all();
                $lastmod = $this->latest(array_merge([$lastmod, $countryDate], $cityDates->all(), $featuredDates));
            } elseif (in_array($page['key'] ?? '', ['ABOUT', 'HOW_PLAY'], true)) {
                $id = $page['key'] === 'ABOUT' ? 1 : 2;
                // The legacy pages table has no timestamps: do not invent a content date.
                $updated = $contentPages->get($id)->updated_at ?? null;
                $lastmod = $updated ? $this->latest([$lastmod, $updated]) : null;
            }
            $add($page['path'], $lastmod);
        }

        foreach ($cities as $city) {
            $path = '/' . rawurlencode($city->slug);
            if (!in_array(strtolower($path), $reserved, true)) {
                $questDates = $quests->where('city_id', $city->id)->pluck('updated_at')->all();
                $add($path, $this->latest(array_merge([$cityDates[$city->id]], $questDates)));
            }
        }

        foreach ($quests as $quest) {
            $path = '/' . rawurlencode($quest->slug);
            if (!in_array(strtolower($path), $reserved, true)) {
                $add($path, $this->latest([$quest->updated_at ?? $quest->created_at, $cityDates[$quest->city_id]]));
            }
        }

        return array_values($entries);
    }

    private function latest(array $dates): ?string
    {
        $latest = null;
        foreach ($dates as $value) {
            if (!$value) continue;
            $date = $value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value);
            if ($latest === null || $date->gt($latest)) $latest = $date;
        }
        return $latest ? $latest->copy()->utc()->toAtomString() : null;
    }
}
