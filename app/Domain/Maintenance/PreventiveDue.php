<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Enums\MaintenancePlanState;
use App\Models\MaintenancePlan;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;

/**
 * Échéance d'un plan d'entretien préventif (G-01, D77), calculée par PreventiveSchedule :
 * échéance en kilomètres et/ou en date depuis le dernier entretien ; « en retard » dès
 * que l'une des deux est dépassée. Les écarts sont positifs avant l'échéance, négatifs après.
 */
final readonly class PreventiveDue
{
    public function __construct(
        public MaintenancePlan $plan,
        public ?CarbonImmutable $dueOn,
        public ?int $dueMileage,
        public ?int $daysLeft,
        public ?int $kmLeft,
    ) {}

    public function isOverdue(): bool
    {
        return $this->plan->active && (($this->daysLeft !== null && $this->daysLeft < 0) || ($this->kmLeft !== null && $this->kmLeft <= 0));
    }

    public function state(): MaintenancePlanState
    {
        return match (true) {
            ! $this->plan->active => MaintenancePlanState::Inactive,
            $this->isOverdue() => MaintenancePlanState::Overdue,
            default => MaintenancePlanState::Scheduled,
        };
    }

    /**
     * Clé du cycle d'entretien en cours, pour n'alerter qu'une fois par échéance
     * (`sent_alerts.due_on`) : la date d'échéance, sinon la date du dernier entretien
     * (plan au kilométrage seul), sinon la création du plan.
     */
    public function cycleKey(): CarbonImmutable
    {
        return $this->dueOn
            ?? $this->plan->last_done_on
            ?? ($this->plan->created_at !== null ? CarbonImmutable::instance($this->plan->created_at)->startOfDay() : CarbonImmutable::today());
    }

    /**
     * « 60 000 km · 15/06/2027 » : les échéances connues.
     */
    public function dueLabel(): string
    {
        $parts = array_filter([
            $this->dueMileage !== null ? Format::km($this->dueMileage) : null,
            $this->dueOn !== null ? Format::date($this->dueOn) : null,
        ]);

        return $parts === [] ? '—' : implode(' · ', $parts);
    }

    /**
     * « dans 1 200 km · dans 45 j » ou « dépassée de 300 km » : écart à chaque échéance.
     */
    public function gapLabel(): string
    {
        $parts = [];

        if ($this->kmLeft !== null) {
            $parts[] = $this->kmLeft > 0 ? 'dans '.Format::km($this->kmLeft) : 'dépassée de '.Format::km(-$this->kmLeft);
        }

        if ($this->daysLeft !== null) {
            $parts[] = $this->daysLeft >= 0 ? "dans {$this->daysLeft} j" : 'dépassée de '.(-$this->daysLeft).' j';
        }

        return $parts === [] ? '—' : implode(' · ', $parts);
    }
}
