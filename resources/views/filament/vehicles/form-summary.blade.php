{{-- Sommaire collant du formulaire véhicule (BO-Vehicule-Form) : ancres vers les sections numérotées.
     L'état par section (✓, !) de la maquette n'est pas reproduit : les erreurs restent signalées sur les
     champs par Filament (écart C34). Masqué sur smartphone. --}}
<nav aria-label="Sections du formulaire" class="hidden lg:sticky lg:top-20 lg:block">
    <ol class="flex flex-col gap-1">
        @foreach (\App\Filament\Resources\Vehicles\Schemas\VehicleForm::SECTIONS as $anchor => $title)
            <li>
                <a href="#{{ $anchor }}" class="flex min-h-11 items-center gap-3 rounded-md px-3 text-body font-medium text-ink hover:bg-row-selected focus-visible:outline-2 focus-visible:outline-lagon">
                    <span aria-hidden="true" class="flex size-6 items-center justify-center rounded-pill border border-line-strong text-caption font-bold text-muted">{{ $loop->iteration }}</span>
                    {{ $title }}
                </a>
            </li>
        @endforeach
    </ol>
</nav>
