{{-- x-av.tabbar (03-navigation §1) : barre d'onglets du smartphone (< 768 px), 5 entrées au plus.
     « Plus » ouvre le menu complet (barre latérale de Filament). --}}
@props(['tabs'])
<nav aria-label="Navigation principale" {{ $attributes->class('av-tabbar fixed inset-x-0 bottom-0 z-30 flex border-t border-line bg-surface pb-2 md:hidden') }}>
    @foreach ($tabs as $tab)
        <a href="{{ $tab['url'] }}"
           @if ($tab['active']) aria-current="page" @endif
           @class([
               'flex min-h-14 flex-1 flex-col items-center justify-center gap-1 pt-2 text-caption',
               'font-bold text-lagon-700' => $tab['active'],
               'text-muted' => ! $tab['active'],
           ])>
            <x-filament::icon :icon="$tab['icon']" class="size-6" />
            <span>{{ $tab['label'] }}</span>
        </a>
    @endforeach
    <button type="button"
            x-data="{}"
            x-on:click="$store.sidebar.open($event.currentTarget)"
            aria-controls="fi-main-sidebar"
            class="flex min-h-14 flex-1 flex-col items-center justify-center gap-1 pt-2 text-caption text-muted">
        <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedEllipsisHorizontal" class="size-6" />
        <span>Plus</span>
    </button>
</nav>
