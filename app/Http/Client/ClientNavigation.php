<?php

declare(strict_types=1);

namespace App\Http\Client;

use App\Domain\CustomerPortal\Catalogue\PublicCatalogue;
use App\Domain\CustomerPortal\Messages\MyMessages;
use App\Domain\Site\PublicSite;
use App\Enums\SitePageKey;
use App\Settings\OnlineSettings;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Route;

/**
 * Navigation de l'espace client (docs/ui/03-navigation.md §5), ordre et libellés normatifs.
 *
 * Une entrée dont la page n'existe pas encore (lots suivants) n'est pas affichée : la route
 * nommée est créée par le lot qui livre la page.
 */
final class ClientNavigation
{
    /**
     * Espace client ouvert (D109) ? Faux quand seul le site public l'est (D126) : ni connexion,
     * ni compte, ni réservation en ligne.
     */
    public static function areaIsOpen(): bool
    {
        return app(OnlineSettings::class)->enabled;
    }

    /**
     * Barre d'onglets du client connecté : Réserver · Mes locations · Factures · Messages · Compte.
     *
     * @return list<array{label: string, route: string, icon: Heroicon}>
     */
    public static function definedTabs(): array
    {
        return [
            ['label' => __('Réserver'), 'route' => 'client.home', 'icon' => Heroicon::OutlinedMagnifyingGlass],
            ['label' => __('Mes locations'), 'route' => 'client.rentals', 'icon' => Heroicon::OutlinedTruck],
            ['label' => __('Factures'), 'route' => 'client.invoices', 'icon' => Heroicon::OutlinedDocumentText],
            ['label' => __('Messages'), 'route' => 'client.messages', 'icon' => Heroicon::OutlinedChatBubbleLeftEllipsis],
            ['label' => __('Compte'), 'route' => 'client.account', 'icon' => Heroicon::OutlinedUser],
        ];
    }

    /**
     * Pied de page des visiteurs (L-23) : Agences et horaires, Conditions de location,
     * Confidentialité, Contact.
     *
     * @return list<array{label: string, route: string}>
     */
    public static function definedFooterLinks(): array
    {
        return [
            ['label' => __('Agences et horaires'), 'route' => 'client.agencies'],
            ['label' => __('Conditions de location'), 'route' => 'client.terms'],
            ['label' => __('Confidentialité'), 'route' => 'client.privacy'],
            ['label' => __('Contact'), 'route' => 'client.contact'],
        ];
    }

    /**
     * Onglets dont la page existe ; « Messages » porte le nombre de réponses non lues (C-Messages).
     *
     * @return list<array{label: string, url: string, icon: Heroicon, active: bool, badge: int}>
     */
    public static function tabs(): array
    {
        $tabs = [];

        foreach (self::definedTabs() as $tab) {
            if (Route::has($tab['route'])) {
                $tabs[] = [
                    'label' => $tab['label'],
                    'url' => route($tab['route']),
                    'icon' => $tab['icon'],
                    'active' => request()->routeIs($tab['route'], $tab['route'].'.*'),
                    'badge' => $tab['route'] === 'client.messages' ? app(MyMessages::class)->unreadCount() : 0,
                ];
            }
        }

        return $tabs;
    }

    /**
     * @return list<array{label: string, url: string}>
     */
    public static function footerLinks(): array
    {
        $links = [];

        foreach (self::definedFooterLinks() as $link) {
            if (Route::has($link['route'])) {
                $links[] = ['label' => $link['label'], 'url' => route($link['route'])];
            }
        }

        return $links;
    }

    /**
     * Pages de présentation du site public (D122, lot S4), au-dessus des liens du pied de page :
     * seulement les pages publiées, site ouvert.
     *
     * @return list<array{label: string, url: string}>
     */
    public static function siteLinks(): array
    {
        $links = [];

        foreach (app(PublicSite::class)->publishedPages() as $key) {
            $route = $key->publicRoute();

            if ($route !== null) {
                $links[] = ['label' => self::sitePageLabel($key), 'url' => route($route)];
            }
        }

        return $links;
    }

    private static function sitePageLabel(SitePageKey $key): string
    {
        return match ($key) {
            SitePageKey::Home => __('Accueil'),
            SitePageKey::Services => __('Nos services'),
            SitePageKey::About => __('À propos'),
            SitePageKey::Faq => __('Questions fréquentes'),
            SitePageKey::Legal => __('Mentions légales'),
            SitePageKey::Guarantees => __('Nos engagements'),
            SitePageKey::Figures => __('Chiffres clés'),
        };
    }

    /**
     * Villes des agences actives, pour le sur-titre de l'accueil et le pied de page
     * (paramétrage, docs/espace_client/contenus_et_ecarts.md §1). Lues une fois par requête.
     *
     * @return list<string>
     */
    public static function agencyCities(): array
    {
        return once(fn (): array => array_values(array_unique(array_map(
            fn ($agency): string => $agency->city,
            app(PublicCatalogue::class)->agencies(),
        ))));
    }
}
