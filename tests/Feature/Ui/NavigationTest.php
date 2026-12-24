<?php

use App\Filament\Clusters\SettingsCluster;
use App\Filament\Pages\DailyMovements;
use App\Filament\Pages\StatisticsPage;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\Agency;
use App\Models\User;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Lot UI-2 : menus par profil (docs/ui/03-navigation.md §2), barre d'onglets du smartphone
 * (§1) et en-tête (§3). Les libellés sont lus dans la page rendue, comme le verra l'utilisateur.
 */

beforeEach(function () {
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->users = [
        'super admin' => withTwoFactor(userWithProfile(Role::SuperAdmin)),
        'admin' => withTwoFactor(userWithProfile(Role::Admin)),
        'agent' => userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]),
    ];
});

/**
 * @return array{groups: list<string>, items: list<string>, tabs: list<string>}
 */
function renderedNavigation(User $user, string $url): array
{
    $html = test()->actingAs($user)->get($url)->assertOk()->getContent();
    $text = fn (string $pattern): array => array_values(array_map(
        // Le libellé court du rail (av-nav-short) n'est pas celui du menu complet.
        fn (string $label): string => trim(html_entity_decode(strip_tags((string) preg_replace('/<span class="av-nav-short">.*?<\/span>/s', '', $label)))),
        preg_match_all($pattern, $html, $matches) > 0 ? $matches[1] : [],
    ));

    preg_match('/<nav aria-label="Navigation principale".*?<\/nav>/s', $html, $tabbar);

    return [
        'groups' => $text('/<span class="fi-sidebar-group-label">(.*?)<\/span>/s'),
        'items' => $text('/class="fi-sidebar-item-label"\s*>(.*?)<\/span>/s'),
        'tabs' => array_values(array_map(
            fn (string $label): string => trim(html_entity_decode($label)),
            preg_match_all('/<span>([^<]+)<\/span>/', $tabbar[0] ?? '', $matches) > 0 ? $matches[1] : [],
        )),
    ];
}

it('montre au super admin le menu normatif complet', function (): void {
    $navigation = renderedNavigation($this->users['super admin'], '/admin');

    expect($navigation['groups'])->toBe(['Pilotage', 'Opérations', 'Finances', 'Parc', 'Clients', 'Administration'])
        ->and($navigation['items'])->toBe([
            'Tableau de bord', 'Approbations', 'Statistiques',
            'Planning', 'Réservations', 'Contrats et états des lieux', 'Cautions',
            'Factures et avoirs', 'Encaissements et caisse', 'Impayés et relances', 'Exports comptables',
            'Véhicules', 'Santé du parc', 'Transferts entre agences', 'Leasing et financements', 'Maintenance et sinistres', 'Amendes', 'Dépenses et fournisseurs', 'Renouvellement du parc',
            'Recherche de clients', 'Carnet d’adresses', 'Recommandations', 'Suivi clients',
            'Paramétrage', 'Utilisateurs et droits', 'Journal d’audit', 'Import et sauvegarde',
        ])
        ->and($navigation['tabs'])->toBe(['Accueil', 'Approbations', 'Recherche', 'Rentabilité', 'Plus']);
});

it('allume l’onglet « Rentabilité » du super admin sur l’onglet du même nom des statistiques seulement', function (): void {
    $current = function (string $url): ?string {
        $html = test()->actingAs($this->users['super admin'])->get($url)->assertOk()->getContent();
        preg_match('/<nav aria-label="Navigation principale".*?<\/nav>/s', $html, $tabbar);

        return preg_match('/aria-current="page"[^>]*>.*?<span>([^<]+)<\/span>/s', $tabbar[0] ?? '', $match) === 1 ? html_entity_decode($match[1]) : null;
    };

    expect($current(StatisticsPage::getUrl(['tab' => 'rentabilite'])))->toBe('Rentabilité')
        ->and($current(StatisticsPage::getUrl()))->toBe('Rentabilité')
        ->and($current(StatisticsPage::getUrl(['tab' => 'activite'])))->toBeNull()
        ->and($current('/admin'))->toBe('Accueil');
});

it('retire à l’admin du siège les approbations, les utilisateurs et le journal d’audit', function (): void {
    $navigation = renderedNavigation($this->users['admin'], '/admin');

    expect($navigation['items'])->toBe([
        'Tableau de bord', 'Statistiques',
        'Planning', 'Réservations', 'Contrats et états des lieux', 'Cautions',
        'Factures et avoirs', 'Encaissements et caisse', 'Impayés et relances', 'Exports comptables',
        'Véhicules', 'Santé du parc', 'Transferts entre agences', 'Leasing et financements', 'Maintenance et sinistres', 'Amendes', 'Dépenses et fournisseurs', 'Renouvellement du parc',
        'Recherche de clients', 'Recommandations', 'Suivi clients',
        'Paramétrage',
    ])
        ->and($navigation['tabs'])->toBe(['Accueil', 'Planning', 'Factures', 'Véhicules', 'Plus']);
});

