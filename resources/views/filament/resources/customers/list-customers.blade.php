{{-- Carnet d'adresses : BO-Carnet (docs/ui/ecrans/15-relation-client.md). Super admin seul ;
     les autres profils voient l'état « accès refusé », tentative journalisée (scénario 13). --}}
<x-filament-panels::page>
    @if ($this->allowed())
        <x-av.alert tone="info" glyph="◉">
            <strong>Consultation journalisée.</strong> Chaque ouverture du carnet et chaque export sont inscrits au journal d'audit (RG-14).
        </x-av.alert>

        {{ $this->content }}
    @else
        <x-av.card class="av-address-book-forbidden">
            <x-av.state kind="forbidden" title="Le carnet d'adresses est réservé au super admin">
                Connecté avec le profil « {{ $this->profileLabel() }} ». La tentative d'accès a été enregistrée dans le journal d'audit (scénario de recette 13). Pour trouver un client, utilisez la recherche exacte.
                <x-slot:action>
                    <x-av.button :href="\App\Filament\Pages\CustomerSearchPage::getUrl()" variant="secondary">Rechercher un client</x-av.button>
                </x-slot:action>
            </x-av.state>
        </x-av.card>
    @endif
</x-filament-panels::page>
