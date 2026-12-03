{{-- Fiche de réservation (BO-Resa-Detail) : bandeaux d'état, cartes Véhicule, Période et agences, Client,
     Estimation (devis figé, C-06), Historique (journal d'audit, J-05). Points de rupture md et xl (C35). --}}
@php
    /** @var \App\Models\Reservation $record */
    $record = $getRecord()->loadMissing(['customer', 'vehicle.category', 'category', 'agency', 'discountApproval', 'overrideApproval']);
    $cards = new \App\Filament\Resources\Reservations\ReservationCards($record);
    $quote = $record->quote ?? [];
    $money = fn (mixed $value): string => is_string($value) ? \App\Support\Ui\Format::money(\App\Support\Money\Money::of($value)) : '—';
    $at = fn ($value): string => $value === null ? '—' : \App\Support\Ui\Format::shortDay($value).' · '.\App\Support\Ui\Format::time($value);
    $vehicle = $record->vehicle;
    $documents = $cards->documentsValid();
    $status = $record->status;
@endphp
<div class="flex flex-col gap-5">
    @if ($status === \App\Enums\ReservationStatus::Draft && $record->expires_at !== null)
        <x-av.alert tone="warning">Brouillon · expire le {{ \App\Support\Ui\Format::dateTime($record->expires_at) }}.</x-av.alert>
    @elseif ($status === \App\Enums\ReservationStatus::Cancelled)
        <x-av.alert tone="danger" title="Réservation annulée{{ $record->cancelled_at !== null ? ' le '.\App\Support\Ui\Format::dateTime($record->cancelled_at) : '' }}">
            Motif : {{ $record->cancellation_reason ?? '—' }}
        </x-av.alert>
    @endif
    @if ($record->discountApproval !== null)
        <x-av.alert :tone="$record->discountApproval->status->tone()">Remise : {{ mb_strtolower($record->discountApproval->status->label()) }} (RG-10).</x-av.alert>
    @endif
    @if ($record->overrideApproval !== null)
        <x-av.alert :tone="$record->overrideApproval->status->tone()">Dérogation à la liste noire : {{ mb_strtolower($record->overrideApproval->status->label()) }}.</x-av.alert>
    @endif

    <div class="grid items-start gap-5 xl:grid-cols-3">
        <x-av.card flush>
            @if ($vehicle !== null)
                @php($image = \App\Support\Ui\VehicleIllustration::for($vehicle))
                <x-av.vehicle-image :kind="$image['kind']" :color="$image['color']" :alt="$image['alt']" format="card" class="bg-bg" />
                <div class="flex flex-col gap-1 px-5 py-4">
                    <p class="flex items-start justify-between gap-2">
                        <span class="font-semibold text-ink">{{ $vehicle->label() }}</span>
                        <x-av.badge :status="$vehicle->status" />
                    </p>
                    <p class="text-label text-ink-700">{{ collect([$vehicle->category->name ?? null, $vehicle->year, $vehicle->fuel?->label(), $vehicle->transmission?->label(), \App\Support\Ui\Format::km($vehicle->mileage)])->filter()->implode(' · ') }}</p>
                    @if ($documents === true)
                        <p class="text-label text-success-700"><span aria-hidden="true">●</span> Assurance et visite technique valides à la date de départ</p>
                    @elseif ($documents === false)
                        <p class="text-label text-danger-700"><span aria-hidden="true">!</span> Document du véhicule non valide à la date de départ</p>
                    @endif
                </div>
            @else
                <div class="flex flex-col gap-2 px-5 py-4">
                    <p class="font-semibold text-ink">Catégorie {{ $record->category->name ?? '—' }}</p>
                    <x-av.badge tone="warning" glyph="▲" label="Véhicule à affecter" />
                    <p class="text-label text-ink-700">Affectation au plus tard au départ (C-05).</p>
                </div>
            @endif
        </x-av.card>

        <x-av.card title="Période et agences">
            <dl class="flex flex-col text-body">
                @foreach ([
                    'Départ' => $at($record->starts_at),
                    'Retour' => $at($record->ends_at),
                    'Durée' => isset($quote['billable_days']) ? $quote['billable_days'].' jour'.((int) $quote['billable_days'] > 1 ? 's' : '').' facturé'.((int) $quote['billable_days'] > 1 ? 's' : '') : '—',
                    'Agence de départ et de retour' => $record->agency->name ?? '—',
                ] as $label => $value)
                    <div class="flex justify-between gap-4 border-t border-line-soft py-2 first:border-t-0">
                        <dt class="text-ink-700">{{ $label }}</dt><dd class="text-end font-semibold text-ink tabular">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-av.card>

        <x-av.card title="Client">
            <div class="flex items-center gap-3">
                <span aria-hidden="true" class="flex size-11 shrink-0 items-center justify-center rounded-pill bg-neutral-50 font-bold text-marine">{{ $cards->initials() }}</span>
                <span class="flex flex-col">
                    <span class="font-semibold text-ink">{{ $record->customer->displayName() }}</span>
                    <span class="text-label text-ink-700">{{ $record->customer->type->label() }} · {{ $cards->rentals() }} location{{ $cards->rentals() > 1 ? 's' : '' }}</span>
                </span>
            </div>
        </x-av.card>
    </div>

    <div class="grid items-start gap-5 xl:grid-cols-3">
        <x-av.card title="Estimation (C-06)">
            <dl class="flex flex-col text-body tabular">
                @foreach (array_filter([
                    'Location' => $money($quote['rental_amount'] ?? null),
                    'Options' => $money($quote['options_amount'] ?? null),
                    'Remise' => $money($quote['discount_amount'] ?? null),
                ]) as $label => $value)
                    <div class="flex justify-between gap-4 border-t border-line-soft py-2 first:border-t-0"><dt class="text-ink-700">{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
                <div class="flex justify-between gap-4 border-t border-line-soft py-2"><dt class="font-semibold text-ink">Total HT estimé</dt><dd class="font-semibold">{{ $money($quote['total_excluding_tax'] ?? null) }}</dd></div>
                @if (isset($quote['taxes']['net_to_pay']))
                    <div class="flex justify-between gap-4 rounded-md bg-bg px-3 py-2"><dt class="text-ink-700">Net à payer (timbre compris)</dt><dd class="font-semibold">{{ $money($quote['taxes']['net_to_pay']) }}</dd></div>
                @else
                    <p class="pt-1 text-caption text-muted">{{ $quote['tax_notice'] ?? 'Taxes calculées à la facture selon le référentiel validé.' }}</p>
                @endif
            </dl>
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
</div>
