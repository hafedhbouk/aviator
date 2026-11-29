<?php

namespace App\Filament\Resources\Contracts;

use App\Domain\Billing\Actions\DraftContractInvoice;
use App\Domain\Billing\Actions\DraftSupplementaryInvoice;
use App\Domain\Billing\Deposits\DepositDesk;
use App\Domain\Billing\InvoiceBalance;
use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\ContractStatus;
use App\Enums\InvoiceType;
use App\Filament\Billing\BillingScreens;
use App\Filament\Forms\AmountField;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\ApprovalRequest;
use App\Models\Contract;
use App\Models\Deposit;
use App\Models\DepositMovement;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Support\Files\PrivateFiles;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

/**
 * Actions de facturation et de caution sur la fiche du contrat (phase 6, lot L14,
 * parcours P4 étapes 5 à 8 au retour, sur tablette comme au comptoir) : facture de
 * location, facture complémentaire, caution reçue au départ, restitution, retenue
 * demandée au super admin puis appliquée. Tout est décidé par App\Domain\Billing.
 */
final class ContractBillingActions
{
    /**
     * @return list<Action>
     */
    public static function make(): array
    {
        $agent = fn (Contract $record): bool => auth()->user()?->can('createForContract', [Invoice::class, $record]) ?? false;
        $deposit = fn (Contract $record): ?Deposit => Deposit::query()->where('contract_id', $record->id)->first();
        $settled = fn (Contract $record): bool => in_array($record->status, [ContractStatus::Returned, ContractStatus::Closed], true);

        return [
            Action::make('invoice')->label('Facturer')->icon(Heroicon::OutlinedDocumentCurrencyDollar)->color('success')
                ->visible(fn (Contract $record): bool => in_array($record->status, [ContractStatus::Active, ContractStatus::Returned], true) && $agent($record))
                ->requiresConfirmation()
                ->modalDescription('Brouillon de la prochaine période non facturée : location, options, prolongations et, au retour, frais figés. Les codes fiscaux des frais sont à choisir.')
                ->action(function (Contract $record, Component $livewire): void {
                    $invoice = BillingScreens::perform(fn (User $actor) => app(DraftContractInvoice::class)->handle($record, $actor), 'Brouillon de facture établi.');
                    $livewire->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
                }),
            Action::make('supplementaryInvoice')->label('Facture complémentaire')->icon(Heroicon::OutlinedDocumentPlus)->color('gray')
                ->visible(fn (Contract $record): bool => $settled($record) && $agent($record))
                ->requiresConfirmation()
                ->modalDescription('Retard, dommages ou kilomètres constatés après la facture de location : frais non encore facturés, lignes libres ensuite.')
                ->action(function (Contract $record, Component $livewire): void {
                    $invoice = BillingScreens::perform(fn (User $actor) => app(DraftSupplementaryInvoice::class)->handle($record, $actor), 'Brouillon de facture complémentaire établi.');
                    $livewire->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
                }),
            Action::make('receiveDeposit')->label('Recevoir la caution')->icon(Heroicon::OutlinedShieldCheck)->color('primary')
                ->visible(fn (Contract $record): bool => in_array($record->status, [ContractStatus::Draft, ContractStatus::Active], true)
                    && $deposit($record) === null && (auth()->user()?->can('create', [Deposit::class, $record]) ?? false))
                ->schema(fn (Contract $record): array => [
                    AmountField::make('amount')->label('Montant reçu')->required()->default($record->deposit_expected_amount?->toDecimalString()),
                    Select::make('payment_method_id')->label('Mode')->required()->options(fn (): array => self::methods()),
                    TextInput::make('reference')->label('Référence (chèque, virement, autorisation de l\'empreinte)')->maxLength(64)
                        ->helperText('Jamais le numéro de la carte : seulement la référence d\'autorisation (Q54).'),
                    TextInput::make('bank_name')->label('Banque (chèque, virement)')->maxLength(120),
                    Textarea::make('difference_reason')->label('Motif si le montant diffère de la caution prévue')->maxLength(500),
                ])
                ->modalDescription(fn (Contract $record): string => 'Caution prévue : '.($record->deposit_expected_amount?->format() ?? 'aucune').'. Reçu CAU numéroté ; espèces dans la caisse ouverte du jour.')
                ->action(function (Contract $record, array $data, Component $livewire): void {
                    BillingScreens::perform(fn (User $actor) => app(DepositDesk::class)->receive($record, $data, $actor), 'Caution reçue.');
                    $livewire->dispatch('$refresh');
                }),
            Action::make('depositReceipt')->label('Reçu de caution')->icon(Heroicon::OutlinedDocumentArrowDown)->color('gray')
                ->visible(fn (Contract $record): bool => $deposit($record) !== null)
                ->url(fn (Contract $record): string => route('filament.admin.documents.deposit', ['deposit' => (int) $deposit($record)?->id])),
            Action::make('refundDeposit')->label('Restituer la caution')->icon(Heroicon::OutlinedArrowUturnLeft)->color('warning')
                ->visible(fn (Contract $record): bool => $settled($record) && ($d = $deposit($record)) !== null && $d->remaining()->isPositive()
                    && (auth()->user()?->can('refund', $d) ?? false))
                ->schema(fn (Contract $record): array => [
                    AmountField::make('amount')->label('Montant restitué (vide : tout le disponible)'),
                    Select::make('payment_method_id')->label('Mode')->required()->options(fn (): array => self::methods()),
                    TextInput::make('reference')->label('Référence')->maxLength(64),
                    TextInput::make('bank_name')->label('Banque (chèque, virement)')->maxLength(120),
                ])
                ->modalDescription(fn (Contract $record): string => 'Disponible : '.app(DepositDesk::class)->available($deposit($record) ?? new Deposit)->format()
                    .' (une retenue en attente reste réservée). Reçu CAU numéroté à chaque restitution.')
                ->action(function (Contract $record, array $data, Component $livewire) use ($deposit): void {
                    $movement = BillingScreens::perform(fn (User $actor) => app(DepositDesk::class)->refund(
                        $deposit($record) ?? new Deposit, blank($data['amount'] ?? null) ? null : $data['amount'], $data, $actor,
                    ), 'Caution restituée.');
                    $livewire->redirect(route('filament.admin.documents.deposit-refund', ['movement' => $movement->id]));
                }),
            Action::make('requestRetention')->label('Demander une retenue')->icon(Heroicon::OutlinedScale)->color('danger')
                ->visible(fn (Contract $record): bool => $settled($record) && ($d = $deposit($record)) !== null && $d->remaining()->isPositive()
                    && (auth()->user()?->can('retain', $d) ?? false))
                ->schema(fn (Contract $record): array => [
                    AmountField::make('amount')->label('Montant retenu')->required(),
                    Select::make('invoice_id')->label('Facture de frais réglée par la retenue')->required()
                        ->options(fn (): array => Invoice::query()->where('contract_id', $record->id)->where('type', '!=', InvoiceType::CreditNote)
                            ->whereNotNull('number')->get()->filter(fn (Invoice $i): bool => InvoiceBalance::canReceive($i) && InvoiceBalance::remaining($i)->isPositive())
                            ->mapWithKeys(fn (Invoice $i): array => [$i->id => "{$i->number} : reste ".InvoiceBalance::remaining($i)->format()])->all()),
                    Textarea::make('reason')->label('Motif')->required()->minLength(DepositDesk::MIN_REASON_LENGTH)->maxLength(1000),
                    FileUpload::make('file')->label('Justificatif (constat, devis, photos)')->required()
                        ->disk(PrivateFiles::DISK)->directory(PrivateFiles::UPLOAD_DIRECTORY)->visibility('private')
                        ->acceptedFileTypes(array_keys(PrivateFiles::TYPES))->maxSize(intdiv(PrivateFiles::MAX_BYTES, 1024))
                        ->previewable(false)->downloadable(false)->openable(false),
                ])
                ->modalDescription('Toute retenue est soumise au super admin (D46). Approuvée, elle règle la facture de frais ; la caution n\'entre jamais en chiffre d\'affaires.')
                ->action(function (Contract $record, array $data, Component $livewire) use ($deposit): void {
                    BillingScreens::perform(fn (User $actor) => app(DepositDesk::class)->requestRetention($deposit($record) ?? new Deposit, $data, $actor), 'Retenue soumise au super admin.');
                    $livewire->dispatch('$refresh');
                }),
            Action::make('applyRetention')->label('Appliquer la retenue approuvée')->icon(Heroicon::OutlinedCheckCircle)->color('danger')
                ->visible(fn (Contract $record): bool => self::approvedRetention($deposit($record)) !== null)
                ->requiresConfirmation()
                ->modalDescription(fn (Contract $record): string => 'Retenue approuvée de '
                    .(self::approvedRetention($deposit($record))?->payload['retention_amount'] ?? '').' DT : encaissement « retenue sur caution » imputé sur la facture de frais.')
                ->action(function (Contract $record, Component $livewire) use ($deposit): void {
                    $request = self::approvedRetention($deposit($record));

                    if ($request !== null) {
                        BillingScreens::perform(fn (User $actor) => app(DepositDesk::class)->applyRetention($request, $actor), 'Retenue appliquée.');
                    }

                    $livewire->dispatch('$refresh');
                }),
        ];
    }

    /** Retenue approuvée pas encore appliquée. */
    private static function approvedRetention(?Deposit $deposit): ?ApprovalRequest
    {
        if ($deposit === null) {
            return null;
        }

        $applied = DepositMovement::query()->where('deposit_id', $deposit->id)->whereNotNull('approval_request_id')->pluck('approval_request_id')->all();

        return ApprovalRequest::query()->withoutGlobalScopes()
            ->where('type', ApprovalType::Retention)
            ->where('subject_type', $deposit->getMorphClass())
            ->where('subject_id', $deposit->id)
            ->where('status', ApprovalStatus::Approved)
            ->whereNotIn('id', $applied)
            ->orderBy('id')
            ->first();
    }

    /**
     * @return array<int, string>
     */
    private static function methods(): array
    {
        return PaymentMethod::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }
}
