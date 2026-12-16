<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Client\SearchIndexing;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * « X-Robots-Tag: noindex » sur toute réponse, sauf les pages que SearchIndexing autorise (D130).
 */
class SearchEngineHeaders
{
    public function __construct(private readonly SearchIndexing $indexing) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if ($response->getStatusCode() !== 200 || ! $this->indexing->allows($request)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
