{{-- « Suppressions de compte » (L-05, D119, lot L17) : super admin. Données :
     App\Domain\Crm\AccountErasure. --}}
@php
    /** @var \App\Filament\Pages\AccountDeletionsPage $this */
    $erasure = $this->erasure();
    $accounts = $erasure->pending();
    $f = \App\Support\Ui\Format::class;
@endphp

<x-filament-panels::page>
    <x-av.card :title="'Demandes à traiter'" flush>
        @forelse ($accounts as $account)
            @php($due = $erasure->dueAt($account))
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-soft px-5 py-3 last:border-b-0">
                <div class="flex min-w-0 flex-col gap-0.5">
                    <span class="text-body font-semibold text-ink">{{ $account->name }} · {{ $account->email ?? $account->phone ?? '—' }}</span>
                    <span class="text-caption text-ink-700 tabular">
                        Demandée le {{ $f::date($account->deletion_requested_at) }} · à traiter avant le {{ $f::date($due) }}
                        · {{ $erasure->keepsIdentity($account) ? 'identité gardée avec les contrats et factures' : 'fiche anonymisée entièrement' }}
                    </span>
                </div>
                <div class="flex items-center gap-2">
                    @if ($due->isPast())
                        <x-av.badge tone="danger" glyph="!" label="En retard" />
                    @endif
                    {{ ($this->eraseAction)(['account' => $account->ulid]) }}
                </div>
            </div>
        @empty
            <div class="px-5 py-4">
                <x-av.state kind="empty" title="Aucune demande">Les clients demandent la suppression de leur compte depuis leur espace (« Compte »).</x-av.state>
            </div>
        @endforelse
    </x-av.card>

</x-filament-panels::page>
