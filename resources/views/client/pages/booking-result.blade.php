{{-- client.booking-result (C-Devis, issues de la réservation, docs/ui/ecrans/18-espace-client.md) :
     confirmée, en attente ou « Contactez l'agence » (D115 : aucun motif, aucun mot qui le trahisse).
     Données de PlaceOnlineReservation, relues une fois en session. --}}
@php
    $f = \App\Support\Ui\Format::class;
    $outcome = $result->outcome;
    $agency = $result->agency;
@endphp
<x-client.layout :title="__('Votre réservation')" :tabs="false">
    <div class="flex flex-col gap-4 px-4 py-6">
        @if ($outcome === \App\Domain\CustomerPortal\Booking\BookingOutcome::ContactAgency)
            <div role="status" class="flex flex-col items-center gap-3 rounded-xl border border-line bg-surface px-6 py-8 text-center">
                <span aria-hidden="true" class="{{ \App\Support\Ui\Tone::Neutral->softCircleClasses() }} flex size-12 items-center justify-center rounded-pill text-title-2 font-bold">☏</span>
                <h1 class="font-display text-title-2 font-bold text-ink">{{ __('Contactez l\'agence pour finaliser') }}</h1>
                <p class="max-w-prose text-body text-muted">{{ __('Nous ne pouvons pas finaliser cette réservation en ligne. L\'agence de :city vous aide par téléphone ou au comptoir.', ['city' => $agency->city]) }}</p>
                @if ($agency->phone)
                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', $agency->phone) }}"
                       class="mt-1 flex h-12 items-center rounded-lg bg-lagon px-5 text-title-3 font-semibold text-white hover:bg-lagon-700">{{ __('Appeler l\'agence · :phone', ['phone' => $agency->phone]) }}</a>
                @endif
            </div>
        @else
            <x-av.state page :kind="$outcome === \App\Domain\CustomerPortal\Booking\BookingOutcome::Confirmed ? 'success' : 'pending'"
                        :title="$outcome === \App\Domain\CustomerPortal\Booking\BookingOutcome::Confirmed ? __('Réservation confirmée') : __('Demande envoyée à l\'agence')"
                        class="rounded-xl border border-line bg-surface">
                @if ($outcome === \App\Domain\CustomerPortal\Booking\BookingOutcome::Pending)
                    {{ __('Vous recevrez une notification dès sa réponse.') }}
                    @if ($result->expiresAt)
                        {{ __('Sans réponse le :expires_at, la demande expire.', ['expires_at' => $f::dateTime($result->expiresAt)]) }}
                    @endif
                @else
                    {{ __('Vous réglez la location et la caution à l\'agence, au départ.') }}
                @endif
            </x-av.state>

            <dl class="flex flex-col divide-y divide-line-soft rounded-xl border border-line bg-surface text-body">
                @foreach (array_filter([
                    __('N° de réservation') => $result->number,
                    __('Catégorie') => $result->categoryName,
                    __('Agence') => $agency->city,
                    __('Départ') => $result->startsAt ? $f::dateTime($result->startsAt) : null,
                    __('Retour') => $result->endsAt ? $f::dateTime($result->endsAt) : null,
                    __('À régler en agence') => $result->amountDue ? $f::money($result->amountDue) : null,
                    __('Caution au départ') => $result->deposit ? $f::money($result->deposit) : __('fixée par l\'agence'),
                ]) as $label => $value)
                    <div class="flex justify-between gap-3 px-3.5 py-2.5">
                        <dt class="text-muted">{{ $label }}</dt>
                        <dd class="text-right font-semibold text-ink tabular-nums">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>

            <p class="text-label text-muted">{{ __('Apportez votre permis et votre pièce d\'identité au départ.') }}</p>
            <a href="{{ route('client.rentals') }}" class="flex h-12 items-center justify-center rounded-lg bg-lagon px-5 text-title-3 font-semibold text-white hover:bg-lagon-700">
                {{ __('Voir mes locations') }}</a>
        @endif
    </div>
</x-client.layout>
