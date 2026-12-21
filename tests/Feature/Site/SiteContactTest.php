<?php

use App\Domain\Crm\Actions\HandleSiteMessage;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Site\SiteMessagePurge;
use App\Enums\ContactSubject;
use App\Filament\Pages\CustomerFollowUpPage;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerInteraction;
use App\Models\SiteMessage;
use App\Notifications\SiteMessageNotification;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use App\Support\Client\HumanCheck;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
 * Site public (avenant D122), lot S5 : formulaire de contact des visiteurs (D128). Fermé par
 * défaut (Q67) ; message pour la seule agence choisie ; ni fiche client, ni donnée personnelle
 * dans l'alerte ou le journal ; suppression après la durée réglée (Q124).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00'));
    Notification::fake();
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax', 'city' => 'Sfax']);
    $this->agentSousse = withTwoFactor(userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]));
    $this->agentSfax = withTwoFactor(userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]));
    $installed = app(OnlineSettings::class);
    $this->installed = ['open' => $installed->site_contact_enabled, 'months' => $installed->site_message_months];
    contactSettings();
});

function contactSettings(bool $site = true, bool $form = true, bool $area = false): void
{
    $settings = app(OnlineSettings::class);
    $settings->site_enabled = $site;
    $settings->site_contact_enabled = $form;
    $settings->enabled = $area;
    $settings->save();
}

function contactUrl(): string
{
    return 'http://'.config('aviator.client.domain').'/contact';
}

/** Envoi d'une personne : formulaire affiché, puis rempli en plus de temps que le minimum. */
function writeToAgency(array $overrides = [])
{
    $token = app(HumanCheck::class)->token();
    test()->travel(10)->seconds();

    return test()->from(contactUrl())->post(contactUrl(), array_merge([
        HumanCheck::TIMESTAMP => $token, HumanCheck::HONEYPOT => '',
        'agence' => 'SFX', 'sujet' => 'longue-duree', 'nom' => 'Nour Trabelsi', 'telephone' => '98 412 305', 'email' => '',
        'message' => 'Louez-vous une voiture au mois ?',
    ], $overrides));
}

function visitorMessages()
{
    return SiteMessage::query()->withoutGlobalScopes();
}

it('est fermé à l\'installation', function () {
    // Valeurs en base après les migrations, lues avant tout réglage du test.
    expect($this->installed)->toBe(['open' => false, 'months' => 12]);
});

it('reste fermé tant que le site ou le formulaire est fermé', function (array $state) {
    contactSettings(...$state);
    $this->get(contactUrl())->assertOk()->assertDontSee('Écrire à une agence');

    writeToAgency()->assertNotFound();
    expect(visitorMessages()->count())->toBe(0);
})->with([
    'formulaire fermé' => [['form' => false]],
    'site fermé, espace client ouvert' => [['site' => false, 'area' => true]],
]);

