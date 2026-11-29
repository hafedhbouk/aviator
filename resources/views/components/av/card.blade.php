{{-- Carte du back-office : fond blanc, bordure line, rayon 8 px (01-fondations §4).
     Slots : title (H2 16 px 600), aside (compteur ou lien à droite du titre), le contenu, footer. --}}
@props(['title' => null, 'aside' => null, 'footer' => null, 'flush' => false])
<section {{ $attributes->class('av-card min-w-0 rounded-lg border border-line bg-surface') }}>
    @if (filled($title) || $aside)
        <header class="flex items-center justify-between gap-3 border-b border-line px-5 py-4">
            @if (filled($title))
                <h2 class="text-title-3 font-semibold text-ink">{{ $title }}</h2>
            @endif
            @if ($aside)
                <div class="text-label text-muted">{{ $aside }}</div>
            @endif
        </header>
    @endif
    <div @class(['px-5 py-4' => ! $flush])>{{ $slot }}</div>
    @if ($footer)
        <footer class="border-t border-line px-5 py-3 text-caption text-muted">{{ $footer }}</footer>
    @endif
</section>
