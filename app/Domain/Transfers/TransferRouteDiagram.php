<?php

declare(strict_types=1);

namespace App\Domain\Transfers;

use App\Models\Agency;
use App\Models\Transfer;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Schéma du trajet d'un transfert (complément « Évolutions du parc », C5b) : les agences
 * actives, plus celles du transfert, placées sur un dessin sans fond de carte ni service
 * extérieur, et le trait de l'agence de départ à l'agence d'arrivée.
 *
 * Place d'une agence, en pour cent entiers du dessin (TODO(Q159)) :
 * - réglée par le super admin dans la fiche agence (diagram_x, diagram_y) ;
 * - sinon, selon sa ville (config aviator.transfers.route_diagram.cities) : la plus au
 *   nord en haut (MIN_Y), la plus au sud en bas (MAX_Y), d'ouest en est de MIN_X à MAX_X,
 *   à l'échelle des seules agences placées ainsi ;
 * - sinon (ville inconnue), sur le bord gauche, l'une sous l'autre, marquée « à placer ».
 */
final class TransferRouteDiagram
{
    public const MIN_X = 20;

    public const MAX_X = 80;

    public const MIN_Y = 10;

    public const MAX_Y = 90;

    public const UNPLACED_X = 5;

    /**
     * @return array{
     *     agencies: list<array{id: int, name: string, x: int, y: int, role: 'from'|'to'|'other', placed: 'manual'|'city'|'none'}>,
     *     route: array{x1: int, y1: int, x2: int, y2: int}|null,
     *     unplaced: bool
     * }
     */
    public function for(Transfer $transfer): array
    {
        $ids = array_filter([$transfer->from_agency_id, $transfer->to_agency_id]);

        $agencies = Agency::query()
            ->where(fn ($query) => $query->where('is_active', true)->orWhereKey($ids))
            ->orderBy('name')
            ->get();

        $places = $this->places($agencies);
        $nodes = [];

        foreach ($agencies as $agency) {
            [$x, $y, $placed] = $places[$agency->id];

            $nodes[] = [
                'id' => $agency->id,
                'name' => $agency->name,
                'x' => $x,
                'y' => $y,
                'role' => match ($agency->id) {
                    $transfer->from_agency_id => 'from',
                    $transfer->to_agency_id => 'to',
                    default => 'other',
                },
                'placed' => $placed,
            ];
        }

        $from = $places[$transfer->from_agency_id] ?? null;
        $to = $places[$transfer->to_agency_id] ?? null;

        return [
            'agencies' => $nodes,
            'route' => $from !== null && $to !== null ? ['x1' => $from[0], 'y1' => $from[1], 'x2' => $to[0], 'y2' => $to[1]] : null,
            'unplaced' => in_array('none', array_column($nodes, 'placed'), true),
        ];
    }

    /**
     * @param  Collection<int, Agency>  $agencies
     * @return array<int, array{0: int, 1: int, 2: 'manual'|'city'|'none'}>
     */
    private function places(Collection $agencies): array
    {
        /** @var array<string, array{latitude: int, longitude: int}> $cities */
        $cities = config('aviator.transfers.route_diagram.cities', []);
        $places = [];
        $byCity = [];
        $unplaced = [];

        foreach ($agencies as $agency) {
            if ($agency->diagram_x !== null && $agency->diagram_y !== null) {
                $places[$agency->id] = [min(100, $agency->diagram_x), min(100, $agency->diagram_y), 'manual'];

                continue;
            }

            $city = $cities[Str::lower(Str::ascii(trim($agency->city)))] ?? null;

            if ($city !== null) {
                $byCity[$agency->id] = $city;
            } else {
                $unplaced[] = $agency->id;
            }
        }

        if ($byCity !== []) {
            $latitudes = array_column($byCity, 'latitude');
            $longitudes = array_column($byCity, 'longitude');
            [$north, $south] = [max($latitudes), min($latitudes)];
            [$west, $east] = [min($longitudes), max($longitudes)];

            foreach ($byCity as $id => $city) {
                $places[$id] = [
                    self::scale($city['longitude'] - $west, $east - $west, self::MIN_X, self::MAX_X),
                    self::scale($north - $city['latitude'], $north - $south, self::MIN_Y, self::MAX_Y),
                    'city',
                ];
            }
        }

        foreach ($unplaced as $index => $id) {
            $places[$id] = [
                self::UNPLACED_X,
                self::MIN_Y + intdiv((self::MAX_Y - self::MIN_Y) * ($index + 1), count($unplaced) + 1),
                'none',
            ];
        }

        return $places;
    }

    /**
     * Ramène une distance (0 à $span) entre $min et $max, arrondie à l'entier le plus proche ;
     * une étendue nulle (une seule ville) donne le milieu.
     */
    private static function scale(int $offset, int $span, int $min, int $max): int
    {
        if ($span <= 0) {
            return intdiv($min + $max, 2);
        }

        return $min + intdiv($offset * ($max - $min) * 2 + $span, 2 * $span);
    }
}
