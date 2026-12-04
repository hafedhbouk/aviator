{{-- Fiche client : BO-Client-Fiche (docs/ui/ecrans/15-relation-client.md). Contenu selon le
     profil : App\Domain\Crm\CustomerProfile (aucune décision dans la vue). Vue d'ensemble des
     documents (K-02) au lot L4, recommandations au lot L6, interactions au lot L8. --}}
@php
    /** @var \App\Filament\Resources\Customers\Pages\ViewCustomer $this */
    $profile = $this->profile();
    $card = $this->card();
    $rows = $profile->identityRows();
    $drivers = $profile->drivers();
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-6">
        @if ($card['blacklisted'])
            <x-av.alert tone="dark" title="Client sur liste noire">
                Réservation et contrat impossibles sans dérogation du super admin (RG-15).
                @if ($card['alert_agency']) Saisie par l'agence de {{ $card['alert_agency'] }} le {{ \App\Support\Ui\Format::date($card['alert_on']) }}. @endif
                Alerte visible dans les 4 agences (K-10).
            </x-av.alert>
        @elseif ($card['watched'])
            <x-av.alert tone="warning" title="Client en vigilance">
                @if ($card['alert_agency']) Depuis le {{ \App\Support\Ui\Format::date($card['alert_on']) }} (agence de {{ $card['alert_agency'] }}). @endif
                Les réservations restent possibles ; l'alerte s'affiche dans les 4 agences (K-10).
            </x-av.alert>
        @endif

        @if ($card['needs_completion'])
            <x-av.alert tone="warning" title="Fiche à compléter">
                Client importé sans pièce d'identité ni permis : il ne peut pas louer tant que l'une ou l'autre n'est pas saisie (D40, D63). Utilisez « Modifier ».
            </x-av.alert>
        @endif

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <x-av.card :title="'Identité et permis'" class="av-customer-identity">
                <x-slot:aside>{{ $profile->fullAccess() ? 'fiche complète · super admin' : 'vue agence · K-04' }}</x-slot:aside>
                <dl class="flex flex-col">
                    @foreach ($rows as $row)
                        <div class="flex items-start justify-between gap-4 border-b border-line-soft py-2 last:border-b-0">
                            <dt class="text-body text-ink-700">{{ $row['label'] }}</dt>
                            <dd @class(['text-end text-body font-semibold', 'text-ink' => ! $row['masked'], 'text-muted' => $row['masked']])>
                                @if ($row['masked'])<span aria-hidden="true">▣</span> <span class="sr-only">Masqué :</span>@endif
                                <span class="tabular">{{ $row['value'] }}</span>
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </x-av.card>

            <x-av.card :title="'Conducteurs associés'">
                <x-slot:aside><span class="tabular">{{ count($drivers) }}</span></x-slot:aside>
                @forelse ($drivers as $driver)
                    <div class="flex items-start justify-between gap-4 border-b border-line-soft py-2 last:border-b-0">
                        <span class="text-body font-semibold text-ink">{{ $driver['name'] }}</span>
                        <span class="text-end text-caption text-muted">permis se terminant par <span class="tabular">{{ $driver['tail'] }}</span>@if ($driver['expires']) · valide jusqu'au <span class="tabular">{{ $driver['expires'] }}</span>@endif</span>
                    </div>
                @empty
                    <x-av.state kind="empty" title="Aucun conducteur">Un particulier qui donne son permis devient conducteur (Q47).</x-av.state>
                @endforelse
            </x-av.card>
        </div>
    </div>
</x-filament-panels::page>
