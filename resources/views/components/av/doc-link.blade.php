{{-- x-av.doc-link (docs/ui/02-composants.md §4) : lien vers un PDF, étiquette « PDF », nom, action « Imprimer ». --}}
@props(['href', 'label', 'action' => 'Imprimer'])
<a href="{{ $href }}" target="_blank" rel="noopener"
   {{ $attributes->class('av-doc-link flex min-h-13 items-center gap-3 rounded-md border border-line bg-surface px-3 py-2 hover:bg-bg md:min-h-11') }}>
    <span aria-hidden="true" class="rounded-sm border border-danger-700 px-1 text-caption font-bold text-danger-700">PDF</span>
    <span class="min-w-0 flex-1 truncate text-body text-ink">{{ $label }}</span>
    <span class="text-label font-semibold text-lagon-700">{{ $action }}</span>
</a>
