{{-- client.site-content : page du site public (App\Domain\Site\SiteContent, D127) : titre h1 donné par la page (slot),
     introduction et blocs dans l'ordre choisi. Texte simple échappé (PublicText) ; image
     décorative. imageRoute : route qui sert l'image (publique, ou aperçu du super admin) ;
     collapsible : blocs repliés (questions fréquentes), sans script. --}}
@props(['content', 'imageRoute' => 'public-files.show', 'collapsible' => false])
<section class="flex flex-col gap-3.5 px-4 py-4">
    {{ $slot }}
    @if ($content->intro !== null)
        <p class="text-body text-ink-700">{{ $content->intro }}</p>
    @endif
    @foreach ($content->blocks as $block)
        @if ($collapsible)
            <details class="group rounded-xl border border-line bg-surface">
                <summary class="flex min-h-13 cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 [&::-webkit-details-marker]:hidden">
                    <h2 class="text-title-3 font-semibold text-marine">{{ $block['title'] }}</h2>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0 text-muted group-open:rotate-180"><path d="M6 9l6 6 6-6"/></svg>
                </summary>
                @php($answer = \App\Domain\CustomerPortal\Pages\PublicText::parse($block['text']))
                @if ($answer !== null)
                    <x-client.public-text :text="$answer" class="px-4 pb-4" />
                @endif
            </details>
            @continue
        @endif
        <article class="flex flex-col gap-2 overflow-hidden rounded-xl border border-line bg-surface p-4">
            @if ($block['image'] !== null)
                <img src="{{ route($imageRoute, ['path' => $block['image']], absolute: false) }}" alt="" loading="lazy" class="aspect-video w-full rounded-lg object-cover">
            @endif
            <h2 class="font-display text-title-2 font-bold text-marine">{{ $block['title'] }}</h2>
            @php($text = \App\Domain\CustomerPortal\Pages\PublicText::parse($block['text']))
            @if ($text !== null)
                <x-client.public-text :text="$text" />
            @endif
        </article>
    @endforeach
</section>
