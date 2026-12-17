{{-- Aperçu du brouillon d'une page (D127), super admin seul (SitePreviewController). --}}
<x-client.layout :title="'Aperçu : '.$page->key->label()">
    <div class="px-4 pt-4">
        <x-av.alert tone="warning" title="Aperçu du brouillon enregistré">Les visiteurs ne voient pas cette version tant qu'elle n'est pas publiée.</x-av.alert>
    </div>
    @if ($page->key === \App\Enums\SitePageKey::Home)
        <x-client.site-highlights :content="$content" class="pb-6" />
    @else
        <x-client.site-content :content="$content" image-route="filament.admin.site.preview.image" :collapsible="$page->key === \App\Enums\SitePageKey::Faq">
            <h1 class="font-display text-title-1 font-extrabold text-marine">{{ $content->title }}</h1>
        </x-client.site-content>
    @endif
</x-client.layout>