it('donne à l’agence « Aujourd’hui » comme accueil et ses libellés courts', function (): void {
    $agent = $this->users['agent'];

    $this->actingAs($agent);
    expect(Filament::getPanel('admin')->getHomeUrl())->toBe(DailyMovements::getUrl());

    $navigation = renderedNavigation($agent, DailyMovements::getUrl());

    expect($navigation['groups'])->toBe(['Pilotage', 'Opérations', 'Finances', 'Parc', 'Clients'])
        ->and($navigation['items'])->toBe([
            'Aujourd’hui', 'Statistiques',
            'Planning', 'Réservations', 'Contrats et états des lieux', 'Cautions',
            'Factures', 'Encaissements et caisse', 'Impayés',
            'Véhicules', 'Santé du parc', 'Transferts entre agences', 'Maintenance et sinistres', 'Amendes',
            'Recherche de clients', 'Recommandations', 'Suivi clients',
        ])
        ->and($navigation['tabs'])->toBe(['Aujourd’hui', 'Planning', 'Réservations', 'Clients', 'Plus']);
});

it('affiche l’agence de l’utilisateur et « Toutes agences » pour le siège, sans filtre global', function (): void {
    $this->actingAs($this->users['agent'])->get(DailyMovements::getUrl())
        ->assertSee('Agence de Sousse')
        ->assertDontSee('Toutes agences')
        ->assertSee('+ Nouvelle réservation');

    $this->actingAs($this->users['admin'])->get('/admin')
        ->assertSee('Toutes agences');
});

it('garde le paramétrage protégé section par section, menu ou pas', function (): void {
    // L'entrée « Paramétrage » est absente pour l'agence ; les sections gardent leurs policies.
    $this->actingAs($this->users['agent']);
    expect(SettingsCluster::isVisibleTo($this->users['agent']))->toBeFalse();

    $this->actingAs($this->users['admin']);
    expect(SettingsCluster::isVisibleTo($this->users['admin']))->toBeTrue();

    $this->actingAs($this->users['admin'])
        ->get(SettingsCluster::getUrl())
        ->assertRedirect();
});

it('donne au rail de la tablette les libellés courts de la maquette', function (): void {
    $html = $this->actingAs($this->users['agent'])->get(DailyMovements::getUrl())->getContent();

    preg_match_all('/<span class="av-nav-short">(.*?)<\/span>/', $html, $short);

    // « Factures » et « Impayés » sont déjà courts pour l'agence : pas de double libellé.
    // « Maintenance et sinistres » (phase 8) est abrégé comme « Contrats et états des lieux ».
    // Avenant « Évolutions du parc » (23/12/2026) : « Santé du parc » et « Transferts entre agences ».
    expect($short[1])->toBe(['Stats', 'Contrats', 'Caisse', 'Santé', 'Transferts', 'Maintenance', 'Clients', 'Recos', 'Suivi']);
});

it('range les sections du paramétrage dans l’ordre de la maquette, avec leur référence', function (): void {
    $html = $this->actingAs($this->users['super admin'])->get(SettingsCluster::getUrl())->assertRedirect()->headers->get('Location');
    $page = $this->actingAs($this->users['super admin'])->get((string) $html)->assertOk()->getContent();

    preg_match('/fi-page-sub-navigation-sidebar".*?<\/ul>\s*<\/div>/s', $page, $sidebar);
    preg_match_all('/class="fi-sidebar-item-label"\s*>\s*(.*?)\s*<\/span>/s', $sidebar[0] ?? $page, $labels);

    expect(array_slice(array_map('trim', $labels[1]), 0, 7))->toBe([
        'Société et mentions', 'Agences et horaires', 'Catégories', 'Grilles tarifaires', 'Saisons',
        'Options facturables', 'Règles de réservation',
    ])
        ->and($page)->not->toMatch('/\bA-0\d\b/');
});

it('ouvre les impayés comme la liste des factures filtrée', function (): void {
    $this->actingAs($this->users['admin'])
        ->get(InvoiceResource::getUrl('index', ['filters' => ['unpaid' => ['isActive' => true]]]))
        ->assertOk()
        ->assertSee('aria-current="page"', false);
});
