<?php

namespace App\Http\Controllers;

use App\Services\Sitemap;
use Illuminate\Http\Request;
use XMLWriter;

class SitemapController extends Controller
{
    public function xml(Request $request, Sitemap $sitemap)
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNS(null, 'urlset', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        foreach ($sitemap->entries() as $entry) {
            $xml->startElement('url');
            $xml->writeElement('loc', $entry['loc']);
            if (isset($entry['lastmod'])) $xml->writeElement('lastmod', $entry['lastmod']);
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endDocument();
        $content = $xml->outputMemory();
        $response = response($content, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'no-cache, must-revalidate',
        ])->setEtag(sha1($content));
        $response->isNotModified($request);
        return $response;
    }

    public function robots(Sitemap $sitemap)
    {
        return response("User-agent: *\nDisallow:\n\nSitemap: " . $sitemap->siteUrl() . "/sitemap.xml\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-cache, must-revalidate',
        ]);
    }
}
