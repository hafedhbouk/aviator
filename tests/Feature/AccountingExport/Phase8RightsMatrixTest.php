<?php

use App\Filament\Pages\AccountingExportPage;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Incidents\IncidentResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceOrderResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Models\Agency;
use App\Support\Authorization\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Phase 8, lot L11 : matrice des droits des écrans de la phase (D70, D75 ; cahier §3.1),
 * vérifiée côté serveur par une requête réelle de chaque profil. Utilisateur d'agence :
 * maintenance et sinistres de son agence ; ni dépense, ni fournisseur, ni export. Admin du
 * siège et super admin : tout. Les refus par action et par enregistrement (montant, fin
 * d'intervention, annulation de dépense, clôture, réouverture, autre agence) sont testés
 * avec chaque lot (Maintenance, Expenses, AccountingExport).
 */

beforeEach(function () {
    $sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->profiles = [
        'super admin' => withTwoFactor(userWithProfile(Role::SuperAdmin)),
        'admin' => withTwoFactor(userWithProfile(Role::Admin)),
        'agence' => userWithProfile(Role::AgencyUser, ['agency_id' => $sfax->id]),
    ];
});

dataset('phase 8 screens', [
    'BO-Maintenance' => [fn () => MaintenanceOrderResource::getUrl('index'), ['super admin' => 200, 'admin' => 200, 'agence' => 200]],
    'BO-Intervention (création)' => [fn () => MaintenanceOrderResource::getUrl('create'), ['super admin' => 200, 'admin' => 200, 'agence' => 200]],
    'BO-Sinistre (liste)' => [fn () => IncidentResource::getUrl('index'), ['super admin' => 200, 'admin' => 200, 'agence' => 200]],
    'BO-Sinistre (déclaration)' => [fn () => IncidentResource::getUrl('create'), ['super admin' => 200, 'admin' => 200, 'agence' => 200]],
    'BO-Depenses' => [fn () => ExpenseResource::getUrl('index'), ['super admin' => 200, 'admin' => 200, 'agence' => 403]],
    'Fournisseurs (paramétrage)' => [fn () => SupplierResource::getUrl('index'), ['super admin' => 200, 'admin' => 200, 'agence' => 403]],
    'BO-Exports' => [fn () => AccountingExportPage::getUrl(), ['super admin' => 200, 'admin' => 200, 'agence' => 403]],
]);

it('opens each phase 8 screen only to the profiles of the rights matrix', function (Closure $url, array $expected) {
    $actual = [];

    foreach ($this->profiles as $profile => $user) {
        $actual[$profile] = $this->actingAs($user)->get($url())->getStatusCode();
    }

    expect($actual)->toBe($expected);
})->with('phase 8 screens');
