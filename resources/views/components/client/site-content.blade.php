{{-- client.site-content : page du site public (App\Domain\Site\SiteContent, D127), titre,
     introduction et blocs dans l'ordre choisi. Texte simple échappé (PublicText) ; image
     décorative. imageRoute : route qui sert l'image (publique, ou aperçu du super admin). --}}
@props(['content', 'imageRoute' => 'public-files.show'])
<section class="flex flex-col gap-3.5 px-4 py-4">
    <h1 class="font-display text-title-1 font-extrabold text-marine">{{ $content->title }}</h1>
    @if ($content->intro !== null)
        <p class="text-body text-ink-700">{{ $content->intro }}</p>
    @endif
    @foreach ($content->blocks as $block)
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
