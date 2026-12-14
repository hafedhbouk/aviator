{{-- Fiche client : BO-Client-Fiche (docs/ui/ecrans/15-relation-client.md). Contenu selon le
     profil : App\Domain\Crm\CustomerProfile ; vue d'ensemble (K-02) dans la portée de
     l'utilisateur : App\Domain\Crm\CustomerOverview (aucune décision dans la vue).
     Recommandations : App\Domain\Crm\RecommendationHistory ; interactions (K-14) :
     App\Domain\Crm\InteractionHistory. --}}
@php
    /** @var \App\Filament\Resources\Customers\Pages\ViewCustomer $this */
    $profile = $this->profile();
    $card = $this->card();
    $rows = $profile->identityRows();
    $drivers = $profile->drivers();
    $figures = $this->figures();
    $documents = $this->documents();
    $recommendations = $this->recommendations();
    $interactions = $this->interactions();
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-6">
        @if ($card['blacklisted'])
            <x-av.alert tone="dark" title="Client sur liste noire">
                Réservation et contrat impossibles sans dérogation du super admin (RG-15). {{ $this->alertDetails() }} Alerte visible dans les 4 agences (K-10).
            </x-av.alert>
        @elseif ($card['watched'])
            <x-av.alert tone="warning" title="Client en vigilance">
                {{ $this->alertDetails() }} Les réservations restent possibles ; l'alerte s'affiche dans les 4 agences (K-10).
            </x-av.alert>
        @endif

        @if ($card['needs_completion'])
            <x-av.alert tone="warning" title="Fiche à compléter">
                Client importé sans pièce d'identité ni permis : il ne peut pas louer tant que l'une ou l'autre n'est pas saisie (D40, D63). Utilisez « Modifier ».
            </x-av.alert>
        @endif

        {{-- Smartphone : les trois compteurs sur une rangée, chaque montant sur toute la largeur. --}}
        <div class="av-customer-figures grid grid-flow-dense grid-cols-6 gap-3 md:grid-cols-3 md:gap-4 xl:grid-cols-5">
            <x-av.kpi-tile class="col-span-2 md:col-span-1" label="Locations" :value="(string) $figures['rentals']" />
            <x-av.kpi-tile class="col-span-6 md:col-span-1" label="CA · 12 mois" :value="\App\Support\Ui\Format::money($figures['revenue'])" info="Hors taxes, net des avoirs, factures validées sur 12 mois glissants" />
            <x-av.kpi-tile class="col-span-6 md:col-span-1" label="Impayés" :value="\App\Support\Ui\Format::money($figures['unpaid'])" :tone="$figures['unpaid']->isPositive() ? \App\Support\Ui\Tone::Danger : \App\Support\Ui\Tone::Success" />
            <x-av.kpi-tile class="col-span-2 md:col-span-1" label="Retards" :value="(string) $figures['late']" :tone="$figures['late'] > 0 ? \App\Support\Ui\Tone::Warning : null" />
            <x-av.kpi-tile class="col-span-2 md:col-span-1" label="Sinistres" :value="(string) $figures['damages']" :tone="$figures['damages'] > 0 ? \App\Support\Ui\Tone::Warning : null" />
        </div>
        @if ($figures['scoped'])
            <p class="-mt-3 text-caption text-muted">Chiffres et documents de vos agences seulement (RG-13).</p>
        @endif

        <div class="grid grid-cols-1 items-start gap-4 xl:grid-cols-3">
            <div class="flex min-w-0 flex-col gap-4">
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

            @php($pieces = $this->onlinePieces())
            @if ($pieces['verified']->isNotEmpty() || $pieces['pending'])
                {{-- Pièces envoyées en ligne (L-04, D118) : vérifiées seulement ; jamais une pièce en vérification ou refusée. --}}
                <x-av.card :title="'Pièces envoyées en ligne'" class="av-customer-online-documents">
                    @if ($pieces['pending'])
                        <x-av.alert tone="warning">
                            Une pièce envoyée par le client attend la vérification : le départ est bloqué jusque-là.
                            <x-slot:action><a href="{{ \App\Filament\Pages\CustomerDocumentsPage::getUrl() }}" class="font-semibold underline">Vérifier</a></x-slot:action>
                        </x-av.alert>
                    @endif
                    @foreach ($pieces['verified'] as $piece)
                        <div class="flex items-start justify-between gap-4 border-b border-line-soft py-2 last:border-b-0">
                            <span class="flex flex-col gap-0.5">
                                <span class="text-body font-semibold text-ink">{{ $piece->type->label() }}</span>
                                <span class="text-caption text-muted">vérifiée le <span class="tabular">{{ \App\Support\Ui\Format::date($piece->verified_at) }}</span>@if ($piece->valid_until) · valable jusqu'au <span class="tabular">{{ \App\Support\Ui\Format::date($piece->valid_until) }}</span>@endif</span>
                            </span>
                            <a href="{{ route('filament.admin.private-files.customer-document', ['document' => $piece->ulid]) }}" target="_blank" rel="noopener" class="text-label font-semibold text-lagon-700 underline">Voir</a>
                        </div>
                    @endforeach
                </x-av.card>
            @endif

            <x-av.card :title="'Interactions (K-14)'" class="av-customer-interactions">
                @if ($interactions['total'] > count($interactions['entries']))
                    <x-slot:aside><span class="tabular">{{ count($interactions['entries']) }}</span> sur <span class="tabular">{{ $interactions['total'] }}</span></x-slot:aside>
                @endif
                @forelse ($interactions['entries'] as $entry)
                    <div class="flex flex-col gap-1 border-b border-line-soft py-3 first:pt-0 last:border-b-0 last:pb-0">
                        <p class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                            <span class="text-body font-semibold text-ink">{{ $entry['type'] }}</span>
                            <span class="text-caption text-ink-700 tabular">{{ $entry['meta'] }}</span>
                        </p>
                        <p class="text-body font-semibold text-ink">{{ $entry['subject'] }}</p>
                        <p class="whitespace-pre-line text-body text-ink-700">{{ $entry['body'] }}</p>
                        @if ($entry['complaint'] !== null && ! $entry['follow_up_done'])
                            <p class="flex flex-wrap items-center gap-2"><x-av.badge :status="$entry['complaint']" /><span class="text-caption text-ink-700 tabular">{{ $entry['follow_up'] }}</span></p>
                        @elseif ($entry['follow_up'] !== null)
                            <p class="text-caption font-semibold text-success-700"><span aria-hidden="true">●</span> {{ $entry['follow_up'] }}</p>
                        @endif
                        @if ($entry['can_follow_up'])
                            <span>{{ ($this->followUpAction)(['interaction' => $entry['id']])->label($entry['follow_up'] === null ? '+ Suite donnée' : 'Modifier la suite donnée') }}</span>
                        @endif
                    </div>
                @empty
                    <x-av.state kind="empty" title="Aucune interaction">{{ $interactions['scoped'] ? 'Aucun appel, e-mail, visite ni réclamation de ce client dans vos agences.' : 'Aucun appel, e-mail, visite ni réclamation pour ce client.' }}</x-av.state>
                @endforelse
            </x-av.card>
            </div>

            <x-av.card :title="'Réservations, contrats et factures (K-02)'" class="av-customer-documents" flush>
                @if ($documents['total'] > count($documents['entries']))
                    <x-slot:aside><span class="tabular">{{ count($documents['entries']) }}</span> sur <span class="tabular">{{ $documents['total'] }}</span></x-slot:aside>
                @endif
                @forelse ($documents['entries'] as $entry)
                    @php($url = $this->documentUrl($entry))
                    <div class="flex items-start gap-3 border-b border-line-soft px-5 py-4 last:border-b-0">
                        @if ($entry['image'] !== null)
                            <x-av.vehicle-image :kind="$entry['image']['kind']" :color="$entry['image']['color']" :alt="$entry['image']['alt']" format="thumb" />
                        @else
                            <span aria-hidden="true" class="flex h-11 w-16 shrink-0 items-center justify-center rounded-md border border-line bg-bg text-caption font-bold text-ink-700">FA</span>
                        @endif
                        <div class="flex min-w-0 flex-1 flex-col gap-1">
                            @if ($url !== null)
                                <a href="{{ $url }}" class="text-body font-semibold text-ink hover:underline">{{ $entry['title'] }}</a>
                            @else
                                <span class="text-body font-semibold text-ink">{{ $entry['title'] }}</span>
                            @endif
                            <span class="text-caption text-ink-700 tabular">{{ $entry['details'] }}</span>
                            @if ($entry['notes'] !== [])
                                <span class="text-caption text-ink-700 tabular">{{ implode(' · ', $entry['notes']) }}</span>
                            @endif
                            <span><x-av.badge :status="$entry['status']" /></span>
                        </div>
                    </div>
                @empty
                    <div class="px-5 py-4">
                        <x-av.state kind="empty" title="Aucun document">{{ $figures['scoped'] ? 'Aucune réservation, aucun contrat ni aucune facture de ce client dans vos agences.' : 'Aucune réservation, aucun contrat ni aucune facture pour ce client.' }}</x-av.state>
                    </div>
                @endforelse
            </x-av.card>

            <x-av.card :title="'Recommandations'" class="av-customer-recommendations">
                <x-slot:aside>historique en ajout seul · RG-16</x-slot:aside>
                <ol class="flex flex-col gap-4">
                    @foreach ($recommendations as $entry)
                        <li class="flex gap-3">
                            <span aria-hidden="true" @class([
                                'mt-1.5 size-2.5 shrink-0 rounded-pill',
                                'bg-success' => $entry['level'] === \App\Enums\RecommendationLevel::Recommended,
                                'bg-line-strong' => $entry['level'] === \App\Enums\RecommendationLevel::Standard,
                                'bg-warning' => $entry['level'] === \App\Enums\RecommendationLevel::Watch,
                                'bg-ink' => $entry['level'] === \App\Enums\RecommendationLevel::Blacklist,
                            ])></span>
                            <div class="flex min-w-0 flex-col gap-1">
                                <p class="flex flex-wrap items-center gap-2">
                                    <x-av.badge :status="$entry['level']" />
                                    <span class="text-caption text-ink-700 tabular">{{ $entry['meta'] }}</span>
                                </p>
                                <p class="text-body text-ink">{{ $entry['text'] }}</p>
                                @if ($entry['state'])
                                    <p class="text-caption font-semibold text-approval-700">{{ $entry['state'] }}</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            </x-av.card>

            @php($legacy = $this->legacyReceivables())
            @if ($legacy !== [])
                <x-av.card :title="'Créances reprises de l’ancien système'" class="av-customer-legacy" flush>
                    <ul class="flex flex-col text-label" role="list">
                        @foreach ($legacy as $row)
                            <li class="flex items-center justify-between gap-3 border-b border-line px-5 py-2.5 last:border-b-0">
                                <span class="text-ink"><span class="font-semibold tabular">{{ $row['receivable']->legacy_number }}</span> · <span class="tabular">{{ $row['receivable']->legacy_date->format('d/m/Y') }}</span> · {{ $row['receivable']->agency->name }}</span>
                                <span class="font-semibold text-ink tabular">{{ \App\Support\Ui\Format::money($row['remaining']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-av.card>
            @endif
        </div>
    </div>
</x-filament-panels::page>
