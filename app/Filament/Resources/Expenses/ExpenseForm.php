<?php

declare(strict_types=1);

namespace App\Filament\Resources\Expenses;

use App\Domain\Expenses\Actions\RecordExpense;
use App\Domain\Expenses\ExpenseAmounts;
use App\Domain\Transfers\TransferCosts;
use App\Enums\ExpenseNature;
use App\Filament\Forms\AmountField;
use App\Filament\Resources\MaintenanceOrders\MaintenanceScreens;
use App\Models\Agency;
use App\Models\Expense;
use App\Models\PaymentMethod;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Support\Files\PrivateFiles;
use App\Support\Money\AmountInput;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use InvalidArgumentException;

/**
 * Formulaire d'une dépense (G-04, E18, D68), partagé par BO-Depenses (« + Dépense »), par
 * l'action « Enregistrer la dépense » d'un document du véhicule (D67) et par « Ajouter un frais »
 * d'un transfert (C5e : véhicule et agence imposés, natures du trajet). Transcription de la
 * pièce : HT, taux, TVA (proposée, modifiable), TTC (contrôlé s'il est saisi). Aucune règle
 * ici : RecordExpense décide.
 */
final class ExpenseForm
{
    /**
     * @return list<Component|Field>
     */
    public static function components(bool $fromDocument = false, bool $fromTransfer = false): array
    {
        $natures = $fromTransfer ? TransferCosts::natures() : ExpenseNature::offered();

        return [
            Select::make('vehicle_id')->label('Véhicule')
                ->hidden($fromTransfer)
                ->options(fn (): array => Vehicle::query()->orderBy('plate_number')->get()->mapWithKeys(fn (Vehicle $vehicle): array => [$vehicle->id => $vehicle->label()])->all())
                ->searchable()->live()->disabled($fromDocument)->dehydrated()
                ->helperText($fromDocument ? 'Véhicule du document.' : 'Vide : frais de l\'agence, sans véhicule.'),
            Select::make('agency_id')->label('Agence')
                ->options(fn (): array => Agency::query()->orderBy('name')->pluck('name', 'id')->all())
                ->required(fn (Get $get): bool => blank($get('vehicle_id')))
                ->visible(fn (Get $get): bool => ! $fromTransfer && blank($get('vehicle_id'))),
            Select::make('nature')->label('Nature')->required()
                ->options(collect($natures)->mapWithKeys(fn (ExpenseNature $nature): array => [$nature->value => $nature->label()])->all())
                ->helperText($fromTransfer
                    ? 'Frais du trajet, au nom de l’agence '.(config('aviator.transfers.costs.charged_to') === 'departure' ? 'de départ' : 'demandeuse').', même si une autre agence ou le convoyeur a payé.'
                    : 'Les loyers de leasing et les mensualités de crédit viennent des échéances de financement.'),
            Select::make('supplier_id')->label('Fournisseur')
                ->options(fn (): array => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable(),
            TextInput::make('document_number')->label('N° de pièce')->maxLength(64),
            DatePicker::make('spent_on')->label('Date de la pièce')->required(),
            AmountField::make('amount_excl_tax')->label('Montant HT')->required()->live(onBlur: true),
            TextInput::make('tax_rate')->label('Taux de TVA de la pièce (%)')->required()->numeric()->minValue(0)->maxValue(100)
                ->live(onBlur: true)->helperText('Recopié de la pièce ; une pièce à plusieurs taux se saisit en une dépense par taux.'),
            AmountField::make('tax_amount')->label('TVA de la pièce (facultatif)')
                ->placeholder(fn (Get $get): string => self::proposal($get, false) ?? 'HT × taux')
                ->helperText('Vide : HT × taux, arrondi au millime.'),
            AmountField::make('amount_incl_tax')->label('TTC de la pièce (facultatif)')
                ->placeholder(fn (Get $get): string => self::proposal($get, true) ?? 'HT + TVA')
                ->helperText('Contrôlé : doit être égal à HT + TVA.'),
            Select::make('payment_method_id')->label('Mode de paiement')
                ->options(fn (): array => PaymentMethod::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            DatePicker::make('charge_month')->label('Mois d\'imputation')->required()
                ->helperText('Un seul mois : le premier jour du mois choisi est retenu.'),
            FileUpload::make('file')->label('Justificatif (facture, quittance)')
                ->disk(PrivateFiles::DISK)
                ->directory(PrivateFiles::UPLOAD_DIRECTORY)
                ->visibility('private')
                ->acceptedFileTypes(array_keys(PrivateFiles::TYPES))
                ->maxSize(intdiv(PrivateFiles::MAX_BYTES, 1024))
                ->previewable(false)->downloadable(false)->openable(false)
                ->columnSpanFull(),
            TextInput::make('description')->label('Libellé')->maxLength(255)->columnSpanFull(),
        ];
    }

    /**
     * Enregistre la dépense saisie ; refus métier affiché, saisie conservée.
     *
     * @param  array<string, mixed>  $data
     */
    public static function record(array $data, ?VehicleDocument $document = null, ?Transfer $transfer = null): Expense
    {
        foreach (['amount_excl_tax', 'tax_amount', 'amount_incl_tax'] as $field) {
            $data[$field] = self::amount($data[$field] ?? null);
        }

        if ($document !== null) {
            $data['vehicle_id'] = $document->vehicle_id;
        }

        /** @var User $actor */
        $actor = auth()->user();

        return MaintenanceScreens::run(fn (): Expense => app(RecordExpense::class)->handle($data, $actor, null, $document, $transfer));
    }

    /**
     * TVA ou TTC proposés d'après le HT et le taux saisis (aide à la saisie seulement).
     */
    private static function proposal(Get $get, bool $includingTax): ?string
    {
        $rate = $get('tax_rate');

        try {
            $excludingTax = AmountInput::parse($get('amount_excl_tax'));
            $tax = AmountInput::parse($get('tax_amount'));
        } catch (InvalidArgumentException) {
            return null;
        }

        if ($excludingTax === null || ! is_numeric($rate)) {
            return null;
        }

        $amounts = ExpenseAmounts::of($excludingTax, (string) $rate, $tax);

        return ($includingTax ? $amounts->includingTax : $amounts->tax)->format();
    }

    private static function amount(mixed $value): ?string
    {
        try {
            return AmountInput::parse($value)?->toDecimalString();
        } catch (InvalidArgumentException) {
            return is_string($value) ? $value : null;
        }
    }
}
