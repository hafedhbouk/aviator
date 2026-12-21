{{-- Aperçu des avis clients (D134, D138), super admin seul (SitePreviewController) : publiés ou
     non ; l'accueil n'en montre que les publiés, site ouvert. --}}
<x-client.layout title="Aperçu : avis clients">
    <div class="flex flex-col gap-3.5 px-4 py-4">
        <x-av.alert tone="warning" title="Aperçu des avis">Les visiteurs voient seulement les avis publiés, avec l'accord du client, sur un site ouvert.</x-av.alert>
        <h2 class="font-display text-title-1 font-bold text-marine">Avis de nos clients</h2>
        @if ($testimonials === [])
            <p class="text-body text-muted">Aucun avis enregistré.</p>
        @else
            <x-client.testimonials :testimonials="$testimonials" />
        @endif
    </div>
</x-client.layout>
