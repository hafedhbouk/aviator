<?php

use App\Domain\Site\Actions\PublishSitePage;
use App\Domain\Site\Actions\SaveSitePage;
use App\Enums\SitePageKey;
use App\Filament\Resources\SitePages\Pages\EditSitePage;
use App\Models\CustomerAccount;
use App\Models\SitePage;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PublicFiles;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Site public (avenant D122), lot S4 : Nos services, À propos, Questions fréquentes, Mentions
 * légales. Une page non publiée, retirée ou d'un site fermé répond 404 et n'est dans aucun menu.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake(PublicFiles::DISK);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    presentationSettings();
});

function presentationSettings(bool $site = true, bool $area = false): void
{
    $settings = app(OnlineSettings::class);
    $settings->site_enabled = $site;
    $settings->enabled = $area;
    $settings->save();
}

function presentationUrl(string $path = ''): string
{
    return 'http://'.config('aviator.client.domain').'/'.$path;
}

function presentationPage(SitePageKey $key): SitePage
{
    return SitePage::query()->where('key', $key->value)->sole();
}

function draftPage(SitePageKey $key, string $title, array $blocks = [['title' => 'Bloc', 'text' => 'Texte du bloc.']]): SitePage
{
    return app(SaveSitePage::class)->handle(presentationPage($key), ['title' => $title, 'blocks' => $blocks], test()->superAdmin);
}

dataset('pages', [
    'services' => [SitePageKey::Services, 'services', 'Nos services'],
    'à propos' => [SitePageKey::About, 'a-propos', 'À propos'],
    'questions' => [SitePageKey::Faq, 'questions-frequentes', 'Questions fréquentes'],
    'mentions légales' => [SitePageKey::Legal, 'mentions-legales', 'Mentions légales'],
]);

it('sert la page et son lien de menu une fois publiée, les retire avec elle', function (SitePageKey $key, string $path, string $label) {
    $link = '/'.$path.'"';
    $page = draftPage($key, 'Titre choisi par Aviator', [['title' => 'Premier bloc', 'text' => '<script>alert(1)</script> suite']]);

    $this->get(presentationUrl($path))->assertNotFound();
    $this->get(presentationUrl())->assertOk()->assertDontSee($link, false);

    app(PublishSitePage::class)->publish($page, $this->superAdmin);

    $this->get(presentationUrl($path))->assertOk()
        ->assertSee('Titre choisi par Aviator')->assertSee('Premier bloc')
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; suite', false)->assertDontSee('<script>alert(1)', false);
    $this->get(presentationUrl())->assertOk()->assertSee($link, false)->assertSee($label);

    app(PublishSitePage::class)->withdraw($page->refresh(), $this->superAdmin);
    $this->get(presentationUrl($path))->assertNotFound();
    $this->get(presentationUrl())->assertOk()->assertDontSee($link, false);
})->with('pages');

it('ferme les pages et leurs liens avec le site, même espace client ouvert', function () {
    app(PublishSitePage::class)->publish(draftPage(SitePageKey::Services, 'Nos services'), $this->superAdmin);

    presentationSettings(site: true, area: true);
    $this->get(presentationUrl('services'))->assertOk()->assertSee('Se connecter');

    presentationSettings(site: false, area: true);
    $this->get(presentationUrl('services'))->assertNotFound();
    $this->get(presentationUrl())->assertOk()->assertDontSee('/services"', false);
});

it('met la page en ligne depuis l\'écran du super admin, et montre la version publiée, pas le brouillon', function () {
    draftPage(SitePageKey::About, 'Qui sommes-nous');

    $this->actingAs($this->superAdmin);
    Livewire::test(EditSitePage::class, ['record' => presentationPage(SitePageKey::About)->getKey()])
        ->callAction('publish')->assertHasNoActionErrors();
    auth()->logout();

    $this->get(presentationUrl('a-propos'))->assertOk()->assertSee('Qui sommes-nous');

    draftPage(SitePageKey::About, 'Nouveau titre en préparation');
    $this->get(presentationUrl('a-propos'))->assertOk()->assertSee('Qui sommes-nous')->assertDontSee('en préparation');
});

it('affiche les blocs dans l\'ordre choisi, avec une image servie au visiteur', function () {
    $image = UploadedFile::fake()->image('flotte.jpg', 64, 40)->store(PublicFiles::SITE_DIRECTORY, PublicFiles::DISK);
    app(PublishSitePage::class)->publish(draftPage(SitePageKey::Services, 'Nos services', [
        ['title' => 'Zone aéroport', 'text' => 'Un.', 'image' => $image], ['title' => 'Entreprises', 'text' => 'Deux.'],
    ]), $this->superAdmin);

    $image = presentationPage(SitePageKey::Services)->published['blocks'][0]['image'];
    $url = route('public-files.show', ['path' => $image], absolute: false);
    $this->get(presentationUrl('services'))->assertOk()->assertSeeInOrder([$url, 'Zone aéroport', 'Entreprises'], false);
    $this->get('http://'.config('aviator.client.domain').$url)->assertOk();
});

it('replie les réponses des questions fréquentes, sans script', function () {
    app(PublishSitePage::class)->publish(draftPage(SitePageKey::Faq, 'Questions fréquentes', [['title' => 'Quel permis ?', 'text' => 'Permis B.']]), $this->superAdmin);

    $this->get(presentationUrl('questions-frequentes'))->assertOk()->assertSeeInOrder(['<details', 'Quel permis ?', 'Permis B.'], false);
});

it('garde la page lisible pour un client connecté', function () {
    app(PublishSitePage::class)->publish(draftPage(SitePageKey::Legal, 'Mentions légales'), $this->superAdmin);
    presentationSettings(area: true);
    $account = CustomerAccount::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($account, 'customer')->get(presentationUrl('mentions-legales'))->assertOk()->assertSee('Texte du bloc.');
});
