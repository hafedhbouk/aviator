{{-- État des lieux (BO-EDL-Tablette, docs/ui/ecrans/13) : plein écran sans navigation, sections empilées,
     cibles de 48 px, champs à 16 px. Jauge de 9 niveaux (Vide à Plein) : la donnée l'impose (décision C16).
     Signature du client seule : la double signature (D7) demande une évolution fonctionnelle (C17). --}}
@php
    /** @var \App\Filament\Resources\Contracts\Pages\InspectContract $this */
    $inspection = $this->inspection();
    $editable = $this->canEdit();
    $departure = $this->departure();
    $contract = $this->contract();
    $isReturn = $this->inspectionType() === \App\Enums\InspectionType::Return;
    // Zones du schéma (vue de dessus, viewBox 200 × 400) : x, y, largeur, hauteur.
    $shapes = [
        'front_bumper' => [40, 8, 120, 22], 'hood' => [45, 32, 110, 70], 'windshield' => [50, 104, 100, 34],
        'roof' => [50, 140, 100, 110], 'rear_window' => [50, 252, 100, 30], 'trunk' => [45, 284, 110, 76],
        'rear_bumper' => [40, 362, 120, 24], 'front_left' => [8, 40, 36, 150], 'rear_left' => [8, 200, 36, 160],
        'front_right' => [156, 40, 36, 150], 'rear_right' => [156, 200, 36, 160],
    ];
    $fuelLabels = ['Vide', '1/8', '1/4', '3/8', '1/2', '5/8', '3/4', '7/8', 'Plein'];
    $fuelSpoken = ['vide', '1 huitième', '2 huitièmes', '3 huitièmes', '4 huitièmes', '5 huitièmes', '6 huitièmes', '7 huitièmes', 'plein'];
    $field = 'min-h-12 w-full rounded-md border border-line-strong bg-surface px-3 text-input text-ink placeholder:text-subtle focus-within:border-lagon focus-within:outline-2 focus-within:outline-solid focus-within:outline-lagon disabled:bg-bg';
    $error = 'text-caption font-semibold text-danger-700';
    $image = \App\Support\Ui\VehicleIllustration::for($contract->vehicle);
@endphp

