<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Health;

use App\Domain\Fleet\DepartureGuard;
use App\Domain\Maintenance\Immobilisations;
use App\Domain\Maintenance\PreventiveSchedule;
use App\Enums\IncidentStatus;
use App\Enums\InspectionType;
use App\Enums\VehicleDocumentType;
use App\Enums\VehicleHealthLevel;
use App\Enums\VehicleStatus;
use App\Models\DamageFile;
use App\Models\Incident;
use App\Models\Inspection;
use App\Models\InspectionCheck;
use App\Models\MaintenancePlan;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Models\VehicleFinancing;
use App\Models\VehicleMileageLog;
use App\Settings\FleetSettings;
use App\Support\Ui\Format;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Santé d'un véhicule et du parc (avenant « Évolutions du parc », lot E3) : regroupe, sans
 * nouvelle règle, ce que l'application sait déjà (documents datés et départ en location,
 * plans d'entretien, kilométrage, immobilisations, sinistres et dommages ouverts, fin de
 * financement, check-list mécanique du dernier retour validé) et le classe en « bon état », « à surveiller » ou « action requise ».
 *
 * Seuils réglables (D146) : `fleet.health_watch_days` pour les documents,
 * `fleet.health_financing_watch_days` pour le financement ; entretien « à prévoir » selon
 * les seuils existants de la maintenance (PreventiveDue::isSoon). Date estimée d'un entretien
 * au kilométrage : rythme des 90 derniers jours, sinon des 12 derniers mois. Le financement
 * n'est montré qu'à qui peut voir les financements (siège).
 */
final class VehicleHealth
{
    private const DOCUMENTS = [VehicleDocumentType::Insurance, VehicleDocumentType::TechnicalInspection, VehicleDocumentType::RoadTax];

    public function __construct(
        private readonly FleetSettings $settings,
        private readonly PreventiveSchedule $schedule,
        private readonly Immobilisations $immobilisations,
    ) {}

    public function for(Vehicle $vehicle, ?User $viewer = null, ?CarbonImmutable $today = null): HealthReport
    {
        $today = ($today ?? CarbonImmutable::today((string) config('app.timezone')))->startOfDay();
        $documents = $vehicle->relationLoaded('documents') ? $vehicle->documents : $vehicle->documents()->get();
        $logs = $this->mileageLogs($vehicle, $today);
        [$kmPerDay, $monthlyKm, $kmLast12] = $this->mileage($vehicle, $logs, $today);

        $deadlines = array_map(fn (VehicleDocumentType $type): HealthPoint => $this->documentPoint($vehicle, $type, $documents, $today), self::DOCUMENTS);
        if ($viewer !== null && $viewer->can('viewAny', VehicleFinancing::class)) {
            $deadlines = [...$deadlines, ...$this->financingPoints($vehicle, $today)];
        }

        [$mechanical, $source] = $this->mechanicalPoints($vehicle);
        $periods = $this->immobilisations->between($today->subYear(), $today->addDay(), [$vehicle->id]);
        $days = array_reduce($periods, fn (BigDecimal $sum, $period): BigDecimal => $sum->plus($period->days), BigDecimal::zero());

        return new HealthReport(
            vehicle: $vehicle,
            deadlines: $deadlines,
            missingForDeparture: $vehicle->status === VehicleStatus::Retired ? [] : DepartureGuard::missingAmong($documents, $today),
            maintenance: $this->maintenancePoints($vehicle, $kmPerDay, $today),
            kmLast12Months: $kmLast12,
            monthlyKm: $monthlyKm,
            immobilisedDays12Months: (string) $days->strippedOfTrailingZeros(),
            other: $this->otherPoints($vehicle, $today),
            mechanical: $mechanical,
            mechanicalSource: $source,
        );
    }

