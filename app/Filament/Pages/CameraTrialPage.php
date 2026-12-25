<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Rental\PhotoComparison;
use App\Enums\InspectionType;
use App\Models\Contract;
use App\Models\User;
use App\Models\Vehicle;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Essai du calque au retour sur une tablette des agences (complément « Évolutions du parc »,
 * lot C2a, risque du §4 du plan) : la caméra s'ouvre dans la page, la photo du départ du même
 * angle en transparence, puis la photo prise s'affiche à côté de celle du départ. Le repli
 * (photo du départ au-dessus du bouton, appareil photo du système) s'essaie sur la même page.
 *
 * **Rien n'est enregistré** : la photo prise reste dans le navigateur. Page hors menu
 * (docs/ui/03-navigation.md), ouverte par son adresse ; mêmes droits que les contrats, photos
 * du départ servies par le contrôleur privé (policy du contrat).
 */
class CameraTrialPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCamera;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'parc/essai-appareil-photo';

    protected static ?string $title = 'Essai de l’appareil photo';

    protected string $view = 'filament.pages.camera-trial';

    public int|string|null $vehicleId = null;

    public ?string $angle = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Contract::class) ?? false;
    }

    public function getSubheading(): ?string
    {
        return 'Calque de la photo du départ dans le viseur · rien n’est enregistré';
    }

    /**
     * Véhicules de la portée de l'utilisateur (AgencyScope) qui ont des photos de départ.
     *
     * @return array<int, string>
     */
    public function vehicles(): array
    {
        return Vehicle::query()
            ->whereIn('id', Contract::query()->whereHas('inspections', fn ($query) => $query->where('type', InspectionType::Departure->value)->whereHas('photos'))->select('vehicle_id'))
            ->orderBy('plate_number')->get()
            ->mapWithKeys(fn (Vehicle $vehicle): array => [$vehicle->id => $vehicle->label()])
            ->all();
    }

    /**
     * Dernier contrat du véhicule avec des photos de départ, visible par l'utilisateur.
     */
    public function contract(): ?Contract
    {
        $actor = auth()->user();

        if (! is_numeric($this->vehicleId) || ! $actor instanceof User) {
            return null;
        }

        $contract = Contract::query()->where('vehicle_id', (int) $this->vehicleId)
            ->whereHas('inspections', fn ($query) => $query->where('type', InspectionType::Departure->value)->whereHas('photos'))
            ->latest('id')->first();

        return $contract !== null && $actor->can('view', $contract) ? $contract : null;
    }

    /**
     * Photo du départ par angle (première de chaque angle), pour le calque.
     *
     * @return array<string, string> angle => adresse de la photo
     */
    public function departurePhotos(): array
    {
        $contract = $this->contract();

        if ($contract === null) {
            return [];
        }

        $photos = [];

        foreach (app(PhotoComparison::class)->for($contract) as $row) {
            if ($row['departure'] !== []) {
                $photos[$row['angle']] = route('filament.admin.private-files.inspection-photo', ['photo' => $row['departure'][0]->id]);
            }
        }

        return $photos;
    }

    public function updatedVehicleId(): void
    {
        $this->angle = array_key_first($this->departurePhotos());
    }

    public function overlayUrl(): ?string
    {
        return $this->departurePhotos()[$this->angle ?? ''] ?? null;
    }
}
