<?php

declare(strict_types=1);

namespace App\Domain\Migration\Types;

use App\Domain\Migration\Cells;
use App\Domain\Migration\Lookups;
use App\Domain\Migration\MigrationHandler;
use App\Domain\Migration\ParsedRow;
use App\Enums\MigrationType;
use App\Models\Customer;
use App\Models\LegacyReceivable;
use App\Models\MigrationRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Reprise des impayés de l'ancien système (phase 10, lot L4, D100, Q110), modèle
 * docs/reprise/modeles_fichiers.md §5 : chaque facture d'origine non soldée devient une
 * **créance reprise** (`legacy_receivables`), jamais une facture de l'application : aucun
 * numéro `AVI-`, rien au journal des ventes. Elle s'encaisse et se relance ensuite comme un
 * impayé (LegacyReceivableDesk).
 */
final class ReceivableMigration implements MigrationHandler
{
    use RefusesRow;

    private readonly Lookups $lookups;

    public function __construct()
    {
        $this->lookups = new Lookups;
    }

    public function type(): MigrationType
    {
        return MigrationType::Receivables;
    }

    public function columns(): array
    {
        return [
            'reference_origine' => ['reference_origine', 'reference', 'numero_facture'],
            'date_facture' => ['date_facture', 'date'],
            'agence' => ['agence', 'agence_facturation'],
            'client_numero_piece' => ['client_numero_piece', 'numero_piece', 'cin'],
            'client_matricule_fiscal' => ['client_matricule_fiscal', 'matricule_fiscal'],
            'montant_ttc' => ['montant_ttc', 'montant'],
            'reste_du' => ['reste_du', 'reste_a_payer'],
            'echeance' => ['echeance', 'date_echeance'],
            'commentaire' => ['commentaire', 'observations'],
        ];
    }

    public function requiredColumns(): array
    {
        return ['reference_origine', 'date_facture', 'agence', 'montant_ttc', 'reste_du'];
    }

    public function missingPrerequisites(): array
    {
        return Customer::query()->withoutGlobalScopes()->exists() ? [] : ['aucun client : importez d\'abord les clients'];
    }

    public function parse(array $values): ParsedRow
    {
        $cells = new Cells($values);
        $agency = $cells->text('agence', true, 16);
        $agencyId = $this->lookups->agency($agency);
        $customer = $this->lookups->customer($cells);
        $date = $cells->date('date_facture', true);
        $total = $cells->amount('montant_ttc', true);
        $due = $cells->amount('reste_du', true);

        if ($agency !== null && $agencyId === null) {
            $cells->fail('« agence » : code d\'agence inconnu ou agence inactive');
        }

        if ($date !== null && ! $date->lessThan(CarbonImmutable::today())) {
            $cells->fail('« date_facture » : la facture d\'origine doit précéder la reprise');
        }

        if ($due !== null && ! $due->isPositive()) {
            $cells->fail('« reste_du » : doit être supérieur à zéro (une facture soldée ne se reprend pas)');
        } elseif ($due !== null && $total !== null && $due->isGreaterThan($total)) {
            $cells->fail('« reste_du » : supérieur au montant de la facture d\'origine');
        }

        $data = [
            'customer_id' => $customer?->id,
            'agency_id' => $agencyId,
            'legacy_date' => $date?->toDateString(),
            'due_on' => $cells->date('echeance')?->toDateString(),
            'invoice_amount' => $total,
            'amount_due' => $due,
            'comment' => $cells->text('commentaire', false, 500),
        ];

        $label = $customer === null ? null : $customer->displayName().($due === null ? '' : ' · '.$due->format());

        return new ParsedRow($cells->text('reference_origine', true, 64), $label, $cells->anomalies(), $data);
    }

    public function alreadyPresent(ParsedRow $row): ?string
    {
        $known = $row->legacyReference !== null && LegacyReceivable::query()->withoutGlobalScopes()
            ->where('legacy_number', $row->legacyReference)->exists();

        return $known ? 'Créance déjà reprise sous ce numéro d\'origine : conservée' : null;
    }

    public function import(ParsedRow $row, MigrationRun $run, User $actor): Model
    {
        return $this->refusing(fn (): LegacyReceivable => LegacyReceivable::query()->create([
            ...$row->data,
            'legacy_number' => $row->legacyReference,
            'amount_paid' => '0',
            'migration_run_id' => $run->id,
            'created_by' => $actor->id,
        ]));
    }
}
