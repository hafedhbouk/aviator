<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport\Journals;

use App\Domain\AccountingExport\ExportMonth;
use App\Domain\AccountingExport\JournalRow;
use App\Enums\AccountingJournal;
use App\Models\Deposit;
use App\Models\DepositMovement;

/**
 * Journal des cautions (référentiel §8 et §9.3, D71) : une ligne par opération du mois,
 * réception, restitution ou retenue ; jamais dans les ventes ni dans les encaissements
 * (F-07). Le montant initial (reçu) est recopié sur chaque ligne de la caution. Justificatif :
 * « oui » ou « non » (la pièce reste sur le disque privé).
 *
 * Identifiants (D74) : `C-<id mouvement>` pour une restitution ou une retenue,
 * `C-RECU-<id caution>` pour la réception (qui n'est pas un mouvement).
 */
final class DepositsJournal implements Journal
{
    public function journal(): AccountingJournal
    {
        return AccountingJournal::Deposits;
    }

    public function columns(): array
    {
        return ['Date opération', 'Référence contrat', 'Client', 'Agence', 'Montant initial', 'Montant restitué', 'Montant retenu', 'Mode de paiement', 'Motif', 'Justificatif', 'Statut'];
    }

    public function rows(ExportMonth $month, ?int $agencyId): array
    {
        $relations = [
            'agency', 'paymentMethod',
            'contract' => fn ($query) => $query->withoutGlobalScopes()->with(['customer' => fn ($customer) => $customer->withoutGlobalScopes()]),
        ];
        $rows = [];

        $received = Deposit::query()->withoutGlobalScopes()->with($relations)
            ->where('received_at', '>=', $month->from)->where('received_at', '<', $month->to)
            ->when($agencyId !== null, fn ($query) => $query->where('agency_id', $agencyId))
            ->get();

        foreach ($received as $deposit) {
            $rows[] = new JournalRow('C-RECU-'.$deposit->id, $deposit->received_at->toImmutable(), [
                ...$this->head($deposit, $deposit->received_at->toImmutable()), null, null, $deposit->paymentMethod->name,
                $deposit->difference_reason, null, 'Reçue',
            ]);
        }

        $movements = DepositMovement::query()
            ->with(['deposit' => fn ($query) => $query->withoutGlobalScopes()->with($relations), 'paymentMethod'])
            ->where('created_at', '>=', $month->from)->where('created_at', '<', $month->to)
            ->when($agencyId !== null, fn ($query) => $query->whereHas('deposit', fn ($deposit) => $deposit->withoutGlobalScopes()->where('agency_id', $agencyId)))
            ->get();

        foreach ($movements as $movement) {
            /** @var DepositMovement $movement */
            $refund = $movement->type === 'refund';
            $date = $movement->created_at->toImmutable();
            $rows[] = new JournalRow('C-'.$movement->id, $date, [
                ...$this->head($movement->deposit, $date), $refund ? $movement->amount : null, $refund ? null : $movement->amount,
                $movement->paymentMethod->name ?? $movement->deposit->paymentMethod->name, $movement->reason,
                $movement->file_path !== null ? 'oui' : 'non', $refund ? 'Restitution' : 'Retenue',
            ]);
        }

        return $rows;
    }

    /**
     * @return list<mixed>
     */
    private function head(Deposit $deposit, mixed $date): array
    {
        return [
            $date, $deposit->contract->number, Customers::fromCustomer($deposit->contract->customer)['name'],
            $deposit->agency->name, $deposit->amount_received,
        ];
    }
}
