{{--
    « Mes notifications » (J-13, D87), dans le profil et dans BO-Outils (maquette BO-Outils) :
    interrupteurs push par groupe, limités à ce que l'utilisateur reçoit ; activation et essai sur
    cet appareil ; appareils abonnés avec « Retirer » ; rappel iOS 16.4. Le centre de
    notifications reçoit toujours tout.
--}}
@php
    /** @var list<array{key: string, label: string, enabled: bool, locked: bool}> $groups */
    /** @var list<array{id: int, device: string, subscribed_at: string, last_used_at: string|null}> $devices */
@endphp
<div>
    <x-av.card title="Mes notifications" flush>
        <ul aria-label="Notifications push reçues">
            @forelse ($groups as $group)
                <li @class(['flex items-center gap-3 px-5 py-2.5', 'border-t border-line' => ! $loop->first]) wire:key="group-{{ $group['key'] }}">
                    <button
                        type="button"
                        role="switch"
                        aria-checked="{{ $group['enabled'] ? 'true' : 'false' }}"
                        aria-label="{{ $group['label'] }}"
                        @disabled($group['locked'])
                        wire:click="toggle('{{ $group['key'] }}')"
                        wire:loading.attr="disabled"
                        @class([
                            'relative inline-flex h-6.5 w-11 shrink-0 items-center rounded-full p-0.75 transition-colors',
                            'bg-lagon' => $group['enabled'],
                            'bg-line-strong' => ! $group['enabled'],
                            'cursor-not-allowed opacity-60' => $group['locked'],
                        ])
                    >
                        <span @class(['size-5 rounded-full bg-surface transition-transform', 'translate-x-4.5' => $group['enabled']])></span>
                    </button>
                    <div class="flex grow flex-col md:flex-row md:items-center md:justify-between md:gap-3">
                        <span class="text-body text-ink">{{ $group['label'] }}</span>
                        @if ($group['locked'])
                            <span class="text-caption text-muted">Toujours active : vous décidez les approbations</span>
                        @endif
                    </div>
                </li>
            @empty
                <li class="px-5 py-3 text-caption text-muted">Aucune alerte ne vous est adressée pour l'instant.</li>
            @endforelse
        </ul>

        {{-- Cet appareil : état du navigateur, activation, essai (resources/js/push.js). --}}
        <div
            wire:ignore
            class="flex flex-col gap-3 border-t border-line px-5 py-3 text-body"
            aria-live="polite"
            x-data="{
                state: 'loading',
                message: '',
                busy: false,
                urls: @js(['subscribe' => route('filament.admin.push.subscribe'), 'unsubscribe' => route('filament.admin.push.unsubscribe'), 'test' => route('filament.admin.push.test')]),
                async refresh() { this.state = window.AviatorPush ? await window.AviatorPush.state() : 'unsupported' },
                async run(action) {
                    this.busy = true
                    const result = await window.AviatorPush[action](this.urls)
                    this.message = result.message
                    this.busy = false
                    await this.refresh()
                    Livewire.dispatch('push-devices-changed')
                },
            }"
            x-init="refresh()"
        >
            <h3 class="text-label font-semibold text-ink">Notifications sur cet appareil</h3>
            <p x-show="state === 'subscribed'">● Notifications activées sur cet appareil.</p>
            <p x-show="state === 'unsubscribed'">○ Notifications non activées sur cet appareil.</p>
            <p x-show="state === 'denied'">✕ Notifications bloquées dans les réglages du navigateur : autorisez-les pour ce site, puis rechargez la page.</p>
            <p x-show="state === 'ios-install'">Sur iPhone, ajoutez d'abord l'application à l'écran d'accueil : Partager › « Sur l'écran d'accueil », puis ouvrez-la depuis l'icône.</p>
            <p x-show="state === 'unsupported'">Ce navigateur ne reçoit pas les notifications push.</p>
            <p x-show="state === 'disabled'">Les notifications push ne sont pas encore configurées sur ce serveur.</p>

            <div class="flex flex-wrap gap-3">
                <x-filament::button x-show="state === 'unsubscribed'" x-bind:disabled="busy" x-on:click="run('subscribe')">
                    Activer les notifications
                </x-filament::button>
                <x-filament::button x-show="state === 'subscribed'" x-bind:disabled="busy" x-on:click="run('test')" color="gray">
                    Envoyer une notification d'essai
                </x-filament::button>
                <x-filament::button x-show="state === 'subscribed'" x-bind:disabled="busy" x-on:click="run('unsubscribe')" color="gray">
                    Désactiver sur cet appareil
                </x-filament::button>
            </div>

            <p x-show="message" x-text="message"></p>
        </div>

        <div class="border-t border-line px-5 py-3">
            <h3 class="text-label font-semibold text-ink">Appareils abonnés</h3>
            @if ($devices === [])
                <p class="mt-1 text-caption text-muted">Aucun appareil : activez les notifications sur votre téléphone ou votre ordinateur.</p>
            @else
                <ul class="mt-1 flex flex-col">
                    @foreach ($devices as $device)
                        <li class="flex items-center gap-3 py-1.5" wire:key="device-{{ $device['id'] }}">
                            <div class="grow">
                                <p class="text-body text-ink">{{ $device['device'] }}</p>
                                <p class="text-caption text-muted">
                                    Abonné le {{ $device['subscribed_at'] }}@if ($device['last_used_at']) · dernier envoi le {{ $device['last_used_at'] }}@endif
                                </p>
                            </div>
                            <x-filament::button
                                color="gray"
                                size="sm"
                                wire:click="removeDevice({{ $device['id'] }})"
                                wire:confirm="Retirer cet appareil ? Il ne recevra plus de notification."
                                :aria-label="'Retirer '.$device['device']"
                            >
                                Retirer
                            </x-filament::button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <x-slot:footer>
            Sur iPhone, les notifications exigent iOS 16.4 ou plus et l'application ajoutée à l'écran d'accueil (J-11).
            Le centre de notifications garde toutes les alertes, même coupées ici.
        </x-slot:footer>
    </x-av.card>
</div>
