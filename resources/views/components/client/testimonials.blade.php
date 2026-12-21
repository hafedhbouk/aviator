{{-- client.testimonials : avis clients (D134, lot R6, maquette docs/ui/site/maquettes/accueil.html) :
     note en étoiles, texte du client échappé, initiales, prénom et initiale du nom, agence, mois et
     origine. Aucun widget ni script étranger. Aperçu du super admin : un avis non publié porte la
     mention « Non publié » (D138).
     Props : testimonials (list<App\Domain\Site\PublicTestimonial>), wide (trois par ligne). --}}
@props(['testimonials', 'wide' => false])
<ul {{ $attributes->class(['grid gap-4', 'xl:grid-cols-3 xl:gap-5' => $wide, 'md:grid-cols-2' => ! $wide]) }}>
    @foreach ($testimonials as $testimonial)
        <li>
            <figure class="flex h-full flex-col gap-3 rounded-xl border border-line bg-surface p-5">
                @if (! $testimonial->published)
                    <span class="w-fit rounded-pill bg-warning-50 px-3 py-1 text-label font-semibold text-warning-700">{{ __('Non publié') }}</span>
                @endif
                @if ($testimonial->rating !== null)
                    <span class="flex gap-1 text-cuivre" role="img" aria-label="{{ __('Note : :rating sur 5', ['rating' => $testimonial->rating]) }}">
                        @foreach (range(1, 5) as $star)
                            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::Star" @class(['size-4', 'text-line-strong' => $star > $testimonial->rating]) />
                        @endforeach
                    </span>
                @endif
                <blockquote class="text-body whitespace-pre-line text-ink">« {{ $testimonial->text }} »</blockquote>
                <figcaption class="mt-auto flex items-center gap-3 border-t border-line-soft pt-3">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-pill bg-cuivre-50 text-label font-bold text-cuivre-700" aria-hidden="true">{{ $testimonial->initials }}</span>
                    <span class="flex min-w-0 flex-col">
                        <strong class="text-label text-ink">{{ $testimonial->name }}</strong>
                        <span class="text-caption text-muted">{{ $testimonial->context }}</span>
                    </span>
                </figcaption>
            </figure>
        </li>
    @endforeach
</ul>
