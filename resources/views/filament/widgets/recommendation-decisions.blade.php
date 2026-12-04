{{-- Demandes en attente de BO-Recos (docs/ui/ecrans/15-relation-client.md) : fond approval-50, bordure
     approval-200 ; une carte par demande, « Refuser » puis « Valider la liste noire » ou « Accorder la
     dérogation ». Les décisions passent par DecideApproval ; vide : « Aucune demande en attente ». --}}
@php
    /** @var \App\Filament\Widgets\RecommendationDecisions $this */
    $requests = $this->decisions();
@endphp
<x-filament-widgets::widget>
    <section aria-labelledby="recommendation-decisions-title" class="av-recommendation-decisions overflow-hidden rounded-lg border border-approval-200 bg-surface">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-approval-200 bg-approval-50 px-5 py-4">
            <h2 id="recommendation-decisions-title" class="text-title-3 font-semibold text-approval-700">
                @if ($requests === [])
                    <span aria-hidden="true">●</span> Aucune demande en attente
                @else
                    <span aria-hidden="true">◷</span> <span class="tabular">{{ count($requests) }}</span>
                    {{ count($requests) === 1 ? 'demande attend votre décision' : 'demandes attendent votre décision' }}
                @endif
            </h2>
            <span class="text-caption text-approval-700">décision tracée au journal d'audit</span>
        </header>

        @foreach ($requests as $request)
            <article class="flex flex-col gap-3 border-b border-line-soft px-5 py-4 last:border-b-0 md:flex-row md:items-start" wire:key="decision-{{ $request['id'] }}">
                <span aria-hidden="true" class="flex size-11 shrink-0 items-center justify-center rounded-pill bg-bg text-label font-bold text-marine">{{ $request['initials'] }}</span>
                <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                    <p class="flex flex-wrap items-center gap-2">
                        <x-av.badge tone="neutral" :label="$request['chip']" />
                        <span class="text-title-3 font-semibold text-ink">{{ $request['name'] }}</span>
                        @if ($request['level'])
                            <x-av.badge :status="$request['level']" />
                        @endif
                    </p>
                    <p class="text-body text-ink">{{ $request['text'] }}</p>
                    <p class="text-caption text-muted tabular">{{ $request['meta'] }}</p>
                </div>
                <div class="flex shrink-0 gap-2 max-md:[&>*]:flex-1">
                    {{ ($this->rejectAction)(['request' => $request['id']]) }}
                    {{ ($this->approveAction)(['request' => $request['id'], 'type' => $request['type']]) }}
                </div>
            </article>
        @endforeach

        @if ($this->decided !== [])
            <div class="flex flex-col gap-1 border-t border-line-soft px-5 py-4">
                <h3 class="text-body font-semibold text-ink">Décisions de cette session</h3>
                @foreach ($this->decided as $line)
                    <p class="text-body text-ink-700">{{ $line }}</p>
                @endforeach
            </div>
        @endif
    </section>

    <x-filament-actions::modals />
</x-filament-widgets::widget>