<x-filament-panels::page>
    @vite('resources/js/inspection.js')

    <div class="av-fullscreen mx-auto flex w-full max-w-3xl flex-col gap-4">
        <header class="flex items-center gap-4 rounded-lg border border-line bg-surface px-5 py-4">
            <x-av.vehicle-image :kind="$image['kind']" :color="$image['color']" :alt="$image['alt']" format="thumb" />
            <div class="min-w-0 flex-1">
                <p class="text-title-3 font-semibold text-ink">
                    {{ $isReturn ? 'Retour' : 'Départ' }} · {{ $contract->number }}
                </p>
                <p class="text-body text-ink">{{ $contract->vehicle->label() }} · {{ $contract->customer->displayName() }}</p>
                <p class="text-caption text-muted tabular">
                    Départ prévu {{ \App\Support\Ui\Format::dateTime($contract->starts_at) }},
                    retour prévu {{ \App\Support\Ui\Format::dateTime($contract->ends_at) }} ·
                    {{ $contract->hasUnlimitedMileage() ? 'Kilométrage illimité' : $contract->included_km_per_day.' km par jour' }} ·
                    carburant : même niveau au retour
                </p>
                @if ($inspection->isValidated())
                    <x-av.badge tone="neutral" glyph="▣" :label="'Validé le '.\App\Support\Ui\Format::dateTime($inspection->validated_at).' : lecture seule'" class="mt-1" />
                @elseif (! $editable)
                    <x-av.badge tone="neutral" glyph="▣" label="Lecture seule" class="mt-1" />
                @endif
            </div>
            <x-av.button variant="secondary" size="lg" :href="\App\Filament\Resources\Contracts\ContractResource::getUrl('view', ['record' => $contract])">Quitter</x-av.button>
        </header>

        @if ($isReturn && $departure !== null)
            <x-av.card title="Comparaison avec le départ" flush>
                <table class="w-full text-body">
                    <caption class="sr-only">Comparaison départ et retour</caption>
                    <thead class="bg-bg text-caption font-semibold text-ink-700">
                        <tr>
                            <th scope="col" class="px-5 py-2.5 text-start">Élément</th>
                            <th scope="col" class="px-5 py-2.5 text-start">Départ</th>
                            <th scope="col" class="px-5 py-2.5 text-start">Retour</th>
                        </tr>
                    </thead>
                    <tbody class="tabular">
                        <tr class="border-t border-line">
                            <th scope="row" class="px-5 py-3 text-start font-semibold">Kilométrage</th>
                            <td class="px-5 py-3">{{ \App\Support\Ui\Format::km((int) $departure->mileage) }}</td>
                            <td class="px-5 py-3">
                                {{ \App\Support\Ui\Format::km($inspection->mileage) }}
                                @if ($inspection->mileage !== null)
                                    <span class="text-warning-700">(+{{ number_format($inspection->mileage - (int) $departure->mileage, 0, ',', ' ') }} km)</span>
                                @endif
                            </td>
                        </tr>
                        <tr class="border-t border-line">
                            <th scope="row" class="px-5 py-3 text-start font-semibold">Carburant</th>
                            <td class="px-5 py-3">{{ $fuelLabels[$departure->fuel_eighths ?? 0] }}</td>
                            <td class="px-5 py-3">{{ $inspection->fuel_eighths === null ? '—' : $fuelLabels[$inspection->fuel_eighths] }}</td>
                        </tr>
                        <tr class="border-t border-line">
                            <th scope="row" class="px-5 py-3 text-start font-semibold">Dommages</th>
                            <td class="px-5 py-3">{{ $departure->damages->count() }}</td>
                            <td class="px-5 py-3">Nouveaux dommages : {{ $inspection->damages->where('is_new', true)->count() }}</td>
                        </tr>
                    </tbody>
                </table>
            </x-av.card>
        @endif

        <x-av.card title="1. Relevés">
            <div class="flex flex-col gap-4">
                <div class="flex flex-wrap items-end gap-3">
                    <label class="flex min-w-48 flex-1 flex-col gap-1 text-label font-semibold text-ink-700">Kilométrage (km)
                        <input type="text" inputmode="numeric" wire:model="mileage" @disabled(! $editable) data-test="mileage" class="{{ $field }} tabular"
                            @error('mileage') aria-invalid="true" aria-describedby="mileage-error" @enderror>
                        @error('mileage') <span id="mileage-error" class="{{ $error }}">✕ {{ $message }}</span> @enderror
                    </label>
                    @if ($editable)
                        <x-av.button size="lg" wire:click="saveReadings">Enregistrer</x-av.button>
                    @endif
                </div>

                <fieldset>
                    <legend class="mb-1 text-label font-semibold text-ink-700">Carburant</legend>
                    <div role="radiogroup" aria-label="Niveau de carburant en huitièmes" class="grid grid-cols-5 gap-1.5 sm:grid-cols-9">
                        @foreach ($fuelLabels as $eighths => $label)
                            <button type="button" role="radio" aria-checked="{{ $fuel_eighths === $eighths ? 'true' : 'false' }}"
                                aria-label="{{ $fuelSpoken[$eighths] }}"
                                wire:click="setFuel({{ $eighths }})" @disabled(! $editable)
                                @class([
                                    'min-h-12 rounded-md border text-label font-semibold tabular transition duration-150',
                                    'border-lagon bg-lagon text-white' => $fuel_eighths !== null && $eighths <= $fuel_eighths,
                                    'border-line-strong bg-surface text-ink hover:bg-bg' => $fuel_eighths === null || $eighths > $fuel_eighths,
                                ])>{{ $label }}</button>
                        @endforeach
                    </div>
                </fieldset>

                <label class="flex flex-col gap-1 text-label font-semibold text-ink-700">Observations
                    <textarea rows="2" wire:model="notes" wire:blur="saveReadings" @disabled(! $editable) class="{{ $field }} py-2"></textarea>
                </label>
            </div>
        </x-av.card>

        <x-av.card title="2. Dommages" x-data="window.aviatorInspection.damageSchema($wire)">
            <p class="mb-3 text-caption text-muted">
                Touchez l'endroit du dommage sur le schéma. En gris : dommages déjà présents au dernier retour.
            </p>
            <div class="flex flex-wrap items-start gap-4">
                <svg x-ref="schema" class="w-full max-w-72 touch-manipulation" viewBox="0 0 200 400" role="img" aria-label="Schéma du véhicule vu de dessus">
                    @foreach ($shapes as $zone => [$sx, $sy, $sw, $sh])
                        <rect x="{{ $sx }}" y="{{ $sy }}" width="{{ $sw }}" height="{{ $sh }}" rx="8"
                            class="cursor-crosshair fill-bg stroke-subtle hover:fill-lagon-50" stroke-width="1.5"
                            @if ($editable) @click="place($event, '{{ $zone }}')" @endif>
                            <title>{{ \App\Enums\VehicleZone::from($zone)->label() }}</title>
                        </rect>
                    @endforeach
                    @foreach ($inspection->damages->whereNotNull('x') as $damage)
                        <circle cx="{{ (float) $damage->x * 2 }}" cy="{{ (float) $damage->y * 4 }}" r="7"
                            @class(['stroke-surface', 'fill-danger' => $damage->is_new, 'fill-neutral' => ! $damage->is_new]) stroke-width="2" />
                    @endforeach
                    @if ($placing && $x !== null)
                        <circle cx="{{ (float) $x * 2 }}" cy="{{ (float) $y * 4 }}" r="8" class="fill-none stroke-lagon" stroke-width="3" />
                    @endif
                </svg>

                <div class="flex min-w-64 flex-1 flex-col gap-3">
                    @if ($editable)
                        @if ($placing)
                            <label class="flex flex-col gap-1 text-label font-semibold text-ink-700">Zone
                                <select wire:model="zone" class="{{ $field }}">
                                    @foreach ($this->zones() as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="flex flex-col gap-1 text-label font-semibold text-ink-700">Description
                                <input type="text" wire:model="description" maxlength="255" placeholder="Rayure, bosse, éclat…" class="{{ $field }}">
                                @error('description') <span class="{{ $error }}">✕ {{ $message }}</span> @enderror
                            </label>
                            <label class="flex flex-col gap-1 text-label font-semibold text-ink-700">Gravité
                                <select wire:model="severity" class="{{ $field }}">
                                    <option value="">Choisir…</option>
                                    @foreach ($this->severities() as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('severity') <span class="{{ $error }}">✕ {{ $message }}</span> @enderror
                            </label>
                            {{-- C36 : position exigée par le domaine (RecordInspection) sauf pour les jantes et l'intérieur. --}}
                            @if ($errors->has('x') || $errors->has('y'))
                                <p role="alert" class="{{ $error }}">✕ Position obligatoire pour cette zone : touchez le schéma à l'endroit du dommage.</p>
                            @endif
                            <div class="flex flex-wrap gap-2">
                                <x-av.button size="lg" wire:click="addDamage">Ajouter le dommage</x-av.button>
                                <x-av.button size="lg" variant="secondary" wire:click="cancelDamage">Annuler</x-av.button>
                            </div>
                        @else
                            <x-av.button size="lg" variant="secondary" wire:click="placeOffSchema">Dommage hors schéma (jantes, intérieur)</x-av.button>
                        @endif
                    @endif

                    <ul class="flex flex-col">
                        @forelse ($inspection->damages as $damage)
                            <li class="flex items-center justify-between gap-2 border-b border-line-soft py-2 last:border-0">
                                <span class="flex flex-wrap items-center gap-2 text-body">
                                    <x-av.badge :tone="$damage->is_new ? 'danger' : 'neutral'" :glyph="$damage->is_new ? '■' : '○'" :label="$damage->is_new ? 'Nouveau' : 'Déjà présent'" />
                                    {{ $damage->zone->label() }}{{ $damage->x === null ? ' (hors schéma)' : '' }} : {{ $damage->description }} · {{ $damage->severity->label() }}
                                </span>
                                @if ($editable && $damage->is_new)
                                    <x-av.button size="lg" variant="danger-soft" wire:click="removeDamage({{ $damage->id }})">Retirer</x-av.button>
                                @endif
                            </li>
                        @empty
                            <li class="text-body text-muted">Aucun dommage relevé.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </x-av.card>

        <x-av.card title="3. Photos" x-data="window.aviatorInspection.photoField($wire)">
            @if ($editable && $this->photoAngles() !== [])
                {{-- Angle de la prochaine photo (lot E4, D141) : facultatif, pour la comparaison départ / retour. --}}
                <fieldset class="mb-3">
                    <legend class="mb-1 text-label font-semibold text-ink-700">Angle de la photo</legend>
                    <div role="radiogroup" aria-label="Angle de la photo" class="flex flex-wrap gap-1.5">
                        @foreach ($this->photoAngles() as $angle)
                            <button type="button" role="radio" aria-checked="{{ $photoAngle === $angle ? 'true' : 'false' }}"
                                wire:click="choosePhotoAngle(@js($angle))"
                                @class([
                                    'min-h-12 rounded-md border px-4 text-label font-semibold transition duration-150',
                                    'border-lagon bg-lagon text-white' => $photoAngle === $angle,
                                    'border-line-strong bg-surface text-ink hover:bg-bg' => $photoAngle !== $angle,
                                ])>{{ $angle }}</button>
                        @endforeach
                    </div>
                </fieldset>
            @endif
            @if ($editable)
                <label class="inline-flex min-h-12 cursor-pointer items-center gap-2 rounded-md border border-dashed border-dropzone-line bg-dropzone-bg px-5 font-semibold text-lagon-700 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-lagon">
                    <input type="file" accept="image/*" capture="environment" multiple class="sr-only" @change="pick($event)">
                    <span x-text="busy ? 'Envoi en cours…' : 'Prendre une photo'"></span>
                </label>
                <p x-show="error" x-text="error" role="alert" class="{{ $error }} mt-2"></p>
            @endif
            <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                @forelse ($inspection->photos as $photo)
                    <div class="flex flex-col gap-1">
                        <img src="{{ $this->photoUrl($photo) }}" alt="Photo de l'état des lieux{{ $photo->angle ? ' · '.$photo->angle : '' }}" loading="lazy" class="aspect-[4/3] w-full rounded-md border border-success object-cover">
                        @if ($editable && $this->photoAngles() !== [])
                            <select aria-label="Angle de la photo" wire:change="setPhotoAngle({{ $photo->id }}, $event.target.value)" class="{{ $field }}">
                                <option value="" @selected($photo->angle === null)>Non classée</option>
                                @foreach (array_unique([...$this->photoAngles(), ...array_filter([$photo->angle])]) as $angle)
                                    <option value="{{ $angle }}" @selected($photo->angle === $angle)>{{ $angle }}</option>
                                @endforeach
                            </select>
                        @else
                            <span class="text-caption text-muted">{{ $photo->angle ?? 'Non classée' }}</span>
                        @endif
                        @if ($editable)
                            <x-av.button size="lg" variant="danger-soft" block wire:click="removePhoto({{ $photo->id }})">Retirer</x-av.button>
                        @endif
                    </div>
                @empty
                    <p class="text-body text-muted">Aucune photo.</p>
                @endforelse
            </div>
        </x-av.card>

        {{-- Check-list mécanique au retour (avenant « Évolutions du parc », lot E3b) : facultative. --}}
        @if ($isReturn && $this->checklist() !== [])
            @php($checks = $inspection->checks()->get()->keyBy('point'))
            <x-av.card title="Contrôle mécanique">
                <p class="mb-3 text-caption text-muted">Facultatif. Le résultat alimente la santé du véhicule.</p>
                <div class="flex flex-col divide-y divide-line">
                    @foreach ($this->checklist() as $index => $point)
                        @php($current = $checks->get($point)?->result)
                        <fieldset class="flex flex-col gap-2 py-3">
                            <legend class="text-body font-semibold text-ink">{{ $point }}</legend>
                            <div role="radiogroup" aria-label="{{ $point }}" class="grid grid-cols-3 gap-1.5">
                                @foreach (\App\Enums\MechanicalCheckResult::cases() as $result)
                                    <button type="button" role="radio" aria-checked="{{ $current === $result ? 'true' : 'false' }}"
                                        wire:click="setCheck({{ $index }}, '{{ $result->value }}')" @disabled(! $editable)
                                        data-test="check-{{ $index }}-{{ $result->value }}"
                                        @class([
                                            'min-h-12 rounded-md border text-label font-semibold transition duration-150',
                                            'border-lagon bg-lagon text-white' => $current === $result,
                                            'border-line-strong bg-surface text-ink hover:bg-bg' => $current !== $result,
                                        ])><span aria-hidden="true">{{ $result->glyph() }}</span> {{ $result->label() }}</button>
                                @endforeach
                            </div>
                            @if ($current !== null && $current !== \App\Enums\MechanicalCheckResult::Ok)
                                <label class="flex flex-col gap-1 text-label font-semibold text-ink-700">Précision
                                    <input type="text" maxlength="255" wire:model="checkNotes.{{ $index }}" wire:blur="setCheck({{ $index }}, '{{ $current->value }}')"
                                        @disabled(! $editable) class="{{ $field }}" placeholder="Usure avancée, à contrôler sous 500 km…">
                                </label>
                            @endif
                        </fieldset>
                    @endforeach
                </div>
            </x-av.card>
        @endif

        <x-av.card title="4. Signature du client">
            @if ($inspection->signature_path !== null)
                <img src="{{ $this->signatureUrl($inspection) }}" alt="Signature du client" class="max-h-32 rounded-md bg-surface">
            @elseif ($inspection->customer_absent_reason !== null)
                <p class="text-body">Client absent : {{ $inspection->customer_absent_reason }}</p>
            @endif

            @if ($editable)
                <div class="mt-2" x-data="window.aviatorInspection.signatureField($wire)" wire:ignore>
                    <canvas x-ref="canvas" class="h-48 w-full touch-none rounded-md border-2 border-dashed border-dropzone-line bg-surface" aria-label="Zone de signature du client"></canvas>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button type="button" @click="save()" :disabled="empty || saving"
                            class="inline-flex h-12 items-center rounded-md bg-lagon px-5 font-semibold text-white hover:bg-lagon-700 disabled:cursor-not-allowed disabled:bg-disabled disabled:text-subtle">
                            {{ $inspection->signature_path === null ? 'Enregistrer la signature' : 'Remplacer la signature' }}
                        </button>
                        <x-av.button size="lg" variant="secondary" x-on:click="clear()">Effacer</x-av.button>
                    </div>
                </div>

                @if ($isReturn)
                    <div class="mt-3 flex flex-wrap items-end gap-3">
                        <label class="flex min-w-64 flex-1 flex-col gap-1 text-label font-semibold text-ink-700">Client absent (retour hors horaires, boîte à clés) : motif
                            <input type="text" wire:model="absentReason" maxlength="255" class="{{ $field }}">
                        </label>
                        <x-av.button size="lg" variant="secondary" wire:click="markAbsent">Enregistrer l'absence</x-av.button>
                    </div>
                @endif
            @endif
        </x-av.card>

        @if ($editable && ! $isReturn)
            <x-av.card title="5. Valider le départ">
                <p class="mb-3 text-body text-muted">
                    Contrôle : relevés et signature, conducteur principal, remise et dérogation approuvées, assurance et visite
                    technique valides. Le véhicule passe « Loué » et l'état des lieux est figé.
                </p>
                <x-av.button size="xl" block wire:click="validateDeparture" wire:confirm="Valider le départ ? L'état des lieux ne sera plus modifiable.">Valider le départ</x-av.button>
            </x-av.card>
        @elseif ($editable && $isReturn)
            @php($newDamages = $inspection->damages->where('is_new', true))
            <x-av.card title="5. Frais et validation du retour">
                <div class="flex flex-col gap-3">
                    <label class="flex flex-col gap-1 text-label font-semibold text-ink-700">Heure de retour déclarée (si différente de maintenant)
                        <input type="datetime-local" wire:model.live.debounce.500ms="returnedAt" class="{{ $field }}">
                        @error('returned_at') <span class="{{ $error }}">✕ {{ $message }}</span> @enderror
                    </label>
                    @if ($newDamages->isNotEmpty())
                        <p class="text-label font-semibold text-ink-700">Montant HT des nouveaux dommages (devis ou barème ; plafonné par la franchise)</p>
                        @foreach ($newDamages as $damage)
                            <label class="flex flex-col gap-1 text-label text-ink-700">{{ $damage->zone->label() }} : {{ $damage->description }}
                                <input type="text" inputmode="decimal" wire:model.live.debounce.500ms="damageAmounts.{{ $damage->id }}" placeholder="0,000" class="{{ $field }} text-end tabular">
                            </label>
                        @endforeach
                    @endif
                    <label class="flex min-h-12 items-center gap-3 text-body text-ink">
                        <input type="checkbox" wire:model="vehicleToRepair" class="size-6 rounded-sm border-line-strong text-lagon"> Véhicule à réparer (il passe « En maintenance »)
                    </label>
                    @php($preview = $this->returnPreview())
                    <div class="rounded-md bg-bg px-4 py-3">
                        @if (is_string($preview))
                            <p class="text-body text-muted">{{ $preview }}</p>
                        @elseif ($preview === [])
                            <p class="text-body">Aucun frais.</p>
                        @else
                            <ul class="flex flex-col gap-1">
                                @foreach ($preview as $line)
                                    <li class="flex justify-between gap-3 text-body">
                                        <span>{{ $line['label'] }} <span class="text-caption text-muted">{{ $line['detail'] }}</span></span>
                                        <strong class="tabular">{{ $line['amount'] }}</strong>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    <x-av.button size="xl" block wire:click="validateReturn"
                        wire:confirm="Valider le retour ? Les frais sont figés et l'état des lieux n'est plus modifiable.">Valider le retour</x-av.button>
                </div>
            </x-av.card>
        @endif
    </div>
</x-filament-panels::page>
