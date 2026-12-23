<?php

declare(strict_types=1);

namespace App\Domain\Fines;

use App\Enums\FineStatus;
use App\Models\Fine;
use App\Settings\FleetSettings;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Chiffres du registre des amendes (lot E6), dans la portée de l'utilisateur (AgencyScope) :
 * amendes à traiter, échéances proches (délai d'alerte, Q140) ou dépassées d'amendes encore à
 * régler, montant à la charge d'Aviator (prise en charge décidée, payée ou non).
 */
final class FineRegister
{
    public function __construct(private readonly FleetSettings $settings) {}

    /**
     * @return array{pending: int, due_soon: int, charged: Money}
     */
    public function summary(?CarbonImmutable $today = null): array
    {
        $today = ($today ?? CarbonImmutable::today((string) config('app.timezone')))->startOfDay();
        $limit = $today->addDays(max(0, $this->settings->fines_alert_days))->toDateString();
        $pending = 0;
        $dueSoon = 0;
        $charged = Money::zero();

        foreach (Fine::query()->get(['id', 'status', 'due_on', 'amount', 'agency_id']) as $fine) {
            if ($fine->status === FineStatus::Pending) {
                $pending++;
            }

            if ($fine->status->awaitsPayment() && $fine->due_on->toDateString() <= $limit) {
                $dueSoon++;
            }

            if (in_array($fine->status, [FineStatus::ChargedToAviator, FineStatus::Paid], true)) {
                $charged = $charged->plus($fine->amount);
            }
        }

        return ['pending' => $pending, 'due_soon' => $dueSoon, 'charged' => $charged];
    }
}
