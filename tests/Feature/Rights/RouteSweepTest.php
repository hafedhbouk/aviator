<?php

use App\Http\Middleware\Client\AuthenticateCustomer;
use App\Models\Agency;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use Filament\Actions\Http\Middleware\AuthenticateDownload;
use Filament\Http\Middleware\Authenticate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/*
 * Scénario 11 (phase 9, lot L17, D93) : parcours automatique de toutes les routes de
 * l'application, sans liste écrite à la main des écrans à essayer.
 *
 * 1. Toute route sans authentification figure dans la liste publique ci-dessous, chacune
 *    avec sa raison ; une nouvelle route publique fait échouer le test.
 * 2. Un visiteur non connecté est renvoyé vers la connexion sur chaque route protégée en
 *    lecture, avec ou sans paramètre.
 * 3. Chaque écran sans paramètre du back-office répond à chaque profil le code attendu par la
 *    table sweepScreens() ; la table doit nommer tous ces écrans : un écran ajouté sans être
 *    classé fait échouer le test. Les écrans d'un enregistrement (fiche, modification) et les
 *    actions sur un enregistrement sont couverts par les matrices des phases 4 à 7 et par le
 *    scénario 12 (documents d'une autre agence).
 */

/**
 * Routes sans authentification, préfixe Livewire normalisé (« livewire-… » → « livewire »).
 *
 * @return array<string, string>
 */
