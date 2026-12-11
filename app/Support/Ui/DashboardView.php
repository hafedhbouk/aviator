<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Domain\Statistics\Indicators;
use App\Domain\Statistics\Ratios;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Mise en forme des tableaux de bord (fiche UI 10) à partir de
 * App\Domain\Statistics\DashboardIndicators : tuiles, courbe du CA, part du CA par agence,
 * parc aujourd'hui. Aucun indicateur n'est calculé ici : du texte, des tons et des
 * proportions de dessin (ChartScale).
 */
final class DashboardView
{
    /** Couleur pleine de chaque statut dans la barre du parc (même ton que le badge). */
    private const FLEET_SWATCH = [
        'available' => 'bg-success',
        'rented' => 'bg-marine',
        'reserved' => 'bg-lagon',
        'maintenance' => 'bg-warning',
        'unavailable' => 'bg-danger',
    ];

    /**
     * @param  array<string, mixed>  $summary  DashboardIndicators::summary()
     * @return list<array<string, mixed>>
     */
    public static function tiles(array $summary, string $previousLabel): array
    {
        $suffix = 'vs '.$previousLabel;
        $over30 = $summary['unpaid_over_30'];

        return [
            self::tile('Chiffre d’affaires HT', Format::money($summary['revenue']), 'revenue', Variation::of($summary['variations']['revenue'], suffix: $suffix)),
            self::tile('Marge estimée', Format::money($summary['margin']), 'margin', Variation::of($summary['variations']['margin'], suffix: ''), note: 'CA − charges'),
            self::tile('Taux d’utilisation', Format::percent($summary['utilisation']), 'utilisation', Variation::of($summary['variations']['utilisation'], unit: Variation::POINTS, suffix: ''), note: 'jours loués ÷ disponibles'),
            self::tile('Impayés', Format::money($summary['unpaid']), 'unpaid',
                $over30 > 0 ? ['text' => '! '.$over30.' > 30 j', 'tone' => Tone::Danger] : null,
                note: StatisticsView::plural($summary['unpaid_count'], 'facture', 'factures'), always: true),
            // « Hors CA » (F-07) : une caution n'est pas du chiffre d'affaires.
            self::tile('Cautions en cours', Format::money($summary['deposits']), 'deposits', ['text' => 'Hors CA', 'tone' => Tone::Neutral],
                note: StatisticsView::plural($summary['deposits_count'], 'caution', 'cautions'), always: true),
        ];
    }

    /**
     * Courbe « Chiffre d'affaires HT par mois » : 12 points N, 12 points N-1 (ou aucun),
     * graduations de l'axe, détail de chaque mois (survol, « Voir en tableau »).
     *
     * @param  list<array{month: CarbonImmutable, current: Money, previous: ?Money}>  $rows
     * @return array{current: string, previous: ?string, ticks: list<string>, items: list<array<string, mixed>>, legend: array{current: string, previous: string}}
     */
    public static function revenueLine(array $rows): array
    {
        $hasPrevious = $rows !== [] && $rows[0]['previous'] !== null;
        $values = array_map(fn (array $row): Money => $row['current'], $rows);
        $previous = $hasPrevious ? array_map(fn (array $row): ?Money => $row['previous'], $rows) : [];
        $max = ChartScale::niceMax([...$values, ...$previous]);
        $last = $rows !== [] ? $rows[array_key_last($rows)]['month'] : CarbonImmutable::now();

        $items = array_map(function (array $row): array {
            $month = $row['month']->locale('fr');
            $variation = Ratios::variation($row['current'], $row['previous']);
            $detail = $month->isoFormat('MMM YYYY').' · '.Format::money($row['current'])
                .($row['previous'] !== null ? ' · N-1 '.Format::money($row['previous']).($variation !== null ? ' · '.Format::percent($variation, signed: true) : '') : '');

            return [
                'label' => $month->isoFormat('MMM'),
                'detail' => $detail,
                'cells' => [$month->isoFormat('MMMM YYYY'), Format::money($row['current']), $row['previous'] !== null ? Format::money($row['previous']) : '—'],
            ];
        }, $rows);

        return [
            'current' => ChartScale::polyline($values, $max),
            'previous' => $hasPrevious ? ChartScale::polyline($previous, $max) : null,
            'ticks' => array_map(fn (int $step): string => self::axis($max->multipliedBy($step)->dividedBy(ChartScale::AXIS_STEPS, 3, RoundingMode::HalfUp), $max), range(0, ChartScale::AXIS_STEPS)),
            'items' => $items,
            'legend' => ['current' => $last->format('Y'), 'previous' => $last->subYear()->format('Y')],
        ];
    }

