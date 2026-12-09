{{-- Carte du tableau de bord en erreur (fiche UI 10, état « Erreur ») : le reste de la page reste utilisable. --}}
<x-av.card :title="$title">
    <x-av.state kind="error" title="Indicateur indisponible" class="py-6">
        <x-av.button variant="link" size="sm" wire:click="retry">Réessayer</x-av.button>
    </x-av.state>
</x-av.card>
