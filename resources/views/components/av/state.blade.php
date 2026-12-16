{{-- x-av.state (docs/ui/02-composants.md §2) : état d'écran ou de bloc, centré.
     kind : loading · empty · no-result · error · success · forbidden · pending · locked.
     « loading » affiche des squelettes (rows lignes grises), jamais une toupie plein écran.
     page : l'état est toute la page, son titre devient le h1 de l'écran. --}}
@props(['kind' => 'empty', 'title' => null, 'rows' => 3, 'action' => null, 'page' => false])
@php
    $heading = $page ? 'h1' : 'p';
    [$tone, $glyph] = match ($kind) {
        'success' => [\App\Support\Ui\Tone::Success, '✓'],
        'error' => [\App\Support\Ui\Tone::Danger, '!'],
        'forbidden' => [\App\Support\Ui\Tone::Danger, '■'],
        'pending' => [\App\Support\Ui\Tone::Approval, '◷'],
        'locked' => [\App\Support\Ui\Tone::Dark, '▣'],
        'no-result' => [\App\Support\Ui\Tone::Neutral, '○'],
        default => [\App\Support\Ui\Tone::Info, '◆'],
    };
@endphp
@if ($kind === 'loading')
    <div role="status" aria-live="polite" {{ $attributes->class('av-state-loading flex flex-col gap-3') }}>
        <span class="sr-only">{{ $title ?? 'Chargement…' }}</span>
        @for ($i = 0; $i < $rows; $i++)
            <div aria-hidden="true" class="h-12 animate-pulse rounded-md bg-neutral-50"></div>
        @endfor
    </div>
@else
    <div role="{{ in_array($kind, ['error', 'forbidden'], true) ? 'alert' : 'status' }}"
         {{ $attributes->class(['av-state flex flex-col items-center gap-3 px-6 py-10 text-center', 'rounded-lg bg-marine-50' => $kind === 'locked']) }}>
        <span aria-hidden="true" class="{{ $tone->softCircleClasses() }} flex size-12 items-center justify-center rounded-pill text-title-2 font-bold">{{ $glyph }}</span>
        @if (filled($title))
            <{{ $heading }} class="text-title-3 font-semibold text-ink">{{ $title }}</{{ $heading }}>
        @endif
        @if ($slot->isNotEmpty())
            <div class="max-w-prose text-body text-muted">{{ $slot }}</div>
        @endif
        @if ($action)
            <div class="mt-1">{{ $action }}</div>
        @endif
    </div>
@endif
