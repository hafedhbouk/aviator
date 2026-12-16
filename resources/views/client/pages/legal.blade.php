{{-- Conditions de location et Confidentialité (L-23, D121) : texte du super admin, affiché une
     fois publié (online.public_texts_published, Q23) ; avant, « Bientôt disponible ». --}}
<x-client.layout :title="$heading">
    <section class="flex flex-col gap-3.5 px-4 py-4">
        <h1 class="font-display text-title-1 font-extrabold text-marine">{{ $heading }}</h1>
        @if ($text === null)
            <x-av.state kind="pending" :title="__('Bientôt disponible')" class="rounded-xl border border-line bg-surface">
                {{ __('Ce texte est en préparation. Pour toute question, nos agences vous répondent par téléphone ou au comptoir.') }}
                <a href="{{ route('client.contact') }}" class="inline-flex min-h-11 items-center font-semibold text-lagon-700 underline underline-offset-2">{{ __('Contacter une agence') }}</a>
            </x-av.state>
        @else
            <article class="rounded-xl border border-line bg-surface p-4">
                <x-client.public-text :text="$text" />
            </article>
        @endif
    </section>
</x-client.layout>
