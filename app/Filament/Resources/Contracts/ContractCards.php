<?php

declare(strict_types=1);

namespace App\Filament\Resources\Contracts;

use App\Enums\ContractStatus;
use App\Enums\InspectionType;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Deposit;
use App\Models\Driver;
use App\Models\Inspection;
use App\Models\User;
use App\Support\Ui\Format;
use Spatie\Activitylog\Models\Activity;

/**
 * Lecture des cartes de la fiche du contrat (BO-Contrat-Detail) : véhicule et conducteur,
 * état des lieux de départ, documents (D-10) et historique (journal d'audit, J-05).
 * Aucun calcul : seules des données enregistrées sont lues.
 */
final class ContractCards
{
    /** Niveaux de carburant en huitièmes, comme sur l'écran d'état des lieux (C16). */
    public const FUEL = ['Vide', '1/8', '1/4', '3/8', '1/2', '5/8', '3/4', '7/8', 'Plein'];

    private ?Deposit $deposit = null;

    private bool $depositLoaded = false;

    public function __construct(public readonly Contract $contract) {}

    public function returnAgency(): string
    {
        if ($this->contract->return_agency_id === $this->contract->agency_id) {
            return $this->contract->agency->name ?? '—';
        }

        return Agency::query()->whereKey($this->contract->return_agency_id)->value('name') ?? '—';
    }

    /** Conducteur principal, « (seul conducteur) » s'il n'y en a pas d'autre. */
    public function driver(): string
    {
        $drivers = $this->contract->drivers()->get();
        $primary = $drivers->first(fn (Driver $driver): bool => (bool) $driver->getRelationValue('pivot')?->getAttribute('is_primary'));

        if ($primary === null) {
            return 'À désigner';
        }

        return "{$primary->first_name} {$primary->last_name}".($drivers->count() === 1 ? ' (seul conducteur)' : ' (+'.($drivers->count() - 1).')');
    }

    public function departure(): ?Inspection
    {
        return $this->contract->inspections()->where('type', InspectionType::Departure->value)
            ->withCount(['damages', 'photos'])->first();
    }

    public function fuel(?int $eighths): string
    {
        return $eighths === null ? '—' : (self::FUEL[$eighths] ?? '—');
    }

    public function deposit(): ?Deposit
    {
        if (! $this->depositLoaded) {
            $this->deposit = Deposit::query()->with('paymentMethod')->where('contract_id', $this->contract->id)->first();
            $this->depositLoaded = true;
        }

        return $this->deposit;
    }

    /**
     * Documents imprimables (D-10), mêmes routes que le menu « Imprimer ».
     *
     * @return list<array{label: string, href: string}>
     */
    public function documents(): array
    {
        $documents = [['label' => 'Contrat de location '.$this->contract->number, 'href' => route('filament.admin.documents.contract', ['contract' => $this->contract->id])]];

        foreach ($this->contract->inspections()->orderBy('id')->get(['id', 'type']) as $inspection) {
            $documents[] = ['label' => 'État des lieux '.($inspection->type === InspectionType::Departure ? 'de départ' : 'de retour'), 'href' => route('filament.admin.documents.inspection', ['inspection' => $inspection->id])];
        }

        $documents[] = ['label' => 'Conditions générales', 'href' => route('filament.admin.documents.terms')];

        if (($deposit = $this->deposit()) !== null) {
            $documents[] = ['label' => 'Reçu de caution '.$deposit->receipt_number, 'href' => route('filament.admin.documents.deposit', ['deposit' => $deposit->id])];
        }

        return $documents;
    }

    /**
     * Historique (x-av.timeline), du plus récent au plus ancien : création et changements de
     * statut du contrat (journal d'audit), réception de la caution.
     *
     * @return list<array{title: string, meta: string, state: string}>
     */
    public function history(): array
    {
        $events = [];
        $activities = Activity::query()->with('causer')
            ->where('subject_type', $this->contract->getMorphClass())
            ->where('subject_id', $this->contract->getKey())
            ->orderBy('id')->get();

        foreach ($activities as $activity) {
            $attributes = (array) $activity->properties->get('attributes', []);
            $title = null;

            if ($activity->event === 'created') {
                $title = $this->contract->reservation_id === null ? 'Créé au comptoir' : 'Créé depuis la réservation';
            } elseif (array_key_exists('status', $attributes) && ($status = ContractStatus::tryFrom((string) $attributes['status'])) !== null) {
                $title = match ($status) {
                    ContractStatus::Active => 'Contrat signé · départ',
                    default => $status->label(),
                };
            } elseif (array_key_exists('ends_at', $attributes)) {
                $title = 'Retour prévu modifié';
            }

            if ($title === null || $activity->created_at === null) {
                continue;
            }

            $causer = $activity->causer instanceof User ? $activity->causer->name : 'système';
            $events[] = [$activity->created_at->getTimestamp(), (int) $activity->id, [
                'title' => $title,
                'meta' => Format::dateTime($activity->created_at).' · '.$causer,
                'state' => 'done',
            ]];
        }

        if (($deposit = $this->deposit()) !== null) {
            $events[] = [$deposit->received_at->getTimestamp(), 0, [
                'title' => 'Caution reçue · '.Format::money($deposit->amount_received),
                'meta' => Format::dateTime($deposit->received_at).' · '.mb_strtolower((string) ($deposit->paymentMethod->name ?? '')),
                'state' => 'done',
            ]];
        }

        usort($events, fn (array $a, array $b): int => [$b[0], $b[1]] <=> [$a[0], $a[1]]);

        return array_map(fn (array $event): array => $event[2], $events);
    }
}
