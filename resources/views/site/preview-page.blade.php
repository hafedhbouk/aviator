{{-- Aperçu du brouillon d'une page (D127), super admin seul (SitePreviewController). --}}
<x-client.layout :title="'Aperçu : '.$page->key->label()">
    <div class="px-4 pt-4">
        <x-av.alert tone="warning" title="Aperçu du brouillon enregistré">Les visiteurs ne voient pas cette version tant qu'elle n'est pas publiée.</x-av.alert>
    </div>
    @if ($page->key === \App\Enums\SitePageKey::Home)
        <x-client.site-highlights :content="$content" class="pb-6" />
    @elseif ($page->key->hasServiceCards())
        <section class="flex flex-col gap-3.5 px-4 py-4">
            <h1 class="font-display text-title-1 font-extrabold text-marine">{{ $content->title }}</h1>
            @if ($content->intro !== null)
                <p class="text-body text-ink-700">{{ $content->intro }}</p>
            @endif
            <x-client.service-cards :content="$content" image-route="filament.admin.site.preview.image" />
        </section>
    @else
        <x-client.site-content :content="$content" image-route="filament.admin.site.preview.image" :collapsible="$page->key === \App\Enums\SitePageKey::Faq">
            <h1 class="font-display text-title-1 font-extrabold text-marine">{{ $content->title }}</h1>
        </x-client.site-content>
    @endif
</x-client.layout>
