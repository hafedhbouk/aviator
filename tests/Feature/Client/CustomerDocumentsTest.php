<?php

use App\Domain\Crm\Actions\ReviewCustomerDocument;
use App\Domain\Crm\CustomerDocumentBoard;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\CustomerPortal\Profile\MyDocuments;
use App\Domain\Rental\Actions\OpenContract;
use App\Domain\Rental\Actions\RecordInspection;
use App\Domain\Rental\Actions\SaveContractDriver;
use App\Domain\Rental\Actions\StartRental;
use App\Domain\Rental\Exceptions\ContractException;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\ContractStatus;
use App\Enums\CustomerDocumentStatus;
use App\Enums\CustomerDocumentType;
use App\Enums\InspectionType;
use App\Filament\Pages\CustomerDocumentsPage;
use App\Filament\Pages\Today\TodayBoard;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerDocument;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Notifications\Client\CustomerDocumentNotification;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use App\Support\Sequences\SequenceAllocator;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Phase 11, lot L5 : pièces envoyées depuis l'espace client (L-04, D118). Le 10/03/2027 ;
 * fiche d'Amel Trabelsi (Sfax), retrouvée par la recherche de l'agent de Sfax ; l'agent de
 * Sousse n'a aucun accès à la fiche. Photo ré-encodée en JPEG, PDF gardé, disque privé.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Notification::fake();
    Storage::fake(PrivateFiles::DISK);
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    $settings = app(OnlineSettings::class);
    $settings->enabled = true;
    $settings->save();

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax', 'city' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse', 'city' => 'Sousse']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->agentSousse = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);

    $this->customer = Customer::factory()->create([
        'origin_agency_id' => $this->sfax->id, 'first_name' => 'Amel', 'last_name' => 'Trabelsi', 'id_document_number' => '08412456',
    ]);
    $this->account = CustomerAccount::factory()->create(['name' => 'Amel Trabelsi', 'customer_id' => $this->customer->id, 'email_verified_at' => now()]);
    customerFoundBy($this->customer, $this->agent);

    $this->other = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);
    $this->otherAccount = CustomerAccount::factory()->create(['customer_id' => $this->other->id, 'email_verified_at' => now()]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function docUrl(string $path = '/compte'): string
{
    return 'http://client.aviator.test'.$path;
}

/** Photo JPEG de 2 400 × 1 200 px, avec un segment EXIF (position GPS fictive). */
function docPhoto(): string
{
    $image = imagecreatetruecolor(2400, 1200);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 210, 220));
    ob_start();
    imagejpeg($image, null, 90);
    $jpeg = (string) ob_get_clean();
    $exif = "Exif\0\0GPSLatitude 36.8065 GPSLongitude 10.1815";
    $segment = "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;

    return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
}

function docSend(CustomerAccount $account, string $slot, string $bytes, string $name = 'piece.jpg', ?string $type = null): mixed
{
    test()->actingAs($account, 'customer');
    $data = ['fichier' => UploadedFile::fake()->createWithContent($name, $bytes)];

    if ($type !== null) {
        $data['type'] = $type;
    }

    return test()->post(docUrl('/compte/pieces/'.$slot), $data);
}

function docLatest(): CustomerDocument
{
    return CustomerDocument::query()->latest('id')->firstOrFail();
}

function docAccountPage(CustomerAccount $account): string
{
    return (string) test()->actingAs($account, 'customer')->get(docUrl())->assertOk()->getContent();
}

it('montre « Mes documents » à un compte rattaché, ni section ni envoi sans fiche', function () {
    expect(docAccountPage($this->account))
        ->toContain('Mes documents')->toContain('Permis de conduire')->toContain('Pièce d&#039;identité')
        ->toContain('Non envoyée')->toContain('Envoyer')
        ->toContain(e("Vos pièces sont vérifiées par l'agence avant le départ. Elles ne sont visibles que par Aviator."));

    $orphan = CustomerAccount::factory()->create(['email_verified_at' => now()]);
    expect(docAccountPage($orphan))->not->toContain('Mes documents');
    $this->actingAs($orphan, 'customer')->get(docUrl('/compte/pieces/permis'))->assertNotFound();
    docSend($orphan, 'permis', docPhoto())->assertNotFound();
    $this->actingAs($this->account, 'customer')->get(docUrl('/compte/pieces/carte-grise'))->assertNotFound();

    expect(CustomerDocument::query()->count())->toBe(0);
});

