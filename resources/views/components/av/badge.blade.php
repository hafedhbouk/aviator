{{-- x-av.badge (docs/ui/02-composants.md §2) : pastille glyphe + libellé, jamais la couleur seule.
     Props : status (App\Support\Ui\PresentsStatus : enum ou état dérivé), ou tone + label + glyph.
     Les glyphes ◐ et ◷ dépendent de la police du téléphone : remplacés par une petite icône SVG (01-fondations §7). --}}
@props(['status' => null, 'tone' => null, 'label' => null, 'glyph' => null])
@php
    /** @var \App\Support\Ui\PresentsStatus|null $status */
    $tone = $status?->tone() ?? ($tone instanceof \App\Support\Ui\Tone ? $tone : \App\Support\Ui\Tone::tryFrom((string) $tone) ?? \App\Support\Ui\Tone::Neutral);
    $label = $status?->label() ?? $label;
    $glyph = $status?->glyph() ?? $glyph;
@endphp
<span {{ $attributes->class(['av-badge inline-flex items-center gap-1 rounded-pill px-2 py-0.5 text-caption font-semibold whitespace-nowrap', $tone->badgeClasses()]) }}>
    @if ($glyph === '◷')
        <svg aria-hidden="true" viewBox="0 0 16 16" class="size-3 shrink-0" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"><circle cx="8" cy="8" r="6.25"/><path d="M8 4.5V8l2.5 1.5"/></svg>
    @elseif ($glyph === '◐')
        <svg aria-hidden="true" viewBox="0 0 16 16" class="size-3 shrink-0"><circle cx="8" cy="8" r="6.25" fill="none" stroke="currentColor" stroke-width="1.75"/><path d="M8 1.75a6.25 6.25 0 0 1 0 12.5z" fill="currentColor"/></svg>
    @elseif (filled($glyph))
        <span aria-hidden="true">{{ $glyph }}</span>
    @endif
    <span>{{ $label }}</span>
</span>
