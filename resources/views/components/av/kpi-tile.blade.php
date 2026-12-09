{{-- x-av.kpi-tile (docs/ui/02-composants.md §4) : libellé, valeur tabulaire, variation, note.
     Variante filtre (active non nul) : bordure lagon 2 px et fond row-selected quand active, role="tab" + aria-selected.
     La variation est colorée selon le sens métier (variationTone), pas selon le signe. --}}
@props(['label', 'value', 'note' => null, 'variation' => null, 'variationTone' => null, 'tone' => null, 'href' => null, 'active' => null, 'info' => null])
@php
    $valueTone = $tone instanceof \App\Support\Ui\Tone ? $tone : \App\Support\Ui\Tone::tryFrom((string) $tone);
    $variationTone = $variationTone instanceof \App\Support\Ui\Tone ? $variationTone : \App\Support\Ui\Tone::tryFrom((string) $variationTone);
    $tag = $href !== null ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href !== null) href="{{ $href }}" @endif
    @if ($active !== null) role="tab" aria-selected="{{ $active ? 'true' : 'false' }}" @endif
    {{ $attributes->class([
        'av-kpi-tile flex min-w-0 flex-col gap-1 rounded-lg bg-surface px-4 py-3 sm:px-5 sm:py-4',
        'border-2 border-lagon bg-row-selected' => $active === true,
        'border border-line' => $active !== true,
        'transition duration-150 ease-out hover:shadow-md' => $href !== null,
    ]) }}>
    <span class="flex items-center gap-1 text-label text-ink-700">
        {{ $label }}
        @if (filled($info))
            <span title="{{ $info }}" aria-label="{{ $info }}" class="text-muted">ⓘ</span>
        @endif
    </span>
    <span @class(['text-title-2 font-bold tabular sm:text-kpi', $valueTone?->textClass() ?? 'text-marine'])>{{ $value }}</span>
    @if (filled($variation))
        <span @class(['text-caption font-semibold', $variationTone?->textClass() ?? 'text-muted'])>{{ $variation }}</span>
    @endif
    @if (filled($note))
        <span class="text-caption text-muted">{{ $note }}</span>
    @endif
</{{ $tag }}>
