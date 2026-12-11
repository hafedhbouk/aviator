<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Domain\Statistics\ChargesReport;
use App\Domain\Statistics\Indicators;
use App\Domain\Statistics\Ratios;
use App\Domain\Statistics\VehicleProfitability;
use App\Enums\UnavailabilityReason;
use App\Models\Agency;
use App\Support\Money\Money;
use Illuminate\Support\Str;

/**
 * Mise en forme des onglets de « Statistiques » (fiche UI 17) : tuiles, éléments des
 * graphiques x-av.chart et libellés, à partir des données déjà calculées par
 * App\Domain\Statistics\StatisticsBoard. Aucun indicateur n'est calculé ici : seulement
 * du texte, des tons et des proportions de dessin (ChartScale).
 */
final class StatisticsView
{
    /** Indicateurs de la comparaison des agences (I-14), contrôle segmenté. */
    public const AGENCY_METRICS = [
        'utilisation' => 'Taux d’utilisation',
        'revenue' => 'CA HT',
        'revenue_per_available_day' => 'Revenu par jour disponible',
        'contracts' => 'Contrats',
    ];

    /**
     * @param  array<string, mixed>  $data  StatisticsBoard::profitability()
     * @return list<array<string, mixed>>
     */
    public static function profitabilityTiles(array $data, string $periodLabel): array
    {
        $totals = $data['totals'];

        return [
            self::tile('Chiffre d’affaires HT · '.$periodLabel, Format::money($totals['revenue']), 'revenue', Variation::of($data['variations']['revenue'])),
            self::tile('Charges des véhicules', Format::money($totals['charges']), 'charges', note: 'loyers, apports répartis, entretiens, assurances…'),
            self::tile('Marge estimée', self::signedMoney($totals['margin']), 'margin', Variation::of($data['variations']['margin']),
                tone: $totals['margin']->isNegative() ? Tone::Warning : Tone::Success),
            self::tile('Véhicules à revoir', (string) $totals['to_review'], 'to_review',
                note: '▲ marge négative ou réparations au-dessus du seuil', tone: $totals['to_review'] > 0 ? Tone::Warning : null),
        ];
    }

    /**
     * Barres divergentes de la rentabilité (I-08), une par ligne du classement.
     *
     * @param  list<VehicleProfitability>  $ranking
     * @return list<array{width: string, negative: bool, positive: bool}>
     */
    public static function profitabilityBars(array $ranking): array
    {
        return array_values(ChartScale::diverging(array_map(fn (VehicleProfitability $row): ?string => $row->profitability, $ranking)));
    }

    /**
     * @param  array<string, mixed>  $data  StatisticsBoard::activity()
     * @return list<array<string, mixed>>
     */
    public static function activityTiles(array $data): array
    {
        $summary = $data['summary'];
        $variations = $data['variations'];

        return [
            self::tile('Taux d’utilisation', Format::percent($summary['utilisation']), 'utilisation', Variation::of($variations['utilisation'], unit: Variation::POINTS)),
            self::tile('Revenu par jour disponible', Format::money($summary['revenue_per_available_day']), 'revenue_per_available_day', Variation::of($variations['revenue_per_available_day'])),
            self::tile('Prix moyen par jour', Format::money($summary['average_daily_price']), 'average_daily_price', Variation::of($variations['average_daily_price'])),
            self::tile('Durée moyenne', Format::days($summary['average_duration']), 'average_duration', Variation::of($variations['average_duration'], unit: Variation::DAYS)),
            self::tile('Jours d’immobilisation', (string) $summary['immobilised_days'], 'immobilised_days', Variation::of($variations['immobilised_days'], higherIsBetter: false, unit: Variation::COUNT)),
        ];
    }

