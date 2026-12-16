<?php

use App\Domain\CustomerPortal\Pages\PublicPages;
use App\Domain\Setup\Actions\UpdateSettings;
use App\Models\Agency;
use App\Models\AgencyLocation;
use App\Models\Company;
use App\Models\CustomerAccount;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

/*
 * Phase 11, lot L16 : pages publiques de l'espace client (L-23, D121). Conditions et
 * confidentialité saisies par le super admin et affichées seulement une fois publiées (Q23) ;
 * agences et horaires, contact, lus dans le paramétrage ; aucun HTML interprété.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->public_texts_published = false;
    $settings->terms_text = null;
    $settings->privacy_text = null;
    $settings->contact_text = null;
    $settings->save();

    $this->sousse = Agency::factory()->create([
        'code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse',
        'address' => '12 avenue Hédi Chaker, Sousse', 'phone' => '73 225 410', 'email' => 'sousse@exemple.tn',
    ]);
});

function publicPage(string $path): string
{
    return 'http://'.config('aviator.client.domain').'/'.$path;
}

function publishTexts(?string $terms, ?string $privacy, bool $published = true): void
{
    $settings = app(OnlineSettings::class);
    $settings->terms_text = $terms;
    $settings->privacy_text = $privacy;
    $settings->public_texts_published = $published;
    $settings->save();
}

it('relie les quatre pages publiques depuis le pied de page des visiteurs', function () {
    $this->get(publicPage(''))
        ->assertOk()
        ->assertSeeInOrder(['Agences et horaires', 'Conditions de location', 'Confidentialité', 'Contact'])
        ->assertSee(route('client.agencies'), false)
        ->assertSee(route('client.terms'), false)
        ->assertSee(route('client.privacy'), false)
        ->assertSee(route('client.contact'), false);
});

it('affiche « Bientôt disponible » tant que les textes ne sont pas publiés, même saisis (Q23)', function () {
    publishTexts('# Réservation en ligne'."\n\n".'Texte provisoire des conditions.', 'Texte provisoire de confidentialité.', published: false);

    $this->get(publicPage('conditions'))
        ->assertOk()
        ->assertSee('Conditions de location')
        ->assertSee('Bientôt disponible')
        ->assertDontSee('Texte provisoire des conditions.');

    $this->get(publicPage('confidentialite'))
        ->assertOk()
        ->assertSee('Bientôt disponible')
        ->assertDontSee('Texte provisoire de confidentialité.');
});

it('affiche les textes publiés en titres et paragraphes, sans interpréter de HTML', function () {
    publishTexts(
        "# Réservation en ligne\n\nLa réservation est confirmée par l'agence.\nVous réglez au départ.\n\n<script>alert(1)</script>",
        "# Vos données\n\nAviator conserve vos données en Tunisie.",
    );

    $this->get(publicPage('conditions'))
        ->assertOk()
        ->assertDontSee('Bientôt disponible')
        ->assertSee('<h2 class="mt-2 font-display text-title-3 font-bold text-ink">Réservation en ligne</h2>', false)
        ->assertSee('La réservation est confirmée par l&#039;agence.<br>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false);

    $this->get(publicPage('confidentialite'))
        ->assertOk()
        ->assertSee('Politique de confidentialité')
        ->assertSee('Aviator conserve vos données en Tunisie.');
});

it('montre les agences actives, leurs lieux actifs et leurs horaires', function () {
    AgencyLocation::factory()->for($this->sousse)->create([
        'name' => 'Comptoir du centre', 'address' => 'Rue de Paris', 'is_pickup' => true, 'is_return' => true,
        'opening_hours' => [
            'monday' => [['open' => '08:00', 'close' => '18:00']], 'tuesday' => [['open' => '08:00', 'close' => '18:00']],
            'wednesday' => [['open' => '08:00', 'close' => '18:00']], 'thursday' => [['open' => '08:00', 'close' => '18:00']],
            'friday' => [['open' => '08:00', 'close' => '18:00']], 'saturday' => [['open' => '09:00', 'close' => '12:00']],
            'sunday' => [],
        ],
    ]);
    AgencyLocation::factory()->for($this->sousse)->create(['name' => 'Aéroport Monastir', 'is_pickup' => false, 'opening_hours' => null]);
    AgencyLocation::factory()->for($this->sousse)->create(['name' => 'Ancien comptoir', 'is_active' => false]);
    Agency::factory()->create(['code' => 'OLD', 'name' => 'Fermée', 'city' => 'Bizerte', 'is_active' => false]);

    $this->get(publicPage('agences'))
        ->assertOk()
        ->assertSee('id="agence-sou"', false)
        ->assertSee('Agence de Sousse')
        ->assertSee('12 avenue Hédi Chaker, Sousse')
        ->assertSee('href="tel:73225410"', false)
        ->assertSee('mailto:sousse@exemple.tn', false)
        ->assertSee('Comptoir du centre')
        ->assertSee('lundi – vendredi : 08:00 – 18:00')
        ->assertSee('samedi : 09:00 – 12:00')
        ->assertSee('dimanche : fermé')
        ->assertSee('Aéroport Monastir')
        ->assertSee('Retour seulement')
        ->assertSee('Horaires : renseignez-vous auprès de l\'agence.')
        ->assertDontSee('Ancien comptoir')
        ->assertDontSee('Bizerte');
});

it('donne les coordonnées d\'Aviator et des agences, et le mot d\'accueil du super admin', function () {
    Company::query()->forceCreate([
        'id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'trade_name' => 'Aviator Rent Car',
        'address' => 'Route de l\'aéroport', 'city' => 'Djerba', 'phone' => '75 650 100', 'email' => 'contact@exemple.tn',
    ]);
    $settings = app(OnlineSettings::class);
    $settings->contact_text = "Nos agences vous répondent du lundi au samedi.\n\n<b>gras</b>";
    $settings->save();

    $this->get(publicPage('contact'))
        ->assertOk()
        ->assertSee('Nos agences vous répondent du lundi au samedi.')
        ->assertSee('&lt;b&gt;gras&lt;/b&gt;', false)
        ->assertSee('Aviator Rent Car')
        ->assertSee('Route de l\'aéroport, Djerba')
        ->assertSee('href="tel:75650100"', false)
        ->assertSee('href="tel:73225410"', false)
        ->assertSee(route('client.agencies'), false)
        ->assertDontSee('Une question sur une réservation ?');
});

it('propose au client connecté d\'écrire depuis « Messages »', function () {
    $account = CustomerAccount::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($account, 'customer')
        ->get(publicPage('contact'))
        ->assertOk()
        ->assertSee('Une question sur une réservation ?')
        ->assertSee(route('client.messages'), false);
});

it('ferme les pages publiques avec l\'espace client', function () {
    $settings = app(OnlineSettings::class);
    $settings->enabled = false;
    $settings->save();

    foreach (['agences', 'conditions', 'confidentialite', 'contact'] as $path) {
        $this->get(publicPage($path))->assertNotFound();
    }
});

it('relie les textes publiés depuis la création de compte', function () {
    publishTexts('Conditions.', 'Confidentialité.');

    $this->get(publicPage('inscription'))
        ->assertOk()
        ->assertSee(route('client.terms'), false)
        ->assertSee(route('client.privacy'), false);
});

it('refuse de publier des textes absents, puis publie les textes saisis par le super admin', function () {
    $superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $update = app(UpdateSettings::class);

    expect(fn () => $update->handle(app(OnlineSettings::class), ['public_texts_published' => true, 'terms_text' => 'Conditions.', 'privacy_text' => '  '], $superAdmin))
        ->toThrow(ValidationException::class, 'Saisissez les conditions de réservation en ligne et la politique de confidentialité avant de les publier (Q23).');

    $update->handle(app(OnlineSettings::class), [
        'public_texts_published' => true, 'terms_text' => "Conditions.\r\n\r\nSuite.", 'privacy_text' => 'Confidentialité.', 'contact_text' => '',
    ], $superAdmin);

    $settings = app(OnlineSettings::class)->refresh();
    expect($settings->public_texts_published)->toBeTrue()
        ->and($settings->terms_text)->toBe("Conditions.\n\nSuite.")
        ->and($settings->contact_text)->toBeNull()
        ->and(app(PublicPages::class)->legalText(PublicPages::TERMS)?->blocks)->toHaveCount(2);

    // Retirer un texte publié est refusé aussi : la page ne redevient pas vide en silence.
    expect(fn () => $update->handle(app(OnlineSettings::class), ['privacy_text' => ''], $superAdmin))
        ->toThrow(ValidationException::class);
});

it('réserve la page de réglages de l\'espace client au super admin', function () {
    $this->actingAs(withTwoFactor(userWithProfile(Role::SuperAdmin)), 'web')
        ->get('/admin/parametrage/reglages/espace-client')
        ->assertOk()
        ->assertSee('Conditions de réservation en ligne')
        ->assertSee('Politique de confidentialité');

    $this->actingAs(withTwoFactor(userWithProfile(Role::Admin)), 'web')
        ->get('/admin/parametrage/reglages/espace-client')
        ->assertForbidden();
});