it('enregistre une photo ré-encodée, sans métadonnées, sur le disque privé, « en vérification »', function () {
    $photo = docPhoto();
    expect($photo)->toContain('GPSLatitude');

    docSend($this->account, 'permis', $photo)
        ->assertRedirect(route('client.account'))
        ->assertSessionHas('status', 'Pièce envoyée. L\'agence la vérifie avant votre départ.');

    $document = docLatest();
    $stored = (string) Storage::disk(PrivateFiles::DISK)->get($document->file_path);
    $size = getimagesizefromstring($stored);

    expect($document->type)->toBe(CustomerDocumentType::License)
        ->and($document->status)->toBe(CustomerDocumentStatus::Sent)
        ->and($document->customer_id)->toBe($this->customer->id)
        ->and($document->customer_account_id)->toBe($this->account->id)
        ->and($document->file_path)->toStartWith(MyDocuments::DIRECTORY.'/'.$this->customer->id.'/')->toEndWith('.jpg')
        ->and($stored)->not->toContain('GPSLatitude')->not->toContain('Exif')
        ->and($size[2] ?? null)->toBe(IMAGETYPE_JPEG)
        ->and(max($size[0] ?? 0, $size[1] ?? 0))->toBe(1600)
        ->and(docAccountPage($this->account))->toContain('Envoyée · en vérification')
        // Rien n'est repris sur la fiche avant la vérification (D118).
        ->and($this->customer->fresh()?->id_document_number)->toBe('08412456')
        ->and(app(CustomerDocumentBoard::class)->verified($this->customer))->toHaveCount(0);
});

it('garde un PDF tel quel ; la pièce d\'identité demande son type', function () {
    $pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    docSend($this->account, 'identite', $pdf, 'cin.pdf')->assertSessionHasErrors(['type' => 'Choisissez le type de pièce.']);
    docSend($this->account, 'identite', $pdf, 'cin.pdf', 'license')->assertSessionHasErrors('type');
    expect(CustomerDocument::query()->count())->toBe(0);

    docSend($this->account, 'identite', $pdf, 'cin.pdf', 'passport')->assertRedirect(route('client.account'));

    $document = docLatest();
    expect($document->type)->toBe(CustomerDocumentType::Passport)
        ->and($document->file_path)->toEndWith('.pdf')
        ->and(Storage::disk(PrivateFiles::DISK)->get($document->file_path))->toBe($pdf);
});

it('refuse un type ou une taille non acceptés, sans rien enregistrer', function (string $bytes, string $name, string $message) {
    docSend($this->account, 'permis', $bytes, $name)->assertSessionHasErrors(['fichier' => $message]);

    expect(CustomerDocument::query()->count())->toBe(0)
        ->and(Storage::disk(PrivateFiles::DISK)->allFiles())->toBe([]);
})->with([
    'texte renommé en .jpg' => ['ceci n\'est pas une image', 'permis.jpg', 'Format refusé : photo (JPEG, PNG, WebP) ou PDF seulement.'],
    'page HTML' => ['<html><script>alert(1)</script></html>', 'permis.pdf', 'Format refusé : photo (JPEG, PNG, WebP) ou PDF seulement.'],
    'GIF' => ["GIF89a\x01\x00\x01\x00\x00\x00\x00;", 'permis.gif', 'Format refusé : photo (JPEG, PNG, WebP) ou PDF seulement.'],
    'plus de 10 Mo' => ['%PDF-1.4'.str_repeat('0', 10 * 1024 * 1024), 'permis.pdf', 'Fichier trop volumineux : 10 Mo au plus.'],
]);

it('refuse un envoi sans fichier', function () {
    $this->actingAs($this->account, 'customer')
        ->post(docUrl('/compte/pieces/permis'))
        ->assertSessionHasErrors(['fichier' => 'Choisissez une photo ou un PDF de 10 Mo au plus.']);

    expect(CustomerDocument::query()->count())->toBe(0);
});

it('remplace la pièce encore en vérification du même emplacement, pas l\'autre', function () {
    docSend($this->account, 'permis', docPhoto());
    $first = docLatest();
    docSend($this->account, 'identite', docPhoto(), 'cin.jpg', 'cin');
    $identity = docLatest();

    docSend($this->account, 'permis', docPhoto());
    $second = docLatest();

    expect(CustomerDocument::query()->find($first->id))->toBeNull()
        ->and(Storage::disk(PrivateFiles::DISK)->exists($first->file_path))->toBeFalse()
        ->and(Storage::disk(PrivateFiles::DISK)->exists($second->file_path))->toBeTrue()
        ->and(CustomerDocument::query()->find($identity->id))->not->toBeNull();
});

