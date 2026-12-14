{{-- Avis après location (C-Messages, bordure cuivre ; L-19, D117) : 5 étoiles de 48 px (boutons
     radio : flèches du clavier), commentaire facultatif et « Envoyer mon avis » affichés une fois
     la note choisie (CSS :has, sans script). retour : page d'origine après l'envoi.
     Enregistrement : App\Domain\CustomerPortal\Reviews\MyReviews. --}}
@props(['card', 'retour' => 'locations', 'heading' => 'h2'])
@php
    /** @var \App\Domain\CustomerPortal\Reviews\ReviewCard $card */
    $r = \App\Domain\CustomerPortal\Reviews\MyReviews::class;
    $ratings = \App\Domain\CustomerPortal\Reviews\ReviewRating::class;
    $ratingError = $errors->first($r::FIELD_RATING);
    $commentError = $errors->first($r::FIELD_COMMENT);
    $old = (int) old($r::FIELD_RATING, 0);
@endphp
<form method="POST" action="{{ route('client.rentals.review.store', ['rental' => $card->publicId]) }}" aria-labelledby="avis-titre"
      {{ $attributes->class(['group flex flex-col gap-2.5 rounded-xl border border-cuivre-200 bg-surface p-3.5']) }}>
    @csrf
    <input type="hidden" name="retour" value="{{ $retour }}">
    <{{ $heading }} id="avis-titre" class="text-title-3 font-semibold text-ink">{{ __('Comment s\'est passée votre dernière location ?') }}</{{ $heading }}>
    <span class="text-label text-ink-700">{{ $card->summary() }}</span>
    <fieldset class="flex flex-col gap-1.5" @if ($ratingError) aria-describedby="champ-note-erreur" @endif>
        <legend class="sr-only">{{ __('Note sur 5') }}</legend>
        <div class="flex gap-1.5">
            @for ($i = $ratings::MIN; $i <= $ratings::MAX; $i++)
                <label class="flex size-12 cursor-pointer items-center justify-center rounded-lg border border-line bg-surface text-title-2 text-line-strong has-checked:border-cuivre-200 has-checked:bg-cuivre-50 has-checked:text-cuivre [&:has(~*_input:checked)]:border-cuivre-200 [&:has(~*_input:checked)]:bg-cuivre-50 [&:has(~*_input:checked)]:text-cuivre has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-lagon">
                    <input type="radio" name="{{ $r::FIELD_RATING }}" value="{{ $i }}" class="sr-only" @checked($old === $i) aria-label="{{ $ratings::aria($i) }}">
                    <span aria-hidden="true">★</span>
                </label>
            @endfor
        </div>
        @if ($ratingError)
            <span id="champ-note-erreur" class="text-caption font-semibold text-danger-700" role="alert">{{ $ratingError }}</span>
        @endif
    </fieldset>
    <div class="hidden flex-col gap-2.5 group-has-checked:flex">
        <label for="champ-commentaire" class="sr-only">{{ __('Commentaire (facultatif)') }}</label>
        <textarea id="champ-commentaire" name="{{ $r::FIELD_COMMENT }}" rows="3" maxlength="{{ $r::MAX_COMMENT }}" placeholder="{{ __('Un commentaire ? (facultatif)') }}"
                  @if ($commentError) aria-invalid="true" aria-describedby="champ-commentaire-erreur" @endif
                  @class(['min-h-18 w-full rounded-lg border bg-surface px-3 py-2.5 text-input text-ink focus:outline-2 focus:outline-offset-0 focus:outline-lagon', 'border-danger' => $commentError, 'border-line-strong' => ! $commentError])>{{ old($r::FIELD_COMMENT) }}</textarea>
        @if ($commentError)
            <span id="champ-commentaire-erreur" class="text-caption font-semibold text-danger-700">{{ $commentError }}</span>
        @endif
        <x-av.button type="submit" size="lg" block>{{ __('Envoyer mon avis') }}</x-av.button>
    </div>
    <span class="text-caption text-ink-700">{{ __('Votre avis aide Aviator à s\'améliorer. Il n\'est lu que par la direction d\'Aviator et n\'est jamais publié.') }}</span>
</form>
