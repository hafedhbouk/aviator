{{-- « Rechercher un client » : BO-CRM-Recherche (docs/ui/ecrans/15-relation-client.md).
     Critère en contrôle segmenté (radiogroup), champ unique, résultat en cartes limitées au contrat.
     Les liens « Démonstration » de la maquette n'existent pas en production. --}}
@php
    /** @var \App\Filament\Pages\CustomerSearchPage $this */
    [$criterionLabel, $placeholder] = $this::CRITERIA[$this->criterion] ?? $this::CRITERIA['id_document'];
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-6">
        <x-av.card>
            <form wire:submit="search" class="flex flex-col gap-4 py-1">
                <div role="radiogroup" aria-label="Critère de recherche" class="av-chips -mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
                    @foreach ($this::CRITERIA as $key => [$label])
                        <label @class([
                            'relative inline-flex min-h-10 shrink-0 cursor-pointer items-center rounded-pill border px-4 text-label font-semibold transition duration-150 ease-out',
                            'has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-lagon',
                            'border-marine bg-marine text-white' => $this->criterion === $key,
                            'border-line-strong bg-surface text-ink hover:bg-bg' => $this->criterion !== $key,
                        ])>
                            <input type="radio" class="sr-only" name="criterion" value="{{ $key }}" wire:model.live="criterion">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>

                <div class="flex flex-col gap-3 md:flex-row">
                    <div class="flex min-w-0 flex-1 flex-col gap-1">
                        <label for="customer-search-value" class="sr-only">{{ $criterionLabel }}</label>
                        <input id="customer-search-value" type="{{ $this->criterion === 'phone' ? 'tel' : 'text' }}" wire:model="value"
                               autocomplete="off" placeholder="{{ $placeholder }}"
                               @error('value') aria-invalid="true" aria-describedby="customer-search-error" @enderror
                               class="h-12 w-full rounded-md border border-line-strong bg-surface px-4 text-input text-ink placeholder:text-subtle focus:border-lagon focus:ring-2 focus:ring-lagon">
                        @error('value')
                            <p id="customer-search-error" class="text-caption font-semibold text-danger-700"><span aria-hidden="true">✕</span> {{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" wire:loading.attr="disabled" wire:target="search"
                            class="av-btn inline-flex h-12 items-center justify-center rounded-md bg-marine px-5 text-body font-semibold text-white transition duration-150 ease-out hover:bg-marine-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lagon disabled:cursor-not-allowed disabled:bg-disabled disabled:text-subtle">
                        Rechercher
                    </button>
                </div>
            </form>
        </x-av.card>

        <div aria-live="polite" class="flex flex-col gap-4">
            @if ($this->results === null)
                <x-av.state kind="empty" title="Saisissez un numéro de pièce, de permis, un téléphone ou le nom exact" class="rounded-lg border border-dashed border-line-strong">
                    Les fiches s'affichent une par une, avec les seules informations nécessaires au contrat. Le carnet d'adresses complet est réservé au super admin.
                </x-av.state>
            @elseif ($this->results === [])
                <x-av.state kind="no-result" title="Aucun client trouvé" class="rounded-lg border border-dashed border-line-strong">
                    Vérifiez la saisie : la recherche est exacte. Le client n'existe pas encore ? Créez-le avec sa pièce d'identité ou son permis.
                    <x-slot:action>
                        <x-av.button variant="secondary" wire:click="mountAction('newCustomer')">+ Créer ce client</x-av.button>
                    </x-slot:action>
                </x-av.state>
            @else
                @if ($this->notice)
                    <x-av.alert tone="info">{{ $this->notice }}</x-av.alert>
                @endif

                @foreach ($this->results as $card)
                    @if ($card['blacklisted'])
                        <x-av.alert tone="dark" title="Client sur liste noire">
                            Réservation et contrat impossibles sans dérogation du super admin (RG-15).
                            @if ($card['alert_agency']) Saisie par l'agence de {{ $card['alert_agency'] }} le {{ \App\Support\Ui\Format::date($card['alert_on']) }}. @endif
                            Alerte visible dans les 4 agences (K-10).
                        </x-av.alert>
                    @elseif ($card['watched'])
                        <x-av.alert tone="warning" title="Client en vigilance">
                            @if ($card['alert_agency']) Motif factuel saisi par l'agence de {{ $card['alert_agency'] }} le {{ \App\Support\Ui\Format::date($card['alert_on']) }}. @endif
                            Alerte visible dans les 4 agences (K-10).
                        </x-av.alert>
                    @endif

                    <x-av.card class="av-customer-card">
                        <div class="flex flex-col gap-4 py-1 md:flex-row md:items-center">
                            <div class="flex min-w-0 flex-1 items-center gap-4">
                                <span aria-hidden="true" class="flex size-12 shrink-0 items-center justify-center rounded-pill bg-marine text-title-3 font-bold text-white">{{ $card['initials'] }}</span>
                                <div class="flex min-w-0 flex-col gap-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h2 class="text-title-3 font-semibold text-ink">{{ $card['name'] }}</h2>
                                        @if ($card['level'])
                                            <x-av.badge :status="$card['level']" />
                                        @endif
                                        @if ($card['needs_completion'])
                                            <x-av.badge tone="warning" glyph="▲" label="À compléter" />
                                        @endif
                                    </div>
                                    <p class="text-caption text-muted">
                                        {{ $card['type'] }}
                                        @if ($card['origin_agency']) · agence d'origine {{ $card['origin_agency'] }} @endif
                                        · <span class="tabular">{{ $card['rentals'] }}</span> {{ $card['rentals'] > 1 ? 'locations' : 'location' }}
                                    </p>
                                    <p class="text-caption text-muted">
                                        @if ($card['license_tail'])
                                            Permis <span class="tabular">{{ $card['license_tail'] }}</span>
                                            · valable jusqu'au <span class="tabular">{{ \App\Support\Ui\Format::date($card['license_expires_on'], 'date non saisie') }}</span>
                                        @else
                                            Permis non saisi
                                        @endif
                                        · coordonnées complètes masquées (RG-14)
                                    </p>
                                </div>
                            </div>
                            <div class="flex flex-col gap-2 md:flex-row">
                                <x-av.button variant="secondary" size="lg" :href="$this->recordUrl($card['customer_id'])">Ouvrir la fiche</x-av.button>
                                @if ($url = $this->newReservationUrl($card['customer_id']))
                                    <x-av.button size="lg" :href="$url">Nouvelle réservation</x-av.button>
                                @endif
                            </div>
                        </div>
                    </x-av.card>
                @endforeach
            @endif
        </div>
    </div>

</x-filament-panels::page>