    /**
     * Santé des véhicules visibles (portée d'agence appliquée par le modèle), hors véhicules
     * sortis du parc, du plus grave au moins grave puis par échéance.
     *
     * @return list<HealthReport>
     */
    public function fleet(?User $viewer = null, ?int $agencyId = null, ?CarbonImmutable $today = null): array
    {
        $vehicles = Vehicle::query()
            ->where('status', '<>', VehicleStatus::Retired->value)
            ->when($agencyId !== null, fn ($query) => $query->where('current_agency_id', $agencyId))
            ->with(['documents', 'maintenancePlans', 'currentAgency'])
            ->orderBy('plate_number')
            ->get();

        $reports = $vehicles->map(fn (Vehicle $vehicle): HealthReport => $this->for($vehicle, $viewer, $today))->all();

        usort($reports, fn (HealthReport $a, HealthReport $b): int => $a->urgencyKey() <=> $b->urgencyKey());

        return $reports;
    }

    /**
     * Nombre de véhicules par état (tuiles de « Santé du parc »).
     *
     * @param  list<HealthReport>  $reports
     * @return array<string, int>
     */
    public static function counts(array $reports): array
    {
        $counts = array_fill_keys(array_map(fn (VehicleHealthLevel $level): string => $level->value, VehicleHealthLevel::cases()), 0);
        foreach ($reports as $report) {
            $counts[$report->level()->value]++;
        }

        return $counts;
    }

    /**
     * @param  Collection<int, VehicleDocument>  $documents
     */
    private function documentPoint(Vehicle $vehicle, VehicleDocumentType $type, Collection $documents, CarbonImmutable $today): HealthPoint
    {
        $latest = $documents
            ->filter(fn (VehicleDocument $document): bool => $document->type === $type && $document->valid_until !== null)
            ->sortByDesc(fn (VehicleDocument $document): string => $document->valid_until?->toDateString() ?? '')
            ->first();

        if ($latest === null || $latest->valid_until === null) {
            return new HealthPoint($type->label(), $type->requiredForDeparture() ? VehicleHealthLevel::Action : VehicleHealthLevel::Watch, 'Non renseignée', 'aucun document daté');
        }

        $due = $latest->valid_until->startOfDay();
        $days = (int) $today->diffInDays($due, false);

        return match (true) {
            $days < 0 => new HealthPoint($type->label(), VehicleHealthLevel::Action, 'Échue', 'échue le '.Format::date($due), $due),
            $days <= $this->settings->health_watch_days => new HealthPoint($type->label(), VehicleHealthLevel::Watch, 'À prévoir', self::inDays($days).' ('.Format::date($due).')', $due),
            default => new HealthPoint($type->label(), VehicleHealthLevel::Good, 'À jour', Format::date($due).' · '.self::inDays($days), $due),
        };
    }

    /**
     * Fin du leasing ou du crédit en cours (sans issue enregistrée) et date de levée d'option.
     *
     * @return list<HealthPoint>
     */
    private function financingPoints(Vehicle $vehicle, CarbonImmutable $today): array
    {
        $financing = VehicleFinancing::query()->where('vehicle_id', $vehicle->id)->whereNull('outcome')->latest('starts_on')->first();
        if ($financing === null) {
            return [];
        }

        $label = 'Fin du '.mb_strtolower($financing->type->label());
        $due = $financing->purchase_option_on ?? $financing->ends_on;
        $days = (int) $today->diffInDays($due->startOfDay(), false);
        $what = $financing->purchase_option_on !== null ? 'levée d\'option le ' : 'fin le ';

        return [match (true) {
            $days < 0 => new HealthPoint($label, VehicleHealthLevel::Action, 'Issue à enregistrer', $what.Format::date($due).' : date passée, issue non enregistrée', $due),
            $days <= $this->settings->health_financing_watch_days => new HealthPoint($label, VehicleHealthLevel::Watch, 'À décider', $what.Format::date($due).' · '.self::inDays($days), $due),
            default => new HealthPoint($label, VehicleHealthLevel::Good, 'En cours', $what.Format::date($due).' · '.self::inDays($days), $due),
        }];
    }

