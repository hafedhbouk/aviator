<?php

use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Domain\Setup\Actions\UpdateSettings;
use App\Domain\Site\Actions\PublishSitePage;
use App\Domain\Site\Actions\SaveSiteOffer;
use App\Domain\Site\Actions\SaveSitePage;
use App\Enums\SitePageKey;
use App\Models\Agency;
use App\Models\CustomerAccount;
use App\Models\SitePage;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
 * Refonte du site public, lot R1 (docs/plans/site_public_refonte.md) : gabarit en pleine largeur
 * des seules pages du site (D132), menu et pied de page tirés des pages qui existent, téléphone,
 * bouton WhatsApp réglable (D136).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00'));
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba', 'city' => 'Djerba', 'phone' => '75 650 100']);
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax', 'city' => 'Sfax', 'phone' => '74 410 200']);
    shellSettings();
});

function shellSettings(bool $site = true, bool $area = false, ?string $whatsapp = '+216 26 781 781'): void
{
    app(OnlineSettings::class)->fill(['site_enabled' => $site, 'enabled' => $area, 'site_whatsapp' => $whatsapp])->save();
}

function shellUrl(string $path = ''): string
{
    return 'http://'.config('aviator.client.domain').'/'.$path;
}

function shellPublish(SitePageKey $key): void
{
    $page = SitePage::query()->where('key', $key->value)->sole();
    $page = app(SaveSitePage::class)->handle($page, ['title' => 'Titre', 'blocks' => [['title' => 'Bloc', 'text' => 'Texte.']]], test()->superAdmin);
    app(PublishSitePage::class)->publish($page, test()->superAdmin);
}

it('règle le bouton WhatsApp sur le numéro donné par la direction', function () {
    expect(app(OnlineSettings::class)->site_whatsapp)->toBe('+216 26 781 781');

    $this->get(shellUrl())->assertOk()
        ->assertSee('href="https://wa.me/21626781781"', false)
        ->assertSee('+216 26 781 781');
});

it('sert les pages du site dans le gabarit à menu, avec téléphone et pied de page en colonnes', function () {
    $response = $this->get(shellUrl())->assertOk()
        ->assertSee('aria-label="Menu principal"', false)
        ->assertSee(route('client.agencies'), false)
        ->assertSee(route('client.contact'), false)
        // Téléphone : sans fiche société, celui de la première agence par nom.
        ->assertSee('href="tel:75650100"', false)
        ->assertSeeInOrder(['AGENCES', 'Djerba · 75 650 100', 'Sfax · 74 410 200', 'INFORMATIONS', 'Contact', 'Conditions de location', 'Confidentialité'])
        ->assertSee(route('client.agency', ['code' => 'SFX']), false)
        // Barre de contact sur téléphone : appeler et WhatsApp.
        ->assertSee('Appeler');

    // Anciens liens du pied de page de l'espace client : remplacés par les colonnes.
    $response->assertDontSee('Agences et horaires')->assertDontSee('aria-label="Découvrir Aviator"', false);

    foreach (['agences', 'agences/DJE', 'contact', 'conditions', 'confidentialite'] as $path) {
        $this->get(shellUrl($path))->assertOk()->assertSee('aria-label="Menu principal"', false);
    }
});

it('ne montre dans le menu et le pied de page que les pages publiées et les offres en cours', function () {
    $this->get(shellUrl())->assertOk()
        ->assertDontSee(route('client.services'), false)
        ->assertDontSee(route('client.faq'), false)
        ->assertDontSee('#offres', false);

    shellPublish(SitePageKey::Services);
    shellPublish(SitePageKey::Faq);
    $save = app(SaveSiteOffer::class);
    $save->setPublished($save->handle(null, [
        'title' => 'Offre de mars', 'text' => 'Une semaine.', 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-10',
    ], $this->superAdmin), true, $this->superAdmin);

    $this->get(shellUrl())->assertOk()
        ->assertSeeInOrder(['Agences', 'Offres', 'Services', 'Questions fréquentes', 'Contact'])
        ->assertSee(route('client.services'), false)
        ->assertSee(route('client.faq'), false)
        ->assertSee(route('client.home').'#offres', false);

    $this->travelTo(CarbonImmutable::parse('2027-03-11 08:00'));
    $this->get(shellUrl())->assertOk()->assertDontSee(route('client.home').'#offres', false);
});

