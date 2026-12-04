<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Domain\Billing\Actions\CancelInvoice;
use App\Domain\Billing\Actions\CreateCreditNote;
use App\Domain\Billing\Actions\EditInvoiceDraft;
use App\Domain\Billing\Actions\IssueInvoice;
use App\Domain\Billing\Actions\ManageLineJustifications;
use App\Domain\Billing\Actions\SettleCreditNote;
use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Billing\InvoiceBalance;
use App\Domain\Billing\Payments\PaymentAllocator;
use App\Domain\Billing\Payments\RecordPayment;
use App\Domain\Billing\Payments\RecordReminder;
use App\Enums\FiscalValidationStatus;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\JustificationKind;
use App\Enums\ReminderChannel;
use App\Filament\Billing\BillingScreens;
use App\Filament\Concerns\DocumentHeading;
use App\Filament\Forms\AmountField;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\DamageFile;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\StampDutyRule;
use App\Models\TaxCode;
use App\Models\User;
use App\Support\Files\PrivateFiles;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use App\Support\Ui\StatusPresenter;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Fiche d'une facture et ses actions selon le statut et les droits (RG-13, D54, D56) :
 * brouillon (code fiscal choisi, lignes libres, justificatifs, validation, abandon),
 * validée (émission, annulation sans avoir : Q79), émise (avoir, encaissement, relance),
 * avoir (émission, remboursement ou imputation : E19). Toute décision appartient au
 * domaine ; l'écran ne fait que transmettre la saisie.
 */
class ViewInvoice extends ViewRecord
{
    use DocumentHeading;

    protected static string $resource = InvoiceResource::class;

    public function getTitle(): string|Htmlable
    {
        $invoice = $this->invoice();

        return $invoice->type->label().' '.($invoice->number ?? '(brouillon)');
    }

    public function getSubheading(): string|Htmlable|null
    {
        $invoice = $this->invoice();

        return self::headingLine(StatusPresenter::invoice($invoice), [
            $invoice->customer->displayName(),
            $invoice->contract === null ? null : 'contrat '.$invoice->contract->number,
            'agence de '.($invoice->agency->name ?? '—'),
            $invoice->validated_at === null ? null : 'validée le '.Format::dateTime($invoice->validated_at),
        ]);
    }

