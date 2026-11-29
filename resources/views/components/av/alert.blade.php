{{-- x-av.alert (docs/ui/02-composants.md §2) : encart pleine largeur, fond -50, bordure -200, rayon 8 px.
     tone : info · success · warning · danger · approval · dark ; role « alert » pour une erreur bloquante, sinon « status ».
     Slots : title (facultatif), le texte, action (bouton secondaire sm ou lien). Un message d'erreur dit comment corriger. --}}
@props(['tone' => 'info', 'title' => null, 'glyph' => null, 'action' => null])
@php
    $tone = $tone instanceof \App\Support\Ui\Tone ? $tone : (\App\Support\Ui\Tone::tryFrom((string) $tone) ?? \App\Support\Ui\Tone::Info);
    $glyph ??= match ($tone) {
        \App\Support\Ui\Tone::Success => '●',
        \App\Support\Ui\Tone::Warning => '▲',
        \App\Support\Ui\Tone::Danger => '!',
        \App\Support\Ui\Tone::Approval => '◷',
        \App\Support\Ui\Tone::Dark => '■',
        default => 'ⓘ',
    };
    $role = in_array($tone, [\App\Support\Ui\Tone::Danger, \App\Support\Ui\Tone::Dark], true) ? 'alert' : 'status';
@endphp
<div role="{{ $role }}" {{ $attributes->class(['av-alert flex items-start gap-3 rounded-lg border px-3.5 py-3 text-body', $tone->alertClasses()]) }}>
    <span aria-hidden="true" class="shrink-0 font-bold">{{ $glyph }}</span>
    <div class="min-w-0 flex-1">
        @if (filled($title))
            <p class="font-semibold">{{ $title }}</p>
        @endif
        @if ($slot->isNotEmpty())
            <div>{{ $slot }}</div>
        @endif
    </div>
    @if ($action)
        <div class="shrink-0">{{ $action }}</div>
    @endif
</div>
