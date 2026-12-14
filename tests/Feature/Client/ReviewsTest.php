<?php

use App\Domain\Crm\ReviewBoard;
use App\Domain\CustomerPortal\Reviews\MyReviews;
use App\Enums\ContractStatus;
use App\Filament\Pages\CustomerFollowUpPage;
use App\Filament\Pages\ReviewsPage;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerRecommendation;
use App\Models\Review;
use App\Models\VehicleCategory;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Phase 11, lot L14 : avis après location (L-19, D117). Le 10/03/2027 ; Amel Trabelsi a un
 * contrat clôturé CTR-2027-00209 (Peugeot 208, du 21 au 26 février) et un contrat rendu non
 * clôturé. Avis lus par le super admin et l'admin, jamais par l'agent ; jamais dans les
 * recommandations. Aides : MyRentalsTest (rentalContract : test()->category).
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Notification::fake();
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->save();

    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);
    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sousse->id, 'first_name' => 'Amel', 'last_name' => 'Trabelsi']);
    $this->account = CustomerAccount::factory()->create(['name' => 'Amel Trabelsi', 'customer_id' => $this->customer->id, 'email_verified_at' => now()]);
    $this->closed = rentalContract($this->customer, $this->sousse, ContractStatus::Closed, '2027-02-21 09:00', '2027-02-26 09:00', ['number' => 'CTR-2027-00209']);
    $this->returned = rentalContract($this->customer, $this->sousse, ContractStatus::Returned, '2027-03-01 09:00', '2027-03-05 09:00');

    $this->other = Customer::factory()->create(['origin_agency_id' => $this->sousse->id]);
    $this->otherAccount = CustomerAccount::factory()->create(['customer_id' => $this->other->id, 'email_verified_at' => now()]);
    $this->otherClosed = rentalContract($this->other, $this->sousse, ContractStatus::Closed, '2027-02-01 09:00', '2027-02-03 09:00');

    // Utilisateurs créés avant la connexion du client : rôles synchronisés pour la garde web.
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);

    $this->actingAs($this->account, 'customer');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function reviewUrl(string $path): string
{
    return 'http://client.aviator.test'.$path;
}

