<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentStatus;
use App\Filament\Resources\CashSessions\CashSessionResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Support\Ui\StatusPresenter;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/**
 * Factures et avoirs (BO-Factures) : pastilles Toutes · Brouillons · À encaisser ·
 * Impayées > 30 j · Payées · Avoirs. Le menu « Impayés et relances » ouvre cette liste
 * avec le filtre « Impayées ».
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
}