    /**
     * Comparaison des agences (I-14) : barres dans la couleur de l'agence, trait N-1.
     *
     * @param  array<string, mixed>  $data  StatisticsBoard::activity()
     * @return list<array<string, mixed>>
     */
    public static function agencyBars(array $data, string $metric, bool $compare): array
    {
        $metric = array_key_exists($metric, self::AGENCY_METRICS) ? $metric : 'utilisation';
        $value = fn (?array $row): Money|string|int|null => $row[$metric] ?? null;
        $display = fn (?array $row): string => match ($metric) {
            'utilisation' => Format::percent($row['utilisation'] ?? null),
            'revenue', 'revenue_per_available_day' => Format::money($row[$metric] ?? null),
            default => $row !== null ? (string) $row['contracts'] : '—',
        };

        $rows = $data['agencies'];
        $previous = array_map(fn (array $row): ?array => $data['previous_agencies'][$row['agency']->id] ?? null, $rows);
        $values = array_merge(array_map($value, $rows), array_map($value, $previous));
        // Échelle commune N et N-1 ; le taux d'utilisation se lit sur 100 %.
        $widths = ChartScale::widths($values, $metric === 'utilisation' ? 100 : null);
        $count = count($rows);

        $items = [];
        foreach ($rows as $index => $row) {
            /** @var Agency $agency */
            $agency = $row['agency'];
            $before = $previous[$index];
            $items[] = [
                'label' => $agency->name,
                'dot' => AgencyColor::dotClass($agency->code),
                'fill' => AgencyColor::fillClass($agency->code),
                'width' => $widths[$index],
                'value' => $display($row),
                'previous' => $compare && $before !== null ? $widths[$count + $index] : null,
                'previousText' => $compare ? 'N-1 '.$display($before) : null,
                'cells' => [$agency->name, $display($row), $compare ? $display($before) : '—'],
            ];
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $reservations  ActivityReport::reservations()
     * @return list<array<string, mixed>>
     */
    public static function reservationSplit(array $reservations): array
    {
        $parts = [
            ['Converties', $reservations['converted'], 'bg-lagon'],
            ['Annulées', $reservations['cancelled'], 'bg-chart-negative'],
            ['Expirées', $reservations['expired'], 'bg-line-strong'],
            ['À venir', $reservations['upcoming'], 'bg-lagon-50'],
        ];
        $widths = ChartScale::widths(array_column($parts, 1), max(1, (int) $reservations['total']));

        return array_map(fn (array $part, string $width): array => [
            'label' => $part[0],
            'value' => Format::percent(Ratios::percent($part[1], (int) $reservations['total'])),
            'width' => $width,
            'swatch' => $part[2],
            'cells' => [$part[0], (string) $part[1], Format::percent(Ratios::percent($part[1], (int) $reservations['total']))],
        ], $parts, $widths);
    }

    /**
     * @param  array<string, int>  $days  ActivityReport::immobilisationsByReason()
     * @return list<array<string, mixed>>
     */
    public static function immobilisationBars(array $days): array
    {
        $widths = ChartScale::widths($days);
        $items = [];
        foreach ($days as $reason => $count) {
            $label = UnavailabilityReason::from($reason)->label();
            $items[] = ['label' => $label, 'width' => $widths[$reason], 'value' => $count.' j', 'fill' => 'fill-cuivre', 'cells' => [$label, $count.' j']];
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $data  StatisticsBoard::charges()
     * @return list<array<string, mixed>>
     */
    public static function chargesTiles(array $data, string $periodLabel): array
    {
        $ending = $data['leasings_ending'];
        $first = $ending[0] ?? null;

        return [
            self::tile('Charges · '.$periodLabel, Format::money($data['total']), 'charges_12', Variation::of($data['variation'], higherIsBetter: false), note: 'tous véhicules, toutes natures'),
            self::tile('Engagements restants', Format::money($data['commitments']['remaining']), 'commitments', note: 'loyers et mensualités à payer'),
            self::tile('Fins de leasing sous 6 mois', (string) count($ending), 'leasing_ends',
                note: $first !== null ? 'dont '.$first['vehicle']->brand.' '.$first['vehicle']->model.' le '.Format::date($first['ends_on']) : 'aucune'),
            self::tile('Coût moyen au kilomètre', Format::money($data['cost_per_km']), 'cost_per_km', note: 'charges ÷ km parcourus'),
        ];
    }

    /**
     * Engagements à venir par mois (I-03) : le mois en cours plus foncé.
     *
     * @param  array<string, mixed>  $commitments  ChargesReport::commitments()
     * @return list<array<string, mixed>>
     */
    public static function commitmentColumns(array $commitments): array
    {
        $months = $commitments['months'];
        $heights = ChartScale::widths(array_map(fn (array $row): Money => $row['total'], $months));

        return array_map(fn (array $row, string $height, int $index): array => [
            'label' => $row['month']->locale('fr')->isoFormat('MMM'),
            'height' => $height,
            'y' => ChartScale::complement($height),
            'current' => $index === 0,
            'detail' => $row['month']->locale('fr')->isoFormat('MMM YYYY').' · '.Format::money($row['total']).' HT · '
                .self::plural($row['leasing'], 'loyer de leasing', 'loyers de leasing').' et '.self::plural($row['credit'], 'mensualité de crédit', 'mensualités de crédit'),
            'cells' => [$row['month']->locale('fr')->isoFormat('MMMM YYYY'), Format::money($row['total']), (string) $row['leasing'], (string) $row['credit']],
        ], $months, $heights, array_keys($months));
    }

    /**
     * Note sous les engagements : fins de leasing proches, levée d'option non comptée.
     *
     * @param  list<array<string, mixed>>  $ending  ChargesReport::leasingsEndingWithin()
     */
    public static function commitmentsCaption(array $ending): string
    {
        $ends = array_map(fn (array $row): string => $row['vehicle']->brand.' '.$row['vehicle']->model.' ('.Format::date($row['ends_on']).')', $ending);

        return ($ends !== [] ? 'Fins de leasing sous 6 mois : '.implode(', ', $ends).' ; ' : '')
            .'la levée d’option n’est pas comptée tant qu’elle n’est pas décidée.';
    }

    /**
     * @param  array<string, Money>  $natures  ChargesReport::byNature()
     * @return list<array<string, mixed>>
     */
    public static function natureBars(array $natures): array
    {
        $natures = array_filter($natures, fn (Money $amount): bool => ! $amount->isZero());
        $widths = ChartScale::widths($natures);
        $items = [];
        foreach ($natures as $nature => $amount) {
            $label = ChargesReport::NATURES[$nature];
            $items[] = ['label' => $label, 'width' => $widths[$nature], 'value' => Format::money($amount), 'fill' => 'fill-marine', 'cells' => [$label, Format::money($amount)]];
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $data  StatisticsBoard::customers()
     * @return list<array<string, mixed>>
     */
    public static function customersTiles(array $data): array
    {
        $customers = $data['customers'];

        return [
            self::tile('Nouveaux clients', (string) $customers['new'], 'customers_new', Variation::of($data['variations']['new'])),
            self::tile('Clients actifs', (string) $customers['active'], 'customers_new', Variation::of($data['variations']['active']),
                note: self::plural($customers['individuals'], 'particulier', 'particuliers').' · '.self::plural($customers['companies'], 'entreprise', 'entreprises')),
            self::tile('Taux de fidélité', Format::percent($customers['returning_rate']), 'returning_rate', note: self::plural($customers['returning'], 'client déjà venu', 'clients déjà venus')),
            self::tile('Impayés', Format::money($data['unpaid']['total']), 'unpaid', note: self::plural($data['unpaid']['count'], 'facture', 'factures').' au jour du calcul',
                tone: $data['unpaid']['total']->isPositive() ? Tone::Danger : null),
        ];
    }

    /**
     * Impayés par ancienneté (I-20).
     *
     * @param  array<string, mixed>  $unpaid  CustomersReport::unpaid()
     * @return list<array<string, mixed>>
     */
    public static function unpaidBars(array $unpaid): array
    {
        $buckets = $unpaid['buckets'];
        $widths = ChartScale::widths(array_map(fn (array $row): Money => $row['amount'], $buckets));
        $items = [];
        foreach ($buckets as $label => $row) {
            $items[] = [
                'label' => Str::ucfirst($label),
                'width' => $widths[$label],
                'value' => Format::money($row['amount']),
                'previousText' => self::plural($row['count'], 'facture', 'factures'),
                'fill' => 'fill-warning',
                'cells' => [Str::ucfirst($label), (string) $row['count'], Format::money($row['amount'])],
            ];
        }

        return $items;
    }

    public static function plural(int $count, string $one, string $many): string
    {
        return $count.' '.($count > 1 ? $many : $one);
    }

    public static function signedMoney(?Money $amount): string
    {
        return $amount !== null && $amount->isPositive() ? '+'.$amount->format() : Format::money($amount);
    }

    /**
     * @param  array{text: string, tone: ?Tone}|null  $variation
     * @return array<string, mixed>
     */
    private static function tile(string $label, string $value, string $info, ?array $variation = null, ?string $note = null, ?Tone $tone = null): array
    {
        return [
            'label' => $label,
            'value' => $value,
            'info' => Indicators::text($info),
            'variation' => $variation['text'] ?? null,
            'variationTone' => $variation['tone'] ?? null,
            'note' => $note,
            'tone' => $tone,
        ];
    }
}
