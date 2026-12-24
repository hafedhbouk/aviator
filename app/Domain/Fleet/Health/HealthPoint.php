<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Health;

use App\Enums\VehicleHealthLevel;
use Carbon\CarbonImmutable;

/**
 * Un point de la santé d'un véhicule (échéance, entretien, immobilisation, sinistre…) : libellé,
 * état, échéance éventuelle et précision déjà rédigée (« dans 12 j », « reste 650 km »).
 */
final readonly class HealthPoint
{
    public function __construct(
        public string $label,
        public VehicleHealthLevel $level,
        public string $status,
        public ?string $detail = null,
        public ?CarbonImmutable $dueOn = null,
        public ?string $url = null,
    ) {}

    /**
     * Clé de tri : le plus grave d'abord, puis l'échéance la plus proche (sans date : en dernier).
     *
     * @return array{0: int, 1: string}
     */
    public function urgencyKey(): array
    {
        return [-$this->level->rank(), $this->dueOn?->toDateString() ?? '9999-12-31'];
    }

    /** Phrase d'alerte : « Visite technique : dans 12 j ». */
    public function sentence(): string
    {
        return $this->detail === null ? "{$this->label} : {$this->status}" : "{$this->label} : {$this->detail}";
    }
}
