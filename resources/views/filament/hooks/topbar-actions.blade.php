{{-- En-tête du back-office (03-navigation §3) : agence affichée, puis action rapide. --}}
@php
    $user = auth()->user();
@endphp
@if ($user instanceof \App\Models\User)
    @php
        $agency = \App\Filament\Navigation\TopbarContext::agency($user);
        $quickAction = \App\Filament\Navigation\TopbarContext::quickActionUrl();
    @endphp
    <div class="av-topbar-actions flex items-center gap-3">
        <x-av.agency-selector :label="$agency['label']" :dot="$agency['dot']" :switch-url="$agency['switchUrl']" />
        @if ($quickAction !== null)
            <x-av.button :href="$quickAction" size="sm" class="av-topbar-quick-action">+ Nouvelle réservation</x-av.button>
        @endif
    </div>
@endif
