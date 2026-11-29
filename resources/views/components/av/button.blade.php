{{-- x-av.button (docs/ui/02-composants.md §1) : <a> si href, sinon <button type="button">.
     variant : primary · secondary · ghost · danger · danger-soft · link ; size : sm (36) · md (40) · lg (48) · xl (52).
     loading : désactive et garde la largeur ; disabled : désactivation réelle, raison affichée à côté par l'appelant. --}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
    'block' => false,
    'loading' => false,
    'disabled' => false,
])
@php
    $isDisabled = $disabled || $loading;
    $classes = [
        'av-btn inline-flex items-center justify-center gap-2 rounded-md font-semibold whitespace-nowrap transition duration-150 ease-out',
        'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lagon',
        match ($size) {
            'sm' => 'h-9 px-3 text-label',
            'lg' => 'h-12 px-5 text-body',
            'xl' => 'h-13 px-6 text-title-3',
            default => 'h-10 px-4 text-body',
        },
        $isDisabled
            ? 'cursor-not-allowed bg-disabled text-subtle'
            : match ($variant) {
                'secondary' => 'border border-line-strong bg-surface text-ink hover:bg-bg',
                'ghost' => 'bg-transparent text-lagon-700 hover:bg-bg',
                'danger' => 'bg-danger text-white hover:bg-danger-700',
                'danger-soft' => 'border border-line-strong bg-surface text-danger-700 hover:bg-danger-50',
                'link' => 'h-auto px-0 text-lagon-700 underline-offset-2 hover:underline',
                default => 'bg-lagon text-white hover:bg-lagon-700',
            },
        'w-full' => $block,
    ];
@endphp
@if ($href !== null && ! $isDisabled)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" @disabled($isDisabled) @if ($loading) aria-busy="true" @endif {{ $attributes->class($classes) }}>
        @if ($loading)
            <x-filament::loading-indicator class="size-4" />
        @endif
        {{ $slot }}
    </button>
@endif
