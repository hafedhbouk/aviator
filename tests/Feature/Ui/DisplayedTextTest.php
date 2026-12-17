<?php

use App\Domain\Administration\AuditTrail;
use App\Enums\ExpenseStatus;
use App\Enums\SitePageKey;
use App\Filament\Resources\Agencies\Pages\CreateAgency;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Filament\Resources\PaymentMethods\Pages\ManagePaymentMethods;
use App\Filament\Resources\PaymentMethods\PaymentMethodResource;
use App\Filament\Resources\RatePlans\Pages\CreateRatePlan;
use App\Filament\Resources\SiteOffers\Pages\ManageSiteOffers;
use App\Models\Agency;
use App\Models\PaymentMethod;
use App\Settings\OnlineSettings;
use App\Support\Audit\AuditsChanges;
use App\Support\Audit\SubjectNames;
use App\Support\Authorization\Role;
use App\Support\Text\FrenchNoun;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
 * Textes affichés (relecture de tous les écrans, décembre 2026) : titres accordés, messages
 * sans « (e) », pages d'erreur en français, objets du journal nommés en français.
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('accorde les titres et n’invente pas un genre inconnu', function (): void {
    expect(FrenchNoun::create('offre du moment'))->toBe('Créer une offre du moment')
        ->and(FrenchNoun::create('lieu'))->toBe('Créer un lieu')
        ->and(FrenchNoun::edit('grille tarifaire'))->toBe('Modifier la grille tarifaire')
        ->and(FrenchNoun::edit('moyen de paiement'))->toBe('Modifier le moyen de paiement')
        ->and(FrenchNoun::edit('échéance'))->toBe("Modifier l'échéance")
        ->and(FrenchNoun::none('dépense'))->toBe('Aucune dépense')
        ->and(FrenchNoun::none('sinistre'))->toBe('Aucun sinistre')
        ->and(FrenchNoun::create('bidule'))->toBe('Créer : bidule');
});

it('connaît le genre de tous les libellés d’objets du back-office', function (): void {
    $labels = [];

    foreach (File::allFiles(app_path('Filament')) as $file) {
        preg_match_all('/(?:\$modelLabel = |->modelLabel\()([\'"])((?:\\\\.|(?!\1).)+)\1/', $file->getContents(), $matches);
        $labels = [...$labels, ...array_map(stripslashes(...), $matches[2])];
    }

    foreach (Filament::getPanel('admin')->getResources() as $resource) {
        $labels[] = $resource::getModelLabel();
    }

    expect(count($labels))->toBeGreaterThan(30)
        ->and(array_values(array_unique(array_filter($labels, fn (string $label): bool => ! FrenchNoun::knows($label)))))->toBe([]);
});

it('n’affiche ni « (e) », ni « Soumettre », ni « Sauvegarder », ni trois points dans les textes de Filament', function (): void {
    $faults = [];

    foreach (glob(base_path('vendor/filament/*/resources/lang/fr'), GLOB_ONLYDIR) ?: [] as $directory) {
        $package = basename(dirname($directory, 3));
        $namespace = match ($package) {
            'filament' => 'filament-panels', 'support' => 'filament', default => "filament-{$package}",
        };

        foreach (File::allFiles($directory) as $file) {
            $group = str_replace(['\\', '.php'], ['/', ''], $file->getRelativePathname());

            foreach (Arr::dot((array) trans("{$namespace}::{$group}", [], 'fr')) as $key => $text) {
                if (is_string($text) && preg_match('/\(e\)|Soumettre|Sauvegard|\.\.\./u', $text) === 1) {
                    $faults[] = "{$namespace}::{$group}.{$key}";
                }
            }
        }
    }

    // Jamais affichés : le panneau n'a pas de locataires (tenancy), et FrenchTexts remplace ceux du tableau vide.
    expect(array_values(array_filter($faults, fn (string $key): bool => ! str_contains($key, 'tenancy')
        && ! str_starts_with($key, 'filament-tables::table.empty.'))))->toBe([]);
});

