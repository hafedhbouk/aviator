<?php

declare(strict_types=1);

namespace App\Filament\Planning;

use App\Domain\Availability\Planning\PlanningEntry;
use App\Domain\Availability\Planning\PlanningProjection;
use App\Domain\Availability\Planning\PlanningQuery;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Ui\DesignTokens;
use Carbon\CarbonImmutable;
use Guava\Calendar\Enums\CalendarViewType;
use Guava\Calendar\Filament\CalendarWidget;
use Guava\Calendar\ValueObjects\CalendarEvent;
use Guava\Calendar\ValueObjects\CalendarResource;
use Guava\Calendar\ValueObjects\DateClickInfo;
use Guava\Calendar\ValueObjects\FetchInfo;
use Illuminate\Support\Collection;

/**
 * Planning du comptoir (C-02, D35 : guava/calendar 3.2.2 figé). Frise par véhicule,
 * regroupée par agence de localisation ; lecture seule (D39).
 *
 * Contournements du paquet, chacun gardé par un test (tests/Feature/Planning) :
 * 1. ressources enfants transmises déjà converties en tableaux (sinon « {} ») ;
 * 2. blocs « Occupé » sans lien ni modèle, rendus non cliquables (sinon exception
 *    serveur au clic) ;
 * 3. heures envoyées à l'heure de Tunis (`useFilamentTimezone`) et option `timeZone`
 *    d'EventCalendar fixée au décalage de Tunis : sans elle, la bibliothèque convertit
 *    au fuseau du navigateur (constaté : −6 h à New York). Les dates renvoyées par la
 *    bibliothèque (clic, fenêtre chargée) sont alors elles aussi à l'heure de Tunis.
 */
class PlanningCalendar extends CalendarWidget
{
    protected CalendarViewType $calendarView = CalendarViewType::ResourceTimelineWeek;

    protected ?string $locale = 'fr';

    protected bool $useFilamentTimezone = true;

    protected bool $eventClickEnabled = true;

    protected bool $dateClickEnabled = true;

    protected bool $eventDragEnabled = false;

    protected bool $eventResizeEnabled = false;

    /** Filtres transmis par la page. */
    public ?int $agencyId = null;

    public ?int $categoryId = null;

    /**
     * Légende de BO-Planning (docs/ui/04-tableaux-graphiques §3) : glyphe (affiché par le thème
     * devant le libellé), classe CSS (tokens) et token du fond, repris par les hachures du délai de
     * préparation.
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    /** Glyphe, classe et token de fond par type de bloc (repris par les vues mobiles du planning). */
    public const array STYLES = [
        'reservation' => ['◆', 'av-plan-reservation', 'lagon-50'],
        'contract' => ['▶', 'av-plan-contract', 'marine'],
        'maintenance' => ['▲', 'av-plan-maintenance', 'warning-50'],
        'unavailability' => ['■', 'av-plan-unavailability', 'danger-50'],
        // Lot E7, C5g : aucune couleur propre dans les tokens (TODO(Q150)) ; couleurs du bloc « occupé »,
        // classe propre pour le glyphe ⇄ affiché par le thème.
        'transfer' => ['⇄', 'av-plan-transfer', 'neutral-50'],
        'occupied' => ['○', 'av-plan-occupied', 'neutral-50'],
    ];