function sweepPublicRoutes(): array
{
    return [
        'GET|HEAD|POST|PUT|PATCH|DELETE|OPTIONS|QUERY /' => 'redirection vers le back-office (Route::redirect), toute méthode',
        'GET|HEAD up' => 'état de santé de Laravel, sans donnée',
        'GET|HEAD admin/login' => 'connexion',
        'GET|HEAD admin/password-reset/request' => 'demande de lien de réinitialisation',
        'GET|HEAD admin/password-reset/reset' => 'réinitialisation : lien signé (ValidateSignature)',
        'GET|HEAD admin/hors-connexion' => 'page hors connexion de l\'application installée, sans donnée',
        'GET|HEAD admin/manifest.webmanifest' => 'manifeste de l\'application installée',
        'GET|HEAD admin/sw.js' => 'service worker, sans donnée',
        'GET|HEAD fichiers/public/{path}' => 'disque public (logo) seulement, jamais le disque privé (PublicFileRouteTest)',
        'GET|HEAD robots.txt' => 'consignes aux moteurs de recherche : tout interdit par défaut (D130, S6)',
        'GET|HEAD livewire/livewire.js' => 'script de Livewire',
        'GET|HEAD livewire/livewire.min.js.map' => 'script de Livewire',
        'GET|HEAD livewire/livewire.csp.min.js.map' => 'script de Livewire',
        'GET|HEAD livewire/js/{component}.js' => 'script d\'un composant',
        'GET|HEAD livewire/css/{component}.css' => 'style d\'un composant',
        'GET|HEAD livewire/css/{component}.global.css' => 'style d\'un composant',
        'GET|HEAD livewire/preview-file/{filename}' => 'aperçu d\'un dépôt temporaire : lien signé par Livewire',
        'POST livewire/update' => 'requêtes Livewire : chaque composant rejoue l\'authentification de sa page',
        'POST livewire/upload-file' => 'dépôt temporaire : lien signé par Livewire, limité à 60 par minute',
        // Espace client (phase 11, D109), sur son domaine : pages publiques, fermées (404) tant
        // que online.enabled est faux.
        'GET|HEAD client.aviator.test/' => 'accueil de l\'espace client',
        'GET|HEAD client.aviator.test/connexion' => 'connexion de l\'espace client',
        'POST client.aviator.test/connexion' => 'connexion : anti-robots, limite par IP, verrouillage par identifiant (L2)',
        'GET|HEAD client.aviator.test/devis' => 'devis public, en lecture seule (L7)',
        'GET|HEAD client.aviator.test/vehicules' => 'catégories disponibles, en lecture seule (L7)',
        'GET|HEAD client.aviator.test/vehicules-de-location' => 'site public : nos véhicules, filtres et tri, en lecture seule (R3)',
        'GET|HEAD client.aviator.test/tarifs' => 'site public : tarifs par catégorie et par agence, en lecture seule (R4)',
        'GET|HEAD client.aviator.test/sw.js' => 'service worker des notifications du client : sans donnée ni cache (L-20, L15)',
        'GET|HEAD client.aviator.test/manifest.webmanifest' => 'manifeste de l\'espace client : sans donnée (push sur iPhone, L15)',
        'GET|HEAD client.aviator.test/agences' => 'agences et horaires : agences actives du paramétrage (L-23, L16)',
        'GET|HEAD client.aviator.test/agences/{code}' => 'page d\'une agence active, site public ouvert (D122, S3)',
        'GET|HEAD client.aviator.test/categories/{code}' => 'page d\'une catégorie du catalogue, site public ouvert (D122, S3)',
        'GET|HEAD client.aviator.test/services' => 'page de présentation, seulement publiée (D122, S4)',
        'GET|HEAD client.aviator.test/a-propos' => 'page de présentation, seulement publiée (D122, S4)',
        'GET|HEAD client.aviator.test/questions-frequentes' => 'page de présentation, seulement publiée (D122, S4)',
        'GET|HEAD client.aviator.test/mentions-legales' => 'page de présentation, seulement publiée (D122, S4)',
        'GET|HEAD client.aviator.test/sitemap.xml' => 'plan du site : pages publiques seulement, 404 si non indexable (D130, S6)',
        'GET|HEAD client.aviator.test/conditions' => 'conditions de réservation en ligne, publiées après Q23 (L-23, L16)',
        'GET|HEAD client.aviator.test/confidentialite' => 'politique de confidentialité, publiée après Q23 (L-23, L16)',
        'GET|HEAD client.aviator.test/contact' => 'coordonnées d\'Aviator et des agences (L-23, L16)',
        'POST client.aviator.test/contact' => 'message d\'un visiteur : fermé par défaut, anti-robots, limite par IP (D128, S5)',
        'GET|HEAD client.aviator.test/parrainage/{code}' => 'lien de parrainage : code aléatoire retenu en session, même suite si inconnu (L-22, L18)',
        'GET|HEAD client.aviator.test/compte-ferme' => 'confirmation après une demande de suppression, affichée une fois par la session (L-05, L17)',
        'GET|HEAD client.aviator.test/inscription' => 'création de compte, fermée tant que Q23 est ouverte',
        'POST client.aviator.test/inscription' => 'création de compte : anti-robots, limite par IP, réponse identique (D112)',
        'GET|HEAD client.aviator.test/verification' => 'saisie du code : adresse en attente lue dans la session',
        'POST client.aviator.test/verification' => 'code à 6 chiffres : 15 min, une fois, 5 essais',
        'POST client.aviator.test/verification/renvoyer' => 'nouveau code : limite par IP, réponse identique',
        'GET|HEAD client.aviator.test/mot-de-passe-oublie' => 'mot de passe oublié',
        'POST client.aviator.test/mot-de-passe-oublie' => 'envoi du code : anti-robots, limite par IP, réponse identique',
        'GET|HEAD client.aviator.test/mot-de-passe-oublie/code' => 'saisie du code : adresse lue dans la session',
        'POST client.aviator.test/mot-de-passe-oublie/code' => 'nouveau mot de passe : code à 6 chiffres, limite par IP',
    ];
}

function sweepUri(RoutingRoute $route): string
{
    $uri = (string) preg_replace('/^livewire-[a-z0-9]+/', 'livewire', $route->uri());

    // Route d'un autre domaine (espace client) : le domaine fait partie de l'adresse.
    return $route->getDomain() === null ? $uri : $route->getDomain().'/'.ltrim($uri, '/');
}

function sweepIsAuthenticated(RoutingRoute $route): bool
{
    return collect($route->gatherMiddleware())->contains(fn (mixed $middleware): bool => is_string($middleware) && (
        $middleware === 'auth' || str_starts_with($middleware, 'auth:')
        || $middleware === Authenticate::class || $middleware === AuthenticateDownload::class
        || $middleware === AuthenticateCustomer::class
    ));
}

/**
 * @return list<RoutingRoute>
 */
