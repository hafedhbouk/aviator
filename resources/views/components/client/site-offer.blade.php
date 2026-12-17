{{-- client.site-offer : offre du moment (App\Domain\Site\PublicOffer, D129). Contenu seulement :
     aucun prix calculé, aucune remise appliquée (D124). imageRoute : voir client.site-content. --}}
@props(['offer', 'imageRoute' => 'public-files.show'])
<article {{ $attributes->class('flex flex-col gap-2 overflow-hidden rounded-xl border border-line bg-surface p-4') }}>
    @if ($offer->image !== null)
        <img src="{{ route($imageRoute, ['path' => $offer->image], absolute: false) }}" alt="" loading="lazy" class="aspect-video w-full rounded-lg object-cover">
    @endif
    <h3 class="font-display text-title-3 font-bold text-marine">{{ $offer->title }}</h3>
    @php($text = \App\Domain\CustomerPortal\Pages\PublicText::parse($offer->text))
    @if ($text !== null)
        <x-client.public-text :text="$text" />
    @endif
    <p class="text-caption text-muted tabular-nums">{{ __('Jusqu\'au :date', ['date' => $offer->endsOn->format('d/m/Y')]) }}</p>
</article>
