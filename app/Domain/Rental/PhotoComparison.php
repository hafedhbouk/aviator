<?php

declare(strict_types=1);

namespace App\Domain\Rental;

use App\Enums\InspectionType;
use App\Models\Contract;
use App\Models\Inspection;
use App\Models\InspectionPhoto;
use App\Settings\FleetSettings;

/**
 * Photos du départ et du retour d'un contrat, rangées par angle pour être vues côte à côte
 * (avenant « Évolutions du parc », lot E4, D141) : angles dans l'ordre du réglage
 * `fleet.photo_angles`, puis les angles retirés de la liste depuis, puis les photos « non
 * classées » (sans angle, dont les photos antérieures au lot). Lecture seule.
 */
final class PhotoComparison
{
    public const UNCLASSIFIED = 'Non classées';

    public function __construct(private readonly FleetSettings $settings) {}

    /**
     * @return list<array{angle: string, departure: list<InspectionPhoto>, return: list<InspectionPhoto>}>
     */
    public function for(Contract $contract): array
    {
        $photos = [
            'departure' => $this->photos($contract, InspectionType::Departure),
            'return' => $this->photos($contract, InspectionType::Return),
        ];

        $angles = $this->settings->photo_angles;
        foreach ([...$photos['departure'], ...$photos['return']] as $photo) {
            if ($photo->angle !== null && ! in_array($photo->angle, $angles, true)) {
                $angles[] = $photo->angle;
            }
        }
        $angles[] = self::UNCLASSIFIED;

        $rows = [];
        foreach ($angles as $angle) {
            $pick = fn (array $list): array => array_values(array_filter($list, fn (InspectionPhoto $photo): bool => ($photo->angle ?? self::UNCLASSIFIED) === $angle));
            $row = ['angle' => $angle, 'departure' => $pick($photos['departure']), 'return' => $pick($photos['return'])];

            if ($row['departure'] !== [] || $row['return'] !== []) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @return list<InspectionPhoto>
     */
    private function photos(Contract $contract, InspectionType $type): array
    {
        $inspection = Inspection::query()->where('contract_id', $contract->id)->where('type', $type->value)->with('photos')->first();

        return $inspection === null ? [] : $inspection->photos->values()->all();
    }
}
