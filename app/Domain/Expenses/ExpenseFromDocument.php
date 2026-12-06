<?php

declare(strict_types=1);

namespace App\Domain\Expenses;

use App\Enums\ExpenseNature;
use App\Enums\VehicleDocumentType;
use App\Models\Expense;
use App\Models\VehicleDocument;
use Carbon\CarbonImmutable;

/**
 * Dépense proposée depuis un document du véhicule (D67) : nature, fournisseur, référence,
 * date et montant repris du document, à compléter avec la pièce (taux de TVA, TVA). Le
 * montant du document reste informatif : seule la dépense enregistrée compte (RG-17).
 */
final class ExpenseFromDocument
{
    public static function nature(VehicleDocumentType $type): ExpenseNature
    {
        return match ($type) {
            VehicleDocumentType::Insurance => ExpenseNature::Insurance,
            VehicleDocumentType::TechnicalInspection => ExpenseNature::TechnicalInspection,
            VehicleDocumentType::RoadTax => ExpenseNature::RoadTax,
            VehicleDocumentType::Registration => ExpenseNature::Other,
        };
    }

    /**
     * Une dépense (enregistrée ou annulée) est-elle déjà liée au document ?
     */
    public static function recorded(VehicleDocument $document): ?Expense
    {
        return Expense::query()->withoutGlobalScopes()->where('vehicle_document_id', $document->id)->first();
    }

    /**
     * @return array<string, mixed> valeurs du formulaire de dépense
     */
    public static function defaults(VehicleDocument $document): array
    {
        $date = $document->valid_from ?? CarbonImmutable::today((string) config('app.timezone'));

        return [
            'vehicle_id' => $document->vehicle_id,
            'nature' => self::nature($document->type)->value,
            'supplier_id' => $document->supplier_id,
            'document_number' => $document->reference,
            'spent_on' => $date->toDateString(),
            'amount_excl_tax' => $document->amount?->toDecimalString(),
            'charge_month' => $date->startOfMonth()->toDateString(),
        ];
    }
}
