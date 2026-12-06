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

    /**
     * Échéance dépassée : kilométrage ou date strictement passés. Le jour même de l'échéance,
     * comme au kilomètre exact, le plan est « à faire », pas encore « en retard ».
     */
    public function isOverdue(): bool
    {
        return $this->plan->active && (($this->daysLeft !== null && $this->daysLeft < 0) || ($this->kmLeft !== null && $this->kmLeft < 0));
    }

    /**
     * Échéance proche (tuile « Entretiens sous 30 jours » et barre orange de BO-Maintenance) :
     * date dans le délai réglé, ou kilomètres restants sous le pourcentage réglé de
     * l'intervalle. TODO(Q62) : seuils de la maquette en attendant ceux de la direction.
     */
    public function isSoon(): bool
    {
        if (! $this->plan->active || $this->isOverdue()) {
            return false;
        }

        $days = (int) config('aviator.maintenance.upcoming_days', 30);
        $percent = (int) config('aviator.maintenance.upcoming_km_percent', 15);

        return ($this->daysLeft !== null && $this->daysLeft <= $days)
            || ($this->kmLeft !== null && $this->plan->interval_km !== null && $this->kmLeft * 100 <= $this->plan->interval_km * $percent);
    }

    /**
     * Part de l'intervalle déjà consommée, en pourcentage entier de 0 à 100 : la plus
     * avancée des deux échéances (km ou date).
     */
    public function progressPercent(CarbonImmutable $today): int
    {
        $parts = [];

        if ($this->kmLeft !== null && $this->plan->interval_km !== null && $this->plan->interval_km > 0) {
            $parts[] = intdiv(($this->plan->interval_km - $this->kmLeft) * 100, $this->plan->interval_km);
        }

        if ($this->dueOn !== null && $this->plan->last_done_on !== null) {
            $span = (int) $this->plan->last_done_on->startOfDay()->diffInDays($this->dueOn);
            $elapsed = (int) $this->plan->last_done_on->startOfDay()->diffInDays($today->startOfDay(), false);
            $parts[] = $span > 0 ? intdiv(max(0, $elapsed) * 100, $span) : 100;
        }

        return $parts === [] ? 0 : max(0, min(100, max($parts)));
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
            $parts[] = match (true) {
                $this->kmLeft > 0 => 'dans '.Format::km($this->kmLeft),
                $this->kmLeft === 0 => 'kilométrage atteint',
                default => 'dépassée de '.Format::km(-$this->kmLeft),
            };
        }

        if ($this->daysLeft !== null) {
            $parts[] = match (true) {
                $this->daysLeft > 0 => "dans {$this->daysLeft} j",
                $this->daysLeft === 0 => "aujourd'hui",
                default => 'dépassée de '.(-$this->daysLeft).' j',
            };
        }

        return $parts === [] ? '—' : implode(' · ', $parts);
    }
}