it('enregistre le message pour l\'agence choisie, sans créer de fiche client', function () {
    $this->get(contactUrl())->assertOk()->assertSee('Écrire à une agence')->assertSee('au bout de 12 mois');

    writeToAgency()->assertRedirect(contactUrl());
    $this->get(contactUrl())->assertSee('Message envoyé');

    $message = visitorMessages()->sole();
    expect($message->agency_id)->toBe($this->sfax->id)
        ->and($message->subject)->toBe(ContactSubject::LongTerm)
        ->and($message->name)->toBe('Nour Trabelsi')
        ->and($message->phone)->toBe('+21698412305')
        ->and($message->email)->toBeNull()
        ->and(Customer::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(CustomerAccount::query()->count())->toBe(0)
        ->and(CustomerInteraction::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('prévient la seule agence du message, sans donnée personnelle', function () {
    writeToAgency();

    Notification::assertNotSentTo($this->agentSousse, SiteMessageNotification::class);
    Notification::assertSentTo($this->agentSfax, SiteMessageNotification::class, function (SiteMessageNotification $notification): bool {
        $content = json_encode($notification->toDatabase($this->agentSfax), JSON_UNESCAPED_UNICODE).SiteMessageNotification::PUSH_TITLE.SiteMessageNotification::PUSH_BODY;

        return ! str_contains($content, 'Trabelsi') && ! str_contains($content, '98412305') && ! str_contains($content, 'au mois');
    });

    $journal = Activity::query()->get()->toJson(JSON_UNESCAPED_UNICODE);
    expect($journal)->not->toContain('Trabelsi')->not->toContain('98412305')->not->toContain('au mois');
});

it('refuse les robots et les saisies incomplètes', function (array $input, string $field) {
    writeToAgency($input)->assertRedirect(contactUrl())->assertSessionHasErrors($field);

    expect(visitorMessages()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'champ piège' => [[HumanCheck::HONEYPOT => 'https://exemple.com'], 'form'],
    'sans heure d\'affichage' => [[HumanCheck::TIMESTAMP => ''], 'form'],
    'sans moyen de répondre' => [['telephone' => '', 'email' => ''], 'telephone'],
    'téléphone invalide' => [['telephone' => '12'], 'telephone'],
    'e-mail invalide' => [['email' => 'nour@'], 'email'],
    'agence inconnue' => [['agence' => 'XXX'], 'agence'],
    'sans sujet' => [['sujet' => ''], 'sujet'],
    'sujet inconnu' => [['sujet' => 'vente'], 'sujet'],
    'message vide' => [['message' => ''], 'message'],
]);

it('supporte un tableau à la place de chaque champ, sans erreur 500', function () {
    foreach (['agence', 'sujet', 'nom', 'telephone', 'email', 'message'] as $field) {
        writeToAgency([$field => [['x']]])->assertRedirect(contactUrl());
    }

    expect(visitorMessages()->whereIn('name', ['x'])->count())->toBe(0);
});

it('propose d\'avance le sujet reçu dans l\'adresse, et l\'agence', function () {
    $this->get(contactUrl().'?sujet=chauffeur&agence=SFX')->assertOk()
        ->assertSee('<option value="chauffeur" selected>', false)
        ->assertSee('<option value="SFX" selected>', false)
        ->assertSee('Transfert aéroport ou hôtel');

    // Valeur inconnue : aucun sujet choisi, le visiteur en choisit un.
    $this->get(contactUrl().'?sujet=vente')->assertOk()->assertDontSee('selected>', false);
});

it('refuse une agence inactive', function () {
    $this->sfax->update(['is_active' => false]);

    writeToAgency()->assertSessionHasErrors('agence');
    expect(visitorMessages()->count())->toBe(0);
});

it('limite les envois d\'une même adresse IP', function () {
    $limit = (int) config('aviator.client.rate_limits.contact_per_hour');
    $statuses = [];

    $token = app(HumanCheck::class)->token();
    $this->travel(10)->seconds();

    foreach (range(1, $limit + 1) as $i) {
        $statuses[] = $this->post(contactUrl(), [
            HumanCheck::TIMESTAMP => $token, 'agence' => 'SFX', 'sujet' => 'location', 'nom' => 'Nour', 'telephone' => '98 412 305', 'message' => "Message {$i}",
        ])->getStatusCode();
    }

    expect(end($statuses))->toBe(429)->and(visitorMessages()->count())->toBe($limit);

    // Limite par heure, pas par minute (revue S8) : chaque message alerte l'agence.
    $this->travel(5)->minutes();
    writeToAgency()->assertStatus(429);
    $this->travel(1)->hours();
    writeToAgency()->assertRedirect(contactUrl());
    expect(visitorMessages()->count())->toBe($limit + 1);
});

it('montre le message dans « Suivi clients » de son agence seulement, jusqu\'à son traitement', function () {
    writeToAgency(['message' => '<script>alert(1)</script> bonjour', 'email' => 'nour@exemple.tn']);
    $message = visitorMessages()->sole();

    $this->actingAs($this->agentSousse);
    Livewire::test(CustomerFollowUpPage::class)->assertSee('Messages du site public')->assertDontSee('Nour Trabelsi');
    expect(fn () => app(HandleSiteMessage::class)->handle($message, $this->agentSousse))->toThrow(CrmException::class)
        ->and($message->refresh()->handled_at)->toBeNull();

    $this->actingAs($this->agentSfax);
    Livewire::test(CustomerFollowUpPage::class)
        ->assertSee('Nour Trabelsi')->assertSee('+21698412305')->assertSee('nour@exemple.tn')->assertSee('Location longue durée')
        ->assertDontSeeHtml('<script>alert(1)</script>')
        ->call('handleSiteMessage', $message->id)
        ->assertDontSee('Nour Trabelsi');

    $message = visitorMessages()->sole();
    expect($message->handled_by)->toBe($this->agentSfax->id)->and($message->handled_at)->not->toBeNull();
});

it('n\'affiche pas le formulaire à un client connecté, qui écrit depuis « Messages »', function () {
    contactSettings(area: true);
    $account = CustomerAccount::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($account, 'customer')->get(contactUrl())->assertOk()
        ->assertDontSee('Écrire à une agence')->assertSee('Écrire un message');
});

it('supprime les messages après la durée réglée, à la date près, traités ou non', function () {
    foreach (['2026-02-27 10:00', '2026-03-01 00:30', '2027-02-20 10:00'] as $date) {
        $message = SiteMessage::query()->create(['agency_id' => $this->sfax->id, 'name' => 'Nour', 'phone' => '+21698412305', 'body' => 'Bonjour.']);
        $message->forceFill(['created_at' => CarbonImmutable::parse($date)])->saveQuietly();
    }

    expect(app(SiteMessagePurge::class)->run())->toBe(1)
        ->and(visitorMessages()->count())->toBe(2)
        ->and(Activity::query()->where('event', 'site_messages_purged')->sole()->toJson())->not->toContain('Nour');

    app(OnlineSettings::class)->fill(['site_message_months' => 1])->save();
    expect(app(SiteMessagePurge::class)->run())->toBe(1)
        ->and(app(SiteMessagePurge::class)->run())->toBe(0)
        ->and(Activity::query()->where('event', 'site_messages_purged')->count())->toBe(2);

    $event = collect(app(Schedule::class)->events())->firstWhere('description', 'site-messages-purge');
    expect($event?->expression)->toBe('25 3 * * *');
});
