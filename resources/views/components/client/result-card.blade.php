{{-- client.result-card (C-Resultats) : catégorie disponible pour la recherche. Prix de la
     période et caution calculés par OnlineBooking (RG-18), jamais ici.
     Props : result (App\Domain\CustomerPortal\Booking\AvailableCategory), url (devis). --}}
@props(['result', 'url'])
@php($category = $result->category)
<article {{ $attributes->class('flex flex-col overflow-hidden rounded-xl border border-line bg-surface') }}>
    <x-av.vehicle-image :kind="$category->illustration" :photo="$category->photoUrl" format="card"
                        :alt="'Catégorie '.$category->name" />
    <div class="flex flex-col gap-2 p-3.5">
        <div class="flex items-baseline justify-between gap-3">
            <h2 class="font-display text-title-2 font-bold text-ink">{{ $category->name }}</h2>
            @if ($result->dailyAmount !== null)
                <span class="shrink-0 text-label text-muted tabular-nums">{{ \App\Support\Ui\Format::money($result->dailyAmount) }} / jour</span>
            @endif
        </div>
        @if ($category->exampleModels)
            <p class="text-label text-muted">{{ $category->exampleModels }} ou similaire</p>
        @endif
        @if ($category->equipment !== [])
            <ul class="flex flex-wrap gap-1.5" aria-label="Équipements">
                @foreach ($category->equipment as $item)
                    <li class="rounded-sm bg-bg px-2 py-0.5 text-caption text-ink-700">{{ $item }}</li>
                @endforeach
            </ul>
        @endif
        <div class="mt-1 flex items-center justify-between gap-3 border-t border-line-soft pt-3">
            <div class="flex flex-col">
                <strong class="font-display text-title-1 font-extrabold text-marine tabular-nums">{{ \App\Support\Ui\Format::money($result->totalExcludingTax) }}</strong>
                <span class="text-caption text-muted">HT pour {{ \App\Domain\CustomerPortal\Booking\OnlineBooking::daysLabel($result->billableDays) }}@if ($result->deposit !== null) · caution {{ \App\Support\Ui\Format::money($result->deposit) }}@endif</span>
            </div>
            <a href="{{ $url }}" class="flex h-12 shrink-0 items-center rounded-lg bg-lagon px-5 text-title-3 font-semibold text-white hover:bg-lagon-700"
               aria-label="Choisir la catégorie {{ $category->name }}">Choisir</a>
        </div>
    </div>
</article>
