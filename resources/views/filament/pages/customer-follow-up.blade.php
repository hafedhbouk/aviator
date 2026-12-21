{{-- « Suivi clients » : BO-CRM (docs/ui/ecrans/15-relation-client.md). Segments (K-16, super
     admin seul : App\Domain\Crm\CustomerSegments) ; réclamations (K-15) dans la portée de
     l'utilisateur (RG-13) : App\Domain\Crm\ComplaintBoard ; rappels de suivi (K-17) :
     App\Domain\Crm\FollowUpBoard ; messages de l'espace client (L-18) :
     App\Domain\Crm\CustomerMessageBoard ; messages des visiteurs du site public (D128) :
     App\Domain\Crm\SiteMessageBoard. « Notifier (lot 2) » (K-18) absent. --}}
@php
    /** @var \App\Filament\Pages\CustomerFollowUpPage $this */
    $board = $this->board();
    $pending = $board->pending();
    $resolved = $board->recentlyResolved();
    $overdue = $board->overdueCount();
    $rows = $pending->concat($resolved);
    $segments = $this->segments();
    $user = $this->user();
    $followUpBoard = $this->followUps();
    $followUps = $followUpBoard->for($user);
    $toDo = $followUpBoard->pendingCount($user);
    $messageBoard = $this->messageBoard();
    $messages = $messageBoard->open();
    $waiting = $messageBoard->waitingCount();
    $siteMessages = $this->siteMessageBoard();
@endphp

