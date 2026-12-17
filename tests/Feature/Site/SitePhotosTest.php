<?php

use App\Domain\Setup\Actions\SaveVehicleCategory;
use App\Domain\Site\Actions\PublishSitePage;
use App\Domain\Site\Actions\SaveSiteOffer;
use App\Domain\Site\Actions\SaveSitePage;
use App\Enums\SitePageKey;
use App\Filament\Resources\SitePages\Pages\EditSitePage;
use App\Models\SiteOffer;
use App\Models\SitePage;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use App\Support\Files\ImageReencoder;
use App\Support\Files\PublicFiles;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Site public (avenant D122), lot S7 : photos réduites en WebP, sans métadonnées ni position GPS,
 * redressées ; contenu publié visible aussitôt ; mise en cache des seuls fichiers compilés.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake(PublicFiles::DISK);
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00'));
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    app(OnlineSettings::class)->fill(['site_enabled' => true])->save();
});

/** JPEG de téléphone : bande rouge à gauche, orientation EXIF et texte repère dans les métadonnées. */
function phoneJpeg(int $width, int $height, int $orientation): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 0, 0, 255));
    imagefilledrectangle($image, 0, 0, intdiv($width, 4), $height, (int) imagecolorallocate($image, 255, 0, 0));
    ob_start();
    imagejpeg($image, null, 95);
    $jpeg = (string) ob_get_clean();

    // TIFF petit-boutiste : Orientation (0x0112) et ImageDescription (0x010E) « GPS-REPERE ».
    $text = "GPS-REPERE\0";
    $tiff = "II*\0".pack('V', 8).pack('v', 2)
        .pack('vvVV', 0x010E, 2, strlen($text), 38)
        .pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
        .pack('V', 0).$text;
    $segment = "Exif\0\0".$tiff;

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($segment) + 2).$segment.substr($jpeg, 2);
}

function photoPath(string $bytes, string $directory = PublicFiles::SITE_DIRECTORY, string $name = 'depot.jpg'): string
{
    Storage::disk(PublicFiles::DISK)->put($directory.'/'.$name, $bytes);

    return $directory.'/'.$name;
}

function offerWith(string $image): SiteOffer
{
    return app(SaveSiteOffer::class)->handle(null, [
        'title' => 'Offre', 'text' => 'Texte.', 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-10', 'image_path' => $image,
    ], test()->superAdmin);
}

it('réduit la photo en WebP, retire ses métadonnées et efface l\'original', function () {
    $bytes = phoneJpeg(2000, 1200, 1);
    expect($bytes)->toContain('GPS-REPERE')->and(exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes))['Orientation'])->toBe(1);
    $original = photoPath($bytes);

    $offer = offerWith($original);
    $disk = Storage::disk(PublicFiles::DISK);
    $stored = (string) $disk->get((string) $offer->image_path);
    $info = getimagesizefromstring($stored);

    expect($disk->files(PublicFiles::SITE_DIRECTORY))->toBe([$offer->image_path])
        ->and($info['mime'])->toBe('image/webp')
        ->and([$info[0], $info[1]])->toBe([1280, 768])
        ->and($stored)->not->toContain('GPS-REPERE')->not->toContain('EXIF');
});

it('redresse une photo de téléphone prise de côté', function () {
    // Orientation 6 : à tourner d'un quart de tour à droite ; la bande de gauche passe en haut.
    $photo = app(ImageReencoder::class)->webPhoto(phoneJpeg(400, 200, 6));
    $image = imagecreatefromstring($photo['bytes']);
    $red = fn (int $x, int $y): bool => ((imagecolorat($image, $x, $y) >> 16) & 0xFF) > 180;

    expect([$photo['width'], $photo['height']])->toBe([200, 400])
        ->and($red(100, 20))->toBeTrue()->and($red(100, 380))->toBeFalse();
});

