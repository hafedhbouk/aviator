<?php

declare(strict_types=1);

namespace App\Domain\Migration\Types;

use App\Domain\Billing\Deposits\DepositDesk;
use App\Domain\Migration\Cells;
use App\Domain\Migration\MigrationHandler;
use App\Domain\Migration\ParsedRow;
use App\Enums\ContractStatus;
use App\Enums\MigrationType;
use App\Models\Contract;
use App\Models\Deposit;
use App\Models\MigrationRun;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Settings\MigrationSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Reprise des cautions détenues à la bascule (phase 10, lot L3, D99), modèle
 * docs/reprise/modeles_fichiers.md §4 : rattachées à un contrat en cours repris, par
 * DepositDesk (mêmes contrôles du mode ; **aucune donnée de carte**, Q54). Statut
 * « détenue » ; restitution et retenue par le flux de la phase 6. Espèces : hors fond de
 * caisse par défaut (Q111, réglage `migration.cash_deposits_in_float`).
 */
final class DepositMigration implements MigrationHandler
{
    use RefusesRow;

    private const METHODS = ['especes' => 'cash', 'cheque' => 'cheque', 'carte' => 'card', 'empreinte' => 'card', 'virement' => 'transfer'];

    public function __construct(
        private readonly DepositDesk $desk,
        private readonly MigrationSettings $settings,
    ) {}

    public function type(): MigrationType
    {
        return MigrationType::Deposits;
    }

    public function columns(): array
    {
        return [
            'reference_origine' => ['reference_origine', 'reference', 'numero_recu'],
            'contrat_reference_origine' => ['contrat_reference_origine', 'contrat', 'numero_contrat'],
            'montant' => ['montant'],
            'mode' => ['mode'],
            'reference_paiement' => ['reference_paiement', 'numero_cheque', 'autorisation'],
            'banque' => ['banque'],
            'date_reception' => ['date_reception', 'date'],
        ];
    }

    public function requiredColumns(): array
    {
        return ['reference_origine', 'contrat_reference_origine', 'montant', 'mode', 'date_reception'];
    }

    public function missingPrerequisites(): array
    {
        return Contract::query()->withoutGlobalScopes()->whereNotNull('legacy_reference')->exists()
            ? [] : ['aucun contrat en cours repris : reprenez d\'abord les contrats en cours'];
    }

    public function parse(array $values): ParsedRow
    {
        $cells = new Cells($values);
        $contractReference = $cells->text('contrat_reference_origine', true, 64);
        $contract = $contractReference === null ? null
            : Contract::query()->withoutGlobalScopes()->where('legacy_reference', $contractReference)->first();
        $method = $cells->choice('mode', self::METHODS, true);
        $reference = $cells->text('reference_paiement', false, 64);
        $receivedAt = $cells->date('date_reception', true);

        // Aucune donnée de carte (Q54) : la valeur n'est pas recopiée dans le rapport.
        if ($reference !== null && preg_match('/\d{12,}/', (string) preg_replace('/[\s.\-]/', '', $reference)) === 1) {
            $cells->fail('« reference_paiement » : ressemble à un numéro de carte ; seule la référence d\'autorisation est admise');
            $reference = null;
        }

        if ($contractReference !== null && $contract === null) {
            $cells->fail('« contrat_reference_origine » : contrat en cours repris introuvable');
        } elseif ($contract !== null && $contract->status !== ContractStatus::Active) {
            $cells->fail("« contrat_reference_origine » : contrat au statut « {$contract->status->label()} »");
        }

        if ($receivedAt !== null && $receivedAt->isFuture()) {
            $cells->fail('« date_reception » : date dans le futur');
        }

        $data = [
            'contract_id' => $contract?->id,
            'received_at' => $receivedAt,
            'deposit' => [
                'amount' => $cells->amount('montant', true)?->toDecimalString(),
                'payment_method_id' => $method === null ? null : PaymentMethod::query()->where('code', $method)->value('id'),
                'reference' => $reference,
                'bank_name' => $cells->text('banque', false, 120),
                'legacy_reference' => $cells->text('reference_origine', true, 64),
            ],
        ];

        $label = $contract === null ? null : $contract->number.' · '.$contractReference;

        return new ParsedRow($cells->text('reference_origine'), $label, $cells->anomalies(), $data);
    }

    public function alreadyPresent(ParsedRow $row): ?string
    {
        $held = $row->data['contract_id'] !== null && Deposit::query()->withoutGlobalScopes()->where('contract_id', $row->data['contract_id'])->exists();

        return $held ? 'Une caution est déjà enregistrée pour ce contrat : conservée' : null;
    }

    public function import(ParsedRow $row, MigrationRun $run, User $actor): Model
    {
        return $this->refusing(function () use ($row, $actor): Deposit {
            $contract = Contract::query()->withoutGlobalScopes()->findOrFail($row->data['contract_id']);
            /** @var CarbonImmutable $receivedAt */
            $receivedAt = $row->data['received_at'];

            return $this->desk->receiveLegacy($contract, $row->data['deposit'], $receivedAt, $this->settings->cash_deposits_in_float, $actor);
        });
    }
}
