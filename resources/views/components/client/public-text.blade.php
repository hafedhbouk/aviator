{{-- client.public-text : texte saisi par le super admin (App\Domain\CustomerPortal\Pages\PublicText),
     titres et paragraphes, chaque ligne échappée ; aucun HTML interprété.
     Props : text (PublicText). --}}
@props(['text'])
<div {{ $attributes->class('flex flex-col gap-3 text-body text-ink-700') }}>
    @foreach ($text->blocks as $block)
        @if ($block['heading'])
            <h2 class="mt-2 font-display text-title-3 font-bold text-ink">{{ $block['lines'][0] }}</h2>
        @else
            <p>@foreach ($block['lines'] as $line){{ $line }}@if (! $loop->last)<br>@endif @endforeach</p>
        @endif
    @endforeach
</div>
