{{-- « Suivi clients » : BO-CRM (docs/ui/ecrans/15-relation-client.md). Lot L8 : bloc
     « Réclamations (K-15) » seul, dans la portée de l'utilisateur (RG-13) : à traiter (échéance
     la plus proche d'abord), puis traitées récemment ; délai moyen : App\Domain\Crm\ComplaintBoard.
     Segments (K-16) et rappels (K-17) au lot L9. --}}
@php
    /** @var \App\Filament\Pages\CustomerFollowUpPage $this */
    $board = $this->board();
    $pending = $board->pending();
    $resolved = $board->recentlyResolved();
    $overdue = $board->overdueCount();
    $rows = $pending->concat($resolved);
@endphp

<x-filament-panels::page>
    <div class="grid grid-cols-1 items-start gap-4 xl:grid-cols-2">
        <x-av.card :title="'Réclamations (K-15)'" class="av-complaints" flush>
            <x-slot:aside>{{ $board->averageDelayLabel() }}</x-slot:aside>
            @if ($overdue > 0)
                <p class="border-b border-line-soft bg-warning-50 px-5 py-2 text-caption font-semibold text-warning-700">
                    <span aria-hidden="true">▲</span> <span class="tabular">{{ $overdue }}</span> {{ $overdue > 1 ? 'réclamations en retard sur leur échéance' : 'réclamation en retard sur son échéance' }}
                </p>
            @endif
            @forelse ($rows as $complaint)
                @php($url = $this->customerUrl($complaint))
                <div class="flex items-start justify-between gap-3 border-b border-line-soft px-5 py-3 last:border-b-0">
                    <div class="flex min-w-0 flex-col gap-1">
                        <p class="text-body font-semibold text-ink">
                            @if ($url !== null)
                                <a href="{{ $url }}" class="hover:underline">{{ $complaint->customer?->displayName() }}</a>
                            @else
                                {{ $complaint->customer?->displayName() }}
                            @endif
                            · {{ $complaint->subject }}
                        </p>
                        <p @class(['text-caption tabular', 'text-ink-700' => ! $complaint->isOverdue(), 'font-semibold text-warning-700' => $complaint->isOverdue()])>{{ $board->details($complaint) }}</p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1">
                        <x-av.badge :status="$complaint->status" />
                        @if ($this->canHandle($complaint))
                            {{ ($this->handleAction)(['complaint' => $complaint->id]) }}
                        @endif
                    </div>
                </div>
            @empty
                <div class="px-5 py-4">
                    <x-av.state kind="empty" title="Aucune réclamation">Une réclamation s'ouvre depuis la fiche du client, par « + Interaction ».</x-av.state>
                </div>
            @endforelse
        </x-av.card>
    </div>
</x-filament-panels::page>
