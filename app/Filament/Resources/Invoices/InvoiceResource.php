<?php

namespace App\Filament\Resources\Invoices;

use App\Filament\Concerns\FrenchTitles;
use App\Filament\Resources\Invoices\Pages\CreditInvoice;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Invoices\Schemas\InvoiceInfolist;
use App\Filament\Resources\Invoices\Tables\InvoicesTable;
use App\Models\Invoice;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Factures, factures complémentaires et avoirs (module E) : chaque profil voit ceux des
 * agences où il agit (RG-13, BelongsToAgency, InvoicePolicy). Aucune création ici : un
 * brouillon naît depuis le contrat ; aucune suppression d'un document numéroté. Toute
 * écriture passe par App\Domain\Billing.
 */
class InvoiceResource extends Resource
{
    use FrenchTitles;

    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyDollar;

    protected static string|UnitEnum|null $navigationGroup = 'Facturation';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'facture';

    protected static ?string $pluralModelLabel = 'factures et avoirs';

    protected static ?string $navigationLabel = 'Factures et avoirs';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $slug = 'facturation/factures';

    protected static bool $isGloballySearchable = false;

    public static function infolist(Schema $schema): Schema
    {
        return InvoiceInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return InvoicesTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvoices::route('/'),
            'view' => ViewInvoice::route('/{record}'),
            'credit' => CreditInvoice::route('/{record}/avoir'),
        ];
    }
}
