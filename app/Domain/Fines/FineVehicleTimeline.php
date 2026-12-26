<?php

declare(strict_types=1);

namespace App\Domain\Fines;

use App\Enums\ContractStatus;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\TransferStatus;
use App\Models\Contract;
use App\Models\Fine;
use App\Models\MaintenanceOrder;
use App\Models\Transfer;
use Carbon\CarbonImmutable;

/**
 * Frise du véhicule autour d'une infraction (complément « Évolutions du parc », lot C4, scénario 4) :
 * contrats réellement partis (du départ au retour réel, comme FineLookup), réparations commencées et
 * transferts partis, sur les jours qui entourent l'infraction ; l'instant de l'infraction est marqué.
 *
 * Fenêtre : du début du jour de l'infraction moins DAYS_AROUND jours à la fin du jour plus DAYS_AROUND
 * jours, en heure de l'application. Positions en pourcentage de la fenêtre, calculées ici : la vue ne
 * calcule rien. Lecture brute, sans portée ni nom de client : la page masque les numéros et les liens
 * que l'utilisateur ne peut pas ouvrir (comme le planning, Q38).
 */
final class FineVehicleTimeline
{
    /** Jours affichés de part et d'autre du jour de l'infraction. */
    public const DAYS_AROUND = 7;

    public const CONTRACT = 'contract';

    public const MAINTENANCE = 'maintenance';

    public const TRANSFER = 'transfer';

    /**
     * @return array{
     *     from: CarbonImmutable,
     *     to: CarbonImmutable,
     *     ticks: list<array{left: string, date: CarbonImmutable, major: bool}>,
     *     offence: array{left: string, at: CarbonImmutable},
     *     blocks: list<array{type: string, id: int, reference: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable|null, left: string, width: string, hit: bool}>,
     * }
     */
    public function for(Fine $fine, ?CarbonImmutable $now = null): array
    {
        $timezone = (string) config('app.timezone');
        $now ??= CarbonImmutable::now();
        $offence = $fine->offence_at->timezone($timezone);
        $from = $offence->startOfDay()->subDays(self::DAYS_AROUND);
        $to = $offence->startOfDay()->addDays(self::DAYS_AROUND + 1);
        $span = $to->getTimestamp() - $from->getTimestamp();
        // Centièmes de pour cent, arrondis, en entiers : aucun flottant (tests/Arch/NoFloatAmountsTest.php).
        $percent = fn (CarbonImmutable $at): int => intdiv(max(0, min($span, $at->getTimestamp() - $from->getTimestamp())) * 20000 + $span, 2 * $span);
        $format = fn (int $hundredths): string => sprintf('%d.%02d', intdiv($hundredths, 100), $hundredths % 100);
        $blocks = [];

        $add = function (string $type, int $id, string $reference, CarbonImmutable $start, ?CarbonImmutable $end) use (&$blocks, $now, $percent, $format, $fine): void {
            $left = $percent($start);
            $width = $percent($end ?? $now) - $left;

            if ($width <= 0) {
                return;
            }

            $blocks[] = [
                'type' => $type, 'id' => $id, 'reference' => $reference, 'starts_at' => $start, 'ends_at' => $end,
                'left' => $format($left), 'width' => $format($width),
                'hit' => $type === self::CONTRACT && $id === $fine->contract_id,
            ];
        };

        $contracts = Contract::query()->withoutGlobalScopes()
            ->where('vehicle_id', $fine->vehicle_id)
            ->whereNotNull('departed_at')
            ->where('status', '!=', ContractStatus::Cancelled->value)
            ->where('departed_at', '<', $to)
            ->where(fn ($query) => $query->whereNull('returned_at')->orWhere('returned_at', '>', $from))
            ->get(['id', 'number', 'departed_at', 'returned_at']);

        foreach ($contracts as $contract) {
            if ($contract->departed_at !== null) {
                $add(self::CONTRACT, $contract->id, $contract->number, $contract->departed_at, $contract->returned_at);
            }
        }

        $orders = MaintenanceOrder::query()->withoutGlobalScopes()
            ->where('vehicle_id', $fine->vehicle_id)
            ->whereNotNull('started_at')
            ->where('status', '!=', MaintenanceOrderStatus::Cancelled->value)
            ->where('started_at', '<', $to)
            ->where(fn ($query) => $query->whereNull('ended_at')->orWhere('ended_at', '>', $from))
            ->get(['id', 'number', 'started_at', 'ended_at']);

        foreach ($orders as $order) {
            if ($order->started_at !== null) {
                $add(self::MAINTENANCE, $order->id, $order->number, $order->started_at, $order->ended_at);
            }
        }

        $transfers = Transfer::query()->withoutGlobalScopes()
            ->where('vehicle_id', $fine->vehicle_id)
            ->whereNotNull('departed_at')
            ->where('status', '!=', TransferStatus::Cancelled->value)
            ->where('departed_at', '<', $to)
            ->where(fn ($query) => $query->whereNull('arrived_at')->orWhere('arrived_at', '>', $from))
            ->get(['id', 'number', 'departed_at', 'arrived_at']);

        foreach ($transfers as $transfer) {
            if ($transfer->departed_at !== null) {
                $add(self::TRANSFER, $transfer->id, $transfer->number, $transfer->departed_at, $transfer->arrived_at);
            }
        }

        usort($blocks, fn (array $a, array $b): int => [$a['starts_at']->getTimestamp(), $a['id']] <=> [$b['starts_at']->getTimestamp(), $b['id']]);

        $ticks = [];
        for ($day = 0; $day < 2 * self::DAYS_AROUND + 1; $day++) {
            $date = $from->addDays($day);
            $ticks[] = ['left' => $format($percent($date)), 'date' => $date, 'major' => $day % 2 === 1];
        }

        return [
            'from' => $from,
            'to' => $to->subSecond(),
            'ticks' => $ticks,
            'offence' => ['left' => $format($percent($offence)), 'at' => $offence],
            'blocks' => $blocks,
        ];
    }
}
