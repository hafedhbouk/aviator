<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Enums\UnavailabilityReason;
use App\Models\Agency;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Permission;
use App\Support\Files\SpreadsheetWriters;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * « Exporter en Excel » de la page « Statistiques » (module I, D83) : un fichier par onglet,
 * avec les valeurs de l'écran (StatisticsBoard), montants HT en DT au millime, en texte
 * (aucun float). Super admin et admin du siège (statistics.export) ; jamais de colonne
 * client : le classement nominatif des meilleurs clients a son propre export, réservé au
 * super admin (CustomersReport::exportTopCustomers). Fichier temporaire, à envoyer puis
 * supprimer.
 */
final class StatisticsExport
{
    public function __construct(private readonly StatisticsBoard $board) {}

    /**
     * @return array{path: string, name: string}
     *
     * @throws AuthorizationException
     */
    public function export(User $user, StatisticsTab $tab, StatisticsPeriod $period, StatisticsFilter $filter, bool $compare, string $sort = 'profitability'): array
    {
        if (! $user->checkPermissionTo(Permission::StatisticsExport->value) || ! $tab->allows($user)) {
            throw new AuthorizationException('L\'export des statistiques est réservé au siège.');
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'stats');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName($tab->label());
        $writer->addRow(Row::fromValues(['Statistiques · '.$tab->label().' · montants HT en DT · estimation de gestion, pas un résultat comptable']));
        $writer->addRow(Row::fromValues([self::scope($period, $filter, $compare)]));
        $writer->addRow(Row::fromValues([]));

        match ($tab) {
            StatisticsTab::Profitability => $this->profitability($writer, $this->board->profitability($filter, $compare, $sort)),
            StatisticsTab::Activity => $this->activity($writer, $this->board->activity($filter, $compare)),
            StatisticsTab::Charges => $this->charges($writer, $this->board->charges($filter, $compare)),
            StatisticsTab::Customers => $this->customers($writer, $this->board->customers($filter, $compare)),
        };

        SpreadsheetWriters::close($writer);

        return ['path' => $path, 'name' => 'statistiques-'.$tab->value.'-'.CarbonImmutable::now()->format('Y-m-d-His').'.xlsx'];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function profitability(Writer $writer, array $data): void
    {
        $totals = $data['totals'];
        self::rows($writer, ['Indicateur', 'Valeur', 'Variation N-1 (%)'], [
            ['Chiffre d\'affaires HT', $totals['revenue']->toDecimalString(), $data['variations']['revenue'] ?? '—'],
            ['Charges des véhicules', $totals['charges']->toDecimalString(), ''],
            ['dont estimation (apport et prix d\'achat répartis)', $totals['estimated']->toDecimalString(), ''],
            ['Marge estimée', $totals['margin']->toDecimalString(), $data['variations']['margin'] ?? '—'],
            ['Véhicules à revoir', $totals['to_review'], ''],
        ]);

        $writer->addNewSheetAndMakeItCurrent()->setName('Classement des véhicules');
        $rows = [];
        foreach ($data['ranking'] as $rank => $row) {
            /** @var VehicleProfitability $row */
            $rows[] = [
                $rank + 1, $row->vehicle->label(), $row->vehicle->agency->name ?? '',
                $row->revenue->toDecimalString(), $row->charges->toDecimalString(), $row->margin->toDecimalString(),
                $row->profitability ?? '—', $row->breakEvenDays ?? '—',
                implode(' ; ', array_filter([$row->repairsAboveThreshold ? 'réparations > seuil' : null, $row->negativeMargin ? 'marge négative' : null])),
            ];
        }
        self::rows($writer, ['Rang', 'Véhicule', 'Agence', 'CA HT', 'Charges', 'Marge', 'Rentabilité (%)', 'Point mort (j/mois)', 'Alerte'], $rows);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function activity(Writer $writer, array $data): void
    {
        $summary = $data['summary'];
        self::rows($writer, ['Indicateur', 'Valeur', 'Variation N-1'], [
            ['Taux d\'utilisation (%)', $summary['utilisation'] ?? '—', $data['variations']['utilisation'] ?? '—'],
            ['Revenu par jour disponible', self::money($summary['revenue_per_available_day']), $data['variations']['revenue_per_available_day'] ?? '—'],
            ['Prix moyen par jour', self::money($summary['average_daily_price']), $data['variations']['average_daily_price'] ?? '—'],
            ['Durée moyenne (jours)', $summary['average_duration'] ?? '—', $data['variations']['average_duration'] ?? '—'],
            ['Jours d\'immobilisation', $summary['immobilised_days'], $data['variations']['immobilised_days'] ?? '—'],
        ]);

        $writer->addNewSheetAndMakeItCurrent()->setName('Agences');
        $rows = [];
        foreach ($data['agencies'] as $row) {
            /** @var Agency $agency */
            $agency = $row['agency'];
            $before = $data['previous_agencies'][$agency->id] ?? null;
            $rows[] = [
                $agency->name, $row['utilisation'] ?? '—', $before['utilisation'] ?? '—',
                $row['revenue']->toDecimalString(), self::money($row['revenue_per_available_day']), $row['contracts'],
                $row['margin']->toDecimalString(), $row['unpaid']->toDecimalString(),
            ];
        }
        self::rows($writer, ['Agence', 'Utilisation (%)', 'Utilisation N-1 (%)', 'CA HT', 'Revenu par jour disponible', 'Contrats', 'Marge estimée', 'Impayés du jour'], $rows);

        $writer->addNewSheetAndMakeItCurrent()->setName('Catégories');
        $rows = [];
        foreach ($data['categories'] as $row) {
            /** @var VehicleCategory $category */
            $category = $row['category'];
            $rows[] = [$category->name, self::money($row['average_daily_price']), $row['average_duration'] ?? '—', $row['utilisation'] ?? '—', self::money($row['revenue_per_available_day'])];
        }
        self::rows($writer, ['Catégorie', 'Prix/jour', 'Durée moyenne (j)', 'Utilisation (%)', 'Revenu/j dispo'], $rows);
        $writer->addRow(Row::fromValues([]));
        $rows = [];
        foreach ($data['seasons'] as $row) {
            $rows[] = [$row['season'], self::money($row['average_daily_price']), $row['days'], $row['contracts'], $row['average_duration'] ?? '—'];
        }
        self::rows($writer, ['Saison', 'Prix/jour', 'Jours', 'Contrats', 'Durée moyenne (j)'], $rows);

        $writer->addNewSheetAndMakeItCurrent()->setName('Réservations et parc');
        $reservations = $data['reservations'];
        self::rows($writer, ['Réservations', 'Nombre', 'Part (%)'], [
            ['Converties', $reservations['converted'], $reservations['conversion'] ?? '—'],
            ['Annulées', $reservations['cancelled'], $reservations['cancellation'] ?? '—'],
            ['Expirées', $reservations['expired'], $reservations['expiration'] ?? '—'],
            ['À venir', $reservations['upcoming'], ''],
            ['Total', $reservations['total'], ''],
            ['Délai moyen de réservation (j)', $reservations['average_lead_days'] ?? '—', ''],
        ]);
        $writer->addRow(Row::fromValues([]));
        $rows = [];
        foreach ($data['immobilisations'] as $reason => $days) {
            $rows[] = [UnavailabilityReason::from($reason)->label(), $days];
        }
        self::rows($writer, ['Immobilisation', 'Jours'], $rows);
        $writer->addRow(Row::fromValues([]));
        $fleet = $data['fleet'];
        self::rows($writer, ['Parc', 'Valeur'], [
            ['Véhicules', $fleet['vehicles']],
            ['Âge moyen (mois)', $fleet['average_age_months'] ?? '—'],
            ['Kilométrage moyen', $fleet['average_mileage'] ?? '—'],
            ['Au seuil de renouvellement', count($fleet['renewal'])],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function charges(Writer $writer, array $data): void
    {
        self::rows($writer, ['Indicateur', 'Valeur', 'Variation N-1 (%)'], [
            ['Charges de la période', $data['total']->toDecimalString(), $data['variation'] ?? '—'],
            ['Engagements restants', $data['commitments']['remaining']->toDecimalString(), ''],
            ['Fins de leasing sous 6 mois', count($data['leasings_ending']), ''],
            ['Coût moyen au kilomètre', self::money($data['cost_per_km']), ''],
        ]);
        $writer->addRow(Row::fromValues([]));
        $rows = [];
        foreach ($data['natures'] as $nature => $amount) {
            $rows[] = [ChargesReport::NATURES[$nature], $amount->toDecimalString()];
        }
        self::rows($writer, ['Nature', 'Montant HT'], $rows);

        $writer->addNewSheetAndMakeItCurrent()->setName('Engagements');
        $rows = [];
        foreach ($data['commitments']['months'] as $row) {
            $rows[] = [$row['month']->format('Y-m'), $row['total']->toDecimalString(), $row['leasing'], $row['credit']];
        }
        self::rows($writer, ['Mois', 'Montant HT', 'Loyers de leasing', 'Mensualités de crédit'], $rows);
        $writer->addRow(Row::fromValues([]));
        $rows = [];
        foreach ($data['leasings_ending'] as $row) {
            /** @var Vehicle $vehicle */
            $vehicle = $row['vehicle'];
            $rows[] = [$vehicle->label(), $row['ends_on']->format('d/m/Y'), $row['remaining'], $row['remaining_amount']->toDecimalString(), self::money($row['residual'])];
        }
        self::rows($writer, ['Leasing finissant sous 6 mois', 'Fin', 'Loyers restants', 'Montant restant HT', 'Valeur résiduelle'], $rows);

        $writer->addNewSheetAndMakeItCurrent()->setName('Coût au km et apports');
        $rows = [];
        foreach ($data['categories'] as $row) {
            $rows[] = [$row['category'], self::money($row['cost_per_km']), $row['km'], $row['maintenances'], $row['average_interval_km'] ?? '—', $row['overdue']];
        }
        self::rows($writer, ['Catégorie', 'Coût/km', 'Km parcourus', 'Entretiens', 'Intervalle moyen (km)', 'Entretiens en retard'], $rows);
        $writer->addRow(Row::fromValues([]));
        $rows = [];
        foreach ($data['initial_payments'] as $row) {
            /** @var Vehicle $vehicle */
            $vehicle = $row['vehicle'];
            $rows[] = [$vehicle->label(), $row['paid']->toDecimalString(), self::money($row['spread'])];
        }
        self::rows($writer, ['Apport initial', 'Versé', 'Réparti sur la période (estimation)'], $rows);
    }

    /**
     * Agrégats seulement : aucun nom de client dans ce fichier.
     *
     * @param  array<string, mixed>  $data
     */
    private function customers(Writer $writer, array $data): void
    {
        $customers = $data['customers'];
        self::rows($writer, ['Clients', 'Valeur', 'Variation N-1 (%)'], [
            ['Nouveaux clients', $customers['new'], $data['variations']['new'] ?? '—'],
            ['Clients actifs', $customers['active'], $data['variations']['active'] ?? '—'],
            ['Clients qui reviennent', $customers['returning'], ''],
            ['Taux de fidélité (%)', $customers['returning_rate'] ?? '—', ''],
            ['Particuliers actifs', $customers['individuals'], ''],
            ['Entreprises actives', $customers['companies'], ''],
        ]);

        $writer->addNewSheetAndMakeItCurrent()->setName('Impayés');
        $rows = [];
        foreach ($data['unpaid']['buckets'] as $bucket => $row) {
            $rows[] = [$bucket, $row['count'], $row['amount']->toDecimalString()];
        }
        $rows[] = ['Total', $data['unpaid']['count'], $data['unpaid']['total']->toDecimalString()];
        self::rows($writer, ['Ancienneté', 'Factures', 'Reste dû'], $rows);
        $writer->addRow(Row::fromValues([]));
        $rows = [];
        foreach ($data['unpaid']['agencies'] as $row) {
            $rows[] = [$row['agency']->name, $row['count'], $row['amount']->toDecimalString()];
        }
        self::rows($writer, ['Agence', 'Factures', 'Reste dû'], $rows);

        $writer->addNewSheetAndMakeItCurrent()->setName('Risques et échéances');
        $risks = $data['risks'];
        $due = $data['due'];
        self::rows($writer, ['Indicateur', 'Valeur'], [
            ['Retenues sur caution', $risks['retentions']],
            ['Montant retenu', $risks['retained']->toDecimalString()],
            ['Sinistres', $risks['incidents']],
            ['Coût estimé des sinistres', $risks['estimated']->toDecimalString()],
            ['Indemnisé', $risks['indemnified']->toDecimalString()],
            ['Part non couverte', $risks['uncovered']->toDecimalString()],
            ['Retours en retard', $due['late_returns']],
            ['Assurances à renouveler sous 30 j', $due['insurance']],
            ['Visites techniques sous 30 j', $due['technical_inspection']],
            ['Entretiens en retard', $due['maintenance_overdue']],
            ['Fins de leasing sous 30 j', $due['leasing_ends']],
        ]);
    }

    /**
     * @param  list<string>  $head
     * @param  list<list<string|int>>  $rows
     */
    private static function rows(Writer $writer, array $head, array $rows): void
    {
        $writer->addRow(Row::fromValues($head));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
    }

    private static function money(?Money $amount): string
    {
        return $amount?->toDecimalString() ?? '—';
    }

    private static function scope(StatisticsPeriod $period, StatisticsFilter $filter, bool $compare): string
    {
        return implode(' · ', array_filter([
            'Période : '.$period->label(),
            'Agence : '.($filter->agencyId !== null ? (Agency::query()->find($filter->agencyId)->name ?? '—') : 'toutes'),
            $filter->categoryId !== null ? 'Catégorie : '.(VehicleCategory::query()->find($filter->categoryId)->name ?? '—') : null,
            $filter->vehicleId !== null ? 'Véhicule : '.(Vehicle::query()->find($filter->vehicleId)?->label() ?? '—') : null,
            $filter->financing !== null ? 'Financement : '.$filter->financing->label() : null,
            $compare ? 'comparé à '.$period->previousLabel() : null,
        ]));
    }
}
