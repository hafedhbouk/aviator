<?php

declare(strict_types=1);

namespace App\Http\Client;

use App\Domain\CustomerPortal\Catalogue\PublicCatalogue;
use App\Domain\CustomerPortal\Pages\PublicPages;
use App\Domain\Site\PublicSite;
use App\Enums\SitePageKey;
use App\Settings\OnlineSettings;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Route;

/**
 * Gabarit du site public en pleine largeur (D132, lot R1 de docs/plans/site_public_refonte.md) :
 * menu, téléphone, bouton WhatsApp (D136) et pied de page en colonnes.
 *
 * Il ne s'applique qu'aux pages du site (SearchIndexing::PAGES), site ouvert ; les pages de
 * l'espace client gardent leur coque (D109). Une entrée dont la page n'existe pas encore, n'est
 * pas publiée ou n'a rien à montrer n'est pas affichée. Valeurs lues une fois par requête, dans ses attributs : contrairement à once(),
 * une valeur ne survit pas d'une requête à l'autre dans un même processus.
 */
final class SiteShell
{
    /** Pages servies avec le gabarit du site (les pages d'un lot suivant s'y ajoutent). */
    public const PAGES = SearchIndexing::PAGES;

    public static function applies(): bool
    {
        return self::memo('applies', fn (): bool => app(PublicSite::class)->isOpen() && request()->routeIs(self::PAGES));
    }

    /**
     * Menu principal, dans l'ordre des maquettes (docs/ui/site/) ; « Véhicules » et « Tarifs »
     * apparaissent avec leurs pages (lots R3 et R4).
     *
     * @return list<array{label: string, url: string, active: bool}>
     */
    public static function menu(): array
    {
        return self::memo('menu', function (): array {
            $published = app(PublicSite::class)->publishedPages();
            $entries = [
                [__('Véhicules'), 'client.vehicles', true],
                [__('Tarifs'), 'client.prices', true],
                [__('Agences'), 'client.agencies', true],
                [__('Services'), 'client.services', in_array(SitePageKey::Services, $published, true)],
                [__('Questions fréquentes'), 'client.faq', in_array(SitePageKey::Faq, $published, true)],
                [__('Contact'), 'client.contact', true],
            ];
            $menu = [];

            foreach ($entries as [$label, $route, $shown]) {
                if ($shown && Route::has($route)) {
                    $menu[] = ['label' => $label, 'url' => route($route), 'active' => request()->routeIs($route, $route.'.*')];
                }
            }

            if (app(PublicSite::class)->offers(CarbonImmutable::today()) !== []) {
                array_splice($menu, min(3, count($menu)), 0, [[
                    'label' => __('Offres'), 'url' => route('client.home').'#offres', 'active' => false,
                ]]);
            }

            return $menu;
        });
    }

    /**
     * Téléphone de l'en-tête et de la barre de contact : celui de la société (fiche société),
     * sinon celui de la première agence, par nom, qui en a un.
     *
     * @return array{label: string, href: string}|null
     */
    public static function phone(): ?array
    {
        return self::memo('phone', function (): ?array {
            $pages = app(PublicPages::class);
            $candidates = [$pages->company()['phone'] ?? null];

            foreach (self::agencies() as $agency) {
                $candidates[] = $agency['phone'];
            }

            foreach ($candidates as $phone) {
                $href = PublicPages::phoneHref($phone);

                if ($phone !== null && $href !== null) {
                    return ['label' => $phone, 'href' => $href];
                }
            }

            return null;
        });
    }

    /**
     * Lien WhatsApp (D136, Q127) : lien « wa.me » sans script ni suivi ; null sans numéro saisi.
     * Un numéro à 8 chiffres est un numéro tunisien : l'indicatif 216 lui est ajouté.
     *
     * @return array{label: string, href: string}|null
     */
    public static function whatsapp(): ?array
    {
        $number = app(OnlineSettings::class)->site_whatsapp;
        $digits = $number === null ? '' : (string) preg_replace('/\D/', '', $number);

        if ($digits === '') {
            return null;
        }

        return ['label' => (string) $number, 'href' => 'https://wa.me/'.(strlen($digits) === 8 ? '216'.$digits : $digits)];
    }

    /**
     * Agences actives du pied de page, par nom.
     *
     * @return list<array{label: string, url: string, phone: ?string, phone_href: ?string}>
     */
    public static function agencies(): array
    {
        return self::memo('agencies', fn (): array => array_map(fn ($agency): array => [
            'label' => $agency->city,
            'url' => route('client.agency', ['code' => $agency->code]),
            'phone' => $agency->phone,
            'phone_href' => $agency->phoneHref,
        ], app(PublicPages::class)->agencies()));
    }

    /**
     * Colonnes du pied de page ; une colonne vide n'est pas affichée.
     *
     * @return list<array{title: string, links: list<array{label: string, url: string}>}>
     */
    public static function footer(): array
    {
        return self::memo('footer', function (): array {
            $published = app(PublicSite::class)->publishedPages();
            $page = fn (SitePageKey $key, string $label, string $route): ?array => in_array($key, $published, true) && Route::has($route)
                ? ['label' => $label, 'url' => route($route)] : null;

            $agencies = array_map(fn (array $agency): array => [
                'label' => $agency['phone'] === null ? $agency['label'] : $agency['label'].' · '.$agency['phone'],
                'url' => $agency['url'],
            ], self::agencies());

            // Sans catégorie présentée, ni la colonne ni le lien des tarifs : il n'y aurait aucun prix.
            $vehicles = self::categories();
            if ($vehicles !== [] && Route::has('client.prices')) {
                $vehicles[] = ['label' => __('Tarifs'), 'url' => route('client.prices')];
            }

            $columns = [
                ['title' => __('Agences'), 'links' => $agencies],
                ['title' => __('Véhicules'), 'links' => $vehicles],
                ['title' => __('Services'), 'links' => ($services = $page(SitePageKey::Services, __('Nos services'), 'client.services')) === null ? [] : [$services]],
                ['title' => __('Informations'), 'links' => array_values(array_filter([
                    $page(SitePageKey::About, __('À propos'), 'client.about'),
                    $page(SitePageKey::Faq, __('Questions fréquentes'), 'client.faq'),
                    ['label' => __('Contact'), 'url' => route('client.contact')],
                    ['label' => __('Conditions de location'), 'url' => route('client.terms')],
                    ['label' => __('Confidentialité'), 'url' => route('client.privacy')],
                    $page(SitePageKey::Legal, __('Mentions légales'), 'client.legal-notice'),
                ]))],
            ];

            return array_values(array_filter($columns, fn (array $column): bool => $column['links'] !== []));
        });
    }

    /**
     * Nom affiché au bas du pied de page : nom commercial de la fiche société, sinon la marque.
     */
    public static function brand(): string
    {
        return app(PublicPages::class)->company()['name'] ?? __('Aviator Rent Car');
    }

    /**
     * Catégories qui ont une page (présentées dans au moins une agence), dans l'ordre du catalogue.
     *
     * @return list<array{label: string, url: string}>
     */
    private static function categories(): array
    {
        return array_map(fn ($category): array => [
            'label' => $category->name,
            'url' => route('client.category', ['code' => $category->code]),
        ], app(PublicCatalogue::class)->categoriesWithPage(CarbonImmutable::today()));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    private static function memo(string $key, Closure $compute): mixed
    {
        $attributes = request()->attributes;
        $key = 'site_shell.'.$key;

        if (! $attributes->has($key)) {
            $attributes->set($key, $compute());
        }

        return $attributes->get($key);
    }
}
