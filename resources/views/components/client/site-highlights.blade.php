{{-- client.site-highlights : atouts de l'accueil (page « home » du site public, D127), dans
     l'ordre choisi par le super admin. Texte simple échappé.
     Prop : content (App\Domain\Site\SiteContent). --}}
@props(['content'])
<section aria-labelledby="atouts" {{ $attributes->class('flex flex-col gap-3 px-4 pt-6') }}>
    <h2 id="atouts" class="font-display text-title-2 font-bold text-marine">{{ $content->title }}</h2>
    @if ($content->intro !== null)
        <p class="text-body text-ink-700">{{ $content->intro }}</p>
    @endif
    <ul class="grid gap-3 sm:grid-cols-2">
        @foreach ($content->blocks as $block)
            <li class="flex flex-col gap-1.5 rounded-xl border border-line bg-surface p-4">
                <h3 class="font-display text-title-3 font-bold text-ink">{{ $block['title'] }}</h3>
                @php($text = \App\Domain\CustomerPortal\Pages\PublicText::parse($block['text']))
                @if ($text !== null)
                    <x-client.public-text :text="$text" />
                @endif
            </li>
        @endforeach
    </ul>
</section>
