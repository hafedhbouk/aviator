<?php

declare(strict_types=1);

namespace App\Filament\Navigation;

use App\Domain\Statistics\StatisticsTab;
use App\Filament\Pages\CustomerSearchPage;
use App\Filament\Pages\DailyMovements;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Planning;
use App\Filament\Pages\StatisticsPage;
use App\Filament\Pages\SwitchAgency;
use App\Filament\Resources\ApprovalRequests\ApprovalRequestResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Agency;
use App\Models\User;
use App\Support\Agency\CurrentAgency;
use App\Support\Authorization\Role;
use App\Support\Ui\AgencyColor;
use Filament\Support\Icons\Heroicon;

/**
 * Données d'affichage de l'en-tête et de la barre d'onglets (docs/ui/03-navigation.md §1 et §3).
 * Aucune règle de droit ici : chaque lien suit le canAccess() de sa page.
 */
final class TopbarContext
{
    /**
     * Agence affichée dans l'en-tête (x-av.agency-selector). Pas de filtre global pour le
     * super admin et l'admin (décision C2) : « Toutes agences » est un rappel, pas un choix.
     *
     * @return array{label: string, dot: string, switchUrl: ?string}
     */
    public static function agency(User $user): array
    {
        $agencyId = app(CurrentAgency::class)->id($user);

        if ($agencyId === null) {
            return ['label' => 'Toutes agences', 'dot' => AgencyColor::dotClass(null), 'switchUrl' => null];
        }

        $agency = Agency::query()->find($agencyId);

        return [
            'label' => 'Agence de '.($agency->name ?? '—'),
            'dot' => AgencyColor::dotClass($agency?->code),
            'switchUrl' => SwitchAgency::canAccess() ? SwitchAgency::getUrl() : null,
        ];
    }

    /**
     * Action rapide de l'en-tête : « + Nouvelle réservation » (03-navigation §3, point 4).
     */
    public static function quickActionUrl(): ?string
    {
        return ReservationResource::canCreate() ? ReservationResource::getUrl('create') : null;
    }

    /**
     * Onglets du smartphone (03-navigation §1). « Rentabilité » ouvre l'onglet du même nom des
     * statistiques (phase 9, L9). « Plus » ouvre le menu complet.
     *
     * @return list<array{label: string, url: string, icon: Heroicon, active: bool}>
     */
    public static function mobileTabs(User $user): array
    {
        $tabs = match ($user->profile()) {
            Role::AgencyUser => [
                ['Aujourd’hui', DailyMovements::class, Heroicon::OutlinedSun],
                ['Planning', Planning::class, Heroicon::OutlinedCalendarDays],
                ['Réservations', ReservationResource::class, Heroicon::OutlinedClipboardDocumentList],
                ['Clients', CustomerSearchPage::class, Heroicon::OutlinedMagnifyingGlass],
            ],
            Role::SuperAdmin => [
                ['Accueil', Dashboard::class, Heroicon::OutlinedHome],
                ['Approbations', ApprovalRequestResource::class, Heroicon::OutlinedCheckBadge],
                ['Recherche', CustomerSearchPage::class, Heroicon::OutlinedMagnifyingGlass],
                ['Rentabilité', StatisticsPage::class, Heroicon::OutlinedChartBar, ['tab' => StatisticsTab::Profitability->value]],
            ],
            // Proposition P6 (non maquettée) : Accueil · Planning · Factures · Véhicules · Plus.
            Role::Admin => [
                ['Accueil', Dashboard::class, Heroicon::OutlinedHome],
                ['Planning', Planning::class, Heroicon::OutlinedCalendarDays],
                ['Factures', InvoiceResource::class, Heroicon::OutlinedDocumentCurrencyDollar],
                ['Véhicules', VehicleResource::class, Heroicon::OutlinedTruck],
            ],
            default => [],
        };

        $items = [];
        foreach ($tabs as $tab) {
            [$label, $target, $icon] = $tab;
            $query = $tab[3] ?? [];

            if (! $target::canAccess()) {
                continue;
            }

            // Onglet d'une page à onglets : actif sur cet onglet seulement (ou sans onglet choisi).
            $active = request()->routeIs($target::getNavigationItemActiveRoutePattern())
                && collect($query)->every(fn (string $value, string $key): bool => in_array(request()->query($key), [null, $value], true));

            $items[] = [
                'label' => $label,
                'url' => $query === [] ? $target::getUrl() : $target::getUrl($query),
                'icon' => $icon,
                'active' => $active,
            ];
        }

        return $items;
    }
}
