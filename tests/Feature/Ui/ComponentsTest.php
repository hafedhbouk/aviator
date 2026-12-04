<?php

use App\Enums\ApprovalStatus;
use App\Enums\ContractStatus;
use App\Enums\DepositStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\RecommendationLevel;
use App\Enums\ReservationStatus;
use App\Enums\VehicleStatus;
use App\Support\Ui\PresentsStatus;
use App\Support\Ui\StatusDisplay;
use App\Support\Ui\Tone;
use App\Support\Ui\VehicleIllustration;
use Illuminate\Support\Facades\Blade;

/*
 * Lot UI-3 : composants x-av.* et présentation des statuts (docs/ui/02-composants.md).
 */

it('reprend le dictionnaire des statuts validé pour chaque cas présent dans la maquette', function (): void {
    $dictionary = json_decode(file_get_contents(base_path('docs/ui/tokens/aviator-tokens.json')), true)['status'];

    // Statut de la maquette → cas d'enum (les états dérivés sont calculés ailleurs).
    $map = [
        'vehicle' => [VehicleStatus::class, [
            'available' => 'Available', 'reserved' => 'Reserved', 'rented' => 'Rented',
            'maintenance' => 'Maintenance', 'unavailable' => 'Unavailable', 'retired' => 'Retired',
        ]],
        'reservation' => [ReservationStatus::class, [
            'draft' => 'Draft', 'confirmed' => 'Confirmed', 'converted' => 'Converted',
            'expired' => 'Expired', 'cancelled' => 'Cancelled',
        ]],
        'contract' => [ContractStatus::class, ['ongoing' => 'Active', 'closed' => 'Closed']],
        'invoice' => [InvoiceStatus::class, ['draft' => 'Draft', 'validated' => 'Validated']],
        'deposit' => [DepositStatus::class, [
            'received' => 'Received', 'to_return' => 'ToRefund', 'returned' => 'Refunded',
            'partially_offset' => 'PartiallyOffset',
        ]],
        'recommendation' => [RecommendationLevel::class, [
            'recommended' => 'Recommended', 'standard' => 'Standard', 'watch' => 'Watch', 'blacklist' => 'Blacklist',
        ]],
    ];

    foreach ($map as $family => [$enum, $cases]) {
        foreach ($cases as $status => $case) {
            /** @var PresentsStatus $value */
            $value = constant("{$enum}::{$case}");
            [$label, $glyph, $tone] = $dictionary[$family][$status];

            expect([$value->label(), $value->glyph(), $value->tone()->value])
                ->toBe([$label, $glyph, $tone], "{$family}.{$status}");
        }
    }

    // État de paiement « Partiellement payée » de la famille facture.
    expect([PaymentStatus::PartiallyPaid->glyph(), PaymentStatus::PartiallyPaid->tone()])->toBe(['◐', Tone::Warning])
        ->and([PaymentStatus::Paid->glyph(), PaymentStatus::Paid->tone()])->toBe(['●', Tone::Success])
        ->and(ApprovalStatus::Pending->tone())->toBe(Tone::Approval);
});

it('donne un glyphe et un ton à chaque cas des enums de statut', function (string $enum): void {
    foreach ($enum::cases() as $case) {
        expect($case)->toBeInstanceOf(PresentsStatus::class)
            ->and($case->glyph())->not->toBe('')
            ->and($case->tone())->toBeInstanceOf(Tone::class);
    }
})->with([
    VehicleStatus::class, ReservationStatus::class, ContractStatus::class, InvoiceStatus::class,
    PaymentStatus::class, DepositStatus::class, RecommendationLevel::class, ApprovalStatus::class,
]);

it('affiche toujours le glyphe et le libellé d’un statut', function (): void {
    $html = Blade::render('<x-av.badge :status="$status" />', ['status' => VehicleStatus::Reserved]);

    expect($html)->toContain('◆')->toContain('Réservé')->toContain('bg-info-50')->toContain('text-info-700');
});

it('remplace les glyphes ◐ et ◷ par une icône, sans perdre le libellé', function (): void {
    $html = Blade::render('<x-av.badge :status="$status" />', ['status' => new StatusDisplay('Retenue à approuver', '◷', Tone::Approval)]);

    expect($html)->toContain('<svg')->not->toContain('◷')->toContain('Retenue à approuver')->toContain('bg-approval-50');
});

it('annonce une erreur bloquante en alerte et une information en statut', function (): void {
    expect(Blade::render('<x-av.alert tone="danger" title="Départ impossible">Changez de véhicule.</x-av.alert>'))
        ->toContain('role="alert"')->toContain('Départ impossible')->toContain('border-danger-200');

    expect(Blade::render('<x-av.alert tone="info">Préparation de 2 h.</x-av.alert>'))
        ->toContain('role="status"');
});

it('montre des squelettes pendant le chargement, sans toupie', function (): void {
    $html = Blade::render('<x-av.state kind="loading" :rows="2" />');

    expect(substr_count($html, 'animate-pulse'))->toBe(2)
        ->and($html)->toContain('Chargement')
        ->and($html)->not->toContain('loading-indicator');
});

it('désactive réellement un bouton en chargement', function (): void {
    $html = Blade::render('<x-av.button :loading="true">Enregistrer</x-av.button>');

    expect($html)->toContain('disabled')->toContain('aria-busy="true"')->toContain('bg-disabled');
});

it('choisit l’illustration et la teinte du véhicule à partir de sa fiche', function (): void {
    expect(VehicleIllustration::kind('SUV compact'))->toBe('suv')
        ->and(VehicleIllustration::kind('Utilitaire'))->toBe('utilitaire')
        ->and(VehicleIllustration::kind('Berline'))->toBe('berline')
        ->and(VehicleIllustration::kind('Catégorie inconnue'))->toBe('citadine')
        ->and(VehicleIllustration::color('Bleu nuit'))->toBe('#3A4A6B')
        ->and(VehicleIllustration::color('bleu'))->toBe('#2E5A88')
        ->and(VehicleIllustration::color('Blanc nacré'))->toBe('#E9ECEE')
        ->and(VehicleIllustration::color(null))->toBe(VehicleIllustration::DEFAULT_COLOR);
});
