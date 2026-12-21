<?php

use App\Domain\Site\Actions\SaveSiteTestimonial;
use App\Domain\Site\SiteException;
use App\Filament\Resources\SiteTestimonials\Pages\ManageSiteTestimonials;
use App\Models\Agency;
use App\Models\SiteTestimonial;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Refonte du site public, lot R6 (D134, D138) : avis clients saisis par le super admin. Publier
 * exige l'accord du client ; un avis non publié ne s'affiche que dans l'aperçu du super admin ;
 * la section de l'accueil est absente sans avis publié.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00'));
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    app(OnlineSettings::class)->fill(['site_enabled' => true, 'enabled' => false])->save();
});

function testimonialUrl(): string
{
    return 'http://'.config('aviator.client.domain').'/';
}

/** @param  array<string, mixed>  $overrides */
function testimonial(array $overrides = []): SiteTestimonial
{
    return app(SaveSiteTestimonial::class)->handle(null, array_merge([
        'first_name' => 'Leïla', 'last_initial' => 'm', 'agency_id' => test()->sousse->id, 'rating' => '4',
        'text' => 'Très bon accueil à Sousse, caution bien expliquée.', 'reviewed_on' => '2026-10-12', 'source' => 'after_rental',
        'consent_on' => '2026-10-15', 'consent_note' => 'Accord écrit sur la fiche de retour',
    ], $overrides), test()->superAdmin);
}

it('n\'affiche la section qu\'avec un avis publié, prénom et initiale seulement', function () {
    $saved = testimonial();
    expect($saved->is_published)->toBeFalse();
    $this->get(testimonialUrl())->assertOk()->assertDontSee('Avis de nos clients')->assertDontSee('caution bien expliquée');

    app(SaveSiteTestimonial::class)->setPublished($saved, true, $this->superAdmin);

    $this->get(testimonialUrl())->assertOk()
        ->assertSeeInOrder(['Avis de nos clients', 'Note : 4 sur 5', 'caution bien expliquée', 'LM', 'Leïla M.', 'Sousse · octobre 2026 · avis après location'])
        ->assertDontSee('fiche de retour')->assertDontSee('Non publié');

    app(SaveSiteTestimonial::class)->setPublished($saved->refresh(), false, $this->superAdmin);
    $this->get(testimonialUrl())->assertOk()->assertDontSee('Avis de nos clients');
});

it('refuse de publier un avis sans accord du client, et de retirer l\'accord d\'un avis publié', function () {
    $example = testimonial(['consent_on' => null, 'consent_note' => null]);

    expect(fn () => app(SaveSiteTestimonial::class)->setPublished($example, true, $this->superAdmin))
        ->toThrow(SiteException::class, 'accord du client')
        ->and($example->refresh()->is_published)->toBeFalse();

    $published = app(SaveSiteTestimonial::class)->setPublished(testimonial(), true, $this->superAdmin);
    expect(fn () => app(SaveSiteTestimonial::class)->handle($published, [...$published->only(['first_name', 'text', 'source']),
        'reviewed_on' => '2026-10-12', 'source' => 'after_rental', 'consent_on' => ''], $this->superAdmin))
        ->toThrow(SiteException::class)
        ->and($published->refresh()->consent_on?->toDateString())->toBe('2026-10-15');
});

it('refuse les saisies hors limites', function (array $input, string $field) {
    try {
        testimonial($input);
        $this->fail('Saisie acceptée');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }

    expect(SiteTestimonial::query()->count())->toBe(0);
})->with([
    'nom complet' => [['last_initial' => 'Mansour'], 'last_initial'],
    'note 6' => [['rating' => '6'], 'rating'],
    'avis daté du futur' => [['reviewed_on' => '2027-03-02'], 'reviewed_on'],
    'accord daté du futur' => [['consent_on' => '2027-03-02'], 'consent_on'],
    'origine inconnue' => [['source' => 'facebook'], 'source'],
    'agence inconnue' => [['agency_id' => '999'], 'agency_id'],
    'texte vide' => [['text' => ' '], 'text'],
]);

it('échappe le texte du client', function () {
    app(SaveSiteTestimonial::class)->setPublished(testimonial(['text' => '<script>alert(1)</script> très bien']), true, $this->superAdmin);

    $this->get(testimonialUrl())->assertOk()->assertDontSee('<script>alert(1)', false)->assertSee('&lt;script&gt;', false);
});

it('ne montre aucun avis, même publié, quand le site est fermé', function () {
    app(SaveSiteTestimonial::class)->setPublished(testimonial(), true, $this->superAdmin);
    app(OnlineSettings::class)->fill(['site_enabled' => false, 'enabled' => true])->save();

    $this->get(testimonialUrl())->assertOk()->assertDontSee('caution bien expliquée');
});

it('montre les avis non publiés dans l\'aperçu du super admin seulement', function () {
    testimonial(['consent_on' => null, 'text' => 'Exemple fictif pour la direction.']);

    // Aperçu d'abord : après une page du site, route() viserait le domaine des clients.
    $preview = route('filament.admin.site.preview.testimonials');
    $this->actingAs($this->superAdmin)->get($preview)->assertOk()
        ->assertSee('Exemple fictif pour la direction.')->assertSee('Non publié');

    $admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->actingAs($admin)->get($preview)->assertForbidden();

    $this->get(testimonialUrl())->assertOk()->assertDontSee('Exemple fictif');
});

it('réserve l\'écran et les actions au super admin, côté serveur', function () {
    $saved = testimonial();
    $admin = withTwoFactor(userWithProfile(Role::Admin));

    expect(fn () => app(SaveSiteTestimonial::class)->setPublished($saved, true, $admin))->toThrow(SiteException::class)
        ->and(fn () => app(SaveSiteTestimonial::class)->handle(null, ['first_name' => 'Karim'], $admin))->toThrow(SiteException::class)
        ->and(fn () => app(SaveSiteTestimonial::class)->handle($saved, ['first_name' => 'Karim'], $admin))->toThrow(SiteException::class)
        ->and($admin->can('delete', $saved))->toBeFalse()->and($this->superAdmin->can('delete', $saved))->toBeFalse();

    $this->actingAs($admin)->get(ManageSiteTestimonials::getUrl())->assertForbidden();
});

it('saisit puis publie un avis depuis l\'écran du super admin', function () {
    $this->actingAs($this->superAdmin);

    Livewire::test(ManageSiteTestimonials::class)
        ->callAction('create', [
            'first_name' => 'Sami', 'last_initial' => 'B', 'agency_id' => $this->sousse->id, 'rating' => 5,
            'text' => 'Voiture propre, remise des clés rapide.', 'reviewed_on' => '2026-11-03', 'source' => 'agency',
            'consent_on' => '2026-11-03', 'consent_note' => null,
        ])
        ->assertHasNoActionErrors();

    $saved = SiteTestimonial::query()->sole();
    expect($saved->is_published)->toBeFalse();

    Livewire::test(ManageSiteTestimonials::class)
        ->callAction(TestAction::make('togglePublished')->table($saved))
        ->assertHasNoActionErrors();

    expect($saved->refresh()->is_published)->toBeTrue();
    $this->get(testimonialUrl())->assertOk()->assertSee('Sami B.')->assertSee('avis laissé en agence');
});
