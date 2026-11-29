<?php

namespace App\Filament\Resources\Invoices\Tables;

use App\Domain\Billing\InvoiceBalance;
use App\Domain\Billing\Payments\UnpaidInvoices;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentStatus;
use App\Models\Agency;
use App\Models\Invoice;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Liste des factures et avoirs des agences de l'utilisateur (RG-13) : numéro, client
 * (nom seulement, D13), montants, reste dû et ancienneté des impayés (E-07). Aucune
 * suppression, aucun export (phase 8).
 */
class InvoicesTable
{
    public static function configure(Table $table): Table
    {
        $date = fn ($state): string => $state?->timezone((string) config('app.timezone'))->format('d/m/Y') ?? '—';
        $money = fn (?Money $state): string => $state?->format() ?? '—';

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['customer', 'agency']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Numéro')->placeholder('Brouillon')->searchable()->sortable(),
                TextColumn::make('type')->label('Type')->formatStateUsing(fn (InvoiceType $state): string => $state->label()),
                TextColumn::make('customer_name')->label('Client')->state(fn (Invoice $record): string => $record->customer->displayName()),
                TextColumn::make('validated_at')->label('Date')->formatStateUsing($date)->sortable(),
                TextColumn::make('total_due_amount')->label('Net à payer')->formatStateUsing($money),
                TextColumn::make('remaining')->label('Reste dû')
                    ->state(fn (Invoice $record): string => InvoiceBalance::canReceive($record) ? InvoiceBalance::remaining($record)->format() : '—'),
                TextColumn::make('overdue')->label('Ancienneté')
                    ->state(fn (Invoice $record): string => self::age($record)),
                TextColumn::make('status')->label('Statut')->badge()
                    ->formatStateUsing(fn (InvoiceStatus $state): string => $state->label())
                    ->color(fn (InvoiceStatus $state): string => $state->color()),
                TextColumn::make('payment_status')->label('Paiement')->badge()
                    ->formatStateUsing(fn (PaymentStatus $state): string => $state->label())
                    ->color(fn (PaymentStatus $state): string => $state->color()),
                TextColumn::make('agency.name')->label('Agence'),
            ])
            ->filters([
                Filter::make('unpaid')->label('Impayées (reste dû)')
                    ->query(fn (Builder $query): Builder => $query
                        ->whereIn('payment_status', [PaymentStatus::Unpaid, PaymentStatus::PartiallyPaid])
                        ->whereIn('status', [InvoiceStatus::Validated, InvoiceStatus::Issued])
                        ->where('type', '!=', InvoiceType::CreditNote)),
                SelectFilter::make('type')->label('Type')
                    ->options(collect(InvoiceType::cases())->mapWithKeys(fn (InvoiceType $t): array => [$t->value => $t->label()])->all()),
                SelectFilter::make('status')->label('Statut')
                    ->options(collect(InvoiceStatus::cases())->mapWithKeys(fn (InvoiceStatus $s): array => [$s->value => $s->label()])->all()),
                SelectFilter::make('payment_status')->label('Paiement')
                    ->options(collect(PaymentStatus::cases())->mapWithKeys(fn (PaymentStatus $s): array => [$s->value => $s->label()])->all()),
                SelectFilter::make('agency_id')->label('Agence')
                    ->options(fn (): array => Agency::query()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([]);
    }

    /** Ancienneté d'un impayé (E-07) : tranche depuis l'échéance. */
    private static function age(Invoice $record): string
    {
        if (! InvoiceBalance::canReceive($record) || ! InvoiceBalance::remaining($record)->isPositive()) {
            return '—';
        }

        $timezone = (string) config('app.timezone');
        $due = $record->due_on ?? $record->validated_at?->timezone($timezone)->startOfDay();

        if ($due === null) {
            return '—';
        }

        return UnpaidInvoices::bucket((int) $due->startOfDay()->diffInDays(CarbonImmutable::now()->timezone($timezone)->startOfDay(), false));
    }
}
