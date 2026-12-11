{{-- Numérotation des factures (BO-Parametres, section A-07 ; D90). Une carte par série fiscale :
     format en vigueur, compteur en lecture, formulaire (préfixe, modèle, longueur, remise à zéro,
     confirmation du cabinet, décision), aperçu du prochain numéro, derniers changements. --}}
@php
    /** @var \App\Filament\Pages\Settings\NumberingSettingsPage $this */
    $confirmations = $this->confirmationOptions();
    $field = 'h-9 w-full rounded-md border border-line-strong bg-surface px-3 text-body text-ink disabled:bg-bg disabled:text-muted';
    $label = 'flex flex-col gap-1 text-label font-semibold text-ink-700';
@endphp

<x-filament-panels::page>
    <p class="text-body text-muted">Numérotation unique pour les 4 agences, continue et sans trou ; série distincte pour les avoirs (A-07). Un changement vaut pour les prochains numéros seulement : les numéros attribués ne changent jamais et le compteur n'est jamais remis à zéro.</p>

    @if ($confirmations === [])
        <x-av.alert tone="info">
            Format avec l'année et remise à zéro annuelle indisponibles : le référentiel fiscal v1.0 retient une numérotation continue sans l'année (§4.1). Ils s'ouvrent avec une nouvelle version du référentiel, confirmée par écrit par le cabinet (Q11).
        </x-av.alert>
    @endif

    @foreach ($this->series() as $series)
        @php($key = $series['key'])
        <x-av.card :title="$series['label']" wire:key="series-{{ $key }}">
            <x-slot:aside>
                <span class="tabular">Prochain numéro : <strong class="text-ink">{{ $series['next'] }}</strong></span>
            </x-slot:aside>

            <dl class="mb-4 grid gap-x-6 gap-y-1 text-label sm:grid-cols-3">
                <div><dt class="text-caption text-muted">Modèle en vigueur</dt><dd class="text-ink">{{ $series['current'] }}</dd></div>
                <div><dt class="text-caption text-muted">Compteur (lecture seule)</dt><dd class="tabular text-ink">{{ $series['counter'] }}</dd></div>
                <div><dt class="text-caption text-muted">Format avec l'année</dt><dd class="text-ink">{{ $series['year_format'] === null ? 'Verrouillé' : 'Ouvert ('.$series['year_format'].')' }}</dd></div>
            </dl>

            <form wire:submit="save('{{ $key }}')" class="grid gap-4 border-t border-line pt-4 md:grid-cols-2">
                <label class="{{ $label }}">Préfixe
                    <input type="text" wire:model.live.debounce.400ms="forms.{{ $key }}.prefix" maxlength="24" class="{{ $field }} uppercase">
                </label>
                <label class="{{ $label }}">Modèle
                    <select wire:model.live="forms.{{ $key }}.template" class="{{ $field }}">
                        @foreach ($this->templateOptions($key) as $option)
                            <option value="{{ $option['value'] }}" @disabled($option['disabled'])>{{ $option['value'] }}{{ $option['disabled'] ? ' · confirmation du cabinet requise' : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="{{ $label }}">Longueur du numéro (chiffres)
                    <input type="number" min="1" max="12" wire:model.live.debounce.400ms="forms.{{ $key }}.padding" class="{{ $field }} tabular">
                </label>
                <label class="{{ $label }}">Confirmation écrite du cabinet
                    <select wire:model.live="forms.{{ $key }}.confirmation" class="{{ $field }}" @disabled($confirmations === [])>
                        <option value="">{{ $confirmations === [] ? 'Aucune version postérieure à la v1.0' : 'Aucune (format sans l’année)' }}</option>
                        @foreach ($confirmations as $version => $name)
                            <option value="{{ $version }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="inline-flex items-center gap-2 text-label font-semibold text-ink-700 md:col-span-2">
                    <input type="checkbox" wire:model.live="forms.{{ $key }}.yearly_reset" @disabled(! $series['reset_available']) class="size-4 rounded border-line-strong text-lagon">
                    Remise à zéro chaque année (exige l'année dans le modèle et une confirmation du cabinet)
                </label>
                <label class="{{ $label }} md:col-span-2">Décision de (nom et fonction)
                    <input type="text" wire:model="forms.{{ $key }}.decided_by" maxlength="190" placeholder="Ex. : nom, directeur général" class="{{ $field }}">
                </label>

                <div class="flex flex-wrap items-center gap-3 md:col-span-2">
                    <p class="min-w-0 flex-1 basis-72 text-label text-ink-700 tabular">
                        @if ($series['invalid'] !== null)
                            <span class="text-danger">{{ $series['invalid'] }}</span>
                        @else
                            Aperçu du prochain numéro : <strong class="text-ink">{{ $series['proposed'] }}</strong>
                        @endif
                    </p>
                    <x-av.button type="submit" wire:loading.attr="disabled">Enregistrer</x-av.button>
                </div>
                @error("forms.{$key}")
                    <x-av.alert tone="danger" class="md:col-span-2">{{ $message }}</x-av.alert>
                @enderror
            </form>

            @if ($series['history'] !== [])
                <div class="mt-4 border-t border-line pt-3">
                    <h3 class="mb-1 text-caption font-semibold text-muted">Derniers changements</h3>
                    <ul class="text-label text-ink-700">
                        @foreach ($series['history'] as $change)
                            <li class="tabular">{{ $change['at'] }} · {{ $change['before'] }} → {{ $change['after'] }} · décidé par {{ $change['by'] }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </x-av.card>
    @endforeach
</x-filament-panels::page>
