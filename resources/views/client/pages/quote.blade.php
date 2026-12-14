{{-- C-Devis (docs/ui/ecrans/18-espace-client.md) : devis d'une catégorie pour la recherche (L-08).
     Tous les montants viennent d'OnlineBooking::quote (QuoteCalculator du comptoir, RG-18) ; les
     options se choisissent dans un formulaire GET, recalculé par le serveur à chaque changement.
     Visiteur : « Réserver » passe par la connexion et revient à ce devis ; client connecté :
     réservation envoyée à BookingController::store (PlaceOnlineReservation).
     Le bloc « Démonstration » de la maquette n'existe pas (CLAUDE.md). --}}
@php
    $f = \App\Support\Ui\Format::class;
    $criteria = $quote->criteria;
    $period = $criteria->period;
    $category = $quote->category;
    $search = $criteria->query();
    $here = $search + ['categorie' => $category->code, 'options' => $quote->selectedOptionCodes()];
    $account = app(\App\Domain\CustomerPortal\CustomerPortal::class)->account();
@endphp
<x-client.layout :title="__('Devis :name', ['name' => $category->name])" :tabs="false" :back="['url' => route('client.results', $search), 'label' => __('Résultats')]">
    <div class="flex flex-col gap-3 px-4 pt-4 pb-36">
        <section class="flex items-center gap-3 rounded-xl border border-line bg-surface p-3" aria-label="{{ __('Votre recherche') }}">
            <x-av.vehicle-image :kind="$category->illustration" :photo="$category->photoUrl" format="planning" :alt="__('Catégorie :name', ['name' => $category->name])" />
            <div class="flex min-w-0 flex-col">
                <h1 class="font-display text-title-3 font-bold text-ink">{{ $category->name }}</h1>
                <span class="text-label text-ink-700 tabular-nums">{{ $criteria->agency->city }} · {{ $period->startsAt->format('d/m') }} {{ $f::time($period->startsAt) }} → {{ $period->endsAt->format('d/m') }} {{ $f::time($period->endsAt) }}</span>
                @if ($category->exampleModels)
                    <span class="truncate text-caption text-muted">{{ __(':example_models ou similaire', ['example_models' => $category->exampleModels]) }}</span>
                @endif
            </div>
        </section>

        @if ($quote->options !== [])
            <form method="GET" action="{{ route('client.quote') }}" class="rounded-xl border border-line bg-surface">
                @foreach ($search + ['categorie' => $category->code] as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <fieldset>
                    <legend class="px-3.5 pt-3.5 pb-2 font-display text-title-3 font-bold text-ink">{{ __('Options') }}</legend>
                    <ul class="divide-y divide-line-soft border-t border-line-soft">
                        @foreach ($quote->options as $option)
                            <li>
                                <label class="flex min-h-14 cursor-pointer items-center justify-between gap-3 px-3.5 py-2.5 has-[:focus-visible]:outline-2 has-[:focus-visible]:-outline-offset-2 has-[:focus-visible]:outline-lagon">
                                    <span class="flex flex-col">
                                        <span class="text-body font-semibold text-ink">{{ $option['label'] }}</span>
                                        <span class="text-caption text-muted tabular-nums">{{ $option['per_day'] ? __(':amount HT / jour', ['amount' => $f::money($option['unit_amount'])]) : __(':amount HT · forfait', ['amount' => $f::money($option['unit_amount'])]) }}</span>
                                    </span>
                                    <input type="checkbox" role="switch" name="options[]" value="{{ $option['code'] }}" data-autosubmit
                                           @checked($option['selected']) class="peer sr-only">
                                    <span aria-hidden="true" class="relative h-6.5 w-11 shrink-0 rounded-pill bg-line-strong transition-colors peer-checked:bg-lagon after:absolute after:top-0.75 after:left-0.75 after:size-5 after:rounded-pill after:bg-surface after:transition-transform peer-checked:after:translate-x-4.5"></span>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                </fieldset>
                <noscript>
                    <div class="border-t border-line-soft p-3.5">
                        <button type="submit" class="flex h-12 w-full items-center justify-center rounded-lg border border-line-strong text-body font-semibold text-marine">{{ __('Recalculer le devis') }}</button>
                    </div>
                </noscript>
            </form>
        @endif

        <section aria-labelledby="devis" class="overflow-hidden rounded-xl border border-line bg-surface" aria-live="polite">
            <h2 id="devis" class="px-3.5 pt-3.5 pb-2 font-display text-title-3 font-bold text-ink">{{ __('Votre devis') }}</h2>
            <dl class="flex flex-col">
                @foreach ($quote->lines as $line)
                    <div class="flex justify-between gap-3 px-3.5 py-2.5 text-body">
                        <dt class="text-ink-700">{{ $line['label'] }}@if ($loop->first && $quote->dailyAmount !== null) × {{ $f::money($quote->dailyAmount) }}@endif</dt>
                        <dd class="shrink-0 tabular-nums text-ink">{{ $f::money($line['amount']) }}</dd>
                    </div>
                @endforeach
                <div class="flex items-baseline justify-between gap-3 border-t border-line bg-bg px-3.5 py-3">
                    <dt class="text-body font-bold text-ink">{{ __('Total location HT') }}</dt>
                    <dd class="font-display text-title-2 font-extrabold text-marine tabular-nums">{{ $f::money($quote->totalExcludingTax) }}</dd>
                </div>
            </dl>
            <div class="flex flex-col gap-2 border-t border-line px-3.5 py-3 text-label text-ink-700">
                @if ($quote->taxes !== null)
                    <p>{{ __('Taxes comprises, à régler à l\'agence :') }} <strong class="tabular-nums">{{ $f::money($quote->taxes->netToPay) }}</strong>.</p>
                @else
                    <p>{{ __('Taxes appliquées sur la facture selon la réglementation en vigueur.') }}</p>
                @endif
                <p><strong>{{ __('Caution demandée au départ :') }}</strong>
                    @if ($quote->deposit !== null)
                        <strong class="tabular-nums">{{ $f::money($quote->deposit) }}</strong>{{ __(', versée à l\'agence et rendue au retour si aucun frais.') }}
                    @else
                        {{ __('montant fixé par l\'agence au départ.') }}
                    @endif
                </p>
                <p><strong>{{ __('Modification et annulation :') }}</strong> {{ __('en ligne jusqu\'à :change_deadline_hours h avant le départ. Au-delà du délai, votre demande est transmise à l\'agence.', ['change_deadline_hours' => $quote->changeDeadlineHours]) }}</p>
            </div>
        </section>

        <aside class="flex gap-2.5 rounded-xl bg-cuivre-50 p-3.5 text-body text-ink">
            <span aria-hidden="true" class="text-cuivre-700">◆</span>
            <p><strong class="text-cuivre-700">{{ __('Rien à payer maintenant.') }}</strong> {{ __('Vous réglez la location et la caution à l\'agence de :city, au départ. Apportez votre permis et votre pièce d\'identité.', ['city' => $criteria->agency->city]) }}</p>
        </aside>
    </div>

    <div class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface px-4 pt-3 pb-4">
        <div class="mx-auto flex max-w-3xl flex-col items-center gap-1.5">
            @if ($account === null)
                <a href="{{ route('client.quote.reserve', $here) }}"
                   class="flex h-13 w-full items-center justify-center rounded-lg bg-lagon px-4 text-title-3 font-semibold text-white hover:bg-lagon-700">
                    {{ __('Réserver · :amount_due à régler en agence', ['amount_due' => $f::money($quote->amountDue())]) }}</a>
                <span class="text-caption text-muted">{{ __('Connectez-vous ou créez votre compte pour réserver.') }}</span>
            @else
                <form method="POST" action="{{ route('client.booking.store') }}" class="w-full">
                    @csrf
                    @foreach ($search + ['categorie' => $category->code] as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    @foreach ($quote->selectedOptionCodes() as $code)
                        <input type="hidden" name="options[]" value="{{ $code }}">
                    @endforeach
                    <button type="submit"
                            class="flex h-13 w-full items-center justify-center rounded-lg bg-lagon px-4 text-title-3 font-semibold text-white hover:bg-lagon-700">
                        {{ __('Réserver · :amount_due à régler en agence', ['amount_due' => $f::money($quote->amountDue())]) }}</button>
                </form>
                <span class="text-caption text-muted">{{ __('Réservation au nom de :name', ['name' => $account->name]) }}</span>
            @endif
        </div>
    </div>
</x-client.layout>
