{{-- File d'approbations (BO-Dashboard-SA zone 2, BO-Dashboard-SA-Mobile) : fond approval-50, bordure approval-200.
     Absente s'il n'y a aucune demande (état « vide » de la fiche). --}}
@php
    /** @var \App\Filament\Widgets\ApprovalQueue $this */
    $requests = $this->requests();
@endphp
<x-filament-widgets::widget>
    @if ($requests !== [])
        <section aria-labelledby="approval-queue-title" class="flex flex-col gap-3 rounded-lg border border-approval-200 bg-approval-50 p-5">
            <header class="flex items-center justify-between gap-3">
                <h2 id="approval-queue-title" class="flex items-center gap-2 text-title-3 font-semibold text-approval-700">
                    <x-av.badge tone="approval" glyph="◷" :label="(string) count($requests)" />
                    {{ count($requests) === 1 ? 'demande attend votre approbation' : 'demandes attendent votre approbation' }}
                </h2>
                <a href="{{ \App\Filament\Resources\ApprovalRequests\ApprovalRequestResource::getUrl() }}" class="text-label font-semibold text-lagon-700 hover:underline">Tout voir</a>
            </header>
            @foreach ($requests as $request)
                <x-av.approval-card
                    :type="$request['type']"
                    :subject="$request['subject']"
                    :agency="$request['agency']"
                    :requester="$request['requester']"
                    :at="$request['at']"
                    :reason="$request['reason']"
                    :amount="$request['amount']"
                    :href="$request['url']"
                    wire:key="approval-{{ $request['id'] }}">
                    <x-slot:actions>
                        {{ ($this->rejectAction)(['request' => $request['id']]) }}
                        {{ ($this->approveAction)(['request' => $request['id']]) }}
                    </x-slot:actions>
                </x-av.approval-card>
            @endforeach
        </section>
    @endif

    <x-filament-actions::modals />
</x-filament-widgets::widget>
