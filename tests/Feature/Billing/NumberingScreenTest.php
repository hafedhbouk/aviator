<?php

use App\Domain\Billing\Exceptions\NumberingException;
use App\Domain\Billing\Numbering\ChangeSeriesFormat;
use App\Filament\Pages\Settings\NumberingSettingsPage;
use App\Models\FiscalReference;
use App\Models\Sequence;
use App\Models\SequenceSeries;
use App\Models\SequenceSeriesChange;
use App\Support\Authorization\Role;
use App\Support\Sequences\SequenceAllocator;
use App\Support\Sequences\Series;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
 * Écran de numérotation des factures (D90, lot L14 de la phase 9) : il appelle le même
 * service que la commande aviator:numbering (ChangeSeriesFormat). Les règles du service
 * sont testées dans NumberingSeriesTest ; ici, l'écran, ses droits et son journal.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(FiscalReferenceSeeder::class);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin, ['name' => 'Hafedh Super']));
});

function screenCounter(Series $series, int $value): void
{
    $key = 'series:'.$series->value;
    app(SequenceAllocator::class)->ensureCounterExists($key);
    Sequence::query()->where('key', $key)->update(['last_value' => $value]);
}

/** Nouvelle version du référentiel, confirmée par écrit par le cabinet après la v1.0. */
function screenLaterReference(): FiscalReference
{
    return FiscalReference::query()->create([
        'version' => '1.1',
        'title' => 'Référentiel v1.1',
        'file_name' => 'referentiel_v1.1.md',
        'sha256' => str_repeat('b', 64),
        'validation_source' => 'Confirmation écrite du cabinet',
        'validated_at' => '2026-12-10',
    ]);
}

it('montre au super admin le format, le compteur en lecture et le prochain numéro de chaque série fiscale', function () {
    screenCounter(Series::Invoice, 125);

    $this->actingAs($this->superAdmin)
        ->get(NumberingSettingsPage::getUrl())
        ->assertOk()
        ->assertSee('Numérotation des factures')
        ->assertSee('Factures')
        ->assertSee('Avoirs')
        ->assertSee('AVI-000126')
        ->assertSee('AV-000001')
        ->assertDontSee('Reçus de caution');
});

it('refuse l\'écran à l\'admin du siège et à l\'utilisateur d\'agence, page comme service', function (Role $role) {
    $user = withTwoFactor(userWithProfile($role));

    $this->actingAs($user)->get(NumberingSettingsPage::getUrl())->assertForbidden();

    expect(fn () => app(ChangeSeriesFormat::class)->handle(Series::Invoice, 'FAC', null, null, null, 'Direction', actor: $user, via: 'screen'))
        ->toThrow(NumberingException::class, 'réservé au super admin')
        ->and(SequenceSeries::ensure(Series::Invoice)->prefix)->toBe('AVI');
})->with([Role::Admin, Role::AgencyUser]);

it('change le préfixe pour les prochains numéros, sans toucher au compteur, et journalise avant et après', function () {
    screenCounter(Series::Invoice, 125);

    Livewire::actingAs($this->superAdmin)
        ->test(NumberingSettingsPage::class)
        ->set('forms.invoice.prefix', 'FAC')
        ->assertSee('FAC-000126')
        ->set('forms.invoice.decided_by', 'Faouzi Bannour, directeur général')
        ->call('save', 'invoice')
        ->assertHasNoErrors()
        ->assertNotified('Modifications enregistrées et inscrites au journal d’audit.');

    $change = SequenceSeriesChange::query()->sole();
    $log = Activity::query()->where('event', 'numbering_format_changed')->sole();

    expect(SequenceSeries::ensure(Series::Invoice)->prefix)->toBe('FAC')
        ->and(Sequence::query()->where('key', 'series:invoice')->value('last_value'))->toBe(125)
        ->and(app(SequenceAllocator::class)->nextInSeries(Series::Invoice))->toBe('FAC-000126')
        ->and($change->before['prefix'])->toBe('AVI')
        ->and($change->after['prefix'])->toBe('FAC')
        ->and($change->decided_by)->toBe('Faouzi Bannour, directeur général')
        ->and($log->causer_id)->toBe($this->superAdmin->id)
        ->and($log->properties['via'])->toBe('screen')
        ->and($log->properties['before']['prefix'])->toBe('AVI')
        ->and($log->properties['after']['prefix'])->toBe('FAC');
});

