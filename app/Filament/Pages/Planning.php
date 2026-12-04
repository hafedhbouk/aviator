<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Availability\Actions\AssignVehicle;
use App\Domain\Availability\Planning\PlanningEntry;
use App\Domain\Availability\Planning\PlanningProjection;
use App\Domain\Availability\Planning\PlanningQuery;
use App\Enums\ReservationStatus;
use App\Filament\Pages\Today\TodayBoard;
use App\Filament\Pages\Today\TodayMovement;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Resources\Reservations\ReservationScreens;
use App\Models\Agency;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Ui\AgencyColor;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Planning du comptoir (C-02, parcours P2, D35) : tous les profils qui travaillent sur
 * des réservations. Filtres par agence et par catégorie ; les blocs des autres agences
 * restent visibles en « Occupé », sans nom (Q38).
 */
class Planning extends Page
{
    protected string $view = 'filament.pages.planning';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Comptoir';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Planning';

    protected static ?string $title = 'Planning';

    protected static ?string $slug = 'comptoir/planning';

    /** Filtres des listes de la page (chaîne vide = tous). */
    public int|string|null $agencyId = null;

    public int|string|null $categoryId = null;

    /** Incrémenté après une affectation pour recharger la frise. */
    public int $revision = 0;

    /** Smartphone (R-Planning-Mobile) : vue « agenda » ou « vehicles », jour choisi (0 à 6). */
    public string $mobileView = 'agenda';

    public int $dayOffset = 0;

    /**
     * Les 7 jours de l'agenda, à partir d'aujourd'hui (heure de Tunis).
     *
     * @return list<CarbonImmutable>
     */
    public function agendaDays(): array
    {
        $today = CarbonImmutable::now((string) config('app.timezone'))->startOfDay();

        return array_map(fn (int $offset): CarbonImmutable => $today->addDays($offset), range(0, 6));
    }

    /**
     * Mouvements du jour choisi (départs et retours), lus comme l'écran « Aujourd'hui ».
     *
     * @return list<TodayMovement>
     */
    public function agenda(): array
    {
        /** @var User $user */
        $user = auth()->user();
        $board = new TodayBoard($user, $this->agendaDays()[max(0, min(6, $this->dayOffset))]);
        $movements = [...$board->departures(), ...$board->returns()];
        usort($movements, fn (TodayMovement $a, TodayMovement $b): int => $a->at <=> $b->at);

        return $movements;
    }

    /**
     * Vue « Véhicules » : 7 cases par véhicule, chacune avec le bloc qui l'occupe (projection
     * selon le lecteur, Q38) ; filtres d'agence et de catégorie de la page.
     *
     * @return list<array{vehicle: Vehicle, days: list<?PlanningEntry>}>
     */
    public function vehicleWeek(): array
    {
        /** @var User $user */
        $user = auth()->user();
        $days = $this->agendaDays();
        $query = app(PlanningQuery::class);
        $vehicles = $query->vehicles($this->agencyFilter(), $this->categoryFilter());
        $entries = app(PlanningProjection::class)->forUser($user, $query->blocks(
            array_map(fn (Vehicle $vehicle): int => $vehicle->id, $vehicles),
            $days[0]->utc(),
            $days[6]->endOfDay()->utc(),
        ));

        $rows = [];
        foreach ($vehicles as $vehicle) {
            $cells = [];
            foreach ($days as $day) {
                $from = $day->utc();
                $to = $day->endOfDay()->utc();
                $cells[] = collect($entries)->first(fn (PlanningEntry $entry): bool => $entry->vehicleId === $vehicle->id
                    && $entry->startsAt->lessThan($to) && ($entry->bufferEndsAt ?? $entry->endsAt)->greaterThan($from));
            }
            $rows[] = ['vehicle' => $vehicle, 'days' => $cells];
        }

        return $rows;
    }

    public function agencyFilter(): ?int
    {
        return is_numeric($this->agencyId) ? (int) $this->agencyId : null;
    }

