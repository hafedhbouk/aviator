<?php

use App\Filament\Pages\SwitchAgency;
use App\Models\Agency;
use App\Support\Authorization\Role;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Lot UI-3 (helper de formatage) et UI-4a (état « Accès non autorisé »).
 */

it('affiche les montants au format tunisien, signe moins compris', function (): void {
    expect(Format::money(Money::of('1250.5')))->toBe("1\u{202F}250,500 DT")
        ->and(Format::money('-30'))->toBe("\u{2212}30,000 DT")
        ->and(Format::money(null))->toBe('—');
});

it('affiche dates, heures et kilométrages à l’heure de Tunis', function (): void {
    $at = CarbonImmutable::parse('2026-11-28 13:30:00', 'UTC');

    expect(Format::date($at))->toBe('28/11/2026')
        ->and(Format::time($at))->toBe('14:30')
        ->and(Format::dateTime($at))->toBe('28/11/2026 14:30')
        ->and(Format::shortDay($at))->toBe('sam. 28/11')
        ->and(Format::longDay($at))->toBe('samedi 28 novembre')
        ->and(Format::km(48350))->toBe("48\u{202F}350 km");
});

it('affiche l’état « Accès non autorisé » avec un retour, sans promettre de journalisation', function (): void {
    $agency = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $agent = userWithProfile(Role::AgencyUser, ['agency_id' => $agency->id]);

    $this->actingAs($agent)->get(SwitchAgency::getUrl())
        ->assertForbidden()
        ->assertSee('Accès non autorisé')
        ->assertSee('Retour au tableau de bord')
        ->assertSee('role="alert"', false)
        ->assertDontSee('journal d’audit')
        ->assertDontSee("journal d'audit");
});
