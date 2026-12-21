{{-- Barre de contact fixe sur téléphone et tablette (D136, maquettes docs/ui/site/) : appeler et
     WhatsApp ; simples liens, sans script. Absente sans numéro. --}}
@php
    $phone = \App\Http\Client\SiteShell::phone();
    $whatsapp = \App\Http\Client\SiteShell::whatsapp();
@endphp
@if ($phone !== null || $whatsapp !== null)
    {{-- Repère « complémentaire » : la barre fixe reste dans un repère de page (revue R7, axe « region »). --}}
    <aside aria-label="{{ __('Nous joindre') }}" @class(['fixed inset-x-0 bottom-0 z-20 grid gap-2 border-t border-line bg-surface p-3 shadow-lg xl:hidden', 'grid-cols-2' => $phone !== null && $whatsapp !== null])>
        @if ($phone !== null)
            <a href="{{ $phone['href'] }}" class="flex h-12 items-center justify-center gap-2 rounded-lg border border-line-strong text-body font-semibold text-marine">
                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedPhone" class="size-5" />{{ __('Appeler') }}
            </a>
        @endif
        @if ($whatsapp !== null)
            <a href="{{ $whatsapp['href'] }}" rel="noopener" class="flex h-12 items-center justify-center gap-2 rounded-lg bg-success text-body font-semibold text-white">
                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedChatBubbleOvalLeftEllipsis" class="size-5" />{{ __('WhatsApp') }}
            </a>
        @endif
    </aside>
@endif