it('sert le fichier au seul titulaire et à l\'agence qui peut ouvrir la fiche (scénario 18)', function () {
    docSend($this->account, 'permis', docPhoto());
    $document = docLatest();

    $this->actingAs($this->account, 'customer')
        ->get(docUrl('/compte/pieces/fichier/'.$document->ulid))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->actingAs($this->otherAccount, 'customer')->get(docUrl('/compte/pieces/fichier/'.$document->ulid))->assertNotFound();
    auth('customer')->logout();
    $this->get(docUrl('/compte/pieces/fichier/'.$document->ulid))->assertRedirect();

    // Domaine du back-office : sur celui de l'espace client, /admin n'existe pas (L19).
    $backOffice = config('app.url').route('filament.admin.private-files.customer-document', ['document' => $document->ulid], false);
    $this->actingAs($this->agent, 'web')->get($backOffice)->assertOk();
    $this->actingAs($this->agentSousse, 'web')->get($backOffice)->assertNotFound();
});

it('vérifie avec une fin de validité ; la pièce paraît alors sur la fiche, le client est prévenu', function () {
    docSend($this->account, 'permis', docPhoto());
    $review = app(ReviewCustomerDocument::class);

    expect(fn () => $review->verify(docLatest(), '2027-03-09', $this->agent))->toThrow(ValidationException::class)
        ->and(fn () => $review->verify(docLatest(), '2030-06-31', $this->agent))->toThrow(ValidationException::class)
        ->and(fn () => $review->verify(docLatest(), '2030-06-30', $this->agentSousse))->toThrow(CrmException::class)
        ->and(docLatest()->status)->toBe(CustomerDocumentStatus::Sent);

    $review->verify(docLatest(), '2030-06-30', $this->agent);

    $document = docLatest();
    expect($document->status)->toBe(CustomerDocumentStatus::Verified)
        ->and($document->valid_until?->toDateString())->toBe('2030-06-30')
        ->and($document->verified_by)->toBe($this->agent->id)
        ->and(docAccountPage($this->account))->toContain('Vérifiée · valable jusqu&#039;en 06/2030')
        ->and(app(CustomerDocumentBoard::class)->verified($this->customer)->pluck('id')->all())->toBe([$document->id])
        ->and(fn () => $review->verify($document, null, $this->agent))->toThrow(ValidationException::class, 'déjà été traitée');

    Notification::assertSentTo($this->account, CustomerDocumentNotification::class, fn (CustomerDocumentNotification $notice): bool => $notice->event === CustomerDocumentNotification::VERIFIED);
});

it('refuse avec un motif lu par le client, qui renvoie une pièce', function () {
    docSend($this->account, 'identite', docPhoto(), 'cin.jpg', 'cin');
    $review = app(ReviewCustomerDocument::class);

    expect(fn () => $review->reject(docLatest(), 'Non', $this->agent))->toThrow(ValidationException::class);

    $review->reject(docLatest(), 'Photo floue : le numéro est illisible', $this->agent);

    expect(docLatest()->status)->toBe(CustomerDocumentStatus::Rejected)
        ->and(app(CustomerDocumentBoard::class)->verified($this->customer))->toHaveCount(0)
        ->and(docAccountPage($this->account))->toContain('Refusée · à renvoyer')->toContain('Mettre à jour');

    $this->actingAs($this->account, 'customer')->get(docUrl('/compte/pieces/identite'))
        ->assertOk()
        ->assertSee('Motif de l\'agence : Photo floue : le numéro est illisible');

    Notification::assertSentTo($this->account, CustomerDocumentNotification::class, fn (CustomerDocumentNotification $notice): bool => $notice->event === CustomerDocumentNotification::REJECTED);
});

