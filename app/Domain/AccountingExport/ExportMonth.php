<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport;

use Carbon\CarbonImmutable;

/**
 * Mois civil d'export, à l'heure de Tunis (D73) : [premier jour 00:00, mois suivant 00:00[.
 */
final readonly class ExportMonth
{
    private function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
    ) {}

    public static function of(CarbonImmutable|string $month): self
    {
        $timezone = (string) config('app.timezone');
        $start = ($month instanceof CarbonImmutable ? $month->setTimezone($timezone) : CarbonImmutable::parse($month, $timezone))->startOfMonth();

        return new self($start, $start->addMonth());
    }

    /**
     * « 2026-11 ».
     */
    public function key(): string
    {
        return $this->from->format('Y-m');
    }
}
