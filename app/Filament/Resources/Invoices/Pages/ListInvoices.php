<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Domain\Billing\LegacyReceivables\LegacyReceivableDesk;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentStatus;
use App\Enums\ReminderChannel;
use App\Filament\Billing\BillingScreens;
use App\Filament\Forms\AmountField;
use App\Filament\Resources\CashSessions\CashSessionResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\LegacyReceivable;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Support\Ui\StatusPresenter;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

/**
 * Factures et avoirs (BO-Factures) : pastilles Toutes · Brouillons · À encaisser ·
 * Impayées > 30 j · Payées · Avoirs. Le menu « Impayés et relances » ouvre cette liste
 * avec le filtre « Impayées ».
 *
 * Sous la liste (pastilles Toutes, À encaisser, Impayées > 30 j) : créances reprises de
 * l'ancien système (phase 10, D100), qui ne sont pas des factures ; encaissement et relance.
 */
class ListInvoices extends ListRecords
{
    protected static string $resource = InvoiceResource::class;

    public function getSubheading(): ?string
    {
        return 'Numérotation unique pour les agences, continue et sans trou · série distincte pour les avoirs (A-07)';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('cashJournal')->label('Journal de caisse')->color('gray')
                ->url(fn (): string => CashSessionResource::getUrl())
                ->visible(fn (): bool => CashSessionResource::canAccess()),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $base = fn (): Builder => InvoiceResource::getEloquentQuery();
        $open = fn (Builder $query): Builder => $query
            ->whereIn('payment_status', [PaymentStatus::Unpaid->value, PaymentStatus::PartiallyPaid->value])
            ->whereIn('status', [InvoiceStatus::Validated->value, InvoiceStatus::Issued->value])
            ->where('type', '!=', InvoiceType::CreditNote->value);
        $limit = CarbonImmutable::now((string) config('app.timezone'))->startOfDay()->subDays(StatusPresenter::OVERDUE_DAYS);
        $overdue = fn (Builder $query): Builder => $open($query)->where(fn (Builder $q): Builder => $q
            ->where(fn (Builder $due): Builder => $due->whereNotNull('due_on')->where('due_on', '<', $limit->toDateString()))
            ->orWhere(fn (Builder $due): Builder => $due->whereNull('due_on')->where('validated_at', '<', $limit->utc())));
        $draft = fn (Builder $query): Builder => $query->where('status', InvoiceStatus::Draft->value);
        $paid = fn (Builder $query): Builder => $query->where('payment_status', PaymentStatus::Paid->value)->where('type', '!=', InvoiceType::CreditNote->value);
        $credit = fn (Builder $query): Builder => $query->where('type', InvoiceType::CreditNote->value);

        return [
            'all' => Tab::make('Toutes')->badge($base()->count()),
            'draft' => Tab::make(InvoiceStatus::Draft->glyph().' Brouillons')->badge($draft($base())->count())->modifyQueryUsing($draft),
            'open' => Tab::make('▣ À encaisser')->badge($open($base())->count())->modifyQueryUsing($open),
            'overdue' => Tab::make('! Impayées > 30 j')->badge($overdue($base())->count())->modifyQueryUsing($overdue),
            'paid' => Tab::make(PaymentStatus::Paid->glyph().' Payées')->badge($paid($base())->count())->modifyQueryUsing($paid),
            'credit' => Tab::make('↺ Avoirs')->badge($credit($base())->count())->modifyQueryUsing($credit),
        ];
    }

    public function getFooter(): ?View
    {
        if (! in_array($this->activeTab, [null, '', 'all', 'open', 'overdue'], true)) {
            return null;
        }

        $rows = app(LegacyReceivableDesk::class)->open();

        return $rows === [] ? null : view('filament.invoices.legacy-receivables', ['rows' => $rows]);
    }

    public function collectLegacyAction(): Action
    {
        $receivable = fn (array $arguments): LegacyReceivable => LegacyReceivable::query()->findOrFail((int) ($arguments['receivable'] ?? 0));

        return Action::make('collectLegacy')->label('Encaisser')->button()->size('sm')->color('success')
            ->modalHeading(fn (array $arguments): string => 'Encaisser la créance reprise '.$receivable($arguments)->legacy_number)
            ->modalDescription(fn (array $arguments): string => 'Reste dû : '.$receivable($arguments)->remaining()->format()
                .'. Facture de l\'ancien système : l\'encaissement figure au journal des encaissements avec ce numéro d\'origine. Espèces : caisse du jour ouverte.')
            ->schema(fn (array $arguments): array => [
                Select::make('payment_method_id')->label('Mode')->required()
                    ->options(fn (): array => PaymentMethod::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                AmountField::make('amount')->label('Montant reçu')->required()->default($receivable($arguments)->remaining()->toDecimalString()),
                TextInput::make('reference')->label('Référence (chèque, virement, autorisation)')->maxLength(64),
                TextInput::make('bank_name')->label('Banque (chèque, virement)')->maxLength(120),
            ])
            ->action(function (array $arguments, array $data) use ($receivable): void {
                $record = $receivable($arguments);
                BillingScreens::perform(fn (User $actor) => app(LegacyReceivableDesk::class)->collect($record, $data, $actor), 'Encaissement enregistré.');
            });
    }

    public function remindLegacyAction(): Action
    {
        $receivable = fn (array $arguments): LegacyReceivable => LegacyReceivable::query()->findOrFail((int) ($arguments['receivable'] ?? 0));

        return Action::make('remindLegacy')->label('Relance')->button()->size('sm')->color('gray')
            ->modalHeading(fn (array $arguments): string => 'Relance de la créance reprise '.$receivable($arguments)->legacy_number)
            ->schema([
                Select::make('channel')->label('Canal')->required()
                    ->options(collect(ReminderChannel::cases())->mapWithKeys(fn (ReminderChannel $c): array => [$c->value => $c->label()])->all()),
                DateTimePicker::make('reminded_at')->label('Date')->seconds(false),
                Textarea::make('outcome')->label('Issue')->maxLength(2000),
            ])
            ->action(function (array $arguments, array $data) use ($receivable): void {
                $record = $receivable($arguments);
                BillingScreens::perform(fn (User $actor) => app(LegacyReceivableDesk::class)->remind($record, $data, $actor), 'Relance enregistrée.');
            });
    }
}