it('refuse un format sans {SEQUENCE}, une collision avec l\'autre série et une décision anonyme', function (string $field, string $value, string $message) {
    Livewire::actingAs($this->superAdmin)
        ->test(NumberingSettingsPage::class)
        ->set('forms.invoice.decided_by', 'Faouzi Bannour, directeur général')
        ->set("forms.invoice.{$field}", $value)
        ->call('save', 'invoice')
        ->assertHasErrors('forms.invoice')
        ->assertSee($message);

    expect(SequenceSeriesChange::query()->count())->toBe(0)
        ->and(SequenceSeries::ensure(Series::Invoice)->format())->toEqual(Series::Invoice->defaultFormat());
})->with([
    'sans {SEQUENCE}' => ['template', '{PREFIX}-X', '{SEQUENCE} une fois exactement'],
    'préfixe des avoirs' => ['prefix', 'AV', 'série « Avoirs »'],
    'décision anonyme' => ['decided_by', '  ', 'est obligatoire'],
]);

it('refuse un numéro déjà attribué par un ancien format de la série', function () {
    app(ChangeSeriesFormat::class)->handle(Series::Invoice, 'FAC', null, null, null, 'Direction');

    Livewire::actingAs($this->superAdmin)
        ->test(NumberingSettingsPage::class)
        ->set('forms.invoice.prefix', 'AVI')
        ->set('forms.invoice.template', '{PREFIX}-1{SEQUENCE}')
        ->set('forms.invoice.decided_by', 'Direction')
        ->call('save', 'invoice')
        ->assertHasErrors('forms.invoice')
        ->assertSee('ancien format');

    expect(SequenceSeriesChange::query()->count())->toBe(1);
});

it('grise le format avec l\'année tant qu\'aucune confirmation écrite du cabinet n\'est enregistrée, et le refuse s\'il est forcé', function () {
    $page = Livewire::actingAs($this->superAdmin)->test(NumberingSettingsPage::class);

    expect(collect($page->instance()->templateOptions('invoice'))->where('disabled', true)->pluck('value')->all())
        ->not->toBeEmpty()
        ->each->toContain('{YEAR}')
        ->and($page->instance()->confirmationOptions())->toBe([]);

    $page->set('forms.invoice.template', '{PREFIX}-{YEAR}-{SEQUENCE}')
        ->set('forms.invoice.decided_by', 'Direction')
        ->call('save', 'invoice')
        ->assertHasErrors('forms.invoice')
        ->assertSee('confirmation écrite du cabinet');

    expect(SequenceSeries::ensure(Series::Invoice)->template)->toBe('{PREFIX}-{SEQUENCE}');
});

it('ouvre le format avec l\'année avec une version ultérieure du référentiel, confirmée par le cabinet', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 10:00', 'Africa/Tunis'));
    screenLaterReference();
    screenCounter(Series::Invoice, 125);

    $page = Livewire::actingAs($this->superAdmin)->test(NumberingSettingsPage::class)
        ->set('forms.invoice.confirmation', '1.1');

    expect(collect($page->instance()->templateOptions('invoice'))->where('disabled', true)->all())->toBe([]);

    $page->set('forms.invoice.template', '{PREFIX}-{YEAR}-{SEQUENCE}')
        ->assertSee('AVI-2026-000126')
        ->set('forms.invoice.decided_by', 'Direction')
        ->call('save', 'invoice')
        ->assertHasNoErrors();

    expect(SequenceSeries::ensure(Series::Invoice)->yearFormatReference?->version)->toBe('1.1')
        ->and(Activity::query()->where('event', 'numbering_format_changed')->sole()->properties['confirmation'])->toBe('1.1');

    CarbonImmutable::setTestNow();
});

it('refuse l\'enregistrement par requête Livewire d\'un admin du siège', function () {
    $admin = withTwoFactor(userWithProfile(Role::Admin));

    Livewire::actingAs($admin)
        ->test(NumberingSettingsPage::class)
        ->assertForbidden();

    expect(SequenceSeriesChange::query()->count())->toBe(0);
});
