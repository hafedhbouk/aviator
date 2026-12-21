<?php

declare(strict_types=1);

namespace App\Domain\Migration;

use App\Enums\ContractStatus;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Deposit;
use App\Models\LegacyReceivable;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Files\PrivateFiles;
use App\Support\Files\SpreadsheetWriters;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * État de rapprochement de la reprise (phase 10, lot L5, D104), produit après chaque import
 * (répétition et bascule) : à comparer aux mêmes totaux tirés de l'ancien système, puis signé
 * par la direction. Un écart non expliqué suspend la bascule.
 *
 * - véhicules par agence de rattachement et par statut (sortis du parc compris) ;
 * - contrats en cours par agence de départ, dont ceux repris de l'ancien système ;
 * - cautions détenues (reçu − restitué − retenu > 0) par mode : nombre et total ;
 * - créances reprises encore dues par agence : nombre, montant dû à la bascule, reste dû.
 *
 * Toutes les agences, sans portée : la reprise est réservée au super admin (D95).
 *
 * @phpstan-type Totals array{
 *     at: CarbonImmutable,
 *     agencies: array<int, string>,
 *     vehicles: array<int, array<string, int>>,
 *     vehicles_total: int,
 *     contracts: array<int, array{active: int, migrated: int}>,
 *     contracts_total: int,
 *     deposits: array<string, array{count: int, amount: Money}>,
 *     deposits_total: array{count: int, amount: Money},
 *     receivables: array<int, array{count: int, due: Money, remaining: Money}>,
 *     receivables_total: array{count: int, due: Money, remaining: Money}
 * }
 */
final class Reconciliation
{
    public const DIRECTORY = 'imports/migration';

    /**
     * @return Totals
     */
    public function totals(): array
    {
        $agencies = Agency::query()->orderBy('code')->get()->mapWithKeys(fn (Agency $agency): array => [$agency->id => $agency->code.' · '.$agency->name])->all();

        $vehicles = [];
        $vehiclesTotal = 0;
        foreach (Vehicle::query()->withoutGlobalScopes()->get(['id', 'agency_id', 'status']) as $vehicle) {
            $vehicles[$vehicle->agency_id][$vehicle->status->value] = ($vehicles[$vehicle->agency_id][$vehicle->status->value] ?? 0) + 1;
            $vehiclesTotal++;
        }

        $contracts = [];
        $contractsTotal = 0;
        foreach (Contract::query()->withoutGlobalScopes()->where('status', ContractStatus::Active->value)->get(['id', 'agency_id', 'legacy_reference']) as $contract) {
            $contracts[$contract->agency_id] ??= ['active' => 0, 'migrated' => 0];
            $contracts[$contract->agency_id]['active']++;
            $contracts[$contract->agency_id]['migrated'] += $contract->legacy_reference === null ? 0 : 1;
            $contractsTotal++;
        }

        $methods = PaymentMethod::query()->pluck('name', 'id')->all();
        $deposits = [];
        $depositsTotal = ['count' => 0, 'amount' => Money::zero()];
        foreach (Deposit::query()->withoutGlobalScopes()->get() as $deposit) {
            $held = $deposit->amount_received->minus($deposit->refunded_amount)->minus($deposit->retained_amount);

            if (! $held->isPositive()) {
                continue;
            }

            $method = (string) ($methods[$deposit->payment_method_id] ?? '—');
            $deposits[$method] ??= ['count' => 0, 'amount' => Money::zero()];
            $deposits[$method] = ['count' => $deposits[$method]['count'] + 1, 'amount' => $deposits[$method]['amount']->plus($held)];
            $depositsTotal = ['count' => $depositsTotal['count'] + 1, 'amount' => $depositsTotal['amount']->plus($held)];
        }
        ksort($deposits);

        $receivables = [];
        $zero = ['count' => 0, 'due' => Money::zero(), 'remaining' => Money::zero()];
        $receivablesTotal = $zero;
        foreach (LegacyReceivable::query()->withoutGlobalScopes()->get() as $receivable) {
            if (! $receivable->remaining()->isPositive()) {
                continue;
            }

            $row = $receivables[$receivable->agency_id] ?? $zero;
            $receivables[$receivable->agency_id] = ['count' => $row['count'] + 1, 'due' => $row['due']->plus($receivable->amount_due),
                'remaining' => $row['remaining']->plus($receivable->remaining())];
            $receivablesTotal = ['count' => $receivablesTotal['count'] + 1, 'due' => $receivablesTotal['due']->plus($receivable->amount_due),
                'remaining' => $receivablesTotal['remaining']->plus($receivable->remaining())];
        }

        return [
            'at' => CarbonImmutable::now(),
            'agencies' => $agencies,
            'vehicles' => $vehicles,
            'vehicles_total' => $vehiclesTotal,
            'contracts' => $contracts,
            'contracts_total' => $contractsTotal,
            'deposits' => $deposits,
            'deposits_total' => $depositsTotal,
            'receivables' => $receivables,
            'receivables_total' => $receivablesTotal,
        ];
    }

