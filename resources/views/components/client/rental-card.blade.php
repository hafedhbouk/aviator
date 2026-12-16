{{-- client.rental-card (C-Locations, docs/ui/ecrans/18-espace-client.md) : réservation ou location du
     client. Données de App\Domain\CustomerPortal\Rentals\MyRentals (progression et note de retour
     calculées côté serveur), jamais une requête ici.
     Props : card (RentalCard), detailed (location en cours : bandeau, documents, agence). --}}
@props(['card', 'detailed' => false])
@php
    $f = \App\Support\Ui\Format::class;
    $tel = $card->returnAgency->phone ? preg_replace('/[^0-9+]/', '', $card->returnAgency->phone) : null;
@endphp
<article {{ $attributes->class('flex flex-col overflow-hidden rounded-xl border border-line bg-surface') }}>
    @if ($detailed)
        <div class="flex items-center gap-3 bg-marine p-3.5">
            <x-av.vehicle-image :kind="$card->illustration" :color="$card->color" :photo="$card->photoUrl" format="planning"
                                class="!h-16 !w-24 rounded-md" :alt="$card->vehicle" />
            <div class="flex min-w-0 flex-col gap-0.5 text-white">
                <span class="text-caption font-semibold text-cuivre-200">{{ mb_strtoupper($card->status->label()) }} · {{ $card->number }}</span>
                <strong class="font-display text-title-2 font-bold">{{ $card->vehicle }}</strong>
                <span class="text-label text-on-marine">{{ $card->plate ? __(':plate · agence de :city', ['plate' => $card->plate, 'city' => $card->agency->city]) : __('agence de :city', ['city' => $card->agency->city]) }}</span>
            </div>
        </div>
    @else
        <div class="flex items-center gap-3 p-3.5">
            <x-av.vehicle-image :kind="$card->illustration" :color="$card->color" :photo="$card->photoUrl" format="thumb" :alt="$card->vehicle" />
            <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                <strong class="truncate text-body font-semibold text-ink">{{ $card->vehicle }}</strong>
                <span class="text-label text-muted tabular-nums">{{ $card->number }} · {{ $f::date($card->startsAt) }} → {{ $f::date($card->endsAt) }} · {{ $card->agency->city }}</span>
            </div>
            <x-av.badge :status="$card->status" />
        </div>
    @endif

    @if ($detailed)
        <div class="flex flex-col gap-3 p-3.5">
            <dl class="grid grid-cols-2 gap-2.5">
                <div class="flex flex-col gap-0.5">
                    <dt class="text-caption text-muted">{{ __('Départ') }}</dt>
                    <dd class="text-body font-semibold text-ink tabular-nums">{{ $f::shortDay($card->startsAt) }} · {{ $f::time($card->startsAt) }}</dd>
                </div>
                <div class="flex flex-col gap-0.5">
                    <dt class="text-caption text-muted">{{ __('Retour prévu') }}</dt>
                    <dd class="text-body font-semibold text-marine tabular-nums">{{ $f::shortDay($card->endsAt) }} · {{ $f::time($card->endsAt) }}</dd>
                </div>
            </dl>
            @if ($card->progressPercent !== null)
                <x-av.progress :value="$card->progressPercent" />
            @endif
            @if ($card->returnNote)
                <p class="text-label text-ink-700">{{ $card->returnNote }}</p>
            @endif
            @if ($card->hasContractPdf || $card->hasDepartureInspection)
                <div class="grid grid-cols-2 gap-2">
                    @if ($card->hasContractPdf)
                        <a href="{{ route('client.rentals.contract', ['rental' => $card->publicId]) }}"
                           class="flex min-h-13 items-center gap-2 rounded-md border border-line bg-surface px-2.5 py-2 text-label font-semibold text-ink hover:bg-bg">
                            <span aria-hidden="true" class="rounded-sm border border-danger-700 px-1 text-caption font-bold text-danger-700">{{ __('PDF') }}</span>
                            <span>{{ __('Contrat de location') }}<span class="sr-only"> {{ __('(PDF)') }}</span></span>
                        </a>
                    @endif
                    @if ($card->hasDepartureInspection)
                        <a href="{{ route('client.rentals.inspection', ['rental' => $card->publicId]) }}"
                           class="flex min-h-13 items-center gap-2 rounded-md border border-line bg-surface px-2.5 py-2 text-label font-semibold text-ink hover:bg-bg">
                            <span aria-hidden="true" class="rounded-sm border border-danger-700 px-1 text-caption font-bold text-danger-700">{{ __('PDF') }}</span>
                            <span>{{ __('État des lieux de départ') }}<span class="sr-only"> {{ __('(PDF)') }}</span></span>
                        </a>
                    @endif
                </div>
            @endif
            @if ($card->pendingExtensionUntil)
                <p class="flex items-center gap-1.5 rounded-md bg-info-50 px-3 py-2 text-label text-ink-700">
                    <x-av.badge :status="\App\Enums\CustomerRequestStatus::Open" />
                    {{ __('Prolongation jusqu\'au :pending_extension_until · l\'agence vous répond par notification', ['pending_extension_until' => $f::dateTime($card->pendingExtensionUntil)]) }}
                </p>
            @elseif ($card->canRequestExtension)
                <a href="{{ route('client.rentals.extension', ['rental' => $card->publicId]) }}"
                   class="flex h-12 items-center justify-center rounded-lg border border-lagon bg-surface px-5 text-title-3 font-semibold text-lagon-700 hover:bg-lagon-50">{{ __('Demander une prolongation') }}</a>
            @endif
        </div>
        <div class="flex items-center justify-between gap-2.5 border-t border-line-soft bg-bg px-3.5 py-3">
            <div class="flex min-w-0 flex-col gap-0.5">
                <strong class="text-body font-semibold text-ink">{{ __('Agence de :city', ['city' => $card->returnAgency->city]) }}</strong>
                @if ($card->returnAgency->address)
                    <span class="text-caption text-muted">{{ $card->returnAgency->address }}</span>
                @endif
                {{-- Horaires sur « Agences et horaires » (L-23, lot L16) ; aucune carte intégrée (D123). --}}
                <a href="{{ route('client.agencies') }}#{{ \App\Domain\CustomerPortal\Pages\PublicAgency::anchorFor($card->returnAgency->code) }}" class="inline-flex min-h-11 items-center text-caption font-semibold text-lagon-700 underline underline-offset-2">{{ __('Horaires de l\'agence') }}</a>
            </div>
            @if ($tel)
                <a href="tel:{{ $tel }}" aria-label="{{ __('Appeler l\'agence de :city', ['city' => $card->returnAgency->city]) }}"
                   class="flex size-11 shrink-0 items-center justify-center rounded-pill bg-lagon text-white hover:bg-lagon-700">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/></svg>
                </a>
            @endif
        </div>
    @else
        @if ($card->hasContractPdf || $card->hasDepartureInspection || $card->expiresAt || $card->changeId || $card->canReview)
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line-soft px-3.5 py-2.5 text-label">
                @if ($card->expiresAt)
                    <span class="text-muted">{{ __('Sans réponse de l\'agence le :expires_at, la demande expire.', ['expires_at' => $f::dateTime($card->expiresAt)]) }}</span>
                @endif
                {{-- Modification et annulation (L-11, lot L9) : dans le délai en ligne, sinon demande à l'agence. --}}
                @if ($card->changeId && $card->pendingChange)
                    <span class="flex w-full items-center gap-1.5 text-ink-700">
                        <x-av.badge :status="\App\Enums\CustomerRequestStatus::Open" />
                        {{ __(':label demandée · l\'agence vous répond par notification', ['label' => $card->pendingChange->label()]) }}
                    </span>
                @elseif ($card->changeId)
                    <span class="w-full text-muted">
                        @if ($card->changeDeadline && $card->changeDirect)
                            {{ __('Modifiable et annulable en ligne jusqu\'au :change_deadline.', ['change_deadline' => $f::dateTime($card->changeDeadline)]) }}
                        @elseif ($card->changeDeadline)
                            {{ __('Annulable en ligne jusqu\'au :change_deadline ; une modification est transmise à l\'agence.', ['change_deadline' => $f::dateTime($card->changeDeadline)]) }}
                        @else
                            {{ __('Délai en ligne dépassé : votre demande sera transmise à l\'agence.') }}
                        @endif
                    </span>
                    <a href="{{ route('client.reservations.change', ['reservation' => $card->changeId]) }}" class="flex min-h-11 items-center font-semibold text-lagon-700 underline underline-offset-2">{{ __('Modifier') }}</a>
                    <a href="{{ route('client.reservations.cancel', ['reservation' => $card->changeId]) }}" class="flex min-h-11 items-center font-semibold text-danger-700 underline underline-offset-2">{{ __('Annuler') }}</a>
                @endif
                @if ($card->hasContractPdf)
                    <a href="{{ route('client.rentals.contract', ['rental' => $card->publicId]) }}" class="inline-flex min-h-11 items-center font-semibold text-lagon-700 underline underline-offset-2">{{ __('Contrat (PDF)') }}</a>
                @endif
                @if ($card->hasDepartureInspection)
                    <a href="{{ route('client.rentals.inspection', ['rental' => $card->publicId]) }}" class="inline-flex min-h-11 items-center font-semibold text-lagon-700 underline underline-offset-2">{{ __('État des lieux de départ (PDF)') }}</a>
                @endif
                {{-- Avis après location (L-19, lot L14) : contrat clôturé pas encore noté. --}}
                @if ($card->canReview)
                    <a href="{{ route('client.rentals.review', ['rental' => $card->publicId]) }}" class="inline-flex min-h-11 items-center font-semibold text-lagon-700 underline underline-offset-2"><span aria-hidden="true">★</span> {{ __('Donner mon avis') }}</a>
                @endif
            </div>
        @endif
    @endif
</article>