    protected function getHeaderActions(): array
    {
        $can = fn (string $ability): bool => auth()->user()?->can($ability, $this->invoice()) ?? false;
        $draft = fn (): bool => $this->invoice()->status === InvoiceStatus::Draft && $can('update');
        $isNote = fn (): bool => $this->invoice()->type === InvoiceType::CreditNote;

        return [
            Action::make('pdf')->label('PDF')->icon(Heroicon::OutlinedDocumentArrowDown)->color('gray')
                ->visible(fn (): bool => $this->invoice()->status !== InvoiceStatus::Draft)
                ->url(fn (): string => route('filament.admin.documents.invoice', ['invoice' => $this->invoice()->id])),

            // --- Brouillon -------------------------------------------------------------------
            Action::make('editLine')->label('Code fiscal et libellé')->icon(Heroicon::OutlinedTag)
                ->visible($draft)
                ->schema([
                    Select::make('line_id')->label('Ligne')->required()->options(fn (): array => $this->lineOptions()),
                    Select::make('tax_code_id')->label('Code fiscal (choisi, jamais déduit du libellé)')->options(fn (): array => self::taxCodes())->searchable(),
                    TextInput::make('label')->label('Nouveau libellé (facultatif)')->maxLength(255),
                ])
                ->modalDescription('Aucun code n\'est proposé pour les frais du retour : choisissez-le selon la nature réelle (référentiel, N2).')
                ->action(function (array $data): void {
                    $values = ['tax_code_id' => $data['tax_code_id'] ?? null];

                    if (filled($data['label'] ?? null)) {
                        $values['label'] = $data['label'];
                    }

                    $this->perform(fn (User $actor) => app(EditInvoiceDraft::class)->updateLine($this->line((int) $data['line_id']), $values, $actor), 'Ligne modifiée.');
                }),
            Action::make('addLine')->label('Ligne libre')->icon(Heroicon::OutlinedPlus)
                ->visible($draft)
                ->schema([
                    TextInput::make('label')->label('Libellé')->required()->maxLength(255),
                    TextInput::make('quantity')->label('Quantité')->required()->default('1'),
                    AmountField::make('unit_amount')->label('Prix unitaire HT')->required(),
                    Select::make('tax_code_id')->label('Code fiscal')->options(fn (): array => self::taxCodes())->searchable(),
                ])
                ->action(function (array $data): void {
                    $this->perform(fn (User $actor) => app(EditInvoiceDraft::class)->addFreeLine($this->invoice(), $data, $actor), 'Ligne ajoutée.');
                }),
            Action::make('removeLine')->label('Retirer une ligne libre')->icon(Heroicon::OutlinedMinus)->color('gray')
                ->visible(fn (): bool => $draft() && $this->invoice()->lines()->whereNull('source_type')->exists())
                ->schema([
                    Select::make('line_id')->label('Ligne libre')->required()
                        ->options(fn (): array => $this->invoice()->lines()->whereNull('source_type')->pluck('label', 'id')->all()),
                ])
                ->action(function (array $data): void {
                    $this->perform(fn (User $actor) => app(EditInvoiceDraft::class)->removeFreeLine($this->line((int) $data['line_id']), $actor), 'Ligne retirée.');
                }),
            Action::make('justify')->label('Justificatif')->icon(Heroicon::OutlinedPaperClip)->color('gray')
                ->visible($draft)
                ->schema([
                    Select::make('line_id')->label('Ligne')->required()->options(fn (): array => $this->lineOptions()),
                    Radio::make('source')->label('Justificatif')->required()->live()->default('file')
                        ->options(['file' => 'Pièce jointe', 'damage' => 'Dossier de dommage complet du contrat']),
                    Select::make('kind')->label('Nature de la pièce')
                        ->visible(fn (Get $get): bool => $get('source') === 'file')->required(fn (Get $get): bool => $get('source') === 'file')
                        ->options(collect(JustificationKind::cases())->reject(fn (JustificationKind $k): bool => $k === JustificationKind::DamageFile)
                            ->mapWithKeys(fn (JustificationKind $k): array => [$k->value => $k->label()])->all()),
                    FileUpload::make('file')->label('Fichier (PDF, JPEG, PNG, WebP)')
                        ->visible(fn (Get $get): bool => $get('source') === 'file')->required(fn (Get $get): bool => $get('source') === 'file')
                        ->disk(PrivateFiles::DISK)->directory(PrivateFiles::UPLOAD_DIRECTORY)->visibility('private')
                        ->acceptedFileTypes(array_keys(PrivateFiles::TYPES))->maxSize(intdiv(PrivateFiles::MAX_BYTES, 1024))
                        ->previewable(false)->downloadable(false)->openable(false),
                    TextInput::make('description')->label('Description')->maxLength(255)->visible(fn (Get $get): bool => $get('source') === 'file'),
                    Select::make('damage_file_id')->label('Dossier de dommage')
                        ->visible(fn (Get $get): bool => $get('source') === 'damage')->required(fn (Get $get): bool => $get('source') === 'damage')
                        ->options(fn (): array => DamageFile::query()->where('contract_id', $this->invoice()->contract_id)->where('status', DamageFile::COMPLETE)
                            ->get()->mapWithKeys(fn (DamageFile $file): array => [$file->id => "Dossier n° {$file->id}"])->all()),
                ])
                ->modalDescription('Exigé pour une ligne exonérée ou hors champ, et pour toute règle conditionnelle (N2, D55). Il ne change jamais le code fiscal.')
                ->action(function (array $data): void {
                    $this->perform(function (User $actor) use ($data): void {
                        $line = $this->line((int) $data['line_id']);
                        $justifications = app(ManageLineJustifications::class);

                        if ($data['source'] === 'damage') {
                            $justifications->attachDamageFile($line, DamageFile::query()->findOrFail((int) $data['damage_file_id']), $actor);

                            return;
                        }

                        $justifications->attachDocument($line, JustificationKind::from((string) $data['kind']), (string) $data['file'], $data['description'] ?? null, $actor);
                    }, 'Justificatif rattaché.');
                }),
            Action::make('validate')->label('Valider')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->visible($draft)
                ->schema([
                    Toggle::make('exempt')->label('Exonérer le timbre (à la main, règle active, motif et justificatif)')->live(),
                    Select::make('rule_id')->label('Règle d\'exonération')->visible(fn (Get $get): bool => (bool) $get('exempt'))
                        ->options(fn (): array => StampDutyRule::query()->where('rule_code', '!=', StampDutyRule::STANDARD)->where('is_active', true)
                            ->where('validation_status', '!=', FiscalValidationStatus::PendingDocumentation->value)->pluck('rule_code', 'id')->all()),
                    Textarea::make('reason')->label('Motif')->visible(fn (Get $get): bool => (bool) $get('exempt'))->maxLength(500),
                    FileUpload::make('file')->label('Justificatif de l\'exonération')->visible(fn (Get $get): bool => (bool) $get('exempt'))
                        ->disk(PrivateFiles::DISK)->directory(PrivateFiles::UPLOAD_DIRECTORY)->visibility('private')
                        ->acceptedFileTypes(array_keys(PrivateFiles::TYPES))->maxSize(intdiv(PrivateFiles::MAX_BYTES, 1024))
                        ->previewable(false)->downloadable(false)->openable(false),
                ])
                ->modalDescription('Numéro attribué maintenant (série AVI-), TVA et timbre calculés, client figé. Une facture validée ne se modifie plus.')
                ->action(function (array $data): void {
                    $exemption = (bool) ($data['exempt'] ?? false)
                        ? ['rule_id' => $data['rule_id'] ?? null, 'reason' => $data['reason'] ?? null, 'file' => $data['file'] ?? null]
                        : [];
                    $invoice = BillingScreens::perform(fn (User $actor) => app(ValidateInvoice::class)->handle($this->invoice(), $actor, $exemption), 'Facture validée.');
                    $this->refreshRecord($invoice);
                }),
            Action::make('discard')->label('Abandonner le brouillon')->icon(Heroicon::OutlinedTrash)->color('danger')
                ->visible(fn (): bool => $draft() && $can('delete'))
                ->requiresConfirmation()
                ->modalDescription('Le brouillon et ses lignes sont supprimés ; la période facturée redevient facturable.')
                ->action(function (): void {
                    BillingScreens::perform(fn (User $actor) => app(EditInvoiceDraft::class)->discard($this->invoice(), $actor), 'Brouillon abandonné.');
                    $this->redirect(InvoiceResource::getUrl('index'));
                }),

            // --- Validée, émise ---------------------------------------------------------------
            Action::make('issue')->label('Émettre')->icon(Heroicon::OutlinedPaperAirplane)->color('success')
                ->visible(fn (): bool => $can('issue'))
                ->requiresConfirmation()
                ->modalDescription('Remise au client : le PDF est figé avec son empreinte. Une facture émise se corrige ensuite par un avoir.')
                ->action(function (): void {
                    $this->refreshRecord(BillingScreens::perform(fn (User $actor) => app(IssueInvoice::class)->handle($this->invoice(), $actor), 'Document émis.'));
                }),
            Action::make('cancelInvoice')->label('Annuler sans avoir')->icon(Heroicon::OutlinedXCircle)->color('danger')
                // C39 : le domaine refuse l'annulation d'une facture déjà encaissée (CancelInvoice) : action masquée.
                ->visible(fn (): bool => $this->invoice()->status === InvoiceStatus::Validated && ! $isNote() && $can('cancel')
                    && ! InvoiceBalance::paid($this->invoice())->isPositive())
                ->schema([Textarea::make('reason')->label('Motif (obligatoire)')->required()->minLength(CancelInvoice::MIN_REASON_LENGTH)->maxLength(500)])
                ->modalDescription('Seulement une facture jamais émise (Q79) : le numéro est conservé, la période redevient facturable.')
                ->action(function (array $data): void {
                    $this->refreshRecord(BillingScreens::perform(fn (User $actor) => app(CancelInvoice::class)->handle($this->invoice(), (string) $data['reason'], $actor), 'Facture annulée.'));
                }),
            Action::make('creditNotePage')->label('Créer un avoir')->icon(Heroicon::OutlinedReceiptRefund)->color('gray')
                ->visible(fn (): bool => $this->invoice()->status === InvoiceStatus::Issued && ! $isNote() && $can('creditNote'))
                ->url(fn (): string => InvoiceResource::getUrl('credit', ['record' => $this->invoice()])),
            // Fenêtre précédente, conservée (parcours testé) : suppression à décider (C32).
            Action::make('creditNote')->label('Avoir rapide')->icon(Heroicon::OutlinedReceiptRefund)->color('gray')
                ->visible(fn (): bool => $this->invoice()->status === InvoiceStatus::Issued && ! $isNote() && $can('creditNote'))
                ->schema(fn (): array => [
                    Radio::make('scope')->label('Avoir')->required()->live()->default('total')
                        ->options(['total' => 'Total (tout le reste de la facture)', 'partial' => 'Partiel (montants HT par ligne)']),
                    ...$this->invoice()->lines()->get()->map(fn (InvoiceLine $line) => AmountField::make("line_{$line->id}")
                        ->label("{$line->label} (HT, au plus {$line->total_excl_tax_amount->format()})")
                        ->visible(fn (Get $get): bool => $get('scope') === 'partial'))->all(),
                    Textarea::make('reason')->label('Motif (obligatoire)')->required()->minLength(CreateCreditNote::MIN_REASON_LENGTH)->maxLength(500),
                ])
                ->modalDescription('Série AV-, aux taux figés de la facture ; le total des avoirs ne dépasse jamais la facture.')
                ->action(function (array $data): void {
                    $amounts = null;

                    if ($data['scope'] === 'partial') {
                        $amounts = [];

                        foreach ($data as $key => $value) {
                            if (str_starts_with((string) $key, 'line_') && filled($value)) {
                                $amounts[(int) substr((string) $key, 5)] = $value;
                            }
                        }
                    }

                    $note = BillingScreens::perform(fn (User $actor) => app(CreateCreditNote::class)->handle($this->invoice(), $amounts, (string) $data['reason'], $actor), 'Avoir créé.');
                    $this->redirect(InvoiceResource::getUrl('view', ['record' => $note]));
                }),
            Action::make('pay')->label('Encaisser')->icon(Heroicon::OutlinedBanknotes)->color('success')
                ->visible(fn (): bool => InvoiceBalance::canReceive($this->invoice()) && InvoiceBalance::remaining($this->invoice())->isPositive() && $can('view'))
                ->schema(fn (): array => [
                    Select::make('payment_method_id')->label('Mode')->required()->options(fn (): array => self::methods()),
                    AmountField::make('amount')->label('Montant reçu')->required()->default(InvoiceBalance::remaining($this->invoice())->toDecimalString()),
                    TextInput::make('reference')->label('Référence (chèque, virement, autorisation)')->maxLength(64),
                    TextInput::make('bank_name')->label('Banque (chèque, virement)')->maxLength(120),
                ])
                ->modalDescription(fn (): string => 'Reste dû : '.InvoiceBalance::remaining($this->invoice())->format().'. Le montant est imputé sur cette facture ; un excédent reste en acompte du client. Espèces : caisse du jour ouverte.')
                ->action(function (array $data): void {
                    $invoice = $this->invoice();
                    $this->perform(function (User $actor) use ($invoice, $data) {
                        $amount = Money::of(str_replace([' ', ','], ['', '.'], (string) $data['amount']));
                        $remaining = InvoiceBalance::remaining($invoice);

                        return app(RecordPayment::class)->handle([
                            ...$data,
                            'agency_id' => $invoice->agency_id,
                            'customer_id' => $invoice->customer_id,
                            'allocations' => [$invoice->id => ($amount->isGreaterThan($remaining) ? $remaining : $amount)->toDecimalString()],
                        ], $actor);
                    }, 'Encaissement enregistré.');
                }),
            Action::make('allocateDeposit')->label('Imputer un acompte')->icon(Heroicon::OutlinedArrowsRightLeft)->color('gray')
                ->visible(fn (): bool => InvoiceBalance::canReceive($this->invoice()) && InvoiceBalance::remaining($this->invoice())->isPositive()
                    && $this->deposits() !== [] && $can('view'))
                ->schema(fn (): array => [
                    Select::make('payment_id')->label('Acompte')->required()->options(fn (): array => $this->deposits()),
                    AmountField::make('amount')->label('Montant à imputer')->required(),
                ])
                ->modalDescription('Acomptes de la réservation du contrat proposés en premier (D37).')
                ->action(function (array $data): void {
                    $this->perform(fn (User $actor) => app(PaymentAllocator::class)->allocate(
                        Payment::query()->findOrFail((int) $data['payment_id']),
                        [$this->invoice()->id => $data['amount']],
                        $actor,
                    ), 'Acompte imputé.');
                }),
            Action::make('remind')->label('Relance')->icon(Heroicon::OutlinedPhone)->color('gray')
                ->visible(fn (): bool => InvoiceBalance::canReceive($this->invoice()) && InvoiceBalance::remaining($this->invoice())->isPositive() && $can('remind'))
                ->schema([
                    Select::make('channel')->label('Canal')->required()
                        ->options(collect(ReminderChannel::cases())->mapWithKeys(fn (ReminderChannel $c): array => [$c->value => $c->label()])->all()),
                    DateTimePicker::make('reminded_at')->label('Date')->seconds(false),
                    Textarea::make('outcome')->label('Issue')->maxLength(2000),
                ])
                ->action(function (array $data): void {
                    $this->perform(fn (User $actor) => app(RecordReminder::class)->handle($this->invoice(), $data, $actor), 'Relance enregistrée.');
                }),

            // --- Avoir : règlement (E19) -------------------------------------------------------
            Action::make('refund')->label('Rembourser')->icon(Heroicon::OutlinedBanknotes)->color('warning')
                ->visible(fn (): bool => $isNote() && $this->invoice()->status !== InvoiceStatus::Draft
                    && SettleCreditNote::remaining($this->invoice())->isPositive() && $can('settle'))
                ->schema(fn (): array => [
                    Select::make('payment_method_id')->label('Mode')->required()->options(fn (): array => self::methods()),
                    AmountField::make('amount')->label('Montant remboursé')->required()->default(SettleCreditNote::remaining($this->invoice())->toDecimalString()),
                    TextInput::make('reference')->label('Référence')->maxLength(64),
                ])
                ->action(function (array $data): void {
                    $this->perform(fn (User $actor) => app(SettleCreditNote::class)->refund(
                        $this->invoice(), $data['amount'], PaymentMethod::query()->findOrFail((int) $data['payment_method_id']), $data['reference'] ?? null, $actor,
                    ), 'Remboursement enregistré.');
                }),
            Action::make('allocateCreditNote')->label('Imputer sur une facture')->icon(Heroicon::OutlinedArrowsRightLeft)->color('gray')
                ->visible(fn (): bool => $isNote() && $this->invoice()->status !== InvoiceStatus::Draft
                    && SettleCreditNote::remaining($this->invoice())->isPositive() && $can('settle'))
                ->schema(fn (): array => [
                    Select::make('invoice_id')->label('Facture du client')->required()->options(fn (): array => $this->openInvoices()),
                    AmountField::make('amount')->label('Montant imputé')->required(),
                ])
                ->action(function (array $data): void {
                    $this->perform(fn (User $actor) => app(SettleCreditNote::class)->allocate(
                        $this->invoice(), Invoice::query()->findOrFail((int) $data['invoice_id']), $data['amount'], $actor,
                    ), 'Avoir imputé.');
                }),
        ];
    }

