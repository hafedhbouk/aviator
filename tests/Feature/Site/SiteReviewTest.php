<?php

use App\Domain\Site\Actions\PublishSitePage;
use App\Domain\Site\Actions\SaveSitePage;
use App\Enums\SitePageKey;
use App\Models\Agency;
use App\Models\SitePage;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * Site public (avenant D122), lot S8 : critère d'acceptation « aucune ressource étrangère
 * chargée » (D123) et aucun traceur, sur toutes les pages ouvertes au visiteur.
 */

uses(RefreshDatabase::class);

it('ne charge aucune ressource étrangère et ne pose aucun cookie de suivi', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $admin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    app(OnlineSettings::class)->fill(['site_enabled' => true, 'site_contact_enabled' => true])->save();

    foreach ([SitePageKey::Services, SitePageKey::About, SitePageKey::Faq, SitePageKey::Legal] as $key) {
        $page = SitePage::query()->where('key', $key->value)->sole();
        $page = app(SaveSitePage::class)->handle($page, [
            'title' => 'Titre', 'blocks' => [['title' => 'Bloc', 'text' => '<img src="https://traceur.example/p.gif"> https://traceur.example']],
        ], $admin);
        app(PublishSitePage::class)->publish($page, $admin);
    }

    // En production, chaque requête crée sa session ; ici, celle du back-office garderait son nom.
    app('session')->forgetDrivers();
    $host = (string) config('aviator.client.domain');

    foreach (['', 'agences', 'agences/SOU', 'contact', 'services', 'a-propos', 'questions-frequentes', 'mentions-legales', 'conditions', 'confidentialite'] as $path) {
        $response = $this->get("http://{$host}/{$path}")->assertOk();
        $document = new DOMDocument;
        @$document->loadHTML((string) $response->getContent());
        $loaded = [];

        foreach (['script' => 'src', 'img' => 'src', 'iframe' => 'src', 'source' => 'srcset', 'video' => 'src', 'link' => 'href', 'form' => 'action'] as $tag => $attribute) {
            foreach ($document->getElementsByTagName($tag) as $element) {
                $loaded[] = $element->getAttribute($attribute);
            }
        }

        expect(array_filter($loaded))->not->toBeEmpty();

        foreach (array_filter($loaded) as $url) {
            expect(in_array(parse_url($url, PHP_URL_HOST), [null, $host], true))->toBeTrue("/{$path} charge {$url}");
        }

        foreach ($response->headers->getCookies() as $cookie) {
            expect($cookie->getName())->toBeIn([config('aviator.client.session_cookie'), 'XSRF-TOKEN']);
        }
    }
});