function sweepRoutes(): array
{
    return array_values(Route::getRoutes()->getRoutes());
}

/**
 * Code HTTP attendu sur chaque écran sans paramètre : super admin, admin, agent de Sfax.
 * 302 : redirection prévue (connexion déjà faite, 2FA déjà activée, groupe de menus).
 *
 * @return array<string, array{int, int, int}>
 */
function sweepScreens(): array
{
    return [
        // Compte
        'filament.admin.auth.login' => [302, 302, 302],
        'filament.admin.auth.password-reset.request' => [302, 302, 302],
        'filament.admin.auth.password-reset.reset' => [403, 403, 403], // sans signature
        'filament.admin.auth.profile' => [200, 200, 200],
        'filament.admin.auth.multi-factor-authentication.set-up-required' => [302, 302, 200],
        'filament.admin.pages.agence-active' => [403, 403, 403], // plusieurs agences seulement
        // Tableau de bord et comptoir
        'filament.admin.pages.dashboard' => [200, 200, 200],
        'filament.admin.pages.comptoir.jour' => [200, 200, 200],
        'filament.admin.pages.comptoir.planning' => [200, 200, 200],
        'filament.admin.resources.comptoir.reservations.index' => [200, 200, 200],
        'filament.admin.resources.comptoir.reservations.create' => [200, 200, 200],
        'filament.admin.resources.comptoir.contrats.index' => [200, 200, 200],
        'filament.admin.documents.terms' => [200, 200, 200],
        // Clients
        'filament.admin.pages.recherche-clients' => [200, 200, 200],
        'filament.admin.resources.clients.index' => [200, 200, 200], // état « accès refusé » hors super admin
        'filament.admin.resources.recommandations.index' => [200, 200, 200],
        'filament.admin.pages.suivi-clients' => [200, 200, 200],
        'filament.admin.pages.rattachements-en-ligne' => [200, 200, 200], // demandes de l'agence de la fiche (AgencyScope)
        'filament.admin.pages.pieces-en-ligne' => [200, 200, 200], // pièces des clients dont l'utilisateur ouvre la fiche (CustomerRecordAccess)
        'filament.admin.pages.avis-clients' => [200, 200, 403], // avis (L-19, D117) : super admin et admin seulement
        'filament.admin.pages.suppressions-de-compte' => [200, 403, 403], // suppressions de compte (L-05, D119) : super admin seulement
        // Facturation
        'filament.admin.resources.facturation.factures.index' => [200, 200, 200],
        'filament.admin.resources.facturation.encaissements.index' => [200, 200, 200],
        'filament.admin.resources.facturation.caisses.index' => [200, 200, 200],
        'filament.admin.pages.facturation.caisse-du-jour' => [200, 200, 200],
        'filament.admin.resources.facturation.cautions.index' => [200, 200, 200],
        'filament.admin.pages.facturation.exports' => [200, 200, 403],
        // Parc
        'filament.admin.resources.parc.vehicules.index' => [200, 200, 200],
        'filament.admin.resources.parc.vehicules.create' => [200, 200, 403],
        'filament.admin.resources.parc.maintenance.index' => [200, 200, 200],
        'filament.admin.resources.parc.maintenance.create' => [200, 200, 200],
        'filament.admin.resources.parc.sinistres.index' => [200, 200, 200],
        'filament.admin.resources.parc.sinistres.create' => [200, 200, 200],
        'filament.admin.resources.parc.amendes.index' => [200, 200, 200], // amendes (lot E6) : celles de l'agence pour l'agent (AgencyScope)
        'filament.admin.resources.parc.amendes.create' => [200, 200, 403], // saisie de l'avis : le siège (fleet.manage)
        'filament.admin.resources.parc.transferts.index' => [200, 200, 200], // transferts (lot E7) : ceux qui partent de ses agences ou y arrivent
        'filament.admin.resources.parc.transferts.create' => [200, 200, 200], // demande par l'agence qui a besoin du véhicule (Q138)
        'filament.admin.resources.parc.depenses.index' => [200, 200, 403],
        'filament.admin.resources.parc.financements.index' => [200, 200, 403],
        'filament.admin.resources.parc.financements.create' => [200, 200, 403],
        // Statistiques (agence de l'utilisateur seulement, phase 9)
        'filament.admin.pages.statistiques' => [200, 200, 200],
        'filament.admin.pages.parc.sante' => [200, 200, 200], // santé du parc (lot E3) : véhicules de l'agence pour l'agent (AgencyScope)
        'filament.admin.pages.parc.renouvellement' => [200, 200, 403], // renouvellement du parc (lot E8) : profils qui voient la rentabilité
        'filament.admin.pages.parc.essai-appareil-photo' => [200, 200, 200], // essai du calque (complément, lot C2a) : hors menu, comme les contrats
        // Paramétrage : référentiels lisibles par tous, modifiables par le siège
        'filament.admin.parametrage' => [302, 302, 302],
        'filament.admin.parametrage.resources.agences.index' => [200, 200, 200],
        'filament.admin.parametrage.resources.agences.create' => [200, 200, 403],
        'filament.admin.parametrage.resources.categories.index' => [200, 200, 200],
        'filament.admin.parametrage.resources.categories.create' => [200, 200, 403],
        'filament.admin.parametrage.resources.options.index' => [200, 200, 200],
        'filament.admin.parametrage.resources.options.create' => [200, 200, 403],
        'filament.admin.parametrage.resources.moyens-de-paiement.index' => [200, 200, 200],
        'filament.admin.parametrage.resources.grilles-tarifaires.index' => [200, 200, 403],
        'filament.admin.parametrage.resources.grilles-tarifaires.create' => [200, 200, 403],
        'filament.admin.parametrage.resources.saisons.index' => [200, 200, 403],
        'filament.admin.parametrage.resources.fournisseurs.index' => [200, 200, 403],
        'filament.admin.parametrage.resources.taxes.index' => [200, 200, 403],
        'filament.admin.parametrage.resources.timbre-fiscal.index' => [200, 200, 403],
        'filament.admin.parametrage.pages.societe' => [200, 200, 403],
        'filament.admin.parametrage.pages.rapport-fiscal' => [200, 200, 403],
        'filament.admin.fiscal-report.print' => [200, 200, 403],
        // Réglages : super admin seul
        'filament.admin.parametrage.pages.reglages.approbations' => [200, 403, 403],
        'filament.admin.parametrage.pages.reglages.facturation' => [200, 403, 403],
        'filament.admin.parametrage.pages.reglages.contrats' => [200, 403, 403],
        'filament.admin.parametrage.pages.reglages.relation-client' => [200, 403, 403],
        'filament.admin.parametrage.pages.reglages.etats-des-lieux' => [200, 403, 403],
        'filament.admin.parametrage.pages.reglages.conservation-des-journaux' => [200, 403, 403],
        'filament.admin.parametrage.pages.reglages.notifications' => [200, 403, 403],
        'filament.admin.parametrage.pages.reglages.numerotation-des-factures' => [200, 403, 403],
        'filament.admin.parametrage.pages.reglages.tarification' => [200, 403, 403],
        'filament.admin.parametrage.pages.reglages.reservation' => [200, 403, 403],
        'filament.admin.parametrage.pages.reglages.securite' => [200, 403, 403],
        'filament.admin.parametrage.pages.reglages.statistiques' => [200, 403, 403],
        'filament.admin.parametrage.pages.reglages.parc' => [200, 403, 403], // seuils de l'avenant « Évolutions du parc » (D146)
        'filament.admin.parametrage.pages.reglages.espace-client' => [200, 403, 403],
        'filament.admin.parametrage.pages.reglages.espace-de-stockage' => [200, 403, 403],
        'filament.admin.parametrage.resources.site-pages.index' => [200, 403, 403], // site public (D122)
        'filament.admin.parametrage.resources.site-offres.index' => [200, 403, 403],
        'filament.admin.parametrage.resources.site-avis.index' => [200, 403, 403],
        'filament.admin.site.preview.testimonials' => [200, 403, 403], // aperçu des avis (D138)
        // Administration : super admin seul
        'filament.admin.resources.approbations.index' => [200, 403, 403],
        'filament.admin.resources.users.index' => [200, 403, 403],
        'filament.admin.resources.users.create' => [200, 403, 403],
        'filament.admin.resources.journal-audit.index' => [200, 403, 403],
        'filament.admin.pages.import-et-sauvegarde' => [200, 403, 403],
    ];
}