it('affiche des titres et des messages accordés dans les écrans', function (): void {
    $this->actingAs(withTwoFactor(userWithProfile(Role::SuperAdmin)));

    expect(Livewire::test(CreateAgency::class)->instance()->getTitle())->toBe('Créer une agence')
        ->and(Livewire::test(CreateRatePlan::class)->instance()->getTitle())->toBe('Créer une grille tarifaire')
        ->and(PaymentMethodResource::getPluralModelLabel())->toBe('moyens de paiement')
        ->and(SitePageKey::Faq->addBlockLabel())->toBe('Ajouter une question');

    $heading = Livewire::test(ManageSiteOffers::class)->mountAction('create')->instance()->getMountedAction()?->getModalHeading();
    expect($heading)->toBe('Créer une offre du moment');

    $method = PaymentMethod::query()->first() ?? PaymentMethod::query()->forceCreate(['code' => 'essai', 'name' => 'Essai']);
    $heading = Livewire::test(ManagePaymentMethods::class)->mountAction(TestAction::make('edit')->table($method))->instance()->getMountedAction()?->getModalHeading();
    expect($heading)->toBe('Modifier le moyen de paiement');

    $this->get(ExpenseResource::getUrl())->assertOk()->assertSee('Aucune dépense')->assertDontSee('Aucun(e)');
});

it('sépare le libellé d’un filtre actif de son deux-points', function (): void {
    $this->actingAs(withTwoFactor(userWithProfile(Role::SuperAdmin)));
    $status = ExpenseStatus::cases()[0];

    Livewire::test(ListExpenses::class)->filterTable('status', $status->value)
        ->assertSee("Statut\u{A0}: ".$status->label())
        ->assertDontSee('Statut: ');
});

it('nomme en français chaque objet du journal d’audit', function (): void {
    $missing = [];

    foreach (File::files(app_path('Models')) as $file) {
        $class = 'App\\Models\\'.$file->getBasename('.php');

        if (in_array(AuditsChanges::class, class_uses_recursive($class), true) && ! isset(SubjectNames::NAMES[$class])) {
            $missing[] = $class;
        }
    }

    expect($missing)->toBe([]);

    $superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $agency = Agency::factory()->create();
    activity('audit')->causedBy($superAdmin)->performedOn($agency)->event('updated')->log('updated');

    expect(app(AuditTrail::class)->subjectLabel(Activity::query()->latest('id')->firstOrFail()))->toBe("Agence n° {$agency->id}");
});

it('affiche les pages d’erreur en français, avec un retour vers le tableau de bord', function (): void {
    $this->get('/adresse-inconnue')->assertNotFound()
        ->assertSee('Page introuvable')->assertSee('Retour au tableau de bord')->assertDontSee('Not Found');

    foreach ([401 => 'Connexion nécessaire', 419 => 'Page expirée', 429 => 'Trop de demandes', 500 => 'Erreur inattendue', 503 => 'Maintenance en cours'] as $status => $title) {
        Route::get("/erreur-{$status}", fn () => abort($status));
        $this->get("/erreur-{$status}")->assertStatus($status)->assertSee($title);
    }
});

it('ne mène jamais au back-office depuis une erreur du site public', function (): void {
    $address = 'http://'.config('aviator.client.domain').'/adresse-inconnue';

    // Site et espace client fermés : aucun lien.
    $this->get($address)->assertNotFound()
        ->assertSee('Page introuvable')->assertDontSee('/admin')->assertDontSee('Retour');

    $settings = app(OnlineSettings::class);
    $settings->site_enabled = true;
    $settings->save();

    $this->get($address)->assertNotFound()
        ->assertSee(route('client.home'), false)->assertSee('Retour à l&#039;accueil', false)->assertDontSee('/admin');
});

it('affiche les pages 500 et 503 sans lire la base', function (): void {
    foreach ([500, 503] as $status) {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $html = view("errors.{$status}")->render();

        expect(DB::getQueryLog())->toBe([])->and($html)->toContain('lang="fr"')->not->toContain('<a ');
    }
});

it('remplace la question en anglais de Livewire quand la session a expiré', function (): void {
    // Le message d'origine doit toujours être celui que session-expired.js intercepte (419).
    expect(file_get_contents(base_path('vendor/livewire/livewire/dist/livewire.js')))->toContain('response.status === 419')
        ->and(file_get_contents(resource_path('js/session-expired.js')))->toContain('Votre session a expiré')
        ->and(file_get_contents(resource_path('views/filament/hooks/pwa-head.blade.php')))->toContain('session-expired.js');
});
