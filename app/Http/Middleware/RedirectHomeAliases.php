<?php

namespace App\Http\Middleware;

use App\Services\Sitemap;
use Closure;
use Illuminate\Http\Request;

class RedirectHomeAliases
{
    public function handle(Request $request, Closure $next)
    {
        if (!in_array($request->method(), ['GET', 'HEAD'], true)) return $next($request);

        // Use the original URI: Laravel's internal index.php dispatch is not a duplicate URL.
        $path = rawurldecode(parse_url($request->getRequestUri(), PHP_URL_PATH) ?: '/');
        $aliases = array_map(function ($name) {
            return preg_quote($name, '~');
        }, config('sitemap.home_aliases'));
        if (!preg_match('~^/+(?:' . implode('|', $aliases) . ')/*$~i', $path)) return $next($request);

        $url = app(Sitemap::class)->siteUrl() . '/';
        $query = parse_url($request->getRequestUri(), PHP_URL_QUERY);
        if (is_string($query) && $query !== '') $url .= '?' . $query;
        return redirect()->away($url, 301);
    }
}
