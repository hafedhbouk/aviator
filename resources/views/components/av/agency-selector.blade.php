{{-- x-av.agency-selector (docs/ui/02-composants.md §6, 03-navigation §3) : agence affichée dans l'en-tête.
     Non modifiable ici (décision C2) ; l'utilisateur qui remplace un collègue change d'agence active par le lien. --}}
@props(['label', 'dot', 'switchUrl' => null])
<div {{ $attributes->class('av-agency-selector inline-flex h-9 items-center gap-2 rounded-md bg-bg px-3 text-label font-semibold text-ink') }}>
    <span class="{{ $dot }} size-2 shrink-0 rounded-pill" aria-hidden="true"></span>
    <span>{{ $label }}</span>
    @if ($switchUrl !== null)
        <a href="{{ $switchUrl }}" class="font-semibold text-lagon-700 underline-offset-2 hover:underline">Changer</a>
    @endif
</div>