/**
 * Écrans à parcourir : routes nommées du back-office, en lecture, sans paramètre.
 *
 * @return list<string>
 */
function sweepScreenRoutes(): array
{
    return collect(sweepRoutes())
        ->filter(fn (RoutingRoute $route): bool => in_array('GET', $route->methods(), true)
            && str_starts_with((string) $route->getName(), 'filament.admin.')
            && ! str_contains($route->uri(), '{'))
        ->map(fn (RoutingRoute $route): string => (string) $route->getName())
        ->sort()->values()->all();
}

it('ne laisse sans authentification que les routes publiques déclarées', function () {
    $public = collect(sweepRoutes())
        ->reject(fn (RoutingRoute $route): bool => sweepIsAuthenticated($route))
        ->map(fn (RoutingRoute $route): string => implode('|', $route->methods()).' '.sweepUri($route))
        ->sort()->values()->all();

    expect($public)->toBe(collect(array_keys(sweepPublicRoutes()))->sort()->values()->all());
});

it('renvoie le visiteur non connecté vers la connexion sur chaque route protégée en lecture', function () {
    $routes = collect(sweepRoutes())
        ->filter(fn (RoutingRoute $route): bool => in_array('GET', $route->methods(), true) && sweepIsAuthenticated($route)
            && $route->getDomain() === null);
    $failures = [];

    foreach ($routes as $route) {
        // Paramètres remplis d'un identifiant quelconque : l'authentification passe avant la recherche de l'enregistrement.
        $uri = '/'.ltrim((string) preg_replace('/\{[^}]+\}/', '1', $route->uri()), '/');
        $response = $this->get($uri)->baseResponse;
        $login = $response->isRedirect() && parse_url((string) $response->headers->get('Location'), PHP_URL_PATH) === '/admin/login';

        if (! $login && ! in_array($response->getStatusCode(), [401, 403], true)) {
            $failures[] = "{$uri} : {$response->getStatusCode()}";
        }
    }

    expect($routes)->not->toBeEmpty()
        ->and($failures)->toBe([]);
});

