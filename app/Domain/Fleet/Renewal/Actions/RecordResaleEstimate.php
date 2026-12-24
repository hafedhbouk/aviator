<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Renewal\Actions;

use App\Domain\Fleet\Exceptions\FleetException;
use App\Domain\Statistics\VehicleProfitabilitySheet;
use App\Enums\VehicleStatus;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleResaleEstimate;
use App\Support\Authorization\Role;
use App\Support\Money\AmountInput;
use App\Support\Money\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Prix de revente estimés d'un véhicule, aujourd'hui et dans 12 mois (avenant « Évolutions du
 * parc », lot E8, D145, Q137) : saisis par le super admin seulement, pour la comparaison
 * « garder un an ou céder maintenant ». Chaque saisie est gardée (auteur, date) et journalisée.
 */
final class RecordResaleEstimate
{
    public const MAX_NOTE_LENGTH = 500;

    /**
     * @param  array<string, mixed>  $data  now_amount, in_twelve_months_amount, note
     */
    public function handle(Vehicle $vehicle, array $data, User $actor): VehicleResaleEstimate
    {
        if (! self::allowed($actor) || ! $actor->can('view', $vehicle)) {
            throw FleetException::notAllowed('les prix de revente');
        }

        if ($vehicle->status === VehicleStatus::Retired) {
            throw FleetException::vehicleRetired($vehicle->label());
        }

        $values = Validator::make(['note' => $data['note'] ?? null], [
            'note' => ['nullable', 'string', 'max:'.self::MAX_NOTE_LENGTH],
        ], [], ['note' => 'précision'])->validate();

        $now = self::amount($data, 'now_amount', 'revente estimée aujourd\'hui');
        $later = self::amount($data, 'in_twelve_months_amount', 'revente estimée dans 12 mois');
        $note = trim((string) ($values['note'] ?? ''));

        $estimate = VehicleResaleEstimate::query()->create([
            'vehicle_id' => $vehicle->id,
            'now_amount' => $now,
            'in_twelve_months_amount' => $later,
            'note' => $note === '' ? null : $note,
            'created_by' => $actor->id,
        ]);

        activity('audit')
            ->causedBy($actor)
            ->performedOn($vehicle)
            ->event('resale_estimate_recorded')
            ->withProperties(['now_amount' => $now->toDecimalString(), 'in_twelve_months_amount' => $later->toDecimalString()])
            ->log('Prix de revente estimés saisis');

        return $estimate;
    }

    /** Super admin seulement (Q137), qui voit aussi la rentabilité. */
    public static function allowed(?User $user): bool
    {
        return $user instanceof User && $user->is_active && $user->profile() === Role::SuperAdmin && VehicleProfitabilitySheet::visibleTo($user);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function amount(array $data, string $key, string $label): Money
    {
        try {
            $amount = AmountInput::parse($data[$key] ?? null);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([$key => "Le champ {$label} : {$exception->getMessage()}"]);
        }

        if ($amount === null || $amount->isNegative()) {
            throw ValidationException::withMessages([$key => "Le champ {$label} est obligatoire et ne peut pas être négatif."]);
        }

        return $amount;
    }
}