    /**
     * Résumé comparable, par code d'agence, par statut et par mode (montants en texte, au
     * millime) : même forme que les totaux attendus d'un jeu de répétition (attendus.json).
     *
     * @param  Totals  $totals
     * @return array{vehicles: array<string, array<string, int>>, contracts: array<string, int>, deposits: array<string, array{count: int, amount: string}>, receivables: array<string, array{count: int, remaining: string}>}
     */
    public function summary(array $totals): array
    {
        $codes = Agency::query()->pluck('code', 'id')->all();
        $summary = ['vehicles' => [], 'contracts' => [], 'deposits' => [], 'receivables' => []];

        foreach ($totals['vehicles'] as $id => $statuses) {
            ksort($statuses);
            $summary['vehicles'][(string) $codes[$id]] = $statuses;
        }

        foreach ($totals['contracts'] as $id => $row) {
            $summary['contracts'][(string) $codes[$id]] = $row['active'];
        }

        foreach ($totals['deposits'] as $method => $row) {
            $summary['deposits'][$method] = ['count' => $row['count'], 'amount' => $row['amount']->toDecimalString()];
        }

        foreach ($totals['receivables'] as $id => $row) {
            $summary['receivables'][(string) $codes[$id]] = ['count' => $row['count'], 'remaining' => $row['remaining']->toDecimalString()];
        }

        foreach ($summary as $section => $rows) {
            ksort($rows);
            $summary[$section] = $rows;
        }

        return $summary;
    }

    /**
     * Écarts entre l'état et des totaux attendus de même forme : une ligne par écart.
     *
     * @param  array<string, mixed>  $expected
     * @return list<string>
     */
    public function differences(array $expected): array
    {
        $actual = $this->summary($this->totals());
        $differences = [];

        foreach (['vehicles', 'contracts', 'deposits', 'receivables'] as $section) {
            $want = is_array($expected[$section] ?? null) ? $expected[$section] : [];
            $have = $actual[$section];

            foreach (array_unique([...array_keys($want), ...array_keys($have)]) as $key) {
                $a = json_encode(is_array($have[$key] ?? null) ? self::sorted($have[$key]) : ($have[$key] ?? null), JSON_THROW_ON_ERROR);
                $w = json_encode(is_array($want[$key] ?? null) ? self::sorted($want[$key]) : ($want[$key] ?? null), JSON_THROW_ON_ERROR);

                if ($a !== $w) {
                    $differences[] = "{$section} · {$key} : attendu {$w}, obtenu {$a}";
                }
            }
        }

        return $differences;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function sorted(array $values): array
    {
        if (! array_is_list($values)) {
            ksort($values);
        }

        return $values;
    }

    /**
     * Lignes de l'état, dans l'ordre du document à signer : section, libellé, nombre, montant.
     *
     * @param  Totals  $totals
     * @return list<array{0: string, 1: string, 2: int, 3: Money|null}>
     */
    public function lines(array $totals): array
    {
        $lines = [];

        foreach ($totals['agencies'] as $id => $agency) {
            foreach (VehicleStatus::cases() as $status) {
                $count = $totals['vehicles'][$id][$status->value] ?? 0;
                if ($count > 0) {
                    $lines[] = ['Véhicules', $agency.' · '.$status->label(), $count, null];
                }
            }
        }
        $lines[] = ['Véhicules', 'Total', $totals['vehicles_total'], null];

        foreach ($totals['agencies'] as $id => $agency) {
            if (isset($totals['contracts'][$id])) {
                $row = $totals['contracts'][$id];
                $lines[] = ['Contrats en cours', $agency.' (dont '.$row['migrated'].' repris)', $row['active'], null];
            }
        }
        $lines[] = ['Contrats en cours', 'Total', $totals['contracts_total'], null];

        foreach ($totals['deposits'] as $method => $row) {
            $lines[] = ['Cautions détenues', $method, $row['count'], $row['amount']];
        }
        $lines[] = ['Cautions détenues', 'Total', $totals['deposits_total']['count'], $totals['deposits_total']['amount']];

        foreach ($totals['agencies'] as $id => $agency) {
            if (isset($totals['receivables'][$id])) {
                $row = $totals['receivables'][$id];
                $lines[] = ['Créances reprises (reste dû)', $agency, $row['count'], $row['remaining']];
            }
        }
        $lines[] = ['Créances reprises (reste dû)', 'Total', $totals['receivables_total']['count'], $totals['receivables_total']['remaining']];

        return $lines;
    }

    /**
     * Classeur à faire signer par la direction (D104), sur le disque privé ; journalisé.
     *
     * @return array{path: string, name: string} chemin absolu du fichier, nom proposé au téléchargement
     */
    public function export(User $actor): array
    {
        if (! Migrator::allowed($actor)) {
            throw MigrationException::notAllowed();
        }

        $totals = $this->totals();
        $stamp = $totals['at']->timezone((string) config('app.timezone'));
        $path = self::DIRECTORY.'/rapprochement-'.$stamp->format('Y-m-d-His').'.xlsx';
        $disk = Storage::disk(PrivateFiles::DISK);
        $disk->makeDirectory(self::DIRECTORY);

        $writer = new Writer;
        $writer->openToFile($disk->path($path));
        $writer->addRow(Row::fromValues(['Rapprochement de la reprise des données, état au '.$stamp->format('d/m/Y H:i')]));
        $writer->addRow(Row::fromValues(['Section', 'Ligne', 'Nombre', 'Montant (DT)', 'Ancien système', 'Écart expliqué']));

        foreach ($this->lines($totals) as [$section, $label, $count, $amount]) {
            $writer->addRow(Row::fromValues([$section, $label, $count, $amount?->toDecimalString()]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['Signature de la direction, date :']));
        SpreadsheetWriters::close($writer);

        activity('audit')->causedBy($actor)->event('data_migration_reconciliation')
            ->withProperties(['vehicles' => $totals['vehicles_total'], 'contracts' => $totals['contracts_total'],
                'deposits' => $totals['deposits_total']['amount']->toDecimalString(), 'receivables' => $totals['receivables_total']['remaining']->toDecimalString()])
            ->log('État de rapprochement de la reprise produit');

        return ['path' => $disk->path($path), 'name' => 'rapprochement-reprise-'.$stamp->format('Y-m-d-His').'.xlsx'];
    }
}
