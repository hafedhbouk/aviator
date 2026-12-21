{{-- Nos services (lot R5, plan docs/plans/site_public_refonte.md §2, Q128) : version publiée de la
     page « Nos services » (PublicSite), une carte par service, avec son icône ou son image. Les
     services ne se réservent pas en ligne : « Demander un devis » ouvre le formulaire de contact
     avec le sujet choisi ; formulaire fermé, la page de contact donne les téléphones. --}}
<x-client.layout :title="$content->title" :wide="true" :canonical="route('client.services')"
                 :description="\Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($content->intro ?? $content->blocks[0]['text'] ?? $content->title), 155)">
    <x-slot:banner>
        <section class="border-b border-line bg-surface">
            <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-6 xl:px-10 xl:py-10">
                <nav aria-label="{{ __('Fil d\'Ariane') }}" class="flex items-center gap-2 text-label text-muted">
                    <a href="{{ route('client.home') }}" class="inline-flex min-h-11 items-center text-lagon-700">{{ __('Accueil') }}</a>
                    <span aria-hidden="true">›</span>
                    <span aria-current="page">{{ __('Nos services') }}</span>
                </nav>
                <h1 class="font-display text-title-1 font-extrabold text-marine xl:text-kpi">{{ $content->title }}</h1>
                @if ($content->intro !== null)
                    <p class="max-w-3xl text-body text-ink-700">{{ $content->intro }}</p>
                @endif
            </div>
        </section>
    </x-slot:banner>

    <div class="mx-auto flex w-full max-w-7xl flex-col gap-10 px-4 py-8 xl:gap-16 xl:px-10 xl:py-12">
        <x-client.service-cards :content="$content" :wide="true" />

        <section aria-labelledby="besoin" class="flex flex-col items-start gap-4 rounded-xl bg-lagon-700 p-6 xl:flex-row xl:items-center xl:justify-between xl:p-10">
            <div class="flex flex-col gap-1">
                <h2 id="besoin" class="font-display text-title-1 font-bold text-white">{{ __('Un besoin particulier ?') }}</h2>
                <p class="text-title-3 font-normal text-lagon-50">{{ __('Dites-nous ce qu\'il vous faut : l\'agence vous répond avec un devis.') }}</p>
            </div>
            <a href="{{ route('client.contact') }}" class="flex h-12 w-full items-center justify-center rounded-lg bg-surface px-6 text-title-3 font-semibold text-lagon-700 sm:w-auto">{{ __('Nous contacter') }}</a>
        </section>
    </div>
</x-client.layout>
