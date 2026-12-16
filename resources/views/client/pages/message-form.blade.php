{{-- C-Messages › « + Nouveau message » (L-18), en page : type de demande, location concernée,
     objet, message. Envoi : App\Domain\CustomerPortal\Messages\MyMessages. Le bouton « + Photo »
     de la maquette n'est pas repris (écart, docs/espace_client/contenus_et_ecarts.md §2). --}}
@php
    /** @var \App\Domain\CustomerPortal\Messages\MessageForm $form */
    $m = \App\Domain\CustomerPortal\Messages\MyMessages::class;
    $typeError = $errors->first($m::FIELD_TYPE);
    $rentalError = $errors->first($m::FIELD_RENTAL);
    $bodyError = $errors->first($m::FIELD_BODY);
    $selectedType = old($m::FIELD_TYPE, request()->query($m::FIELD_TYPE, \App\Enums\CustomerMessageType::Question->value));
@endphp
<x-client.layout :title="__('Nouveau message')" :back="['url' => route('client.messages'), 'label' => __('Messages')]">
    <x-client.form-card :title="__('Nouveau message')" :subtitle="__('L\'agence vous répond dans « Messages » ; vous êtes prévenu par notification.')">
        <form method="POST" action="{{ route('client.messages.store') }}" class="flex flex-col gap-4 rounded-xl border-2 border-lagon bg-surface p-3.5" novalidate>
            @csrf
            <fieldset class="flex flex-col gap-2" @if ($typeError) aria-describedby="champ-type-erreur" @endif>
                <legend class="mb-1.5 text-label font-semibold text-ink-700">{{ __('Type de demande') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($form->types as $value => $label)
                        <label class="flex h-11 cursor-pointer items-center rounded-pill border border-line-strong bg-surface px-3 text-label font-semibold text-ink-700 has-checked:border-marine has-checked:bg-marine has-checked:text-white has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-lagon">
                            <input type="radio" name="{{ $m::FIELD_TYPE }}" value="{{ $value }}" class="sr-only" @checked($selectedType === $value)>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
                @if ($typeError)
                    <span id="champ-type-erreur" class="text-caption font-semibold text-danger-700">{{ $typeError }}</span>
                @endif
            </fieldset>

            <div class="flex flex-col gap-1.5">
                <label for="champ-location" class="text-label font-semibold text-ink-700">{{ __('Location concernée') }}</label>
                <select id="champ-location" name="{{ $m::FIELD_RENTAL }}"
                        @if ($rentalError) aria-invalid="true" aria-describedby="champ-location-erreur" @endif
                        @class(['h-12 w-full rounded-lg border bg-surface px-3 text-input text-ink focus:outline-2 focus:outline-offset-0 focus:outline-lagon', 'border-danger' => $rentalError, 'border-line-strong' => ! $rentalError])>
                    <option value="">{{ __('Aucune en particulier') }}</option>
                    @foreach ($form->rentals as $value => $label)
                        <option value="{{ $value }}" @selected(old($m::FIELD_RENTAL) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @if ($rentalError)
                    <span id="champ-location-erreur" class="text-caption font-semibold text-danger-700">{{ $rentalError }}</span>
                @endif
            </div>

            <x-client.field :name="$m::FIELD_SUBJECT" :label="__('Objet')" maxlength="{{ $m::MAX_SUBJECT }}" required />

            <div class="flex flex-col gap-1.5">
                <label for="champ-message" class="text-label font-semibold text-ink-700">{{ __('Message') }}</label>
                <textarea id="champ-message" name="{{ $m::FIELD_BODY }}" rows="5" required maxlength="{{ $m::MAX_BODY }}" placeholder="{{ __('Votre message…') }}"
                          @if ($bodyError) aria-invalid="true" aria-describedby="champ-message-erreur" @endif
                          @class(['min-h-24 w-full rounded-lg border bg-surface px-3 py-2.5 text-input text-ink focus:outline-2 focus:outline-offset-0 focus:outline-lagon', 'border-danger' => $bodyError, 'border-line-strong' => ! $bodyError])>{{ old($m::FIELD_BODY) }}</textarea>
                @if ($bodyError)
                    <span id="champ-message-erreur" class="text-caption font-semibold text-danger-700">{{ $bodyError }}</span>
                @endif
            </div>

            <x-av.button type="submit" size="xl" block>{{ __('Envoyer') }}</x-av.button>
        </form>
    </x-client.form-card>
</x-client.layout>
