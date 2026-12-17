{{-- client.visitor-form : formulaire de contact des visiteurs (D128, lot S5). Envoi et règles :
     App\Domain\Site\VisitorMessages ; anti-robots D111 (human-check).
     Props : agencies (list<PublicAgency>), months (durée de conservation annoncée). --}}
@props(['agencies', 'months'])
@php
    $v = \App\Domain\Site\VisitorMessages::class;
    $agencyError = $errors->first($v::FIELD_AGENCY);
    $bodyError = $errors->first($v::FIELD_BODY);
    $selected = old($v::FIELD_AGENCY, request()->query($v::FIELD_AGENCY));
@endphp
<form id="ecrire" method="POST" action="{{ route('client.contact.store') }}" aria-labelledby="ecrire-titre" class="flex scroll-mt-4 flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
    @csrf
    <x-client.human-check />
    <h2 id="ecrire-titre" class="font-display text-title-2 font-bold text-marine">{{ __('Écrire à une agence') }}</h2>
    @error('form')
        <x-av.alert tone="danger">{{ $message }}</x-av.alert>
    @enderror
    <div class="flex flex-col gap-1.5">
        <label for="champ-agence" class="text-label font-semibold text-ink-700">{{ __('Agence') }}</label>
        <select id="champ-agence" name="{{ $v::FIELD_AGENCY }}" required
                @if ($agencyError) aria-invalid="true" aria-describedby="champ-agence-erreur" @endif
                @class(['h-12.5 w-full rounded-lg border bg-surface px-3 text-input text-ink focus:outline-2 focus:outline-offset-0 focus:outline-lagon', 'border-danger' => $agencyError, 'border-line-strong' => ! $agencyError])>
            <option value="">{{ __('Choisir une agence') }}</option>
            @foreach ($agencies as $agency)
                <option value="{{ $agency->code }}" @selected($selected === $agency->code)>{{ $agency->city }}</option>
            @endforeach
        </select>
        @if ($agencyError)
            <span id="champ-agence-erreur" class="text-caption font-semibold text-danger-700">{{ $agencyError }}</span>
        @endif
    </div>
    <x-client.field :name="$v::FIELD_NAME" :label="__('Nom et prénom')" autocomplete="name" maxlength="120" required />
    <x-client.field :name="$v::FIELD_PHONE" :label="__('Téléphone')" type="tel" autocomplete="tel" inputmode="tel" maxlength="32" :hint="__('Téléphone ou adresse e-mail : l\'un des deux suffit.')" />
    <x-client.field :name="$v::FIELD_EMAIL" :label="__('Adresse e-mail')" type="email" autocomplete="email" maxlength="190" />
    <div class="flex flex-col gap-1.5">
        <label for="champ-message" class="text-label font-semibold text-ink-700">{{ __('Message') }}</label>
        <textarea id="champ-message" name="{{ $v::FIELD_BODY }}" rows="5" required maxlength="{{ $v::MAX_BODY }}"
                  @if ($bodyError) aria-invalid="true" aria-describedby="champ-message-erreur" @endif
                  @class(['min-h-24 w-full rounded-lg border bg-surface px-3 py-2.5 text-input text-ink focus:outline-2 focus:outline-offset-0 focus:outline-lagon', 'border-danger' => $bodyError, 'border-line-strong' => ! $bodyError])>{{ old($v::FIELD_BODY) }}</textarea>
        @if ($bodyError)
            <span id="champ-message-erreur" class="text-caption font-semibold text-danger-700">{{ $bodyError }}</span>
        @endif
    </div>
    <p class="text-caption text-muted">{{ __('Vos coordonnées servent seulement à vous répondre. Elles sont supprimées au bout de :months mois.', ['months' => $months]) }}</p>
    <a href="{{ route('client.privacy') }}" class="inline-flex min-h-11 items-center self-start text-label text-lagon-700 underline underline-offset-2">{{ __('Lire la politique de confidentialité') }}</a>
    <x-av.button type="submit" size="xl" block>{{ __('Envoyer') }}</x-av.button>
</form>
