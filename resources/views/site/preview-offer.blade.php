{{-- Aperçu d'une offre du moment (D129), super admin seul (SitePreviewController). --}}
<x-client.layout title="Aperçu : offre du moment">
    <div class="flex flex-col gap-3.5 px-4 py-4">
        <x-av.alert tone="warning" title="Aperçu de l'offre enregistrée">Les visiteurs la voient seulement si elle est publiée, entre ses dates, sur un site ouvert.</x-av.alert>
        <h2 class="font-display text-title-2 font-bold text-marine">Offres du moment</h2>
        <x-client.site-offer :offer="$offer" image-route="filament.admin.site.preview.image" />
    </div>
</x-client.layout>
