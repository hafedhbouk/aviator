{{-- Essai du calque au retour (complément « Évolutions du parc », lot C2a) : viseur dans la page avec la photo du départ en
     transparence, et repli (photo du départ au-dessus du bouton habituel). Rien n'est enregistré : la photo prise reste dans
     le navigateur. Viseur en plein écran, comme l'état des lieux sur tablette (03-navigation §1). --}}
@php
    /** @var \App\Filament\Pages\CameraTrialPage $this */
    $vehicles = $this->vehicles();
    $photos = $this->departurePhotos();
    $overlay = $this->overlayUrl();
@endphp

<x-filament-panels::page>
    @vite('resources/js/overlay-camera.js')

    <x-av.alert tone="info" title="Essai sans enregistrement">
        Sur une tablette d’agence : ouvrez le viseur, réglez la transparence, alignez le véhicule sur la photo du départ et
        prenez la photo. Puis essayez le repli. Notez pour chacun : la caméra s’ouvre-t-elle, le calque est-il lisible au
        parking, la photo est-elle nette ? Aucune photo n’est envoyée.
    </x-av.alert>

    <x-av.card title="1. Véhicule et angle">
        <div class="flex flex-col gap-4">
            <label class="flex max-w-md flex-col gap-1 text-label font-semibold text-ink-700">Véhicule avec des photos de départ
                <select wire:model.live="vehicleId" class="min-h-12 rounded-md border border-line-strong bg-surface px-3 text-input text-ink">
                    <option value="">Choisir un véhicule</option>
                    @foreach ($vehicles as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>

            @if ($vehicles === [])
                <x-av.state kind="empty" title="Aucun véhicule avec des photos de départ">Faites d’abord un état des lieux de départ avec des photos.</x-av.state>
            @elseif ($photos !== [])
                <fieldset>
                    <legend class="mb-1 text-label font-semibold text-ink-700">Angle (dernier contrat du véhicule)</legend>
                    <div role="radiogroup" aria-label="Angle" class="flex flex-wrap gap-1.5">
                        @foreach (array_keys($photos) as $angle)
                            <button type="button" role="radio" aria-checked="{{ $this->angle === $angle ? 'true' : 'false' }}"
                                wire:click="$set('angle', @js($angle))"
                                @class([
                                    'min-h-12 rounded-md border px-4 text-label font-semibold transition duration-150',
                                    'border-lagon bg-lagon text-white' => $this->angle === $angle,
                                    'border-line-strong bg-surface text-ink hover:bg-bg' => $this->angle !== $angle,
                                ])>{{ $angle }}</button>
                        @endforeach
                    </div>
                </fieldset>
            @endif
        </div>
    </x-av.card>

    @if ($overlay !== null)
        <div wire:key="trial-{{ $this->vehicleId }}-{{ $this->angle }}" class="grid items-start gap-5 xl:grid-cols-2"
            x-data="{ ...window.aviatorOverlayCamera(), taken: null, takenInfo: '', fallback: null }">
            <x-av.card title="2. Calque dans le viseur">
                <div class="flex flex-col gap-3">
                    <x-av.button size="lg" x-on:click="start()" x-bind:disabled="starting">
                        <span x-text="starting ? 'Ouverture de la caméra…' : 'Ouvrir le viseur avec calque'"></span>
                    </x-av.button>
                    <p x-show="error" x-text="error" role="alert" class="text-caption font-semibold text-danger-700"></p>

                    <template x-if="taken">
                        <div class="grid grid-cols-2 gap-2">
                            <figure class="flex flex-col gap-1">
                                <img src="{{ $overlay }}" alt="Photo du départ · {{ $this->angle }}" class="aspect-[4/3] w-full rounded-md border border-line object-cover">
                                <figcaption class="text-caption text-muted">Départ</figcaption>
                            </figure>
                            <figure class="flex flex-col gap-1">
                                <img x-bind:src="taken" alt="Photo prise à l’essai" class="aspect-[4/3] w-full rounded-md border border-success object-cover">
                                <figcaption class="text-caption text-muted tabular" x-text="'Essai · ' + takenInfo"></figcaption>
                            </figure>
                        </div>
                    </template>
                </div>

                {{-- Viseur plein écran : vidéo et calque dans le même cadre 4:3, recadrés de la même façon. --}}
                <div x-show="open" x-cloak role="dialog" aria-modal="true" aria-label="Viseur avec calque"
                    class="fixed inset-0 z-50 flex flex-col bg-ink" x-on:keydown.escape.window="stop()">
                    <div class="flex min-h-0 flex-1 items-center justify-center">
                        <div class="relative aspect-[4/3] h-full max-w-full overflow-hidden">
                            <video x-ref="video" playsinline muted class="absolute inset-0 size-full object-cover"></video>
                            <img src="{{ $overlay }}" alt="" aria-hidden="true" class="pointer-events-none absolute inset-0 size-full object-cover"
                                x-bind:style="'opacity:' + (opacity / 100)">
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-center gap-4 p-4 text-surface">
                        <label class="flex items-center gap-3 text-label font-semibold">Transparence du calque
                            <input type="range" min="0" max="80" step="5" x-model.number="opacity" class="w-40 accent-lagon">
                            <span class="tabular" x-text="opacity + ' %'"></span>
                        </label>
                        <x-av.button size="xl" x-on:click="capture().then((file) => { takenInfo = description(); taken = URL.createObjectURL(file); })">Prendre la photo</x-av.button>
                        <x-av.button size="xl" variant="secondary" x-on:click="stop()">Annuler</x-av.button>
                    </div>
                    <p class="pb-3 text-center text-caption text-on-marine tabular" x-text="description()"></p>
                </div>
            </x-av.card>

            <x-av.card title="3. Repli : photo du départ au-dessus du bouton">
                <div class="flex flex-col gap-3">
                    <img src="{{ $overlay }}" alt="Photo du départ · {{ $this->angle }}" class="aspect-[4/3] w-full max-w-md rounded-md border border-line object-cover">
                    <label class="inline-flex min-h-12 w-fit cursor-pointer items-center gap-2 rounded-md border border-dashed border-dropzone-line bg-dropzone-bg px-5 font-semibold text-lagon-700 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-lagon">
                        <input type="file" accept="image/*" capture="environment" class="sr-only"
                            x-on:change="fallback = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null">
                        <span>Prendre une photo</span>
                    </label>
                    <template x-if="fallback">
                        <img x-bind:src="fallback" alt="Photo prise par le repli" class="aspect-[4/3] w-full max-w-md rounded-md border border-success object-cover">
                    </template>
                </div>
            </x-av.card>
        </div>
    @elseif (filled($this->vehicleId))
        <x-av.state kind="no-result" title="Aucune photo de départ pour ce véhicule">Choisissez un autre véhicule.</x-av.state>
    @endif
</x-filament-panels::page>
