{{-- En-tête du site public en pleine largeur (D132, maquettes docs/ui/site/) : logo, menu,
     téléphone, compte et « Réserver » ; sur téléphone et tablette, menu dans un panneau
     (<details>, sans JavaScript). Logo sur marine-900, filet cuivre (D1).
     account : compte connecté ou null ; initials : ses initiales ; areaOpen : espace client ouvert. --}}
@props(['account' => null, 'initials' => '', 'areaOpen' => false])
@php
    $menu = \App\Http\Client\SiteShell::menu();
    $phone = \App\Http\Client\SiteShell::phone();
@endphp
<header class="relative z-20 border-b-3 border-cuivre bg-marine-900">
    <div class="mx-auto flex h-16 max-w-7xl items-center gap-4 px-4 xl:h-18 xl:gap-6 xl:px-10">
        <a href="{{ route('client.home') }}" class="shrink-0">
            <img src="{{ asset('images/aviator/logo-transparent.svg') }}" alt="{{ __('Aviator Rent Car') }}" class="h-13 w-32 object-cover">
        </a>

        <nav aria-label="{{ __('Menu principal') }}" class="hidden flex-1 items-center gap-1 xl:flex">
            @foreach ($menu as $item)
                <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
                   @class([
                       'rounded-md px-3 py-2 text-body font-semibold hover:bg-marine hover:text-white',
                       'text-white underline underline-offset-4' => $item['active'],
                       'text-nav-ink' => ! $item['active'],
                   ])>{{ $item['label'] }}</a>
            @endforeach
        </nav>

        @if ($phone !== null)
            <a href="{{ $phone['href'] }}" class="hidden items-center gap-2 text-body font-semibold text-white tabular-nums xl:flex">
                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedPhone" class="size-5 text-cuivre" />
                <span><span class="sr-only">{{ __('Appeler le') }} </span>{{ $phone['label'] }}</span>
            </a>
        @endif

        @if ($account !== null)
            <a href="{{ route('client.account') }}" class="ml-auto flex size-11 shrink-0 items-center justify-center rounded-pill bg-cuivre text-body font-bold text-marine-900 xl:ml-0"><span aria-hidden="true">{{ $initials }}</span><span class="sr-only">{{ __('Mon compte, :name', ['name' => $account->name]) }}</span></a>
        @elseif ($areaOpen)
            <a href="{{ route('client.login') }}" class="hidden h-11 items-center gap-2 rounded-md border border-on-marine px-4 text-body font-semibold text-white hover:bg-marine xl:flex">
                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedUser" class="size-4" />{{ __('Se connecter') }}
            </a>
        @endif

        @if ($areaOpen)
            <a href="{{ route('client.home') }}#recherche" @class(['flex h-11 shrink-0 items-center rounded-md bg-lagon px-4 text-body font-semibold text-white hover:bg-lagon-700', 'ml-auto xl:ml-0' => $account === null])>{{ __('Réserver') }}</a>
        @endif

        <details class="group xl:hidden {{ $areaOpen || $account !== null ? '' : 'ml-auto' }}">
            <summary class="flex size-11 cursor-pointer list-none items-center justify-center rounded-md text-white hover:bg-marine [&::-webkit-details-marker]:hidden">
                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedBars3" class="size-6 group-open:hidden" />
                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedXMark" class="hidden size-6 group-open:block" />
                <span class="sr-only">{{ __('Menu') }}</span>
            </summary>
            <div class="absolute inset-x-0 top-full border-t border-nav-divider bg-marine-900 shadow-lg">
                <nav aria-label="{{ __('Menu principal') }}" class="mx-auto flex max-w-7xl flex-col px-4 py-2">
                    @foreach ($menu as $item)
                        <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
                           @class([
                               'flex min-h-12 items-center border-b border-nav-divider text-title-3 font-semibold',
                               'text-white' => $item['active'],
                               'text-nav-ink' => ! $item['active'],
                           ])>{{ $item['label'] }}</a>
                    @endforeach
                    @if ($account === null && $areaOpen)
                        <a href="{{ route('client.login') }}" class="flex min-h-12 items-center gap-2 border-b border-nav-divider text-title-3 font-semibold text-nav-ink">{{ __('Se connecter') }}</a>
                    @endif
                    @if ($phone !== null)
                        <a href="{{ $phone['href'] }}" class="flex min-h-12 items-center gap-2 text-title-3 font-semibold text-white tabular-nums">
                            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedPhone" class="size-5 text-cuivre" />{{ $phone['label'] }}
                        </a>
                    @endif
                </nav>
            </div>
        </details>
    </div>
</header>
