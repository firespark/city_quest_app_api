<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Country;
use App\Models\Page;
use App\Models\Quest;
use App\Services\Sitemap;
use App\Services\PageMetadata;
use Carbon\Carbon;
use Illuminate\Http\Request;

class FrontendController extends Controller
{
    public function __invoke(Request $request, Sitemap $sitemap, PageMetadata $metadata)
    {
        $file = config('frontend.index_path');
        abort_unless(is_file($file), 404);
        $html = file_get_contents($file);
        $path = '/' . implode('/', array_map(function ($segment) {
            return rawurlencode(rawurldecode($segment));
        }, explode('/', trim($request->getPathInfo(), '/'))));

        $reserved = config('sitemap.reserved_paths');
        $publicPaths = array_column(config('sitemap.pages'), 'path');
        if (in_array($path, array_diff($reserved, $publicPaths), true)) {
            return response($metadata->render($html, $path))->header('Cache-Control', 'private, no-store');
        }

        $entries = $sitemap->entries();
        $entry = collect($entries)->firstWhere('loc', $sitemap->siteUrl() . $path);
        if (!$entry) {
            // Keep the existing React admin preview; its API still checks access.
            $preview = strpos(ltrim($path, '/'), '/') === false
                && Quest::where('slug', rawurldecode(ltrim($path, '/')))->exists();
            return response($metadata->render($html, $path, false, $preview), $preview ? 200 : 404)
                ->header('Cache-Control', 'private, no-store')
                ->header('X-Robots-Tag', 'noindex');
        }

        // Cities and countries also appear in shared navigation. Include hidden rows'
        // timestamps so unpublishing a city/country invalidates the previous version.
        $cities = City::orderBy('id')->get();
        $countries = Country::orderBy('id')->get();
        $content = null;
        if (in_array($path, ['/about', '/how-play'], true)) {
            $content = Page::find($path === '/about' ? 1 : 2);
        }
        $html = $metadata->render($html, $path, true);
        $version = json_encode([$entries, $cities, $countries, $content], JSON_THROW_ON_ERROR);
        $response = response($html, 200, ['Cache-Control' => 'public, no-cache, must-revalidate'])
            ->setEtag(hash('sha256', $html . $path . $version), true);

        // A missing content timestamp cannot be replaced with the build/request date.
        if (isset($entry['lastmod'])) {
            $dates = [filemtime($file), Carbon::parse($entry['lastmod'])->timestamp];
            if (is_file(config('sitemap.manifest_path'))) $dates[] = filemtime(config('sitemap.manifest_path'));
            foreach ($cities->concat($countries) as $record) {
                $date = $record->updated_at ?? $record->created_at;
                if ($date) $dates[] = $date->timestamp;
            }
            $latest = max($dates);
            // HTTP dates must not be in the future (for example after a bad DB import).
            if ($latest <= Carbon::now()->timestamp) {
                $response->setLastModified(Carbon::createFromTimestampUTC($latest));
            }
        }

        $response->isNotModified($request);
        return $response;
    }
}
