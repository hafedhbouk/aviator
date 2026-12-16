{{-- Aperçu du brouillon d'une page (D127), super admin seul (SitePreviewController). --}}
<x-client.layout :title="'Aperçu : '.$page->key->label()">
    <div class="px-4 pt-4">
        <x-av.alert tone="warning" title="Aperçu du brouillon enregistré">Les visiteurs ne voient pas cette version tant qu'elle n'est pas publiée.</x-av.alert>
    </div>
    <x-client.site-content :content="$content" image-route="filament.admin.site.preview.image" />
</x-client.layout>