    private function invoice(): Invoice
    {
        /** @var Invoice $record */
        $record = $this->record;

        return $record;
    }

    private function line(int $id): InvoiceLine
    {
        return InvoiceLine::query()->where('invoice_id', $this->invoice()->id)->findOrFail($id);
    }

    /**
     * @return array<int, string>
     */
    private function lineOptions(): array
    {
        return $this->invoice()->lines()->with('taxCode')->get()
            ->mapWithKeys(fn (InvoiceLine $line): array => [$line->id => $line->label.' ('.($line->tax_code_id === null ? 'code à choisir' : $line->taxCode->label).')'])->all();
    }

    /**
     * @return array<int, string>
     */
    private static function taxCodes(): array
    {
        // C38 : libellé français du référentiel ; le code interne reste en base et dans les journaux.
        return TaxCode::query()->orderBy('label')->get()->mapWithKeys(fn (TaxCode $code): array => [$code->id => $code->label])->all();
    }

    /**
     * Modes actifs proposés à la saisie (le mode système « retenue sur caution » est inactif).
     *
     * @return array<int, string>
     */
    private static function methods(): array
    {
        return PaymentMethod::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    private function deposits(): array
    {
        return collect(app(PaymentAllocator::class)->depositsFor($this->invoice()))
            ->mapWithKeys(fn ($payment): array => [$payment->id => 'Acompte du '.$payment->received_at->timezone((string) config('app.timezone'))->format('d/m/Y')
                .' : '.PaymentAllocator::unallocated($payment)->format().' non imputé'])->all();
    }

    /**
     * @return array<int, string>
     */
    private function openInvoices(): array
    {
        /** @var User $actor */
        $actor = auth()->user();

        return collect(app(PaymentAllocator::class)->openInvoices($this->invoice()->customer_id, $actor))
            ->mapWithKeys(fn (Invoice $invoice): array => [$invoice->id => "{$invoice->number} : reste ".InvoiceBalance::remaining($invoice)->format()])->all();
    }

    /**
     * @param  Closure(User): mixed  $write
     */
    private function perform(Closure $write, string $success): void
    {
        BillingScreens::perform($write, $success);
        $this->refreshRecord();
    }

    /**
     * Relit la fiche affichée : la même instance, que la fiche et ses actions partagent
     * (remplacer l'objet laisserait la fiche sur l'ancien état).
     */
    private function refreshRecord(mixed $result = null): void
    {
        $this->invoice()->refresh();
    }
}