    /**
     * @return list<HealthPoint>
     */
    private function maintenancePoints(Vehicle $vehicle, ?BigDecimal $kmPerDay, CarbonImmutable $today): array
    {
        $plans = ($vehicle->relationLoaded('maintenancePlans') ? $vehicle->maintenancePlans : $vehicle->maintenancePlans()->get())
            ->filter(fn (MaintenancePlan $plan): bool => $plan->active)
            ->sortBy('label');

        $points = [];
        foreach ($plans as $plan) {
            $due = $this->schedule->for($plan, $vehicle, $today);

            if ($due->dueOn === null && $due->dueMileage === null) {
                $points[] = new HealthPoint($plan->label, VehicleHealthLevel::Watch, 'Dernier entretien à saisir', 'échéance inconnue : dernier entretien non renseigné');

                continue;
            }

            $estimated = $due->kmLeft !== null && $due->kmLeft > 0 && $kmPerDay !== null && $kmPerDay->isPositive()
                ? $today->addDays(BigDecimal::of($due->kmLeft)->dividedBy($kmPerDay, 0, RoundingMode::Up)->toInt())
                : null;
            $dueOn = match (true) {
                $due->dueOn !== null && $estimated !== null => $due->dueOn->min($estimated),
                default => $due->dueOn ?? $estimated,
            };

            $detail = $due->gapLabel().' · prochaine à '.$due->dueLabel()
                .($estimated !== null ? ', estimée vers le '.Format::date($estimated) : '');

            $points[] = match (true) {
                $due->isOverdue() => new HealthPoint($plan->label, VehicleHealthLevel::Action, 'En retard', $detail, $dueOn),
                $due->isSoon() || ($estimated !== null && (int) $today->diffInDays($estimated) <= $this->settings->health_watch_days) => new HealthPoint($plan->label, VehicleHealthLevel::Watch, 'À prévoir', $detail, $dueOn),
                default => new HealthPoint($plan->label, VehicleHealthLevel::Good, 'À jour', $detail, $dueOn),
            };
        }

        return $points;
    }

    /**
     * Immobilisation en cours, sinistres non clos et dossiers de dommage ouverts.
     *
     * @return list<HealthPoint>
     */
    private function otherPoints(Vehicle $vehicle, CarbonImmutable $today): array
    {
        $points = [];

        if (in_array($vehicle->status, [VehicleStatus::Maintenance, VehicleStatus::Unavailable], true)) {
            $current = collect($this->immobilisations->between($today, $today->addDay(), [$vehicle->id]))->last();
            $points[] = new HealthPoint('Immobilisation', VehicleHealthLevel::Watch, $vehicle->status->label(),
                $current !== null ? $current->reason->label().' depuis le '.Format::date($current->startsAt) : $vehicle->status->label());
        }

        $incidents = Incident::query()->where('vehicle_id', $vehicle->id)->where('status', '<>', IncidentStatus::Closed->value)->orderBy('occurred_at')->get();
        foreach ($incidents as $incident) {
            $points[] = new HealthPoint('Sinistre '.$incident->number, VehicleHealthLevel::Watch, $incident->status->label(),
                'survenu le '.Format::date($incident->occurred_at));
        }

        $damages = DamageFile::query()->where('status', 'open')
            ->whereHas('contract', fn ($query) => $query->where('vehicle_id', $vehicle->id))
            ->with('contract')->orderBy('id')->get();
        foreach ($damages as $file) {
            $points[] = new HealthPoint('Dommage', VehicleHealthLevel::Watch, 'Dossier ouvert', 'dossier ouvert · contrat '.($file->contract->number ?? '—'));
        }

        return $points;
    }

