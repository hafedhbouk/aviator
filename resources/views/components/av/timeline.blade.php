{{-- x-av.timeline (docs/ui/02-composants.md §4) : historique vertical (J-05).
     items : list{title, meta, state: done|current|todo}. Point plein lagon = fait, anneau = en cours, gris = à venir. --}}
@props(['items' => []])
<ol {{ $attributes->class('av-timeline flex flex-col') }}>
    @foreach ($items as $item)
        @php $state = $item['state'] ?? 'done'; @endphp
        <li class="relative flex gap-3 pb-4 last:pb-0">
            @unless ($loop->last)
                <span aria-hidden="true" class="absolute start-1.5 top-4 bottom-0 w-0.5 bg-line"></span>
            @endunless
            <span aria-hidden="true" @class([
                'relative mt-0.5 size-3.5 shrink-0 rounded-pill',
                'bg-lagon' => $state === 'done',
                'border-2 border-lagon bg-surface' => $state === 'current',
                'bg-line-strong' => $state === 'todo',
            ])></span>
            <div class="min-w-0">
                <p class="text-label font-semibold text-ink">{{ $item['title'] }}</p>
                @if (filled($item['meta'] ?? null))
                    <p class="text-caption text-muted tabular">{{ $item['meta'] }}</p>
                @endif
            </div>
        </li>
    @endforeach
</ol>