it('renvoie le visiteur non connecté vers la connexion client sur chaque route client protégée', function () {
    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->save();

    $routes = collect(sweepRoutes())
        ->filter(fn (RoutingRoute $route): bool => in_array('GET', $route->methods(), true) && sweepIsAuthenticated($route)
            && $route->getDomain() !== null);
    $failures = [];

    foreach ($routes as $route) {
        $uri = 'http://'.$route->getDomain().'/'.ltrim((string) preg_replace('/\{[^}]+\}/', '1', $route->uri()), '/');
        $response = $this->get($uri)->baseResponse;
        $login = $response->isRedirect() && $response->headers->get('Location') === route('client.login');

        if (! $login) {
            $failures[] = "{$uri} : {$response->getStatusCode()}";
        }
    }

    expect($routes)->not->toBeEmpty()
        ->and($failures)->toBe([]);
});

it('classe chaque écran sans paramètre du back-office dans la table des droits', function () {
    expect(sweepScreenRoutes())->toBe(collect(array_keys(sweepScreens()))->sort()->values()->all());
});

it('répond à chaque profil, sur chaque écran sans paramètre, le code de la table des droits', function (string $profile, int $column) {
    $sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $user = match ($profile) {
        'super admin' => withTwoFactor(userWithProfile(Role::SuperAdmin)),
        'admin' => withTwoFactor(userWithProfile(Role::Admin)),
        default => userWithProfile(Role::AgencyUser, ['agency_id' => $sfax->id]),
    };
    $this->actingAs($user);
    $failures = [];

    foreach (sweepScreens() as $name => $codes) {
        $status = $this->get(route($name))->baseResponse->getStatusCode();

        if ($status !== $codes[$column]) {
            $failures[] = "{$name} : {$status} au lieu de {$codes[$column]}";
        }
    }

    expect($failures)->toBe([]);
})->with([
    'super admin' => ['super admin', 0],
    'admin' => ['admin', 1],
    'agent de Sfax' => ['agent de Sfax', 2],
]);
