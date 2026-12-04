{{-- Fiche du contrat (BO-Contrat-Detail) : cartes Véhicule, Conditions et montants (valeurs figées), État des lieux de départ,
     Documents (D-10) et Historique (journal d'audit, J-05), lues par ContractCards. Détail : sections suivantes.
     Points de rupture md et xl seulement (C35). --}}
@php
    /** @var \App\Models\Contract $record */
    $record = $getRecord()->loadMissing(['vehicle.category', 'agency']);
    $cards = new \App\Filament\Resources\Contracts\ContractCards($record);
    $vehicle = $record->vehicle;
    $image = \App\Support\Ui\VehicleIllustration::for($vehicle);
    $departure = $cards->departure();
    $deposit = $cards->deposit();
    $at = fn ($value): string => \App\Support\Ui\Format::date($value).' · '.\App\Support\Ui\Format::time($value);
@endphp
<div class="grid items-start gap-5 md:grid-cols-2 xl:grid-cols-3">
    <x-av.card flush>
        <x-av.vehicle-image :kind="$image['kind']" :color="$image['color']" :alt="$image['alt']" format="card" class="bg-bg" />
        <dl class="flex flex-col px-5 py-4 text-body">
            @foreach ([
                'Véhicule' => $vehicle->label(),
                'Départ' => $at($record->departed_at ?? $record->starts_at).' · '.($record->agency->name ?? '—'),
                'Retour prévu' => $at($record->ends_at).' · '.$cards->returnAgency(),
                'Conducteur' => $cards->driver(),
            ] as $label => $value)
                <div class="flex justify-between gap-4 border-t border-line-soft py-2 first:border-t-0">
                    <dt class="text-ink-700">{{ $label }}</dt><dd class="text-end font-semibold text-ink tabular">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    </x-av.card>

    <x-av.card title="Conditions et montants">
        @php($days = (int) ($record->quote['billable_days'] ?? 0))
        <dl class="flex flex-col text-body">
            @foreach (array_filter([
                'Kilométrage' => $record->hasUnlimitedMileage() ? 'Illimité' : $record->included_km_per_day.' km par jour',
                'Carburant' => 'Même niveau qu’au départ',
                'Location'.($days > 0 ? ' · '.$days.' jour'.($days > 1 ? 's' : '') : '') => \App\Support\Ui\Format::money($record->rental_amount),
                'Options' => $record->options_amount->isZero() ? null : \App\Support\Ui\Format::money($record->options_amount),
                'Remise' => $record->discount_amount->isZero() ? null : \App\Support\Ui\Format::money($record->discount_amount),
                'Avenants' => ($amendments = $record->amendments()->count()) === 0 ? 'aucun' : (string) $amendments,
            ]) as $label => $value)
                <div class="flex justify-between gap-4 border-t border-line-soft py-2 first:border-t-0">
                    <dt class="text-ink-700">{{ $label }}</dt><dd class="text-end text-ink tabular">{{ $value }}</dd>
                </div>
            @endforeach
            <div class="flex justify-between gap-4 border-t border-line-soft py-2">
                <dt class="text-ink-700">Total HT</dt><dd class="text-end font-semibold text-ink tabular">{{ \App\Support\Ui\Format::money($record->total_amount) }}</dd>
            </div>
        </dl>
    </x-av.card>

    <x-av.card title="État des lieux de départ">
        @if ($departure === null)
            <p class="text-body text-muted">À réaliser avant la remise des clés.</p>
        @else
            <div class="grid grid-cols-3 gap-2">
                @foreach ([
                    'Kilométrage' => \App\Support\Ui\Format::km($departure->mileage),
                    'Carburant' => $cards->fuel($departure->fuel_eighths),
                    'Dommages' => $departure->damages_count === 0 ? 'Aucun' : (string) $departure->damages_count,
                ] as $label => $value)
                    <div class="flex flex-col rounded-md bg-bg px-3 py-2">
                        <span class="text-caption text-ink-700">{{ $label }}</span>
                        <span class="font-semibold whitespace-nowrap text-ink tabular">{{ $value }}</span>
                    </div>
                @endforeach
            </div>
            <p class="mt-3 text-label text-ink-700">
                {{ $departure->photos_count }} photo{{ $departure->photos_count > 1 ? 's' : '' }}
                @if ($departure->validated_at !== null)
                    · {{ $departure->customer_absent_reason === null ? 'signé par le client et l’agent' : 'validé en l’absence du client' }} le {{ \App\Support\Ui\Format::dateTime($departure->validated_at) }}
                @else
                    · en cours de saisie
                @endif
            </p>
        @endif
        @if ($deposit !== null)
            <p class="mt-3 text-label font-semibold text-success-700"><span aria-hidden="true">●</span> Caution reçue : {{ \App\Support\Ui\Format::money($deposit->amount_received) }} · reçu {{ $deposit->receipt_number }}</p>
        @elseif ($record->deposit_expected_amount?->isPositive())
            <p class="mt-3 text-label font-semibold text-warning-700"><span aria-hidden="true">▲</span> Caution prévue {{ \App\Support\Ui\Format::money($record->deposit_expected_amount) }}, non reçue</p>
        @endif
    </x-av.card>

    <x-av.card title="Documents (D-10)">
        <div class="flex flex-col gap-2">
            @foreach ($cards->documents() as $document)
                <x-av.doc-link :href="$document['href']" :label="$document['label']" />
            @endforeach
        </div>
    </x-av.card>

    <x-av.card title="Historique">
        @php($history = $cards->history())
        @if ($history === [])
            <p class="text-body text-muted">Aucun événement enregistré.</p>
        @else
            <x-av.timeline :items="$history" />
        @endif
    </x-av.card>
</div>
