{{-- C-Locations › Modifier une réservation (L-11, D116) : dates et options, aperçu du prix par
     le serveur (formulaire GET), puis enregistrement ou demande à l'agence (POST).
     Règles : App\Domain\CustomerPortal\Rentals\ReservationChanges. --}}
@php
    /** @var \App\Domain\CustomerPortal\Rentals\ChangeForm $form */
    $f = \App\Support\Ui\Format::class;
    $fields = ['depart' => 'Départ', 'retour' => 'Retour'];
    $selected = collect($form->options)->filter(fn (array $option): bool => $option['selected'])->pluck('code')->all();
@endphp
<x-client.layout title="Modifier la réservation" :back="['url' => route('client.rentals'), 'label' => 'Mes locations']">
    <x-client.form-card title="Modifier la réservation" :subtitle="$form->number.' · '.$form->category.' ou similaire'">
        <dl class="flex flex-col rounded-xl border border-line bg-surface text-body">
            <div class="flex justify-between gap-3 px-3.5 py-2.5"><dt class="text-muted">Départ actuel</dt><dd class="tabular-nums text-ink">{{ $f::dateTime($form->startsAt) }}</dd></div>
            <div class="flex justify-between gap-3 border-t border-line-soft px-3.5 py-2.5"><dt class="text-muted">Retour actuel</dt><dd class="tabular-nums text-ink">{{ $f::dateTime($form->endsAt) }}</dd></div>
            <div class="flex justify-between gap-3 border-t border-line-soft px-3.5 py-2.5"><dt class="text-muted">Total location HT</dt><dd class="tabular-nums text-ink">{{ $f::money($form->currentTotal) }}</dd></div>
        </dl>

        @if ($form->pendingRequest !== null)
            <x-av.alert tone="info">{{ $form->pendingRequest->label() }} déjà demandée : l'agence vous répond par notification.</x-av.alert>
        @else
            @error('reservation')
                <x-av.alert tone="danger">{{ $message }}</x-av.alert>
            @enderror
            @if ($form->direct)
                <x-av.alert tone="info">Modification enregistrée tout de suite jusqu'au {{ $f::dateTime($form->deadline) }}, selon les disponibilités.</x-av.alert>
            @else
                <x-av.alert tone="warning">Votre demande est transmise à l'agence, qui vous répond par notification. Le prix ci-dessous est indicatif.</x-av.alert>
            @endif

            <form method="GET" action="{{ route('client.reservations.change', ['reservation' => $form->publicId]) }}" class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4">
                @foreach ($fields as $field => $label)
                    <div class="flex flex-col gap-1.5">
                        <label for="modif-{{ $field }}" class="text-label font-semibold text-ink-700">{{ $label }}</label>
                        <input type="datetime-local" id="modif-{{ $field }}" name="{{ $field }}" required step="900" value="{{ old($field, $form->values[$field]) }}"
                               @error($field) aria-invalid="true" aria-describedby="modif-{{ $field }}-erreur" @enderror
                               @class([
                                   'h-12.5 w-full rounded-lg border bg-surface px-3 text-input tabular-nums text-ink',
                                   'focus:outline-2 focus:outline-offset-0 focus:outline-lagon',
                                   'border-danger' => $errors->has($field),
                                   'border-line-strong' => ! $errors->has($field),
                               ])>
                        @error($field)
                            <span id="modif-{{ $field }}-erreur" class="text-caption font-semibold text-danger-700">{{ $message }}</span>
                        @enderror
                    </div>
                @endforeach
                @if ($form->options !== [])
                    <fieldset class="flex flex-col">
                        <legend class="pb-1.5 text-label font-semibold text-ink-700">Options</legend>
                        @foreach ($form->options as $option)
                            <label class="flex min-h-12 cursor-pointer items-center justify-between gap-3 border-t border-line-soft py-2 first-of-type:border-t-0">
                                <span class="flex flex-col">
                                    <span class="text-body text-ink">{{ $option['label'] }}</span>
                                    <span class="text-caption text-muted tabular-nums">{{ $f::money($option['unit_amount']) }} HT {{ $option['per_day'] ? '/ jour' : '· forfait' }}</span>
                                </span>
                                <input type="checkbox" name="options[]" value="{{ $option['code'] }}" @checked($option['selected']) class="size-5 accent-lagon">
                            </label>
                        @endforeach
                    </fieldset>
                @endif
                <x-av.button type="submit" variant="secondary" size="xl" block>Voir le nouveau prix</x-av.button>
            </form>

            @if ($form->preview !== null)
                <section aria-labelledby="nouveau-prix" class="overflow-hidden rounded-xl border border-line bg-surface" aria-live="polite">
                    <h2 id="nouveau-prix" class="px-3.5 pt-3.5 pb-2 font-display text-title-3 font-bold text-ink">{{ $form->direct ? 'Nouveau prix' : 'Prix indicatif' }}</h2>
                    <dl class="flex flex-col">
                        <div class="flex justify-between gap-3 px-3.5 py-2.5 text-body">
                            <dt class="text-ink-700">Location · {{ \App\Domain\CustomerPortal\Booking\OnlineBooking::daysLabel($form->preview->billableDays()) }}</dt>
                            <dd class="shrink-0 tabular-nums text-ink">{{ $f::money($form->preview->rentalAmount) }}</dd>
                        </div>
                        @foreach ($form->preview->options as $line)
                            <div class="flex justify-between gap-3 px-3.5 py-2.5 text-body">
                                <dt class="text-ink-700">{{ $line['label'] }}</dt>
                                <dd class="shrink-0 tabular-nums text-ink">{{ $f::money($line['amount']) }}</dd>
                            </div>
                        @endforeach
                        <div class="flex items-baseline justify-between gap-3 border-t border-line bg-bg px-3.5 py-3">
                            <dt class="text-body font-bold text-ink">Total location HT</dt>
                            <dd class="font-display text-title-2 font-extrabold text-marine tabular-nums">{{ $f::money($form->preview->totalExcludingTax) }}</dd>
                        </div>
                    </dl>
                    <form method="POST" action="{{ route('client.reservations.change.store', ['reservation' => $form->publicId]) }}" class="border-t border-line p-3.5">
                        @csrf
                        <input type="hidden" name="depart" value="{{ $form->values['depart'] }}">
                        <input type="hidden" name="retour" value="{{ $form->values['retour'] }}">
                        @foreach ($selected as $code)
                            <input type="hidden" name="options[]" value="{{ $code }}">
                        @endforeach
                        <x-av.button type="submit" size="xl" block>{{ $form->direct ? 'Enregistrer la modification' : 'Envoyer la demande à l\'agence' }}</x-av.button>
                    </form>
                </section>
            @endif
        @endif
        <p class="text-center text-body"><a href="{{ route('client.rentals') }}" class="text-lagon-700 underline underline-offset-2">Retour à mes locations</a></p>
    </x-client.form-card>
</x-client.layout>
