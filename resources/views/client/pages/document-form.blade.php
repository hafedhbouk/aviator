{{-- C-Compte, « Mes documents » › Envoyer ou Mettre à jour (L-04, D118) : photo ou PDF du permis
     ou de la pièce d'identité. Contrôle, recompression et stockage privé :
     App\Domain\CustomerPortal\Profile\MyDocuments. --}}
@php
    /** @var \App\Domain\CustomerPortal\Profile\DocumentCard $card */
    $types = $card->slot->types();
    $typeError = $errors->first(\App\Domain\CustomerPortal\Profile\MyDocuments::FIELD_TYPE);
    $fileError = $errors->first(\App\Domain\CustomerPortal\Profile\MyDocuments::FIELD_FILE);
@endphp
<x-client.layout :title="$card->slot->label()" :back="['url' => route('client.account'), 'label' => __('Mon compte')]">
    <x-client.form-card :title="$card->slot->label()" :subtitle="__('Photo nette de la pièce entière, ou PDF, 10 Mo au plus. L\'agence la vérifie avant votre départ ; elle n\'est visible que par Aviator.')">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-surface p-4">
            <span class="flex flex-col gap-1">
                <span class="text-label text-muted">{{ $card->typeLabel ?? __('Pièce actuelle') }}</span>
                <x-av.badge :tone="$card->tone" :glyph="$card->glyph" :label="$card->status" />
            </span>
            @if ($card->publicId !== null)
                <a href="{{ route('client.account.documents.file', ['document' => $card->publicId]) }}" target="_blank" rel="noopener"
                   class="flex min-h-11 items-center text-body font-semibold text-lagon-700 underline underline-offset-2">{{ __('Voir la pièce envoyée') }}</a>
            @endif
            @if ($card->reason !== null)
                <p class="w-full text-caption text-ink-700">{{ __('Motif de l\'agence : :reason', ['reason' => $card->reason]) }}</p>
            @endif
        </div>

        <form method="POST" action="{{ route('client.account.documents.store', ['slot' => $card->slot->value]) }}" enctype="multipart/form-data"
              class="flex flex-col gap-4 rounded-xl border border-line bg-surface p-4" novalidate>
            @csrf
            @if (count($types) > 1)
                <fieldset class="flex flex-col gap-2" @if ($typeError) aria-describedby="champ-type-erreur" @endif>
                    <legend class="mb-1.5 text-label font-semibold text-ink-700">{{ __('Type de pièce') }}</legend>
                    @foreach ($types as $type)
                        <label class="flex min-h-11 items-center gap-3 rounded-lg border border-line-strong px-3 text-body text-ink has-checked:border-lagon has-checked:bg-lagon-50">
                            <input type="radio" name="type" value="{{ $type->value }}" class="size-5 accent-lagon" @checked(old('type') === $type->value)>
                            {{ $type->label() }}
                        </label>
                    @endforeach
                    @if ($typeError)
                        <span id="champ-type-erreur" class="text-caption font-semibold text-danger-700">{{ $typeError }}</span>
                    @endif
                </fieldset>
            @endif
            <div class="flex flex-col gap-1.5">
                <label for="champ-fichier" class="text-label font-semibold text-ink-700">{{ $card->publicId === null ? __('Photo ou PDF') : __('Nouvelle photo ou PDF') }}</label>
                <input id="champ-fichier" name="fichier" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" required
                       aria-describedby="champ-fichier-aide{{ $fileError ? ' champ-fichier-erreur' : '' }}"
                       @if ($fileError) aria-invalid="true" @endif
                       @class([
                           'w-full rounded-lg border bg-surface p-2 text-body text-ink',
                           'file:mr-3 file:h-10 file:rounded-md file:border-0 file:bg-lagon-50 file:px-3 file:font-semibold file:text-lagon-700',
                           'focus:outline-2 focus:outline-offset-0 focus:outline-lagon',
                           'border-danger' => $fileError,
                           'border-line-strong' => ! $fileError,
                       ])>
                <span id="champ-fichier-aide" class="text-caption text-muted">{{ __('JPEG, PNG, WebP ou PDF. La photo est allégée et ses informations de position effacées.') }}</span>
                @if ($fileError)
                    <span id="champ-fichier-erreur" class="text-caption font-semibold text-danger-700">{{ $fileError }}</span>
                @endif
            </div>
            <x-av.button type="submit" size="xl" block>{{ __('Envoyer la pièce') }}</x-av.button>
        </form>
        <p class="text-center text-body"><a href="{{ route('client.account') }}" class="inline-flex min-h-11 items-center text-lagon-700 underline underline-offset-2">{{ __('Annuler') }}</a></p>
    </x-client.form-card>
</x-client.layout>
