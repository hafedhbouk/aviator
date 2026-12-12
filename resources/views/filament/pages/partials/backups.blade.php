{{-- « Sauvegardes » (J-08, D101, phase 10) : maquette BO-Outils, lignes « type · résultat · détail ».
     Lecture seule de l'état écrit par scripts/backup.sh (App\Domain\Administration\BackupStatus) ;
     aucun bouton « Sauvegarder maintenant » (exec désactivé, D14) : terminal de cPanel. --}}
@php
    /** @var \App\Domain\Administration\BackupStatus $backup */
    $daily = $backup->sets('daily');
    $monthly = $backup->sets('monthly');
    $lastSuccess = $backup->lastSuccessAt();
    $oldest = $daily === [] ? null : \App\Domain\Administration\BackupStatus::setDate($daily[array_key_last($daily)]['name']);
@endphp
<x-av.card title="Sauvegardes" flush aria-label="Sauvegardes">
    @if ($backup->missing())
        <div class="px-5 py-4">
            <x-av.alert tone="warning" title="Aucune sauvegarde enregistrée">
                La tâche cron de la sauvegarde n'a pas encore tourné sur ce serveur. Créez-la dans cPanel, puis lancez une première sauvegarde dans le terminal (docs/sauvegarde.md).
            </x-av.alert>
        </div>
    @elseif ($backup->unreadable())
        <div class="px-5 py-4">
            <x-av.alert tone="danger" title="État des sauvegardes illisible">
                Relancez la sauvegarde dans le terminal de cPanel : le fichier d'état sera réécrit.
            </x-av.alert>
        </div>
    @else
        @if ($backup->stale())
            <div class="px-5 pt-4">
                <x-av.alert tone="danger" title="Sauvegarde manquante">
                    Aucune sauvegarde réussie depuis plus de {{ (int) config('aviator.backup.stale_hours', 26) }} heures. Lisez le fichier last-error.log du serveur, corrigez, puis relancez la sauvegarde dans le terminal de cPanel.
                </x-av.alert>
            </div>
        @endif

        <ul class="mt-2 divide-y divide-line border-b border-line">
            <li class="grid grid-cols-[1fr_auto] gap-x-3 gap-y-0.5 px-5 py-3">
                <strong class="text-label font-semibold text-ink">Sauvegarde quotidienne</strong>
                @if ($lastSuccess === null)
                    <x-av.badge tone="danger" glyph="✕" label="aucune réussite" />
                @else
                    <x-av.badge tone="success" glyph="●" label="réussie" />
                @endif
                <span class="text-caption text-muted">
                    {{ $lastSuccess === null ? 'Jamais' : \App\Support\Ui\Format::dateTime($lastSuccess) }}
                    @if ($lastSuccess !== null)
                        · base et fichiers · {{ \App\Domain\Administration\BackupStatus::megabytes($backup->lastSuccessBytes()) }} · serveur de l'hébergeur, Tunisie
                    @endif
                </span>
            </li>
            @if ($backup->lastRunFailed())
                <li class="grid grid-cols-[1fr_auto] gap-x-3 gap-y-0.5 px-5 py-3">
                    <strong class="text-label font-semibold text-ink">Dernière tentative</strong>
                    <x-av.badge tone="danger" glyph="✕" label="échec" />
                    <span class="text-caption text-muted">{{ \App\Support\Ui\Format::dateTime($backup->lastRunAt()) }} · {{ $backup->lastRunMessage() }}</span>
                </li>
            @endif
            <li class="grid grid-cols-[1fr_auto] gap-x-3 gap-y-0.5 px-5 py-3">
                <strong class="text-label font-semibold text-ink">Jeux quotidiens conservés</strong>
                <span class="text-label tabular text-ink">{{ count($daily) }} / {{ $backup->retention('daily') }}</span>
                <span class="text-caption text-muted">{{ $oldest === null ? 'Aucun' : 'Depuis le '.\App\Support\Ui\Format::date($oldest) }}</span>
            </li>
            <li class="grid grid-cols-[1fr_auto] gap-x-3 gap-y-0.5 px-5 py-3">
                <strong class="text-label font-semibold text-ink">Copies mensuelles sur le serveur</strong>
                <span class="text-label tabular text-ink">{{ count($monthly) }} / {{ $backup->retention('monthly') }}</span>
                <span class="text-caption text-muted">
                    {{ $monthly === [] ? 'Aucune' : implode(', ', array_map(fn (array $set): string => \Carbon\CarbonImmutable::createFromFormat('!Y-m', $set['name'])->translatedFormat('F Y'), $monthly)) }}
                    · à télécharger chaque mois et à garder en Tunisie, sur un support chiffré
                </span>
            </li>
        </ul>
    @endif

    <p class="px-5 py-3 text-caption text-muted">
        Sauvegarde de la base et des fichiers chaque nuit à 01:30 sur le serveur de l'hébergeur, en Tunisie ; {{ $backup->retention('daily') ?: 14 }} jeux quotidiens et {{ $backup->retention('monthly') ?: 6 }} mensuels conservés ; copie mensuelle gardée par Aviator ; restauration testée chaque trimestre sur la recette (6.5). Sauvegarde immédiate : dans le terminal de cPanel.
    </p>
</x-av.card>