    /**
     * Part du CA du mois par agence : barre de répartition dans la couleur des agences.
     *
     * @param  list<array<string, mixed>>  $agencies  DashboardIndicators::agencies()
     * @return list<array<string, mixed>>
     */
    public static function agencyShare(array $agencies): array
    {
        $widths = ChartScale::widths(array_map(fn (array $row): string => $row['share'] ?? '0', $agencies), 100);

        return array_map(function (array $row, string $width): array {
            /** @var Agency $agency */
            $agency = $row['agency'];

            return [
                'label' => $agency->name,
                'value' => Format::percent($row['share']),
                'width' => $width,
                'swatch' => AgencyColor::dotClass($agency->code),
                'cells' => [$agency->name, Format::money($row['revenue']), Format::percent($row['share'])],
            ];
        }, $agencies, $widths);
    }

    /**
     * CA HT par agence en barres horizontales (smartphone, J-09 : la courbe devient des barres).
     *
     * @param  list<array<string, mixed>>  $agencies
     * @return list<array<string, mixed>>
     */
    public static function agencyRevenueBars(array $agencies): array
    {
        $widths = ChartScale::widths(array_map(fn (array $row): Money => $row['revenue'], $agencies));

        return array_map(function (array $row, string $width): array {
            /** @var Agency $agency */
            $agency = $row['agency'];

            return [
                'label' => $agency->name,
                'dot' => AgencyColor::dotClass($agency->code),
                'fill' => AgencyColor::fillClass($agency->code),
                'width' => $width,
                'value' => Format::money($row['revenue']),
                'cells' => [$agency->name, Format::money($row['revenue'])],
            ];
        }, $agencies, $widths);
    }

    /**
     * Parc aujourd'hui : barre empilée et compteurs par statut.
     *
     * @param  array{statuses: array<string, int>, total: int}  $fleet
     * @return list<array{status: VehicleStatus, count: int, width: string, swatch: string}>
     */
    public static function fleet(array $fleet): array
    {
        $widths = ChartScale::widths($fleet['statuses'], max(1, $fleet['total']));
        $rows = [];

        foreach ($fleet['statuses'] as $status => $count) {
            $rows[] = ['status' => VehicleStatus::from($status), 'count' => $count, 'width' => $widths[$status], 'swatch' => self::FLEET_SWATCH[$status] ?? 'bg-neutral'];
        }

        return $rows;
    }

    /** Graduation de l'axe, en milliers dès que le haut de l'axe atteint 1 000 : « 0 k », « 2,5 k », « 750 ». */
    private static function axis(BigDecimal $value, BigDecimal $max): string
    {
        if ($max->isGreaterThanOrEqualTo(1000)) {
            return Format::number((string) $value->dividedBy(1000, 3, RoundingMode::HalfUp)->strippedOfTrailingZeros()).' k';
        }

        return Format::number((string) $value->strippedOfTrailingZeros());
    }

    /**
     * @param  array{text: string, tone: ?Tone}|null  $variation
     * @return array<string, mixed>
     */
    private static function tile(string $label, string $value, string $info, ?array $variation = null, ?string $note = null, bool $always = false): array
    {
        return [
            'label' => $label,
            'value' => $value,
            'info' => Indicators::text($info),
            'variation' => $variation['text'] ?? null,
            'variationTone' => $variation['tone'] ?? null,
            'note' => $note,
            'tone' => null,
            // Les tuiles de solde (impayés, cautions) gardent leur ligne sans comparaison N-1.
            'always' => $always,
        ];
    }
}
