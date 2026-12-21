{{-- Pied de page du site public (D132, maquettes docs/ui/site/) : marque, coordonnées et
     WhatsApp (D136), puis une colonne par rubrique ; une colonne vide n'est pas affichée. --}}
@php
    $columns = \App\Http\Client\SiteShell::footer();
    $whatsapp = \App\Http\Client\SiteShell::whatsapp();
    $cities = \App\Http\Client\ClientNavigation::agencyCities();
@endphp
<footer class="bg-marine-900">
    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-10 md:grid-cols-2 xl:grid-cols-5 xl:px-10 xl:py-12">
        <div class="flex flex-col gap-3">
            <img src="{{ asset('images/aviator/logo-transparent.svg') }}" alt="{{ __('Aviator Rent Car') }}" class="h-14 w-36 object-cover">
            @if ($cities !== [])
                <p class="text-label text-on-marine">{{ __('Location de voitures à :cities.', ['cities' => implode(', ', $cities)]) }}</p>
            @endif
            @if ($whatsapp !== null)
                <a href="{{ $whatsapp['href'] }}" rel="noopener" class="flex min-h-11 w-fit items-center gap-2 text-body font-semibold text-white tabular-nums">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedChatBubbleOvalLeftEllipsis" class="size-5 text-cuivre" />
                    <span><span class="sr-only">{{ __('WhatsApp') }} </span>{{ $whatsapp['label'] }}</span>
                </a>
            @endif
        </div>
        @foreach ($columns as $column)
            <nav aria-label="{{ $column['title'] }}" class="flex flex-col">
                <h2 class="mb-1 text-caption font-bold tracking-widest text-nav-section">{{ mb_strtoupper($column['title']) }}</h2>
                @foreach ($column['links'] as $link)
                    <a href="{{ $link['url'] }}" class="flex min-h-11 items-center text-label text-nav-ink hover:text-white hover:underline">{{ $link['label'] }}</a>
                @endforeach
            </nav>
        @endforeach
    </div>
    <div class="border-t border-nav-divider">
        <p class="mx-auto max-w-7xl px-4 py-4 text-caption text-nav-section xl:px-10">{{ __('© :year :brand · Aucun paiement en ligne, aucun traceur publicitaire.', ['year' => now()->year, 'brand' => \App\Http\Client\SiteShell::brand()]) }}</p>
    </div>
</footer>
