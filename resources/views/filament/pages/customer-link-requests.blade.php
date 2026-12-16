{{-- « Rattachements en ligne » (L-02, D112) : demandes ouvertes des agences de l'utilisateur,
     App\Domain\Crm\AccountLinkBoard ; décision : App\Domain\Crm\Actions\ReviewAccountLink. --}}
@php
    /** @var \App\Filament\Pages\CustomerLinkRequestsPage $this */
    $requests = $this->board()->open();
@endphp

<x-filament-panels::page>
    <x-av.card title="Demandes à vérifier" flush>
        <x-slot:aside><span class="tabular">{{ $requests->count() }}</span></x-slot:aside>
        @forelse ($requests as $linkRequest)
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-soft px-5 py-3 last:border-b-0">
                <div class="flex min-w-0 flex-col gap-1">
                    <p class="text-body font-semibold text-ink">
                        {{ $linkRequest->account->name }}
                        <span class="font-normal text-ink-700">→ fiche « {{ $linkRequest->customer?->displayName() }} »</span>
                    </p>
                    <p class="text-caption text-ink-700">
                        Compte : {{ $linkRequest->account->email ?? $linkRequest->account->phone }}
                        · créé le <span class="tabular">{{ \App\Support\Ui\Format::date($linkRequest->account->created_at) }}</span>
                    </p>
                    <p class="text-caption text-muted">
                        Correspondance sur le {{ \App\Domain\Crm\AccountLinkBoard::matchedBy($linkRequest) }}
                        · demandé le <span class="tabular">{{ \App\Support\Ui\Format::dateTime($linkRequest->created_at) }}</span>
                        · {{ $linkRequest->agency?->name }}
                    </p>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    {{ ($this->acceptAction)(['request' => $linkRequest->ulid]) }}
                    {{ ($this->refuseAction)(['request' => $linkRequest->ulid]) }}
                </div>
            </div>
        @empty
            <div class="px-5 py-4">
                <x-av.state kind="empty" title="Aucune demande de rattachement">Les clients qui se déclarent déjà clients d'une de vos agences depuis leur espace en ligne apparaissent ici.</x-av.state>
            </div>
        @endforelse
    </x-av.card>
</x-filament-panels::page>
