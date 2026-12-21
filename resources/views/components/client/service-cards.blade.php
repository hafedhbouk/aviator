{{-- client.service-cards : une carte par service de la page « Nos services » (lot R5, Q128) :
     icône de la liste fixe (App\Enums\ServiceIcon) ou image, titre, texte simple échappé, et lien
     « Demander un devis » vers le formulaire de contact avec le sujet choisi par le super admin
     (App\Enums\ContactSubject). Ces services ne se réservent pas en ligne.
     Props : content (SiteContent), imageRoute (route qui sert l'image : publique ou aperçu),
     wide (grille sur trois colonnes, pages du site en pleine largeur). --}}
@props(['content', 'imageRoute' => 'public-files.show', 'wide' => false])
<ul {{ $attributes->class(['grid grid-cols-1 gap-4 sm:grid-cols-2', 'xl:grid-cols-3 xl:gap-5' => $wide]) }}>
    @foreach ($content->blocks as $index => $block)
        <li class="flex flex-col gap-3 overflow-hidden rounded-xl border border-line bg-surface p-5">
            @if ($block['image'] !== null)
                <img src="{{ route($imageRoute, ['path' => $block['image']], absolute: false) }}" alt="" loading="lazy" class="aspect-video w-full rounded-lg object-cover">
            @elseif ($block['icon'] !== null)
                <span class="flex size-12 items-center justify-center rounded-pill bg-lagon-50 text-lagon-700"><x-filament::icon :icon="$block['icon']->heroicon()" class="size-6" /></span>
            @endif
            <h2 id="service-{{ $index + 1 }}" class="font-display text-title-2 font-bold text-marine">{{ $block['title'] }}</h2>
            @php($text = \App\Domain\CustomerPortal\Pages\PublicText::parse($block['text']))
            @if ($text !== null)
                <x-client.public-text :text="$text" class="flex-1" />
            @endif
            @if ($block['subject'] !== null)
                <a href="{{ route('client.contact', [\App\Domain\Site\VisitorMessages::FIELD_SUBJECT => $block['subject']->value]) }}#ecrire"
                   aria-describedby="service-{{ $index + 1 }}"
                   class="mt-1 flex min-h-11 w-fit items-center gap-2 text-body font-semibold text-lagon-700">{{ __('Demander un devis') }}<x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowRight" class="size-4" /></a>
            @endif
        </li>
    @endforeach
</ul>
