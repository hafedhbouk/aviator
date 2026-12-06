{{--
    Notifications sur cet appareil (J-12, J-13, D86, D87), dans le profil. Les préférences
    par type d'alerte et la liste des appareils arrivent au lot L11.
--}}
<div
    class="mt-6"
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
        },
    }"
    x-init="refresh()"
>
    <x-filament::section heading="Notifications sur cet appareil" description="Notifications push uniquement, sans montant ni nom dans le texte : le détail s'affiche après connexion (J-14).">
        <div class="flex flex-col gap-3" aria-live="polite">
            <p x-show="state === 'subscribed'">● Notifications activées sur cet appareil.</p>
            <p x-show="state === 'unsubscribed'">○ Notifications non activées sur cet appareil.</p>
            <p x-show="state === 'denied'">✕ Notifications bloquées dans les réglages du navigateur : autorisez-les pour ce site, puis rechargez la page.</p>
            <p x-show="state === 'ios-install'">Sur iPhone (iOS 16.4 ou plus), ajoutez d'abord l'application à l'écran d'accueil : Partager › « Sur l'écran d'accueil », puis ouvrez-la depuis l'icône.</p>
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
    </x-filament::section>
</div>
