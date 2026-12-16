{{-- client.agency-card : agence active (App\Domain\CustomerPortal\Pages\PublicAgency), adresse,
     téléphone, e-mail et, si detailed, ses lieux et horaires (A-02). Aucune carte intégrée (D123).
     Props : agency (PublicAgency), detailed (lieux et horaires), nested (titre h3, sous un titre de section),
     url (page de l'agence, site public ouvert). --}}
@props(['agency', 'detailed' => true, 'nested' => false, 'url' => null])
<article id="{{ $agency->anchor() }}" {{ $attributes->class('flex scroll-mt-4 flex-col gap-3 rounded-xl border border-line bg-surface p-3.5') }}>
    <div class="flex items-start justify-between gap-3">
        <div class="flex min-w-0 flex-col gap-0.5">
            <{{ $nested ? 'h3' : 'h2' }} class="font-display text-title-2 font-bold text-marine">{{ __('Agence de :city', ['city' => $agency->city]) }}</{{ $nested ? 'h3' : 'h2' }}>
            @if ($agency->address)
                <span class="text-label text-ink-700">{{ $agency->address }}</span>
            @endif
            @if ($agency->email)
                <a href="mailto:{{ $agency->email }}" class="inline-flex min-h-11 items-center text-label text-lagon-700 underline underline-offset-2">{{ $agency->email }}</a>
            @endif
        </div>
        @if ($agency->phoneHref)
            <a href="{{ $agency->phoneHref }}" aria-label="{{ __('Appeler l\'agence de :city', ['city' => $agency->city]) }}"
               class="flex size-11 shrink-0 items-center justify-center rounded-pill bg-lagon text-white hover:bg-lagon-700">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/></svg>
            </a>
        @endif
    </div>
    @if ($agency->phone)
        <span class="text-body font-semibold text-ink tabular-nums">{{ $agency->phone }}</span>
    @endif
    @if ($detailed)
        @forelse ($agency->locations as $location)
            <div class="flex flex-col gap-1 border-t border-line-soft pt-2.5">
                <strong class="text-body font-semibold text-ink">{{ $location['name'] }}</strong>
                @if ($location['address'])
                    <span class="text-label text-muted">{{ $location['address'] }}</span>
                @endif
                <span class="text-caption text-muted">
                    @if ($location['pickup'] && $location['return'])
                        {{ __('Départ et retour') }}
                    @elseif ($location['pickup'])
                        {{ __('Départ seulement') }}
                    @else
                        {{ __('Retour seulement') }}
                    @endif
                </span>
                @if ($location['hours'] === [])
                    <span class="text-label text-ink-700">{{ __('Horaires : renseignez-vous auprès de l\'agence.') }}</span>
                @else
                    <ul class="flex flex-col text-label text-ink-700 tabular-nums">
                        @foreach ($location['hours'] as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @empty
            <span class="text-label text-ink-700">{{ __('Horaires : renseignez-vous auprès de l\'agence.') }}</span>
        @endforelse
    @endif
    @if ($url !== null)
        <a href="{{ $url }}" class="inline-flex min-h-11 items-center self-start text-body font-semibold text-lagon-700 underline underline-offset-2">{{ __('Voir l\'agence de :city', ['city' => $agency->city]) }}</a>
    @endif
</article>
