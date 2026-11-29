<?php

declare(strict_types=1);

namespace App\Filament\Navigation;

use App\Filament\Clusters\SettingsCluster;
use App\Filament\Pages\DailyMovements;
use App\Filament\Pages\Planning;
use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\ApprovalRequests\ApprovalRequestResource;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Deposits\DepositResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\VehicleFinancings\VehicleFinancingResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\User;
use App\Support\Authorization\Role;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Menu du back-office par profil : sections, ordre et libellés normatifs de
 * docs/ui/03-navigation.md §2. Une entrée n'apparaît que si sa page est accessible
 * (canAccess, policies) : le menu ne donne aucun droit, il les reflète.
 *
 * Entrées des modules pas encore développés (Statistiques, Exports comptables,
 * Maintenance et sinistres, Dépenses et fournisseurs, section Clients, Import et
 * sauvegarde) : absentes jusqu'à leur phase (décision C24, docs/ui/ecarts-phases-2-6.md).
 */
final class MainNavigation
{
    public static function build(NavigationBuilder $builder): NavigationBuilder
    {
        $user = auth()->user();
        $user = $user instanceof User ? $user : null;
        $profile = $user?->profile();
        $isAgency = $profile === Role::AgencyUser;
        $isHeadOffice = in_array($profile, [Role::SuperAdmin, Role::Admin], true);

        return $builder->groups(array_values(array_filter([
            self::group('Pilotage', [
                NavigationItem::make('Tableau de bord')
                    ->icon(Heroicon::OutlinedHome)
                    ->url(fn (): string => Dashboard::getUrl())
                    ->activeWhen(fn (): bool => request()->routeIs(Dashboard::getRouteName()))
                    ->visible($isHeadOffice),
                self::page(DailyMovements::class, 'Aujourd’hui', Heroicon::OutlinedSun)
                    ->visible($isAgency && DailyMovements::canAccess()),
                self::resource(ApprovalRequestResource::class, 'Approbations', Heroicon::OutlinedCheckBadge)
                    ->badge(fn (): ?string => ApprovalRequestResource::getNavigationBadge(), 'approval'),
            ]),
            self::group('Opérations', [
                self::page(Planning::class, 'Planning', Heroicon::OutlinedCalendarDays),
                self::resource(ReservationResource::class, 'Réservations', Heroicon::OutlinedClipboardDocumentList),
                self::resource(ContractResource::class, 'Contrats et états des lieux', Heroicon::OutlinedDocumentText),
                self::resource(DepositResource::class, 'Cautions', Heroicon::OutlinedShieldCheck),
            ]),
            self::group('Finances', [
                self::resource(InvoiceResource::class, $isAgency ? 'Factures' : 'Factures et avoirs', Heroicon::OutlinedDocumentCurrencyDollar)
                    ->activeWhen(fn (): bool => request()->routeIs(InvoiceResource::getNavigationItemActiveRoutePattern()) && ! self::unpaidFilterActive()),
                self::resource(PaymentResource::class, 'Encaissements et caisse', Heroicon::OutlinedBanknotes),
                NavigationItem::make($isAgency ? 'Impayés' : 'Impayés et relances')
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->url(fn (): string => InvoiceResource::getUrl('index', ['filters' => ['unpaid' => ['isActive' => true]]]))
                    ->activeWhen(fn (): bool => request()->routeIs(InvoiceResource::getRouteBaseName().'.index') && self::unpaidFilterActive())
                    ->visible(fn (): bool => InvoiceResource::canAccess()),
            ]),
            self::group('Parc', [
                self::resource(VehicleResource::class, 'Véhicules', Heroicon::OutlinedTruck),
                self::resource(VehicleFinancingResource::class, 'Leasing et financements', Heroicon::OutlinedBuildingLibrary),
            ]),
            self::group('Administration', [
                NavigationItem::make('Paramétrage')
                    ->icon(Heroicon::OutlinedCog6Tooth)
                    ->url(fn (): string => SettingsCluster::getUrl())
                    ->activeWhen(fn (): bool => request()->routeIs(SettingsCluster::getNavigationItemActiveRoutePattern()))
                    ->visible(SettingsCluster::isVisibleTo($user)),
                self::resource(UserResource::class, 'Utilisateurs et droits', Heroicon::OutlinedUsers),
                self::resource(ActivityLogResource::class, 'Journal d’audit', Heroicon::OutlinedShieldExclamation),
            ]),
        ])));
    }

    /**
     * @param  list<NavigationItem>  $items
     */
    private static function group(string $label, array $items): ?NavigationGroup
    {
        $visible = array_values(array_filter($items, fn (NavigationItem $item): bool => $item->isVisible()));

        return $visible === [] ? null : NavigationGroup::make($label)->items($visible);
    }

    /**
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    private static function resource(string $resource, string $label, Heroicon $icon): NavigationItem
    {
        return NavigationItem::make($label)
            ->icon($icon)
            ->url(fn (): string => $resource::getUrl())
            ->activeWhen(fn (): bool => request()->routeIs($resource::getNavigationItemActiveRoutePattern()))
            ->visible(fn (): bool => $resource::canAccess());
    }

    /**
     * @param  class-string<Page>  $page
     */
    private static function page(string $page, string $label, Heroicon $icon): NavigationItem
    {
        return NavigationItem::make($label)
            ->icon($icon)
            ->url(fn (): string => $page::getUrl())
            ->activeWhen(fn (): bool => request()->routeIs($page::getNavigationItemActiveRoutePattern()))
            ->visible(fn (): bool => $page::canAccess());
    }

    private static function unpaidFilterActive(): bool
    {
        $filters = request()->query('filters');

        return is_array($filters) && is_array($filters['unpaid'] ?? null)
            && filter_var($filters['unpaid']['isActive'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }
}
