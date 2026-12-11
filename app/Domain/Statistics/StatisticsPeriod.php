<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Enums\FinancingMode;
use Carbon\CarbonImmutable;

/**
 * Période choisie dans le filtre « Période » des statistiques (module I : mois, année,
 * douze mois glissants). La clé (« 12m:2026-11 », « m:2026-11 », « y:2026 ») voyage dans
 * l'adresse ; une clé illisible, future ou plus ancienne que l'historique recalculable
 * (60 mois, aviator:stats:rebuild) revient à la période par défaut : les douze derniers
 * mois complets.
 */
final readonly class StatisticsPeriod
{
    public const ROLLING = '12m';

    public const MONTH = 'm';

    public const YEAR = 'y';

    public const MAX_MONTHS_BACK = 60;

    private function __construct(
        public string $kind,
        public CarbonImmutable $anchor,
        private CarbonImmutable $today,
    ) {}

    public static function fromKey(?string $key, ?CarbonImmutable $today = null): self
    {
        $today = MonthlyVehicleKpis::monthStart($today ?? CarbonImmutable::now());
        $default = new self(self::ROLLING, $today->subMonthNoOverflow(), $today);

        if ($key === null || preg_match('/^(12m|m):(\d{4})-(\d{2})$|^(y):(\d{4})$/', $key, $parts) !== 1) {
            return $default;
        }

        $kind = $parts[1] !== '' ? $parts[1] : $parts[4];
        $anchor = $kind === self::YEAR
            ? CarbonImmutable::create((int) $parts[5], 1, 1, 0, 0, 0, $today->getTimezone())
            : CarbonImmutable::create((int) $parts[2], max(1, min(12, (int) $parts[3])), 1, 0, 0, 0, $today->getTimezone());

        if ($anchor === null || $anchor->greaterThan($today) || $anchor->lessThan($today->subMonthsNoOverflow(self::MAX_MONTHS_BACK))) {
            return $default;
        }

        return new self($kind, $anchor, $today);
    }

    public function key(): string
    {
        return $this->kind === self::YEAR ? 'y:'.$this->anchor->format('Y') : $this->kind.':'.$this->anchor->format('Y-m');
    }

    public function from(): CarbonImmutable
    {
        return match ($this->kind) {
            self::ROLLING => $this->anchor->subMonthsNoOverflow(11),
            default => $this->anchor,
        };
    }

    /** Dernier mois de la période ; l'année en cours s'arrête au mois en cours. */
    public function to(): CarbonImmutable
    {
        if ($this->kind !== self::YEAR) {
            return $this->anchor;
        }

        $december = $this->anchor->setMonth(12);

        return $december->greaterThan($this->today) ? $this->today : $december;
    }

    public function filter(?int $agencyId = null, ?int $categoryId = null, ?int $vehicleId = null, ?FinancingMode $financing = null): StatisticsFilter
    {
        return new StatisticsFilter($this->from(), $this->to(), $agencyId, $categoryId, $vehicleId, $financing);
    }

    /** « Déc. 2025 → nov. 2026 », « Novembre 2026 », « Année 2026 ». */
    public function label(): string
    {
        return match ($this->kind) {
            self::ROLLING => ucfirst(self::shortMonth($this->from())).' → '.self::shortMonth($this->to()),
            self::MONTH => ucfirst(self::longMonth($this->anchor)),
            default => 'Année '.$this->anchor->format('Y').($this->to()->month !== 12 ? ' (jusqu\'à '.self::shortMonth($this->to()).')' : ''),
        };
    }

    /** Titre court des tuiles et des blocs : « 12 mois », « nov. 2026 », « 2026 ». */
    public function shortLabel(): string
    {
        return match ($this->kind) {
            self::ROLLING => '12 mois',
            self::MONTH => self::shortMonth($this->anchor),
            default => $this->anchor->format('Y'),
        };
    }

    /** Même période un an plus tôt : « novembre 2025 », « déc. 2024 → nov. 2025 ». */
    public function previousLabel(): string
    {
        $from = $this->from()->subYearNoOverflow();
        $to = $this->to()->subYearNoOverflow();

        return $from->equalTo($to) ? self::longMonth($from) : self::shortMonth($from).' → '.self::shortMonth($to);
    }

    /**
     * Choix du filtre : douze mois glissants (complets, puis avec le mois en cours), les
     * treize derniers mois, l'année en cours et les deux précédentes.
     *
     * @return array<string, string>
     */
    public static function options(?CarbonImmutable $today = null): array
    {
        $today = MonthlyVehicleKpis::monthStart($today ?? CarbonImmutable::now());
        $options = [];

        foreach ([$today->subMonthNoOverflow(), $today] as $end) {
            $period = new self(self::ROLLING, $end, $today);
            $options[$period->key()] = $period->label().($end->equalTo($today) ? ' (mois en cours inclus)' : '');
        }

        for ($back = 0; $back <= 12; $back++) {
            $period = new self(self::MONTH, $today->subMonthsNoOverflow($back), $today);
            $options[$period->key()] = $period->label();
        }

        for ($back = 0; $back <= 2; $back++) {
            $period = new self(self::YEAR, $today->subYearsNoOverflow($back)->startOfYear(), $today);
            $options[$period->key()] = $period->label();
        }

        return $options;
    }

    private static function shortMonth(CarbonImmutable $month): string
    {
        return $month->locale('fr')->isoFormat('MMM YYYY');
    }

    private static function longMonth(CarbonImmutable $month): string
    {
        return $month->locale('fr')->isoFormat('MMMM YYYY');
    }
}
