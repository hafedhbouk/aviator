{{-- Exports pour l'expert-comptable (BO-Exports, docs/ui/ecrans/16) : bandeau « Format provisoire » (Q1),
     1. contrôles avant clôture avec action directe, 2. journaux du mois (aperçu, XLSX, CSV, versions),
     3. clôture (H-06) ou réouverture (super admin), historique. Ordinateur ; tablette en consultation. --}}
@php
    /** @var \App\Filament\Pages\AccountingExportPage $this */
    $checks = $this->checks();
    $preview = $this->preview();
    $files = $this->files();
    $history = $this->history();
    $period = $this->period();
    $closed = $period?->isClosed() ?? false;
    $blocker = $closed ? null : $this->closeBlocker();
    $monthLabel = $this->monthLabel();
    $select = 'h-9 rounded-md border border-line-strong bg-surface px-3 text-body text-ink';
@endphp

<x-filament-panels::page>
    <p class="text-body text-muted md:hidden">Cet écran s'utilise sur ordinateur.</p>

    @if ($this->provisionalFormat())
        <x-av.alert tone="warning">
            <strong>Format provisoire.</strong> Colonnes et codes à valider avec l'expert-comptable (Q1, H-05). La correspondance avec son plan comptable (H-07) sera ajoutée si elle est demandée.
        </x-av.alert>
    @endif

    <section aria-labelledby="checks" class="av-card min-w-0 rounded-lg border border-line bg-surface px-5 py-4">
        <h2 id="checks" class="text-title-3 font-semibold text-ink">1. Contrôles de clôture</h2>
        <p class="mb-2 mt-1 text-caption text-muted">Les 12 points du cabinet (référentiel fiscal, §11). « Bloquant » interdit la clôture ; « À vérifier » demande la case « Vérifié », inscrite au journal avec son auteur.</p>
        @foreach ($checks as $check)
            <div class="flex flex-wrap items-center gap-3 border-t border-line py-2.5" wire:key="check-{{ $check['key'] }}">
                <x-av.badge :status="$check['state']" class="w-28 justify-center" />
                <div class="min-w-0 flex-1 basis-72">
                    <p class="text-caption text-muted">{{ $check['topic'] }}</p>
                    <p class="text-label text-ink">{{ $check['text'] }}</p>
                    @if ($check['verified_by'] !== null)
                        <p class="text-caption text-muted">{{ $check['verified_by'] }}</p>
                    @endif
                </div>
                @if ($check['fix'] !== null)
                    <x-av.button variant="secondary" size="sm" :href="$check['fix']['url']">{{ $check['fix']['label'] }}</x-av.button>
                @endif
                @if ($check['reviewable'] && ! $closed && $period !== null)
                    <label class="inline-flex items-center gap-2 text-label font-semibold text-ink-700">
                        <input
                            type="checkbox"
                            @checked($check['verified_by'] !== null)
                            wire:click="verify('{{ $check['key'] }}', $event.target.checked)"
                            wire:loading.attr="disabled"
                            class="size-4 rounded border-line-strong text-lagon"
                        >
                        Vérifié
                    </label>
                @endif
            </div>
        @endforeach
    </section>

    <section aria-labelledby="journals" class="av-card min-w-0 overflow-hidden rounded-lg border border-line bg-surface">
        <header class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
            <h2 id="journals" class="text-title-3 font-semibold text-ink">2. Journaux de la période</h2>
            <div class="flex flex-wrap items-center gap-3">
                <label class="inline-flex items-center gap-2 text-label font-semibold text-ink-700">Agence
                    <select wire:model.live="agency" class="{{ $select }}">
                        <option value="">Consolidé (4 agences)</option>
                        @foreach ($this->agencyOptions() as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="inline-flex items-center gap-2 text-label font-semibold text-ink-700">Mois
                    <input type="month" wire:model.live="month" value="{{ $this->month }}" class="{{ $select }}">
                </label>
            </div>
        </header>
        <div role="tablist" aria-label="Journal" class="flex flex-wrap gap-1.5 px-5 pb-4">
            @foreach ($this->journalTabs() as $tab)
                <button type="button" role="tab" wire:click="selectJournal('{{ $tab['value'] }}')"
                        aria-selected="{{ $tab['selected'] ? 'true' : 'false' }}"
                        @class([
                            'inline-flex h-9 items-center rounded-pill border px-3 text-label font-semibold',
                            'border-marine bg-marine text-white' => $tab['selected'],
                            'border-line-strong bg-surface text-ink hover:bg-bg' => ! $tab['selected'],
                        ])>{{ $tab['label'] }}</button>
            @endforeach
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-4xl text-label">
                <thead class="bg-bg text-caption font-semibold text-ink-700">
                    <tr>
                        @foreach ($preview['columns'] as $column)
                            <th scope="col" @class(['px-4 py-2.5', 'text-end' => $column['numeric'], 'text-start' => ! $column['numeric']])>{{ $column['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($preview['rows'] as $row)
                        <tr class="border-t border-line tabular">
                            @foreach ($row as $index => $cell)
                                <td @class(['px-4 py-2.5', 'text-end' => $preview['columns'][$index]['numeric']])>{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($preview['columns']) }}" class="px-4 py-4 text-body text-muted">Aucune ligne pour {{ $monthLabel }}.</td></tr>
                    @endforelse
                    @if ($preview['count'] > count($preview['rows']))
                        <tr class="border-t border-line"><td colspan="{{ count($preview['columns']) }}" class="px-4 py-2.5 text-muted">… {{ $preview['count'] }} lignes au total, toutes dans le fichier</td></tr>
                    @endif
                </tbody>
            </table>
        </div>
        <footer class="flex flex-wrap items-center gap-3 border-t border-line bg-bg px-5 py-3">
            <span class="min-w-0 flex-1 basis-72 text-label text-ink-700 tabular">
                @if ($preview['total'] !== null)Total {{ $monthLabel }} : {{ $preview['total'] }}{{ str_ends_with((string) $preview['total_label'], 'HT') ? ' HT' : '' }} · @endif
                {{ $preview['count'] }} ligne{{ $preview['count'] > 1 ? 's' : '' }}
            </span>
            <x-av.button variant="secondary" size="sm" wire:click="download('xlsx')" wire:loading.attr="disabled">Excel (.xlsx)</x-av.button>
            <x-av.button variant="secondary" size="sm" wire:click="download('csv')" wire:loading.attr="disabled">CSV</x-av.button>
        </footer>
        @if ($files !== [])
            <div class="border-t border-line px-5 py-3">
                <h3 class="mb-1 text-caption font-semibold text-ink-700">Fichiers générés</h3>
                <ul class="flex flex-col">
                    @foreach ($files as $file)
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-1 py-1.5 text-label">
                            <button type="button" wire:click="downloadFile({{ $file['id'] }})" class="font-semibold text-lagon-700 hover:underline">{{ $file['label'] }}</button>
                            <span class="text-muted">{{ $file['meta'] }}</span>
                            @if ($file['reference'])
                                <x-av.badge tone="dark" glyph="▣" label="Référence de clôture" />
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>

    <div class="grid items-start gap-4 xl:grid-cols-2">
        <section aria-labelledby="close" class="av-card flex min-w-0 flex-col gap-3 rounded-lg border border-line bg-surface px-5 py-4">
            <h2 id="close" class="text-title-3 font-semibold text-ink">3. Clôture de la période (H-06)</h2>
            @if ($closed)
                <x-av.state kind="locked" title="{{ ucfirst($monthLabel) }} est clôturée">
                    Clôturée le {{ \App\Support\Ui\Format::dateTime($period->closed_at) }} par {{ $period->closedBy->name ?? '—' }}. Plus aucune facture, aucun avoir, aucun encaissement, aucune caution ni aucune dépense ne peut y être ajouté ou modifié (RG-12). Une erreur se corrige dans une période ouverte, par avoir.
                </x-av.state>
                <div>{{ $this->reopenAction }}</div>
            @else
                <p class="text-label text-ink-700">Après la clôture, plus aucune facture, aucun avoir, aucun encaissement, aucune caution ni aucune dépense ne peut être ajouté ou modifié en {{ $monthLabel }} (RG-12). Une erreur se corrige dans une période ouverte, par avoir.</p>
                @if ($period?->reopened_at !== null)
                    <p class="text-caption text-muted">Rouverte le {{ \App\Support\Ui\Format::dateTime($period->reopened_at) }} par {{ $period->reopenedBy->name ?? '—' }} : {{ $period->reopen_reason }}</p>
                @endif
                <label class="flex items-start gap-2.5 text-label text-ink">
                    <input type="checkbox" wire:model.live="confirmed" class="mt-0.5 size-4.5 rounded-sm border-line-strong text-lagon-700">
                    <span>J'ai transmis les journaux à l'expert-comptable et je confirme que {{ $monthLabel }} est complet.</span>
                </label>
                <x-av.button variant="primary" size="lg" block wire:click="close" :disabled="$blocker !== null">Clôturer {{ $monthLabel }}</x-av.button>
                @if ($blocker !== null)
                    <p class="text-caption text-muted">{{ $blocker }}</p>
                @endif
            @endif
        </section>

        <section aria-labelledby="history" class="av-card flex min-w-0 flex-col gap-2 rounded-lg border border-line bg-surface px-5 py-4">
            <h2 id="history" class="text-title-3 font-semibold text-ink">Historique des exports</h2>
            @forelse ($history as $row)
                <div class="grid grid-cols-[1fr_auto] gap-x-2 gap-y-0.5 border-t border-line pt-2">
                    <button type="button" wire:click="selectMonth('{{ $row['month'] }}')" class="text-start text-label font-semibold text-ink hover:underline">{{ $row['title'] }}</button>
                    <span class="text-caption text-muted tabular">{{ $row['when'] }}</span>
                    <span class="text-caption text-muted">{{ $row['meta'] }}</span>
                </div>
            @empty
                <p class="text-label text-muted">Aucun journal généré pour l'instant.</p>
            @endforelse
        </section>
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
