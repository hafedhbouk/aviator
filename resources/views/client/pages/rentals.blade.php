{{-- C-Locations (docs/ui/ecrans/18-espace-client.md) : « Mes locations », L-13, L-14.
     Onglets par lien (?onglet=…), sans JavaScript ; données de MyRentals, limitées à la fiche du
     compte (RG-19). TODO(L9) : modification et annulation des réservations à venir (L-11).
     TODO(L17) : « Donner mon avis » sur les locations passées (L-19). --}}
@php($f = \App\Support\Ui\Format::class)
<x-client.layout :title="__('Mes locations')">
    <section class="flex flex-col gap-3.5 px-4 py-4">
        <h1 class="font-display text-title-1 font-extrabold text-marine">{{ __('Mes locations') }}</h1>
        @if (session('status'))
            <x-av.alert tone="success">{{ session('status') }}</x-av.alert>
        @endif

        <nav aria-label="{{ __('Période') }}" class="grid grid-cols-3 gap-0 rounded-lg bg-neutral-50 p-0.5">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('client.rentals', ['onglet' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                   @class([
                       'flex h-11 items-center justify-center rounded-md text-body font-semibold',
                       'bg-surface text-marine shadow-sm' => $tab === $key,
                       'text-ink-700 hover:text-marine' => $tab !== $key,
                   ])>{{ $label }}</a>
            @endforeach
        </nav>

        @if ($tab === \App\Domain\CustomerPortal\Rentals\MyRentals::TAB_CURRENT)
            @forelse ($overview->current as $card)
                <x-client.rental-card :card="$card" detailed />
                @if ($card->depositAmount)
                    <p class="text-caption text-muted tabular-nums">{{ __('Caution de :deposit_amount versée le :deposit_received_at ·', ['deposit_amount' => $f::money($card->depositAmount), 'deposit_received_at' => $f::date($card->depositReceivedAt)]) }}
                        <a href="{{ route('client.invoices') }}#caution-{{ $card->publicId }}" class="text-lagon-700 underline underline-offset-2">{{ __('voir le détail') }}</a></p>
                @endif
            @empty
                <x-av.state kind="empty" :title="__('Aucune location en cours')">
                    <x-slot:action><a href="{{ route('client.home') }}" class="inline-flex min-h-11 items-center font-semibold text-lagon-700 underline underline-offset-2">{{ __('Réserver un véhicule') }}</a></x-slot:action>
                </x-av.state>
            @endforelse
        @elseif ($tab === \App\Domain\CustomerPortal\Rentals\MyRentals::TAB_UPCOMING)
            @forelse ($overview->upcoming as $card)
                <x-client.rental-card :card="$card" />
            @empty
                <x-av.state kind="empty" :title="__('Aucune réservation à venir')">
                    <x-slot:action><a href="{{ route('client.home') }}" class="inline-flex min-h-11 items-center font-semibold text-lagon-700 underline underline-offset-2">{{ __('Réserver un véhicule') }}</a></x-slot:action>
                </x-av.state>
            @endforelse
        @else
            @forelse ($overview->past as $card)
                <x-client.rental-card :card="$card" />
            @empty
                <x-av.state kind="empty" :title="__('Aucune location passée')" />
            @endforelse
            @if ($overview->olderCount > 0)
                <p class="text-caption text-muted">{{ $overview->olderCount > 1 ? __(':count locations plus anciennes : demandez-en le détail à l\'agence.', ['count' => $overview->olderCount]) : __(':count location plus ancienne : demandez-en le détail à l\'agence.', ['count' => $overview->olderCount]) }}</p>
            @endif
        @endif
    </section>
</x-client.layout>
