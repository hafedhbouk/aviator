<?php

namespace App\Filament\Resources\Invoices\Schemas;

use App\Domain\Billing\Actions\SettleCreditNote;
use App\Domain\Billing\Documents\InvoiceDocuments;
use App\Domain\Billing\InvoiceBalance;
use App\Domain\Billing\Payments\RecordReminder;
use App\Enums\ElectronicInvoiceStatus;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\CreditNoteSettlement;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\InvoiceLineJustification;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentReminder;
use App\Support\Money\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * Fiche d'une facture ou d'un avoir, en lecture : tout vient du document enregistré
 * (lignes, taxes, totaux), les mêmes montants que le PDF (E-10). Au brouillon, la TVA et
 * le timbre ne sont pas encore calculés : ils le sont à la validation.
 */
class InvoiceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $at = fn ($state): string => $state?->timezone((string) config('app.timezone'))->format('d/m/Y H:i') ?? '—';
        $money = fn (?Money $state): string => $state?->format() ?? '—';
        $validated = fn (Invoice $record): bool => $record->status !== InvoiceStatus::Draft;

        // BO-Facture-Detail : aperçu du document à gauche, cartes de règlement à droite.
        return $schema
            ->components([View::make('filament.invoices.locked')->columnSpanFull(), Grid::make(['default' => 1, 'xl' => 3])->columnSpanFull()->schema([
                View::make('filament.invoices.preview')->columnSpan(['default' => 1, 'xl' => 2]),
                Group::make([
                    Section::make('Document')->columnSpanFull()->inlineLabel()->collapsed()->schema([
                        TextEntry::make('number')->label('Numéro')->placeholder('Brouillon : numéro attribué à la validation'),
                        TextEntry::make('type')->label('Type')->formatStateUsing(fn (InvoiceType $state): string => $state->label()),
                        TextEntry::make('status')->label('Statut')->badge()
                            ->formatStateUsing(fn (InvoiceStatus $state): string => $state->label())
                            ->color(fn (InvoiceStatus $state): string => $state->color()),
                        TextEntry::make('payment_status')->label('Paiement')->badge()
                            ->formatStateUsing(fn (PaymentStatus $state): string => $state->label())
                            ->color(fn (PaymentStatus $state): string => $state->color())
                            ->visible(fn (Invoice $record): bool => $record->type !== InvoiceType::CreditNote),
                        TextEntry::make('customer_name')->label('Client')->state(fn (Invoice $record): string => $record->customer->displayName()),
                        TextEntry::make('agency.name')->label('Agence émettrice'),
                        TextEntry::make('contract.number')->label('Contrat')->placeholder('—')
                            ->url(fn (Invoice $record): ?string => $record->contract_id === null ? null : ContractResource::getUrl('view', ['record' => $record->contract_id])),
                        TextEntry::make('creditedInvoice.number')->label('Facture initiale')
                            ->visible(fn (Invoice $record): bool => $record->credited_invoice_id !== null)
                            ->url(fn (Invoice $record): ?string => $record->credited_invoice_id === null ? null : InvoiceResource::getUrl('view', ['record' => $record->credited_invoice_id])),
                        TextEntry::make('period')->label('Période facturée')
                            ->visible(fn (Invoice $record): bool => $record->period_start !== null)
                            ->state(fn (Invoice $record): string => $at($record->period_start).' → '.$at($record->period_end)),
                        TextEntry::make('validated_at')->label('Validée le')->formatStateUsing($at)->placeholder('—'),
                        TextEntry::make('issued_at')->label('Émise le')->formatStateUsing($at)->placeholder('—'),
                        TextEntry::make('due_on')->label('Échéance')->formatStateUsing(fn ($state): string => $state?->format('d/m/Y') ?? '—')->placeholder('—')
                            ->visible(fn (Invoice $record): bool => $record->type !== InvoiceType::CreditNote),
                        TextEntry::make('credit_reason')->label('Motif de l\'avoir')->visible(fn (Invoice $record): bool => $record->credit_reason !== null)->columnSpanFull(),
                        TextEntry::make('cancellation_reason')->label('Motif d\'annulation')->visible(fn (Invoice $record): bool => $record->cancellation_reason !== null)->columnSpanFull(),
                        TextEntry::make('electronic_status')->label('Facturation électronique')
                            ->formatStateUsing(fn (ElectronicInvoiceStatus $state): string => $state->label()),
                    ]),
                    Section::make('Codes fiscaux et justificatifs')->columnSpanFull()->collapsed()->schema([
                        TextEntry::make('lines_list')->label('Lignes')->hiddenLabel()->listWithLineBreaks()->bulleted()
                            ->state(fn (Invoice $record): array => $record->lines()->with(['taxCode', 'justifications'])->get()
                                ->map(fn (InvoiceLine $line): string => self::line($line))->all())
                            ->placeholder('Aucune ligne'),
                    ]),
                    Section::make('Règlement')->columnSpanFull()->inlineLabel()->schema([
                        TextEntry::make('bases')->label('Bases par taux')->listWithLineBreaks()->visible($validated)
                            ->state(fn (Invoice $record): array => array_map(
                                fn (array $rate): string => "{$rate['label']} : base {$rate['base']->format()}".($rate['tax']->isZero() ? '' : ", taxe {$rate['tax']->format()}"),
                                app(InvoiceDocuments::class)->rates($record),
                            )),
                        TextEntry::make('total_excl_tax_amount')->label('Total HT')->formatStateUsing($money),
                        TextEntry::make('total_tax_amount')->label('Total TVA')->formatStateUsing($money)->visible($validated),
                        TextEntry::make('total_incl_tax_amount')->label('Total TTC')->formatStateUsing($money)->visible($validated),
                        TextEntry::make('stamp')->label('Timbre fiscal')->visible($validated)
                            ->state(fn (Invoice $record): string => $record->stamp_exemption_rule_id !== null
                                ? 'Exonéré — '.$record->stamp_exemption_reason
                                : $record->stamp_duty_amount->format()),
                        TextEntry::make('total_due_amount')->label(fn (Invoice $record): string => $record->type === InvoiceType::CreditNote ? 'Total de l\'avoir' : 'Net à payer')
                            ->formatStateUsing($money)->weight('bold')->visible($validated),
                        TextEntry::make('remaining')->label('Reste dû')
                            ->visible(fn (Invoice $record): bool => InvoiceBalance::canReceive($record))
                            ->state(fn (Invoice $record): string => InvoiceBalance::remaining($record)->format()),
                        TextEntry::make('settlement')->label('Reste à rembourser ou imputer')
                            ->visible(fn (Invoice $record): bool => $record->type === InvoiceType::CreditNote && $record->status !== InvoiceStatus::Draft)
                            ->state(fn (Invoice $record): string => SettleCreditNote::remaining($record)->format()),
                        TextEntry::make('draft_notice')->label('Avertissement')->hiddenLabel()->inlineLabel(false)->columnSpanFull()
                            ->visible(fn (Invoice $record): bool => $record->status === InvoiceStatus::Draft)
                            ->state('Total HT provisoire : la TVA, le timbre et le numéro sont attribués à la validation.'),
                    ]),
                    Section::make('Encaissements (E-06)')->columnSpanFull()->schema([
                        TextEntry::make('settlements_list')->label('Règlements')->hiddenLabel()->listWithLineBreaks()->bulleted()->placeholder('Aucun règlement')
                            ->state(fn (Invoice $record): array => self::settlements($record)),
                    ])->visible(fn (Invoice $record): bool => $record->status !== InvoiceStatus::Draft),
                    Section::make('Avoirs')->columnSpanFull()->schema([
                        TextEntry::make('credit_notes_list')->label('Avoirs')->hiddenLabel()->listWithLineBreaks()->bulleted()->placeholder('Aucun avoir')
                            ->state(fn (Invoice $record): array => $record->creditNotes()->whereNotNull('number')->get()
                                ->map(fn (Invoice $note): string => "{$note->number} : {$note->total_due_amount->format()} — {$note->credit_reason}")->all()),
                    ])->visible(fn (Invoice $record): bool => $record->type !== InvoiceType::CreditNote && $record->status !== InvoiceStatus::Draft),
                    Section::make('Relances (E-08)')->columnSpanFull()->schema([
                        TextEntry::make('reminders_list')->label('Relances')->hiddenLabel()->listWithLineBreaks()->bulleted()->placeholder('Aucune relance')
                            ->state(fn (Invoice $record): array => app(RecordReminder::class)->history($record)
                                ->map(fn (PaymentReminder $reminder): string => $at($reminder->reminded_at).' — '.$reminder->channel->label()
                                    .($reminder->outcome === null ? '' : ' : '.$reminder->outcome).' ('.($reminder->author->name ?? '—').')')->all()),
                    ])->visible(fn (Invoice $record): bool => InvoiceBalance::canReceive($record)),
                ])->columnSpan(1),
            ])]);
    }

    private static function line(InvoiceLine $line): string
    {
        $quantity = str_replace('.', ',', rtrim(rtrim($line->quantity, '0'), '.'));
        $text = "{$line->label} — ".($line->tax_code_id === null ? 'code fiscal à choisir' : $line->taxCode->label)
            ." — {$quantity} × {$line->unit_amount_excl_tax->format()}";

        if (! $line->discount_amount->isZero()) {
            $text .= " − remise {$line->discount_amount->format()}";
        }

        $text .= " = {$line->total_excl_tax_amount->format()} HT";

        if ($line->justifications->isNotEmpty()) {
            $text .= ' — justificatif : '.$line->justifications->map(fn (InvoiceLineJustification $j): string => $j->kind->label())->implode(', ');
        }

        return $text;
    }

    /**
     * @return list<string>
     */
    private static function settlements(Invoice $record): array
    {
        $timezone = (string) config('app.timezone');

        if ($record->type === InvoiceType::CreditNote) {
            return CreditNoteSettlement::query()->where('credit_note_id', $record->id)->get()
                ->map(fn (CreditNoteSettlement $s): string => $s->settled_on->format('d/m/Y').' — '
                    .($s->kind === CreditNoteSettlement::REFUND ? 'remboursé' : 'imputé sur '.Invoice::query()->withoutGlobalScopes()->whereKey($s->invoice_id)->value('number'))
                    .' : '.$s->amount->format())->values()->all();
        }

        $payments = PaymentAllocation::query()->where('invoice_id', $record->id)->get()
            ->map(function (PaymentAllocation $allocation) use ($timezone): string {
                $payment = Payment::query()->withoutGlobalScopes()->with('paymentMethod')->findOrFail($allocation->payment_id);

                return $payment->received_at->timezone($timezone)->format('d/m/Y').' — '.$payment->paymentMethod->name
                    .' : '.$allocation->amount->format().($payment->isCancelled() ? ' (encaissement annulé)' : '');
            });

        $credits = CreditNoteSettlement::query()->where('invoice_id', $record->id)->where('kind', CreditNoteSettlement::ALLOCATION)->get()
            ->map(fn (CreditNoteSettlement $s): string => $s->settled_on->format('d/m/Y').' — avoir '
                .Invoice::query()->withoutGlobalScopes()->whereKey($s->credit_note_id)->value('number').' : '.$s->amount->format());

        return [...$payments->values()->all(), ...$credits->values()->all()];
    }
}
