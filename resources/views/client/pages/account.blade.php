{{-- C-Compte (docs/ui/ecrans/18-espace-client.md). TODO(L2 à L5) : coordonnées, documents,
     conducteurs, notifications et données personnelles. --}}
<x-client.layout title="Mon compte">
    <section class="flex items-center gap-3 px-4 py-5">
        <h1 class="font-display text-title-1 font-extrabold text-marine">{{ $account?->name }}</h1>
    </section>
</x-client.layout>
