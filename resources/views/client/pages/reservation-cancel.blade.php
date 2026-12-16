{{-- C-Locations › Annuler une réservation (L-11, D116) : annulation directe dans le délai en
     ligne, sinon demande à l'agence. Règles : App\Domain\CustomerPortal\Rentals\ReservationChanges. --}}
@php
    /** @var \App\Domain\CustomerPortal\Rentals\ChangeForm $form */
    /** @var bool $direct */
    $f = \App\Support\Ui\Format::class;
@endphp
<x-client.layout :title="__('Annuler la réservation')" :back="['url' => route('client.rentals'), 'label' => __('Mes locations')]">
    <x-client.form-card :title="__('Annuler la réservation ?')" :subtitle="__(':number · :category ou similaire · du :start au :end', ['number' => $form->number, 'category' => $form->category, 'start' => $f::dateTime($form->startsAt), 'end' => $f::dateTime($form->endsAt)])">
        @if ($form->pendingRequest !== null)
            <x-av.alert tone="info">{{ __(':label déjà demandée : l\'agence vous répond par notification.', ['label' => $form->pendingRequest->label()]) }}</x-av.alert>
        @else
            @if ($direct)
                <x-av.alert tone="warning">{{ __('La réservation est annulée tout de suite et ne peut pas être rétablie. Pour louer de nouveau, faites une nouvelle réservation.') }}</x-av.alert>
            @else
                <x-av.alert tone="warning">{{ __('Le délai d\'annulation en ligne est dépassé : votre demande est transmise à l\'agence, qui vous répond par notification.') }}</x-av.alert>
            @endif
            @error('reservation')
                <x-av.alert tone="danger">{{ $message }}</x-av.alert>
            @enderror
            <form method="POST" action="{{ route('client.reservations.cancel.store', ['reservation' => $form->publicId]) }}">
                @csrf
                <x-av.button type="submit" variant="danger" size="xl" block>{{ $direct ? __('Annuler la réservation') : __('Demander l\'annulation') }}</x-av.button>
            </form>
        @endif
        <p class="text-center text-body"><a href="{{ route('client.rentals') }}" class="inline-flex min-h-11 items-center text-lagon-700 underline underline-offset-2">{{ __('Garder la réservation') }}</a></p>
    </x-client.form-card>
</x-client.layout>
