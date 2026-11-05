<?php

namespace App\Services;

use App\Models\City;
use App\Models\Quest;

class PageMetadata
{
    private $manifest;
    private $sitemap;

    public function __construct(Sitemap $sitemap)
    {
        $this->sitemap = $sitemap;
        $file = config('sitemap.manifest_path');
        $this->manifest = is_file($file) ? json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : [];
    }

    public function render(string $html, string $path, bool $public = false, bool $preview = false): string
    {
        // Older builds remain usable until their matching metadata manifest is deployed.
        if (empty($this->manifest['routes']) || empty($this->manifest['openGraph'])) return $html;
        $routes = collect($this->manifest['routes']);
        $page = $routes->firstWhere('path', $path);
        $meta = $page['meta'] ?? $routes->firstWhere('key', $preview || $public ? 'SLUG' : 'NOT_FOUND')['meta'];

        if (!$page && $public) {
            $slug = rawurldecode(ltrim($path, '/'));
            $city = City::where('slug', $slug)->where('published', 1)->first();
            if ($city) {
                $meta['title'] = $city->title;
                $meta['description'] = $this->description($city->content)
                    ?: "Городские квесты в городе {$city->title}. Выбирай маршрут и открывай город вместе с Гагара Тур.";
                $meta['openGraph']['image'] = ['url' => $city->getImage(), 'alt' => "Изображение города «{$city->title}»"];
            } else {
                $quest = Quest::with('city')->where('slug', $slug)
                    ->where(function ($query) {
                        $query->where('published', 1)->orWhere('coming_soon', 1);
                    })->whereHas('city', function ($query) {
                        $query->where('published', 1);
                    })->first();
                if ($quest) {
                    $meta['title'] = $quest->title;
                    $meta['description'] = $this->description($quest->content)
                        ?: "Квест «{$quest->title}» в городе {$quest->city->title}. Подробности маршрута на сайте Гагара Тур.";
                    $meta['openGraph']['image'] = [
                        'url' => $quest->image ? '/img/' . ltrim($quest->image, '/') : '/img/the-blurred.jpg',
                        'alt' => "Изображение квеста «{$quest->title}»",
                    ];
                }
            }
            $meta['robots'] = 'index, follow';
        }

        $defaults = $this->manifest['openGraph'];
        $graph = array_replace($defaults, $meta['openGraph'] ?? []);
        $title = $meta['title'];
        $brand = $defaults['siteName'];
        if ($title !== $brand && substr($title, -strlen(' | ' . $brand)) !== ' | ' . $brand) $title .= ' | ' . $brand;
        $url = $this->absolute(preg_split('/[?#]/', $meta['canonical'] ?? $path)[0]);
        $image = $graph['image'];
        $image['url'] = $this->absolute($image['url']);
        $ogTitle = $meta['openGraph']['title'] ?? $title;
        $description = $meta['openGraph']['description'] ?? $meta['description'];
        $tags = [
            ['name', 'description', $meta['description']],
            ['name', 'robots', $meta['robots']],
            ['property', 'og:title', $ogTitle],
            ['property', 'og:description', $description],
            ['property', 'og:type', $graph['type']],
            ['property', 'og:site_name', $graph['siteName']],
            ['property', 'og:locale', $graph['locale']],
            ['property', 'og:url', $url],
            ['property', 'og:image', $image['url']],
            ['property', 'og:image:secure_url', strpos($image['url'], 'https:') === 0 ? $image['url'] : null],
            ['property', 'og:image:alt', $image['alt']],
            ['property', 'og:image:type', $image['type'] ?? null],
            ['property', 'og:image:width', $image['width'] ?? null],
            ['property', 'og:image:height', $image['height'] ?? null],
            ['name', 'twitter:card', 'summary_large_image'],
            ['name', 'twitter:title', $ogTitle],
            ['name', 'twitter:description', $description],
            ['name', 'twitter:image', $image['url']],
            ['name', 'twitter:image:alt', $image['alt']],
        ];
        $escape = function ($value) {
            return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };
        $head = '<title>' . $escape($title) . '</title>';
        foreach ($tags as [$attribute, $name, $value]) {
            if ($value !== null) $head .= "\n    <meta {$attribute}=\"{$name}\" content=\"" . $escape($value) . '">';
        }
        if (!preg_match('/\b(?:noindex|none)\b/i', $meta['robots'])) {
            $head .= "\n    <link rel=\"canonical\" href=\"" . $escape($url) . '">';
        }
        return preg_replace_callback('/(<!-- page-meta:start -->).*?(<!-- page-meta:end -->)/s', function ($match) use ($head) {
            return $match[1] . "\n    " . $head . "\n    " . $match[2];
        }, $html, 1);
    }

    private function absolute(string $url): string
    {
        if (preg_match('~^https?://~i', $url)) return $url;
        if (strpos($url, '//') === 0) return parse_url($this->sitemap->siteUrl(), PHP_URL_SCHEME) . ':' . $url;
        return $this->sitemap->siteUrl() . '/' . ltrim($url, '/');
    }

    private function description($content): string
    {
        $text = is_array($content) ? implode(' ', $content) : (string) $content;
        $text = preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is', ' ', $text);
        $text = preg_replace('~<[^>]*>~', ' ', $text);
        $text = str_replace("\xc2\xa0", ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        return mb_strlen($text) > 200 ? preg_replace('/\s+\S*$/u', '', mb_substr($text, 0, 197)) . '…' : $text;
    }
}