it('ne recompresse pas une photo déjà enregistrée, et garde celle de la version publiée', function () {
    $page = SitePage::query()->where('key', SitePageKey::Services->value)->sole();
    $save = fn (?string $image): SitePage => app(SaveSitePage::class)->handle($page, ['title' => 'Services', 'blocks' => [['title' => 'A', 'text' => 'B.', 'image' => $image]]], $this->superAdmin);

    $first = $save(photoPath(phoneJpeg(400, 200, 1)))->draft['blocks'][0]['image'];
    expect($save($first)->draft['blocks'][0]['image'])->toBe($first);

    app(PublishSitePage::class)->publish($page->refresh(), $this->superAdmin);
    $second = $save(photoPath(phoneJpeg(300, 200, 1)))->draft['blocks'][0]['image'];

    expect(Storage::disk(PublicFiles::DISK)->files(PublicFiles::SITE_DIRECTORY))->toEqualCanonicalizing([$first, $second]);
    $this->get('/fichiers/public/'.$first)->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->get('/fichiers/public/'.$second)->assertNotFound();
});

it('permet d\'enregistrer deux fois de suite la même page avec une photo neuve', function () {
    // Heure réelle : Livewire efface les dépôts qu'il croit vieux de plus d'un jour.
    $this->travelBack();
    $this->actingAs($this->superAdmin);
    $page = SitePage::query()->where('key', SitePageKey::Services->value)->sole();

    Livewire::test(EditSitePage::class, ['record' => $page->getKey()])
        ->fillForm(['title' => 'Services', 'intro' => null, 'blocks' => [
            ['title' => 'A', 'text' => 'B.', 'image' => [UploadedFile::fake()->image('a.jpg', 300, 200)]],
        ]])
        ->call('save')->assertHasNoFormErrors()
        ->call('save')->assertHasNoFormErrors();

    $image = $page->refresh()->draft['blocks'][0]['image'];
    expect($image)->toEndWith('.webp');
    Storage::disk(PublicFiles::DISK)->assertExists($image);
});

it('refuse une image illisible sans rien enregistrer ni effacer', function () {
    // En-tête PNG valide, contenu coupé : le type est reconnu, l'image ne se lit pas.
    $png = UploadedFile::fake()->image('a.png', 300, 200)->getContent();
    $path = photoPath(substr($png, 0, 40), name: 'coupee.png');

    expect(fn () => offerWith($path))->toThrow(ValidationException::class)
        ->and(SiteOffer::query()->count())->toBe(0);
    Storage::disk(PublicFiles::DISK)->assertExists($path);
});

it('réduit aussi la photo d\'une catégorie', function () {
    $path = photoPath(phoneJpeg(1600, 1000, 1), PublicFiles::CATEGORY_DIRECTORY);
    $category = app(SaveVehicleCategory::class)->handle(null, ['code' => 'CIT', 'name' => 'Citadine', 'photo_path' => $path], $this->superAdmin);

    $disk = Storage::disk(PublicFiles::DISK);
    expect($disk->files(PublicFiles::CATEGORY_DIRECTORY))->toBe([$category->photo_path])
        ->and($disk->mimeType((string) $category->photo_path))->toBe('image/webp')
        ->and((string) $disk->get((string) $category->photo_path))->not->toContain('GPS-REPERE');
});

it('montre une offre publiée, puis retirée, dès la visite suivante', function () {
    $home = 'http://'.config('aviator.client.domain').'/';
    $offer = offerWith(photoPath(phoneJpeg(300, 200, 1)));
    $this->get($home)->assertOk()->assertDontSee($offer->image_path, false);

    app(SaveSiteOffer::class)->setPublished($offer, true, $this->superAdmin);
    $this->get($home)->assertOk()->assertSee($offer->image_path, false);

    app(SaveSiteOffer::class)->setPublished($offer->refresh(), false, $this->superAdmin);
    $this->get($home)->assertOk()->assertDontSee($offer->image_path, false);
});