<x-filament-panels::page>
    @if ($segments !== [])
        <section class="flex flex-col gap-3" aria-labelledby="segments-title">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="segments-title" class="text-title-3 font-semibold text-ink">Segments</h2>
                <p class="text-caption text-muted">réservés au super admin</p>
            </div>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-5">
                @foreach ($segments as $item)
                    <x-av.card class="av-segment">
                        <div class="flex flex-col gap-2">
                            <p class="flex items-baseline justify-between gap-3">
                                <span class="text-body font-semibold text-ink">{{ $item['segment']->label() }}</span>
                                <span class="text-title-2 font-semibold text-ink tabular">{{ number_format($item['count'], 0, ',', "\u{202F}") }}</span>
                            </p>
                            <p class="text-caption text-ink-700">{{ $item['description'] }}</p>
                            <a href="{{ $item['url'] }}" class="text-caption font-semibold text-lagon-700 underline">Voir la liste</a>
                        </div>
                    </x-av.card>
                @endforeach
            </div>
        </section>
    @endif

    <x-av.card :title="'Messages en ligne'" class="av-online-messages" flush>
        <x-slot:aside><span class="tabular">{{ $waiting }}</span> en attente de réponse</x-slot:aside>
        @forelse ($messages as $message)
            @php($url = $this->customerUrl($message))
            <div wire:key="message-{{ $message->id }}" class="flex items-start justify-between gap-3 border-b border-line-soft px-5 py-3 last:border-b-0">
                <div class="flex min-w-0 flex-col gap-1">
                    <p class="text-body font-semibold text-ink">
                        @if ($url !== null)
                            <a href="{{ $url }}" class="hover:underline">{{ $message->customer->displayName() }}</a>
                        @else
                            {{ $message->customer->displayName() }}
                        @endif
                        · {{ $message->subject }}
                    </p>
                    <p class="text-caption text-ink-700 tabular">{{ $messageBoard->details($message) }}</p>
                </div>
                <div class="flex shrink-0 flex-col items-end gap-1">
                    <x-av.badge :status="$message->status" />
                    @if ($this->canReply($message))
                        {{ ($this->replyAction)(['message' => $message->id]) }}
                    @endif
                </div>
            </div>
        @empty
            <div class="px-5 py-4">
                <x-av.state kind="empty" title="Aucun message en attente">Les questions et réclamations écrites dans l'espace client s'affichent ici.</x-av.state>
            </div>
        @endforelse
    </x-av.card>

    @if ($siteMessages->isShown())
        <x-av.card :title="'Messages du site public'" class="av-site-messages" flush>
            <x-slot:aside><span class="tabular">{{ $siteMessages->waitingCount() }}</span> à traiter</x-slot:aside>
            @forelse ($siteMessages->waiting() as $visitor)
                <div wire:key="site-message-{{ $visitor->id }}" class="flex flex-wrap items-start justify-between gap-3 border-b border-line-soft px-5 py-3 last:border-b-0">
                    <div class="flex min-w-0 flex-1 flex-col gap-1">
                        <p class="text-body font-semibold text-ink">{{ $visitor->name }}</p>
                        <p class="text-caption text-ink-700 tabular">Agence de {{ $visitor->agency->city }}@if ($visitor->subject !== null) · {{ $visitor->subject->label() }}@endif · {{ \App\Support\Ui\Format::dateTime($visitor->created_at) }}</p>
                        <p class="text-body break-words whitespace-pre-line text-ink-700">{{ $visitor->body }}</p>
                        <p class="flex flex-wrap gap-x-4 gap-y-1 text-body">
                            @if ($visitor->phone !== null)
                                <a href="tel:{{ $visitor->phone }}" class="font-semibold text-lagon-700 underline tabular">{{ $visitor->phone }}</a>
                            @endif
                            @if ($visitor->email !== null)
                                <a href="mailto:{{ $visitor->email }}" class="break-all font-semibold text-lagon-700 underline">{{ $visitor->email }}</a>
                            @endif
                        </p>
                    </div>
                    <x-filament::button size="sm" color="gray" wire:click="handleSiteMessage({{ $visitor->id }})" wire:loading.attr="disabled">Marquer traité</x-filament::button>
                </div>
            @empty
                <div class="px-5 py-4">
                    <x-av.state kind="empty" title="Aucun message à traiter">Les messages écrits sur la page Contact du site s'affichent ici. Répondez par téléphone ou depuis votre messagerie.</x-av.state>
                </div>
            @endforelse
        </x-av.card>
    @endif

    <div class="grid grid-cols-1 items-start gap-4 xl:grid-cols-2">
        <x-av.card :title="'Réclamations'" class="av-complaints" flush>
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

        <x-av.card :title="'Rappels de suivi'" class="av-follow-ups" flush>
            <x-slot:aside><span class="tabular">{{ $toDo }}</span> à faire</x-slot:aside>
            @forelse ($followUps as $followUp)
                <div wire:key="follow-up-{{ $followUp->id }}" class="flex items-start gap-3 border-b border-line-soft px-5 py-3 last:border-b-0">
                    <input type="checkbox" id="follow-up-{{ $followUp->id }}" class="fi-checkbox-input mt-1 shrink-0"
                        @checked($followUp->isDone()) wire:click="toggleFollowUp({{ $followUp->id }})" wire:loading.attr="disabled">
                    <label for="follow-up-{{ $followUp->id }}" class="flex min-w-0 flex-1 flex-col gap-1">
                        <span @class(['text-body font-semibold', 'text-ink' => ! $followUp->isDone(), 'text-muted line-through' => $followUp->isDone()])>{{ $followUp->note }}</span>
                        @if (($details = $followUpBoard->details($followUp, $user)) !== '')
                            <span class="text-caption text-ink-700">{{ $details }}</span>
                        @endif
                    </label>
                    <span @class([
                        'shrink-0 text-caption tabular',
                        'font-semibold text-success-700' => $followUp->isDone(),
                        'font-semibold text-warning-700' => $followUp->isOverdue() || (! $followUp->isDone() && $followUp->due_on->isToday()),
                        'text-ink-700' => ! $followUp->isDone() && ! $followUp->isOverdue() && ! $followUp->due_on->isToday(),
                    ])>{{ $followUpBoard->when($followUp) }}</span>
                </div>
            @empty
                <div class="px-5 py-4">
                    <x-av.state kind="empty" title="Aucun rappel">Programmez un rappel depuis la fiche d'un client, par « + Rappel ».</x-av.state>
                </div>
            @endforelse
        </x-av.card>
    </div>
</x-filament-panels::page>
