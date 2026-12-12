{{-- C-Accueil (docs/ui/ecrans/18-espace-client.md) : bandeau et « Comment ça marche ».
     TODO(L6) : carte de recherche (Client\SearchForm) et catégories de l'agence choisie. --}}
<x-client.layout title="Location de voitures">
    <section class="flex flex-col gap-2 bg-marine px-4 pt-5.5 pb-8">
        <span class="text-caption font-bold tracking-widest text-cuivre-200">DJERBA · SFAX · SOUSSE · TUNIS</span>
        <h1 class="font-display text-kpi font-extrabold text-white">Votre voiture de location, réservée en 2 minutes</h1>
        <p class="text-body text-on-marine">Aucun paiement en ligne : vous réglez à l'agence, au départ.</p>
    </section>

    <section aria-labelledby="etapes" class="px-4 py-6">
        <h2 id="etapes" class="sr-only">Comment ça marche</h2>
        <ol class="flex flex-col gap-3 rounded-xl border border-line bg-surface p-4">
            @foreach ([
                ['Choisissez dates et agence', 'Seules les catégories disponibles s\'affichent.'],
                ['Recevez votre devis', 'Prix, options, caution demandée et conditions d\'annulation, avant de réserver.'],
                ['Réglez à l\'agence', 'Location et caution se règlent au départ ; apportez votre permis et votre pièce d\'identité.'],
            ] as [$step, $text])
                <li class="flex gap-3">
                    <span aria-hidden="true" class="flex size-7 shrink-0 items-center justify-center rounded-pill bg-cuivre-50 text-label font-bold text-cuivre-700">{{ $loop->iteration }}</span>
                    <span class="flex flex-col">
                        <strong class="text-body font-bold text-ink">{{ $step }}</strong>
                        <span class="text-body text-muted">{{ $text }}</span>
                    </span>
                </li>
            @endforeach
        </ol>
    </section>
</x-client.layout>