it('propose la dernière location clôturée sur « Messages » et enregistre un seul avis par contrat', function () {
    $this->get(reviewUrl('/compte/messages'))->assertOk()
        ->assertSee('Comment s\'est passée votre dernière location ?', false)
        ->assertSee('Peugeot 208 · CTR-2027-00209 · du 21 au 26 février')
        ->assertSee('5 sur 5 · Excellent')
        ->assertSee('Envoyer mon avis');

    $this->post(reviewUrl('/compte/locations/'.$this->closed->ulid.'/avis'), ['note' => '4', 'commentaire' => 'Voiture propre, accueil rapide.', 'retour' => 'messages'])
        ->assertRedirect(route('client.messages'));

    $review = Review::query()->withoutGlobalScopes()->sole();
    expect($review->contract_id)->toBe($this->closed->id)
        ->and($review->customer_id)->toBe($this->customer->id)
        ->and($review->agency_id)->toBe($this->sousse->id)
        ->and($review->rating)->toBe(4)
        ->and($review->comment)->toBe('Voiture propre, accueil rapide.');

    $this->get(reviewUrl('/compte/messages'))->assertDontSee('Envoyer mon avis');

    expect(fn () => app(MyReviews::class)->submit($this->account, $this->closed->ulid, ['note' => 5]))
        ->toThrow(ValidationException::class, 'Vous avez déjà donné votre avis');
    $this->get(reviewUrl('/compte/locations/'.$this->closed->ulid.'/avis'))->assertNotFound();
    expect(Review::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('affiche le remerciement après l\'envoi depuis « Messages »', function () {
    $this->followingRedirects()
        ->post(reviewUrl('/compte/locations/'.$this->closed->ulid.'/avis'), ['note' => '5', 'retour' => 'messages'])
        ->assertOk()
        ->assertSee('Merci pour votre avis')
        ->assertSee('Avis envoyé · Excellent');

    expect(Review::query()->withoutGlobalScopes()->sole()->comment)->toBeNull();
});

it('refuse une note absente ou hors de 1 à 5, et un commentaire trop long', function () {
    foreach ([[], ['note' => '0'], ['note' => '6'], ['note' => 'cinq']] as $input) {
        expect(fn () => app(MyReviews::class)->submit($this->account, $this->closed->ulid, $input))
            ->toThrow(ValidationException::class, 'Choisissez une note de 1 à 5 étoiles.');
    }

    expect(fn () => app(MyReviews::class)->submit($this->account, $this->closed->ulid, ['note' => 3, 'commentaire' => str_repeat('a', MyReviews::MAX_COMMENT + 1)]))
        ->toThrow(ValidationException::class)
        ->and(Review::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('refuse le contrat d\'un autre client et un contrat non clôturé (404)', function () {
    $this->get(reviewUrl('/compte/locations/'.$this->otherClosed->ulid.'/avis'))->assertNotFound();
    $this->post(reviewUrl('/compte/locations/'.$this->otherClosed->ulid.'/avis'), ['note' => '1'])->assertNotFound();
    $this->get(reviewUrl('/compte/locations/'.$this->returned->ulid.'/avis'))->assertNotFound();
    $this->post(reviewUrl('/compte/locations/'.$this->returned->ulid.'/avis'), ['note' => '1'])->assertNotFound();

    expect(Review::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('« ★ Donner mon avis » sur la location clôturée seulement, jusqu\'à ce qu\'elle soit notée', function () {
    $page = $this->get(reviewUrl('/compte/locations?onglet=passees'))->assertOk();
    $content = (string) $page->getContent();

    expect($content)->toContain(route('client.rentals.review', ['rental' => $this->closed->ulid]))
        ->and($content)->not->toContain(route('client.rentals.review', ['rental' => $this->returned->ulid]));

    $this->get(reviewUrl('/compte/locations/'.$this->closed->ulid.'/avis'))->assertOk()->assertSee('Donner mon avis');
    $this->post(reviewUrl('/compte/locations/'.$this->closed->ulid.'/avis'), ['note' => '2', 'retour' => 'locations'])
        ->assertRedirect(route('client.rentals', ['onglet' => 'passees']));

    expect((string) $this->get(reviewUrl('/compte/locations?onglet=passees'))->getContent())
        ->not->toContain(route('client.rentals.review', ['rental' => $this->closed->ulid]));
});

it('un avis sévère ne crée aucune recommandation interne (K-08)', function () {
    app(MyReviews::class)->submit($this->account, $this->closed->ulid, ['note' => 1, 'commentaire' => 'Très mauvaise expérience.']);

    expect(CustomerRecommendation::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('avis lus par le super admin et l\'admin, jamais par l\'agent', function () {
    app(MyReviews::class)->submit($this->account, $this->closed->ulid, ['note' => 4, 'commentaire' => 'Voiture propre.']);
    [$superAdmin, $admin, $agent] = [$this->superAdmin, $this->admin, $this->agent];

    expect(ReviewBoard::allowed($superAdmin))->toBeTrue()
        ->and(ReviewBoard::allowed($admin))->toBeTrue()
        ->and(ReviewBoard::allowed($agent))->toBeFalse();

    foreach ([$superAdmin, $admin] as $user) {
        $this->actingAs($user, 'web');
        Livewire::test(ReviewsPage::class)
            ->assertSee('Amel Trabelsi')
            ->assertSee('CTR-2027-00209')
            ->assertSee('Voiture propre.')
            ->assertSee('4,0 / 5')
            ->assertSee('★★★★☆');
        Livewire::test(CustomerFollowUpPage::class)->assertActionVisible('reviews');
    }

    $this->actingAs($agent, 'web');
    expect(ReviewsPage::canAccess())->toBeFalse();
    Livewire::test(CustomerFollowUpPage::class)->assertActionHidden('reviews');
});
