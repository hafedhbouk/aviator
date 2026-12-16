{{-- C-Locations, panneau « Prolonger ma location » (L-15, D116), en page : dates proposées et
     disponibilité du véhicule lues par le serveur (ExtensionRequests), jamais calculées ici.
     Une date indisponible ne se choisit pas ; l'agence décide et recalcule le prix. --}}
@php($f = \App\Support\Ui\Format::class)
<x-client.layout :title="__('Prolonger ma location')" :back="['url' => route('client.rentals', ['onglet' => \App\Domain\CustomerPortal\Rentals\MyRentals::TAB_CURRENT]), 'label' => __('Mes locations')]">
    <section class="flex flex-col gap-4 px-4 py-5">
        <div class="flex flex-col gap-1">
            <h1 class="font-display text-title-1 font-extrabold text-marine">{{ __('Prolonger ma location') }}</h1>
            <p class="text-label text-muted">{{ $form->vehicle }} · {{ $form->number }}</p>
        </div>

        @if ($form->pendingEndsAt !== null)
            <x-av.state kind="pending" :title="__('Prolongation jusqu\'au :pending_ends_at demandée', ['pending_ends_at' => $f::dateTime($form->pendingEndsAt)])"
                        class="rounded-xl border border-line bg-surface">
                {{ __('L\'agence vous répond par notification.') }}
            </x-av.state>
        @elseif ($form->choices === [])
            <x-av.state kind="error" :title="__('Retour prévu dépassé')" class="rounded-xl border border-line bg-surface">
                {{ __('La location ne se prolonge plus en ligne : rapportez le véhicule ou appelez l\'agence.') }}
            </x-av.state>
        @else
            <form method="POST" action="{{ route('client.rentals.extension.store', ['rental' => $form->publicId]) }}" class="flex flex-col gap-4">
                @csrf
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-2 text-body text-ink-700">{{ __('Retour actuel :') }} <strong class="tabular-nums">{{ __(':date à :time', ['date' => $f::longDay($form->currentEndsAt), 'time' => $f::time($form->currentEndsAt)]) }}</strong>{{ __('. Nouvelle date de retour :') }}</legend>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach ($form->choices as $choice)
                            <label @class([
                                'flex min-h-16 flex-col justify-center gap-0.5 rounded-lg border px-3 py-2',
                                'has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-lagon',
                                'cursor-pointer border-line-strong bg-surface has-[:checked]:border-marine has-[:checked]:bg-marine-50' => $choice->available,
                                'cursor-not-allowed border-line bg-bg text-disabled' => ! $choice->available,
                            ])>
                                <input type="radio" name="retour" value="{{ $choice->value }}" class="sr-only"
                                       @checked($selected?->value === $choice->value && $choice->available) @disabled(! $choice->available)>
                                <strong class="text-title-3 tabular-nums">{{ $f::shortDay($choice->endsAt) }} · {{ $f::time($choice->endsAt) }}</strong>
                                <span @class(['text-caption', 'text-muted' => $choice->available])>{{ __('+:days j ·', ['days' => $choice->addedDays]) }}
                                    @if ($choice->available)
                                        <span class="font-semibold text-success-700">{{ __('● disponible') }}</span>
                                    @else
                                        <span class="font-semibold text-danger-700">{{ __('■ indisponible') }}</span>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('retour')
                        <p class="text-label font-semibold text-danger-700" role="alert">{{ $message }}</p>
                    @enderror
                </fieldset>

                @if (collect($form->choices)->contains('available', true))
                    <p class="rounded-lg bg-success-50 px-3 py-2.5 text-label text-ink-700">{{ __('Le complément est calculé par l\'agence selon les tarifs et se règle en agence au retour.') }}</p>
                    <button type="submit" class="flex h-12 items-center justify-center rounded-lg bg-lagon px-5 text-title-3 font-semibold text-white hover:bg-lagon-700">{{ __('Envoyer la demande') }}</button>
                @else
                    <p role="status" class="rounded-lg bg-danger-50 px-3 py-2.5 text-label text-ink-700">{{ __('Le véhicule est déjà réservé après votre retour prévu. Contactez l\'agence pour trouver une solution.') }}</p>
                    <button type="submit" disabled class="flex h-12 items-center justify-center rounded-lg bg-disabled px-5 text-title-3 font-semibold text-white">{{ __('Envoyer la demande') }}</button>
                @endif
                <a href="{{ route('client.rentals', ['onglet' => \App\Domain\CustomerPortal\Rentals\MyRentals::TAB_CURRENT]) }}"
                   class="text-center text-body font-semibold text-lagon-700 underline underline-offset-2">{{ __('Annuler') }}</a>
            </form>
        @endif
    </section>
</x-client.layout>
