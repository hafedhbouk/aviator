<?php

declare(strict_types=1);

namespace App\Filament\Navigation;

use App\Filament\Clusters\SettingsCluster;
use App\Filament\Pages\AccountingExportPage;
use App\Filament\Pages\CashRegisterPage;
use App\Filament\Pages\CustomerFollowUpPage;
use App\Filament\Pages\CustomerSearchPage;
use App\Filament\Pages\DailyMovements;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\FleetHealthPage;
use App\Filament\Pages\FleetRenewalPage;
use App\Filament\Pages\Planning;
use App\Filament\Pages\StatisticsPage;
use App\Filament\Pages\ToolsPage;
use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\ApprovalRequests\ApprovalRequestResource;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\CustomerRecommendations\CustomerRecommendationResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Deposits\DepositResource;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Fines\FineResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceOrderResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Resources\Transfers\TransferResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\VehicleFinancings\VehicleFinancingResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\User;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Role;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

/**
 * Menu du back-office par profil : sections, ordre et libellés normatifs de
 * docs/ui/03-navigation.md §2. Une entrée n'apparaît que si sa page est accessible
 * (canAccess, policies) : le menu ne donne aucun droit, il les reflète.
 *
 * Une entrée de module arrive avec ses écrans (décision C24, docs/ui/ecarts-phases-2-6.md) ;
 * « Statistiques » : phase 9, lot L7 (l'utilisateur d'agence n'y a que son activité, D83).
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
                NavigationItem::make(self::label('Tableau de bord', 'Accueil'))->key('dashboard')
                    ->icon(Heroicon::OutlinedHome)
                    ->url(fn (): string => Dashboard::getUrl())
                    ->activeWhen(fn (): bool => request()->routeIs(Dashboard::getRouteName()))
                    ->visible($isHeadOffice),
                self::page(DailyMovements::class, 'Aujourd’hui', Heroicon::OutlinedSun)
                    ->visible($isAgency && DailyMovements::canAccess()),
                self::resource(ApprovalRequestResource::class, 'Approbations', Heroicon::OutlinedCheckBadge)
                    ->badge(fn (): ?string => ApprovalRequestResource::getNavigationBadge(), 'approval'),
                self::page(StatisticsPage::class, 'Statistiques', Heroicon::OutlinedChartBar, 'Stats'),
            ]),
            self::group('Opérations', [
                self::page(Planning::class, 'Planning', Heroicon::OutlinedCalendarDays),
                self::resource(ReservationResource::class, 'Réservations', Heroicon::OutlinedClipboardDocumentList),
                self::resource(ContractResource::class, 'Contrats et états des lieux', Heroicon::OutlinedDocumentText, 'Contrats'),
                self::resource(DepositResource::class, 'Cautions', Heroicon::OutlinedShieldCheck),
            ]),
            self::group('Finances', [
                self::resource(InvoiceResource::class, $isAgency ? 'Factures' : 'Factures et avoirs', Heroicon::OutlinedDocumentCurrencyDollar, 'Factures')
                    ->activeWhen(fn (): bool => request()->routeIs(InvoiceResource::getNavigationItemActiveRoutePattern()) && ! self::unpaidFilterActive()),
                // Une entrée pour la caisse du jour (BO-Caisse) ; la liste des encaissements y est liée (C23).
                self::page(CashRegisterPage::class, 'Encaissements et caisse', Heroicon::OutlinedBanknotes, 'Caisse')
                    ->activeWhen(fn (): bool => request()->routeIs(CashRegisterPage::getNavigationItemActiveRoutePattern(), PaymentResource::getNavigationItemActiveRoutePattern())),
                NavigationItem::make(self::label($isAgency ? 'Impayés' : 'Impayés et relances', 'Impayés'))->key('unpaid')
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->url(fn (): string => InvoiceResource::getUrl('index', ['filters' => ['unpaid' => ['isActive' => true]]]))
                    ->activeWhen(fn (): bool => request()->routeIs(InvoiceResource::getRouteBaseName().'.index') && self::unpaidFilterActive())
                    ->visible(fn (): bool => InvoiceResource::canAccess()),
                self::page(AccountingExportPage::class, 'Exports comptables', Heroicon::OutlinedDocumentArrowDown, 'Exports'),
            ]),
            self::group('Parc', [
                self::resource(VehicleResource::class, 'Véhicules', Heroicon::OutlinedTruck),
                // Avenant « Évolutions du parc » : entrées ajoutées le 23/12/2026 (décision de Hafedh).
                self::page(FleetHealthPage::class, 'Santé du parc', Heroicon::OutlinedHeart, 'Santé'),
                self::resource(TransferResource::class, 'Transferts entre agences', Heroicon::OutlinedArrowsRightLeft, 'Transferts'),
                self::resource(VehicleFinancingResource::class, 'Leasing et financements', Heroicon::OutlinedBuildingLibrary, 'Leasing'),
                self::resource(MaintenanceOrderResource::class, 'Maintenance et sinistres', Heroicon::OutlinedWrenchScrewdriver, 'Maintenance'),
                self::resource(FineResource::class, 'Amendes', Heroicon::OutlinedDocumentText),
                self::resource(ExpenseResource::class, 'Dépenses et fournisseurs', Heroicon::OutlinedReceiptPercent, 'Dépenses'),
                self::page(FleetRenewalPage::class, 'Renouvellement du parc', Heroicon::OutlinedArrowPath, 'Renouvellement'),
            ]),
            self::group('Clients', [
                // La fiche d'un client reste rattachée à la recherche (BO-Client-Fiche).
                self::page(CustomerSearchPage::class, 'Recherche de clients', Heroicon::OutlinedMagnifyingGlass, 'Clients')
                    ->activeWhen(fn (): bool => request()->routeIs(CustomerSearchPage::getNavigationItemActiveRoutePattern(), CustomerResource::getRouteBaseName().'.view')),
                // Carnet d'adresses : super admin seul (RG-14) ; absent du menu des autres profils.
                NavigationItem::make('Carnet d’adresses')->key('address-book')
                    ->icon(Heroicon::OutlinedBookOpen)
                    ->url(fn (): string => CustomerResource::getUrl())
                    ->activeWhen(fn (): bool => request()->routeIs(CustomerResource::getRouteBaseName().'.index'))
                    ->visible($user?->checkPermissionTo(Permission::CustomersAddressBook->value) ?? false),
                self::resource(CustomerRecommendationResource::class, 'Recommandations', Heroicon::OutlinedStar, 'Recos'),
                self::page(CustomerFollowUpPage::class, 'Suivi clients', Heroicon::OutlinedChatBubbleLeftRight, 'Suivi'),
            ]),
            self::group('Administration', [
                NavigationItem::make('Paramétrage')->key('settings')
                    ->icon(Heroicon::OutlinedCog6Tooth)
                    ->url(fn (): string => SettingsCluster::getUrl())
                    ->activeWhen(fn (): bool => request()->routeIs(SettingsCluster::getNavigationItemActiveRoutePattern()))
                    ->visible(SettingsCluster::isVisibleTo($user)),
                self::resource(UserResource::class, 'Utilisateurs et droits', Heroicon::OutlinedUsers, 'Utilisateurs'),
                self::resource(ActivityLogResource::class, 'Journal d’audit', Heroicon::OutlinedShieldExclamation, 'Audit'),
                self::page(ToolsPage::class, 'Import et sauvegarde', Heroicon::OutlinedArrowUpTray, 'Outils'),
            ]),
        ])));
    }

    /**
     * @param  list<NavigationItem>  $items
     */
    private static function group(string $label, array $items): ?NavigationGroup
    {
        $visible = array_values(array_filter($items, fn (NavigationItem $item): bool => $item->isVisible()));

        return $visible === [] ? null : NavigationGroup::make($label)->collapsible(false)->items($visible);
    }

    /**
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    private static function resource(string $resource, string $label, Heroicon $icon, ?string $short = null): NavigationItem
    {
        return NavigationItem::make(self::label($label, $short))
            ->key($resource)
            ->icon($icon)
            ->url(fn (): string => $resource::getUrl())
            ->activeWhen(fn (): bool => request()->routeIs($resource::getNavigationItemActiveRoutePattern()))
            ->visible(fn (): bool => $resource::canAccess());
    }

    /**
     * @param  class-string<Page>  $page
     */
    private static function page(string $page, string $label, Heroicon $icon, ?string $short = null): NavigationItem
    {
        return NavigationItem::make(self::label($label, $short))
            ->key($page)
            ->icon($icon)
            ->url(fn (): string => $page::getUrl())
            ->activeWhen(fn (): bool => request()->routeIs($page::getNavigationItemActiveRoutePattern()))
            ->visible(fn (): bool => $page::canAccess());
    }

    /**
     * Libellé du menu ; le rail de la tablette affiche le libellé court (03-navigation §1).
     * Un seul des deux est visible (l'autre en display: none, ignoré des lecteurs d'écran).
     */
    private static function label(string $label, ?string $short): string|HtmlString
    {
        if ($short === null || $short === $label) {
            return $label;
        }

        return new HtmlString('<span class="av-nav-long">'.e($label).'</span><span class="av-nav-short">'.e($short).'</span>');
    }

    private static function unpaidFilterActive(): bool
    {
        $filters = request()->query('filters');

        return is_array($filters) && is_array($filters['unpaid'] ?? null)
            && filter_var($filters['unpaid']['isActive'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }
}
