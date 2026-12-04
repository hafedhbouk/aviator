{{-- Cartes du tableau de bord hors statistiques (décision C5) : « À traiter au siège » pour l'admin
     (BO-Dashboard-Admin, zone 2 ; la carte des exports arrive avec le module H, phase 8) et
     « Retards et échéances » (I-22) pour le super admin et l'admin. --}}
@php
    /** @var \App\Filament\Pages\Dashboard\DashboardBoard $board */
    $deadlines = $board->deadlines();
@endphp
<div class="flex flex-col gap-6">
    @if ($headOffice)
        @php
            $installments = $board->monthInstallments();
            $unpaid = $board->unpaidByAgency();
        @endphp
        <section aria-labelledby="head-office-title" class="flex flex-col gap-3">
            <h2 id="head-office-title" class="text-title-3 font-semibold text-ink">À traiter au siège</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <x-av.card title="Loyers de leasing du mois">
                    <div class="flex flex-col gap-2 text-body">
                        <p class="flex justify-between"><span class="text-muted">Loyers du mois</span><span class="font-semibold tabular">{{ $installments['count'] }}</span></p>
                        <p class="flex justify-between"><span class="text-muted">Pointés</span><span class="font-semibold tabular">{{ $installments['paid'] }}</span></p>
                        <p class="flex items-center justify-between"><span class="text-muted">À pointer</span>
                            <x-av.badge tone="info" glyph="◆" :label="$installments['toPoint'].' à pointer'" />
                        </p>
                        <p class="flex justify-between border-t border-line-soft pt-2"><span class="text-muted">Total des loyers HT</span><span class="font-semibold text-marine tabular">{{ $installments['total'] }}</span></p>
                    </div>
                    <x-slot:footer>
                        <a href="{{ \App\Filament\Resources\VehicleFinancings\VehicleFinancingResource::getUrl() }}" class="font-semibold text-lagon-700 hover:underline">Ouvrir les échéanciers</a>
                    </x-slot:footer>
                </x-av.card>

                <x-av.card title="Impayés à relancer">
                    @forelse ($unpaid as $row)
                        <p class="flex items-center justify-between gap-3 border-b border-line-soft py-2 text-body last:border-0">
                            <span>{{ $row['agency'] }}</span>
                            <span class="flex items-center gap-2">
                                @if ($row['overdue'] > 0)
                                    <x-av.badge tone="danger" glyph="!" :label="$row['overdue'].' > 30 jours'" />
                                @endif
                                <span class="font-semibold tabular">{{ $row['amount'] }}</span>
                            </span>
                        </p>
                    @empty
                        <p class="text-body text-muted">Aucun impayé.</p>
                    @endforelse
                    <x-slot:footer>
                        <a href="{{ \App\Filament\Resources\Invoices\InvoiceResource::getUrl('index', ['filters' => ['unpaid' => ['isActive' => true]]]) }}" class="font-semibold text-lagon-700 hover:underline">Voir les relances</a>
                    </x-slot:footer>
                </x-av.card>
            </div>
        </section>
    @endif

    <x-av.card title="Retards et échéances">
        @forelse ($deadlines as $item)
            <a href="{{ $item['url'] }}" class="flex items-center justify-between gap-3 border-b border-line-soft py-2 last:border-0 hover:bg-bg">
                <span class="min-w-0">
                    <span class="block truncate text-label font-semibold text-ink">{{ $item['label'] }}</span>
                    <span class="block truncate text-caption text-muted tabular">{{ $item['detail'] }}</span>
                </span>
                <x-av.badge :status="$item['delay']" class="shrink-0" />
            </a>
        @empty
            <x-av.state kind="empty" title="Aucun retard ni échéance dans les 30 jours" />
        @endforelse
    </x-av.card>
</div>
