<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Client\SearchIndexing;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * robots.txt (D130, lot S6) : tout est interdit, sauf sur le domaine du site public quand il est
 * indexable. Les pages privées sont déjà en « noindex » (SearchEngineHeaders) ; résultats, devis
 * et parrainage sont en plus interdits de parcours, pour ne pas faire calculer des prix aux robots.
 */
class RobotsController
{
    public function __invoke(Request $request, SearchIndexing $indexing): Response
    {
        $domain = config('aviator.client.domain');
        $open = is_string($domain) && strcasecmp($request->getHost(), $domain) === 0 && $indexing->siteIsIndexable();

        $lines = $open
            ? ['User-agent: *', 'Disallow: /vehicules', 'Disallow: /devis', 'Disallow: /parrainage/', '', 'Sitemap: '.route('client.sitemap')]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
