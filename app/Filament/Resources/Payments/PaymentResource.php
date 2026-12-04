<?php

namespace App\Filament\Resources\Payments;

use App\Domain\Billing\InvoiceBalance;
use App\Domain\Billing\Payments\CancelPayment;
use App\Domain\Billing\Payments\PaymentAllocator;
use App\Filament\Billing\BillingScreens;
use App\Filament\Concerns\FrenchTitles;
use App\Filament\Forms\AmountField;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Tables\StatusColumn;
use App\Models\Agency;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Ui\PresentsStatus;
use App\Support\Ui\StatusDisplay;
use App\Support\Ui\Tone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Encaissements des agences de l'utilisateur (E-06, RG-13) : reçu, imputation d'un acompte
 * sur une facture du client (Q81), annulation motivée (RG-11). Un encaissement se saisit
 * depuis la facture ou la réservation (acompte, D37) ; aucune suppression.
 */
class PaymentResource extends Resource
{
    use FrenchTitles;

    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Facturation';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'encaissement';

    protected static ?string $pluralModelLabel = 'encaissements';

    protected static ?string $navigationLabel = 'Encaissements';

    protected static ?string $slug = 'facturation/encaissements';

    protected static bool $isGloballySearchable = false;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $at = fn ($state): string => $state?->timezone((string) config('app.timezone'))->format('d/m/Y H:i') ?? '—';
        $money = fn (?Money $state): string => $state?->format() ?? '—';

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['customer', 'agency', 'paymentMethod']))
            ->defaultSort('received_at', 'desc')
            ->columns([
                TextColumn::make('received_at')->label('Reçu le')->formatStateUsing($at)->sortable(),
                TextColumn::make('customer_name')->label('Client')->state(fn (Payment $record): string => $record->customer->displayName()),
                TextColumn::make('paymentMethod.name')->label('Mode'),
                TextColumn::make('amount')->label('Montant')->formatStateUsing($money),
                TextColumn::make('unallocated')->label('Acompte non imputé')
                    ->state(fn (Payment $record): string => PaymentAllocator::unallocated($record)->format()),
                TextColumn::make('reference')->label('Référence')->placeholder('—'),
                StatusColumn::make('status', 'Statut', fn (Payment $record): PresentsStatus => $record->status === Payment::CANCELLED
                    ? new StatusDisplay('Annulé', '×', Tone::Danger)
                    : new StatusDisplay('Enregistré', '●', Tone::Success)),
                TextColumn::make('agency.name')->label('Agence'),
            ])
            ->filters([
                Filter::make('deposits')->label('Acomptes non imputés')
                    ->query(fn (Builder $query): Builder => $query->where('status', Payment::RECORDED)->whereColumn('allocated_amount', '<', 'amount')),
                SelectFilter::make('agency_id')->label('Agence')
                    ->options(fn (): array => Agency::query()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                Action::make('receipt')->label('Reçu')->icon(Heroicon::OutlinedDocumentArrowDown)->color('gray')
                    ->url(fn (Payment $record): string => route('filament.admin.documents.payment', ['payment' => $record->id])),
                Action::make('allocate')->label('Imputer')->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->visible(fn (Payment $record): bool => PaymentAllocator::unallocated($record)->isPositive() && (auth()->user()?->can('allocate', $record) ?? false))
                    ->schema(fn (Payment $record): array => [
                        Select::make('invoice_id')->label('Facture du client (la plus ancienne d\'abord)')->required()
                            ->options(fn (): array => self::openInvoices($record)),
                        AmountField::make('amount')->label('Montant')->required()->default(PaymentAllocator::unallocated($record)->toDecimalString()),
                    ])
                    ->action(function (Payment $record, array $data): void {
                        BillingScreens::perform(fn (User $actor) => app(PaymentAllocator::class)->allocate($record, [(int) $data['invoice_id'] => $data['amount']], $actor), 'Acompte imputé.');
                    }),
                Action::make('cancel')->label('Annuler')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (Payment $record): bool => auth()->user()?->can('cancel', $record) ?? false)
                    ->schema([Textarea::make('reason')->label('Motif (obligatoire)')->required()->minLength(CancelPayment::MIN_REASON_LENGTH)->maxLength(500)])
                    ->modalDescription('L\'encaissement est conservé, annulé ; ses imputations ne comptent plus.')
                    ->action(function (Payment $record, array $data): void {
                        BillingScreens::perform(fn (User $actor) => app(CancelPayment::class)->handle($record, (string) $data['reason'], $actor), 'Encaissement annulé.');
                    }),
            ])
            ->toolbarActions([]);
    }

    /**
     * @return array<int, string>
     */
    private static function openInvoices(Payment $payment): array
    {
        /** @var User $actor */
        $actor = auth()->user();

        return collect(app(PaymentAllocator::class)->openInvoices($payment->customer_id, $actor))
            ->mapWithKeys(fn (Invoice $invoice): array => [$invoice->id => "{$invoice->number} : reste ".InvoiceBalance::remaining($invoice)->format()])->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayments::route('/'),
        ];
    }
}