    public function categoryFilter(): ?int
    {
        return is_numeric($this->categoryId) ? (int) $this->categoryId : null;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Reservation::class) ?? false;
    }

    public function getSubheading(): ?string
    {
        return 'Réservations, contrats et immobilisations par véhicule · délai de préparation inclus (RG-01)';
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('newReservation')->label('+ Nouvelle réservation')
                ->url(fn (): string => ReservationResource::getUrl('create'))
                ->visible(fn (): bool => ReservationResource::canCreate()),
        ];
    }

    /**
     * Réservations confirmées par catégorie, sans véhicule, à affecter (C-05) : portée de
     * l'utilisateur (AgencyScope) et filtres de la page ; les plus proches d'abord.
     *
     * @return list<Reservation>
     */
    public function toAssign(): array
    {
        return array_values(Reservation::query()
            ->with(['customer', 'category'])
            ->where('status', ReservationStatus::Confirmed->value)
            ->whereNull('vehicle_id')
            ->where('ends_at', '>=', now())
            ->when($this->agencyFilter() !== null, fn ($query) => $query->where('agency_id', $this->agencyFilter()))
            ->when($this->categoryFilter() !== null, fn ($query) => $query->where('vehicle_category_id', $this->categoryFilter()))
            ->orderBy('starts_at')
            ->limit(20)
            ->get()
            ->filter(fn (Reservation $reservation): bool => auth()->user()?->can('update', $reservation) ?? false)
            ->all());
    }

    /**
     * « Affecter » depuis l'encart : même action et mêmes véhicules proposés que la fiche de
     * la réservation (AssignVehicle, disponibilité RG-01) ; premier véhicule disponible
     * présélectionné, modifiable.
     */
    public function assignAction(): Action
    {
        $reservation = fn (array $arguments): Reservation => Reservation::query()->findOrFail((int) ($arguments['reservation'] ?? 0));
        $options = fn (Reservation $record): array => ReservationScreens::vehicleOptions(
            $record->agency_id,
            $record->vehicle_category_id,
            $record->starts_at->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
            $record->ends_at->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
        );

        return Action::make('assign')->label('Affecter un véhicule')->button()->size('sm')->color('gray')
            ->modalHeading(fn (array $arguments): string => 'Affecter un véhicule à '.$reservation($arguments)->number)
            ->modalDescription('Affectation au plus tard au départ (C-05). Seuls les véhicules libres sur la période, délai de préparation inclus, sont proposés.')
            ->fillForm(fn (array $arguments): array => ['vehicle_id' => array_key_first($options($reservation($arguments)))])
            ->schema(fn (array $arguments): array => [
                Select::make('vehicle_id')->label('Véhicule disponible')->required()
                    ->options($options($reservation($arguments))),
            ])
            ->action(function (array $arguments, array $data) use ($reservation): void {
                $record = $reservation($arguments);
                abort_unless(auth()->user()?->can('update', $record) ?? false, 403);

                /** @var User $actor */
                $actor = auth()->user();
                ReservationScreens::run(fn () => app(AssignVehicle::class)->handle($record, (int) $data['vehicle_id'], $actor));
                Notification::make()->success()->title('Véhicule affecté.')->send();
                // Nouvelle clé : la frise se recharge avec le bloc affecté.
                $this->revision++;
            });
    }

    /**
     * Pastilles d'agence de BO-Planning, avec la couleur fixe de l'agence (C11).
     *
     * @return list<array{id: int, name: string, dot: string}>
     */
    public function agencyPills(): array
    {
        return Agency::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])
            ->map(fn (Agency $agency): array => ['id' => $agency->id, 'name' => $agency->name, 'dot' => AgencyColor::dotClass($agency->code)])
            ->values()->all();
    }

    /**
     * @return array<int, string>
     */
    public function agencies(): array
    {
        return Agency::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    public function categories(): array
    {
        return VehicleCategory::query()->where('is_active', true)->orderBy('sort_order')->pluck('name', 'id')->all();
    }
}
