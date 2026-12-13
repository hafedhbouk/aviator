{{-- client.booking-result (C-Devis, issues de la réservation, docs/ui/ecrans/18-espace-client.md) :
     confirmée, en attente ou « Contactez l'agence » (D115 : aucun motif, aucun mot qui le trahisse).
     Données de PlaceOnlineReservation, relues une fois en session. --}}
@php
    $f = \App\Support\Ui\Format::class;
    $outcome = $result->outcome;
    $agency = $result->agency;
    $home = \Illuminate\Support\Facades\Route::has('client.rentals') ? route('client.rentals') : route('client.account');
@endphp
<x-client.layout title="Votre réservation" :tabs="false">
    <div class="flex flex-col gap-4 px-4 py-6">
        @if ($outcome === \App\Domain\CustomerPortal\Booking\BookingOutcome::ContactAgency)
            <div role="status" class="flex flex-col items-center gap-3 rounded-xl border border-line bg-surface px-6 py-8 text-center">
                <span aria-hidden="true" class="{{ \App\Support\Ui\Tone::Neutral->softCircleClasses() }} flex size-12 items-center justify-center rounded-pill text-title-2 font-bold">☏</span>
                <h1 class="font-display text-title-2 font-bold text-ink">Contactez l'agence pour finaliser</h1>
                <p class="max-w-prose text-body text-muted">Nous ne pouvons pas finaliser cette réservation en ligne. L'agence de {{ $agency->city }} vous aide par téléphone ou au comptoir.</p>
                @if ($agency->phone)
                    <a href="tel:{{ preg_replace('/[^0-9+]/', '', $agency->phone) }}"
                       class="mt-1 flex h-12 items-center rounded-lg bg-lagon px-5 text-title-3 font-semibold text-white hover:bg-lagon-700">Appeler l'agence · {{ $agency->phone }}</a>
                @endif
            </div>
        @else
            <x-av.state :kind="$outcome === \App\Domain\CustomerPortal\Booking\BookingOutcome::Confirmed ? 'success' : 'pending'"
                        :title="$outcome === \App\Domain\CustomerPortal\Booking\BookingOutcome::Confirmed ? 'Réservation confirmée' : 'Demande envoyée à l\'agence'"
                        class="rounded-xl border border-line bg-surface">
                @if ($outcome === \App\Domain\CustomerPortal\Booking\BookingOutcome::Pending)
                    Vous recevrez une notification dès sa réponse.
                    @if ($result->expiresAt)
                        Sans réponse le {{ $f::dateTime($result->expiresAt) }}, la demande expire.
                    @endif
                @else
                    Vous réglez la location et la caution à l'agence, au départ.
                @endif
            </x-av.state>

            <dl class="flex flex-col divide-y divide-line-soft rounded-xl border border-line bg-surface text-body">
                @foreach (array_filter([
                    'N° de réservation' => $result->number,
                    'Catégorie' => $result->categoryName,
                    'Agence' => $agency->city,
                    'Départ' => $result->startsAt ? $f::dateTime($result->startsAt) : null,
                    'Retour' => $result->endsAt ? $f::dateTime($result->endsAt) : null,
                    'À régler en agence' => $result->amountDue ? $f::money($result->amountDue) : null,
                    'Caution au départ' => $result->deposit ? $f::money($result->deposit) : 'fixée par l\'agence',
                ]) as $label => $value)
                    <div class="flex justify-between gap-3 px-3.5 py-2.5">
                        <dt class="text-muted">{{ $label }}</dt>
                        <dd class="text-right font-semibold text-ink tabular-nums">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>

            <p class="text-label text-muted">Apportez votre permis et votre pièce d'identité au départ.</p>
            <a href="{{ $home }}" class="flex h-12 items-center justify-center rounded-lg bg-lagon px-5 text-title-3 font-semibold text-white hover:bg-lagon-700">
                {{ \Illuminate\Support\Facades\Route::has('client.rentals') ? 'Voir mes locations' : 'Mon compte' }}</a>
        @endif
    </div>
</x-client.layout>