    /**
     * Check-list mécanique du dernier état des lieux de retour validé qui en a une (lot E3b).
     *
     * @return array{0: list<HealthPoint>, 1: ?string} points, et « contrôle du 05/12/2026, contrat CT-… »
     */
    private function mechanicalPoints(Vehicle $vehicle): array
    {
        $inspection = Inspection::query()
            ->where('type', InspectionType::Return->value)
            ->whereNotNull('validated_at')
            ->whereHas('checks')
            ->whereHas('contract', fn ($query) => $query->where('vehicle_id', $vehicle->id))
            ->with(['checks', 'contract'])
            ->latest('validated_at')->latest('id')
            ->first();

        if ($inspection === null) {
            return [[], null];
        }

        $points = $inspection->checks->map(fn (InspectionCheck $check): HealthPoint => new HealthPoint(
            $check->point, $check->result->healthLevel(), $check->result->label(), $check->note,
        ))->values()->all();

        return [$points, 'contrôle du '.Format::date($inspection->validated_at).', au retour du contrat '.($inspection->contract->number ?? '—')];
    }

    /**
     * Relevés des 13 derniers mois et le dernier relevé antérieur (point de départ).
     *
     * @return Collection<int, VehicleMileageLog>
     */
    private function mileageLogs(Vehicle $vehicle, CarbonImmutable $today): Collection
    {
        $from = $today->startOfMonth()->subMonthsNoOverflow(11);
        $recent = VehicleMileageLog::query()->where('vehicle_id', $vehicle->id)->where('recorded_at', '>=', $from)
            ->orderBy('recorded_at')->orderBy('id')->get();
        $before = VehicleMileageLog::query()->where('vehicle_id', $vehicle->id)->where('recorded_at', '<', $from)
            ->orderByDesc('recorded_at')->orderByDesc('id')->first();

        return $before !== null ? $recent->prepend($before)->values() : $recent;
    }

    /**
     * Rythme (km par jour), kilomètres de chacun des 12 derniers mois et total sur 12 mois.
     * Un mois compte la hausse du compteur entre sa fin et la fin du mois précédent ; une
     * correction à la baisse ne rend pas le mois négatif.
     *
     * @param  Collection<int, VehicleMileageLog>  $logs
     * @return array{0: ?BigDecimal, 1: list<array{month: CarbonImmutable, km: int}>, 2: int}
     */
    private function mileage(Vehicle $vehicle, Collection $logs, CarbonImmutable $today): array
    {
        $readingAt = function (CarbonImmutable $moment) use ($logs): ?int {
            $last = $logs->filter(fn (VehicleMileageLog $log): bool => $log->recorded_at->lessThan($moment))->last();

            return $last?->mileage;
        };

        $first = $today->startOfMonth()->subMonthsNoOverflow(11);
        $months = [];
        $previous = $readingAt($first) ?? $logs->first()?->previous_mileage;
        $total = 0;
        for ($index = 0; $index < 12; $index++) {
            $month = $first->addMonthsNoOverflow($index);
            $end = $index === 11 ? $today->addDay() : $month->addMonthNoOverflow();
            $reading = $readingAt($end) ?? $previous;
            $km = $reading !== null && $previous !== null ? max(0, $reading - $previous) : 0;
            $months[] = ['month' => $month, 'km' => $km];
            $total += $km;
            $previous = $reading;
        }

        $rate = null;
        foreach ([90, 365] as $window) {
            $since = $readingAt($today->subDays($window));
            if ($since !== null && $vehicle->mileage > $since) {
                $rate = BigDecimal::of($vehicle->mileage - $since)->dividedBy($window, 3, RoundingMode::HalfUp);

                break;
            }
        }

        return [$rate, $months, $total];
    }

    private static function inDays(int $days): string
    {
        return match (true) {
            $days === 0 => 'aujourd\'hui',
            $days > 0 => "dans {$days} j",
            default => 'il y a '.(-$days).' j',
        };
    }
}