it('annonce l\'expiration proche ou passée d\'une pièce vérifiée', function () {
    $document = CustomerDocument::query()->create([
        'customer_id' => $this->customer->id, 'customer_account_id' => $this->account->id, 'type' => CustomerDocumentType::License,
        'file_path' => 'customer-documents/x.jpg', 'status' => CustomerDocumentStatus::Verified, 'valid_until' => '2027-04-15',
    ]);

    expect(docAccountPage($this->account))->toContain('Expire le 15/04/2027')->toContain('Mettre à jour');

    $document->forceFill(['valid_until' => '2027-03-01'])->save();
    expect(docAccountPage($this->account))->toContain('Expirée le 01/03/2027');
});

it('vérifie depuis la page des pièces, annoncée dans « Aujourd\'hui » ; l\'agence sans accès ne voit rien', function () {
    docSend($this->account, 'permis', docPhoto());
    docSend($this->otherAccount, 'permis', docPhoto());

    $this->actingAs($this->agentSousse, 'web');
    expect(app(CustomerDocumentBoard::class)->pending($this->agentSousse))->toHaveCount(0);
    Livewire::test(CustomerDocumentsPage::class)->assertSee('Aucune pièce à vérifier');

    $this->actingAs($this->agent, 'web');
    expect((new TodayBoard($this->agent))->documentsToVerify())->toBe(1);

    $mine = CustomerDocument::query()->where('customer_id', $this->customer->id)->firstOrFail();
    Livewire::test(CustomerDocumentsPage::class)
        ->assertSee('Permis de conduire')
        ->assertSee('Amel Trabelsi')
        ->callAction('verify', data: ['valid_until' => '2030-06-30'], arguments: ['document' => $mine->ulid])
        ->assertNotified('Pièce vérifiée. Client prévenu.');

    expect($mine->fresh()?->status)->toBe(CustomerDocumentStatus::Verified)
        ->and((new TodayBoard($this->agent))->documentsToVerify())->toBe(0);

    Livewire::test(ViewCustomer::class, ['record' => $this->customer->id])
        ->assertSee('Pièces envoyées en ligne')
        ->assertSee(route('filament.admin.private-files.customer-document', ['document' => $mine->ulid]), false);
});

it('bloque le départ tant qu\'une pièce envoyée attend la vérification', function () {
    $admin = withTwoFactor(userWithProfile(Role::Admin));
    $category = VehicleCategory::factory()->create(['code' => 'CIT', 'name' => 'Citadine']);
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $admin);
    $vehicle = Vehicle::factory()->create(['agency_id' => $this->sfax->id, 'vehicle_category_id' => $category->id, 'mileage' => 42000])->refresh();
    foreach (['insurance', 'technical_inspection'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }
    app(SequenceAllocator::class)->prepare(OpenContract::sequence());

    $contract = app(OpenContract::class)->atCounter([
        'customer_id' => $this->customer->id, 'agency_id' => $this->sfax->id, 'vehicle_id' => $vehicle->id,
        'starts_at' => '2027-03-10 09:00', 'ends_at' => '2027-03-13 09:00', 'options' => [],
    ], $this->agent);
    app(SaveContractDriver::class)->handle($contract, [
        'first_name' => 'Amel', 'last_name' => 'Trabelsi', 'license_number' => '12/345678',
        'birth_date' => '1990-01-15', 'license_issued_on' => '2010-01-15', 'license_expires_on' => '2032-01-15', 'is_primary' => true,
    ], $this->agent);
    $record = app(RecordInspection::class);
    $inspection = $record->open($contract, InspectionType::Departure, $this->agent);
    $record->update($inspection, ['mileage' => 42100, 'fuel_eighths' => 8], $this->agent);
    $image = imagecreatetruecolor(200, 80);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
    imageline($image, 5, 70, 190, 10, (int) imagecolorallocate($image, 0, 0, 0));
    ob_start();
    imagepng($image);
    $record->sign($inspection, 'data:image/png;base64,'.base64_encode((string) ob_get_clean()), $this->agent);

    docSend($this->account, 'permis', docPhoto());

    expect(fn () => app(StartRental::class)->handle($contract->fresh(), $this->agent))
        ->toThrow(ContractException::class, 'le client a envoyé une pièce depuis son espace en ligne')
        ->and(Contract::query()->withoutGlobalScopes()->findOrFail($contract->id)->status)->toBe(ContractStatus::Draft);

    app(ReviewCustomerDocument::class)->reject(docLatest(), 'Photo coupée : renvoyez la pièce entière', $this->agent);

    expect(app(StartRental::class)->handle($contract->fresh(), $this->agent)->status)->toBe(ContractStatus::Active);
});