    /**
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        return [
            'headerToolbar' => ['start' => 'prev,next today', 'center' => 'title', 'end' => 'resourceTimelineWeek,resourceTimelineMonth'],
            'buttonText' => ['prev' => 'Période précédente', 'next' => 'Période suivante', 'today' => 'Aujourd\'hui', 'resourceTimelineWeek' => '14 jours', 'resourceTimelineMonth' => 'Mois'],
            'views' => [
                // Frise de 14 jours, une colonne par jour (BO-Planning) ; la vue garde son nom (D35).
                'resourceTimelineWeek' => ['duration' => ['days' => 14], 'slotDuration' => '24:00', 'slotWidth' => 56, 'slotLabelFormat' => ['weekday' => 'short', 'day' => 'numeric']],
                'resourceTimelineMonth' => ['slotDuration' => ['days' => 1], 'slotWidth' => 40, 'slotLabelFormat' => ['weekday' => 'narrow', 'day' => 'numeric']],
            ],
            // Contournement 3 : EventCalendar 5 convertit sinon les heures au fuseau du
            // navigateur ; un décalage fixe impose l'heure de Tunis (sans heure d'été).
            'timeZone' => CarbonImmutable::now((string) config('app.timezone'))->format('P'),
            'nowIndicator' => false,
            'height' => '78vh',
            'eventTimeFormat' => ['hour' => '2-digit', 'minute' => '2-digit', 'hour12' => false],
        ];
    }

    /**
     * @return list<CalendarResource>
     */
    protected function getResources(): array
    {
        return collect(app(PlanningQuery::class)->vehicles($this->agencyId, $this->categoryId))
            ->groupBy('current_agency_id')
            ->map(fn (Collection $vehicles): CalendarResource => CalendarResource::make('agency-'.$vehicles->first()->current_agency_id)
                ->title($vehicles->first()->currentAgency->name)
                // Contournement 1 : enfants déjà convertis (guava/calendar 3.2.2).
                ->children($vehicles->map(fn (Vehicle $vehicle): array => CalendarResource::make('vehicle-'.$vehicle->id)
                    ->title("{$vehicle->label()} ({$vehicle->category->name})")
                    ->toCalendarObject())->values()->all()))
            ->values()
            ->all();
    }

    /**
     * @return list<CalendarEvent>
     */
    protected function getEvents(FetchInfo $info): array
    {
        /** @var User $user */
        $user = auth()->user();

        $query = app(PlanningQuery::class);
        $vehicleIds = array_map(fn (Vehicle $vehicle): int => $vehicle->id, $query->vehicles($this->agencyId, $this->categoryId));
        $blocks = $query->blocks($vehicleIds, CarbonImmutable::instance($info->start), CarbonImmutable::instance($info->end));

        return array_map(fn (PlanningEntry $entry): CalendarEvent => $this->toEvent($entry), app(PlanningProjection::class)->forUser($user, $blocks));
    }

    protected function onDateClick(DateClickInfo $info): void
    {
        $vehicleId = str_starts_with((string) $info->resource?->getId(), 'vehicle-') ? (int) substr((string) $info->resource?->getId(), 8) : null;

        $this->redirect(ReservationResource::getUrl('create', array_filter([
            'vehicle' => $vehicleId,
            'starts' => $info->date->timezone((string) config('app.timezone'))->format('Y-m-d H:i'),
        ])));
    }

    /**
     * Le délai de préparation prolonge le bloc et apparaît hachuré sur sa fin.
     */
    private function toEvent(PlanningEntry $entry): CalendarEvent
    {
        [, $class, $token] = self::STYLES[$entry->detailed ? $entry->type->value : 'occupied'];
        $color = DesignTokens::color($token);
        $end = $entry->bufferEndsAt ?? $entry->endsAt;

        $event = CalendarEvent::make()
            ->extendedProp('entry', $entry->id)
            ->title($entry->label)
            ->start($entry->startsAt)
            ->end($end)
            ->resourceId('vehicle-'.$entry->vehicleId)
            // Contournement 2 : un bloc sans lien n'est jamais cliquable.
            ->classNames([$class => true, 'planning-occupied' => $entry->url === null, 'planning-late' => $entry->late]);

        if ($entry->bufferEndsAt !== null) {
            // Part pleine en centièmes de pour cent, calculée en entiers.
            $total = max(1, (int) $entry->startsAt->diffInMinutes($end));
            $solid = intdiv(10000 * (int) $entry->startsAt->diffInMinutes($entry->endsAt), $total);
            $percent = sprintf('%d.%02d', intdiv($solid, 100), $solid % 100);

            $event->styles(['background' => sprintf(
                'linear-gradient(to right, %1$s 0 %2$s%%, transparent %2$s%%), repeating-linear-gradient(135deg, %3$s 0 3px, transparent 3px 7px)',
                $color,
                $percent,
                DesignTokens::color('line-strong'),
            )]);
        }

        if ($entry->url !== null) {
            $event->url($entry->url, '_self');
        }

        return $event;
    }
}