it('liste dans le pied de page les catégories qui ont une page', function () {
    $category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine', 'is_active' => true]);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $this->superAdmin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '95']],
    ], $this->superAdmin);
    VehicleCategory::factory()->create(['code' => 'VAN', 'name' => 'Monospace sans véhicule', 'is_active' => true]);

    $this->get(shellUrl())->assertOk()->assertDontSee('VÉHICULES');

    Vehicle::factory()->create(['vehicle_category_id' => $category->id, 'agency_id' => $this->djerba->id]);

    $this->get(shellUrl('contact'))->assertOk()
        ->assertSeeInOrder(['VÉHICULES', 'Citadine'])
        ->assertSee(route('client.category', ['code' => 'CIT']), false)
        ->assertDontSee('Monospace sans véhicule');
});

it('propose la connexion et « Réserver » seulement quand l\'espace client est ouvert', function () {
    $this->get(shellUrl())->assertOk()
        ->assertDontSee(route('client.login'), false)
        ->assertDontSee(route('client.home').'#recherche', false);

    shellSettings(area: true);
    $this->get(shellUrl())->assertOk()
        ->assertSee(route('client.login'), false)
        ->assertSee(route('client.home').'#recherche', false)
        ->assertSee('id="recherche"', false);
});

it('garde la coque de l\'espace client hors des pages du site, et quand le site est fermé', function () {
    shellSettings(area: true);
    $this->get(shellUrl('connexion'))->assertOk()
        ->assertDontSee('aria-label="Menu principal"', false)
        ->assertDontSee('wa.me', false);

    shellSettings(site: false, area: true);
    $this->get(shellUrl())->assertOk()
        ->assertDontSee('aria-label="Menu principal"', false)
        ->assertDontSee('wa.me', false)
        ->assertSee('Agences et horaires');
});

it('montre au client connecté son compte et ses onglets, sans barre de contact', function () {
    shellSettings(area: true);
    $account = CustomerAccount::factory()->create(['email_verified_at' => now(), 'name' => 'Nour Trabelsi']);

    $this->actingAs($account, 'customer')->get(shellUrl())->assertOk()
        ->assertSee('aria-label="Menu principal"', false)
        ->assertSee('Mon compte, Nour Trabelsi')
        ->assertSee('aria-label="Mon espace"', false)
        ->assertDontSee('>Appeler<', false)
        ->assertDontSee(route('client.login'), false);
});

it('masque le bouton WhatsApp sans numéro et ajoute l\'indicatif à un numéro tunisien', function () {
    shellSettings(whatsapp: null);
    $this->get(shellUrl())->assertOk()->assertDontSee('wa.me', false)->assertSee('href="tel:75650100"', false);

    shellSettings(whatsapp: '26 781 781');
    $this->get(shellUrl())->assertOk()->assertSee('href="https://wa.me/21626781781"', false);
});

it('valide et journalise le numéro WhatsApp saisi par le super admin', function () {
    $settings = app(OnlineSettings::class);

    expect(fn () => app(UpdateSettings::class)->handle($settings, ['site_whatsapp' => 'wa.me/123'], $this->superAdmin))
        ->toThrow(ValidationException::class);

    app(UpdateSettings::class)->handle($settings, ['site_whatsapp' => '+216 22 050 050'], $this->superAdmin);
    expect(app(OnlineSettings::class)->site_whatsapp)->toBe('+216 22 050 050')
        ->and(Activity::query()->where('event', 'settings_updated')->latest('id')->first()?->properties->toJson())->toContain('site_whatsapp');

    app(UpdateSettings::class)->handle($settings, ['site_whatsapp' => ''], $this->superAdmin);
    expect(app(OnlineSettings::class)->site_whatsapp)->toBeNull();
});

it('refuse le changement du numéro WhatsApp à un utilisateur d\'agence', function () {
    $agent = withTwoFactor(userWithProfile(Role::AgencyUser));

    expect(fn () => app(UpdateSettings::class)->handle(app(OnlineSettings::class), ['site_whatsapp' => '+216 22 050 050'], $agent))
        ->toThrow(Exception::class);
    expect(app(OnlineSettings::class)->site_whatsapp)->toBe('+216 26 781 781');
});
