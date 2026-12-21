<?php

declare(strict_types=1);

namespace App\Http\Client;

use App\Domain\CustomerPortal\Pages\PublicPages;
use App\Domain\Site\PublicSite;
use Illuminate\Http\Request;

/**
 * Ce que les moteurs de recherche peuvent indexer (D130, lot S6) : rien par défaut.
 *
 * Trois conditions : adresse déclarée indexable (aviator.client.indexable, vrai en production
 * seulement : la recette porte aussi APP_ENV=production), site public ouvert, et page de la
 * liste ci-dessous. Compte, devis, résultats, parrainage et back-office n'y sont jamais.
 */
final readonly class SearchIndexing
{
    /** Pages de présentation, sans donnée d'un client. Une route absente n'est pas indexée. */
    public const PAGES = [
        'client.home', 'client.vehicles', 'client.prices', 'client.category', 'client.agency', 'client.agencies', 'client.contact', 'client.terms', 'client.privacy',
        'client.services', 'client.about', 'client.faq', 'client.legal-notice',
    ];

    private const IMAGES = 'public-files.show';

    private const LEGAL = ['client.terms' => PublicPages::TERMS, 'client.privacy' => PublicPages::PRIVACY];

    public function __construct(private PublicSite $site, private PublicPages $pages) {}

    public function siteIsIndexable(): bool
    {
        return (bool) config('aviator.client.indexable') && $this->site->isOpen();
    }

    /** La route est regardée d'abord : aucune lecture de réglage pour le reste de l'application. */
    public function allows(Request $request): bool
    {
        if (! $request->routeIs(self::PAGES) && ! $request->routeIs(self::IMAGES)) {
            return false;
        }

        $legal = self::LEGAL[(string) $request->route()?->getName()] ?? null;

        return $this->siteIsIndexable() && ($legal === null || $this->pages->legalText($legal) !== null);
    }
}
