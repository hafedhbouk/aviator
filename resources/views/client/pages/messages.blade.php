{{-- C-Messages (L-18) : « Mes demandes », fils dépliables, bulles « Vous » (lagon) et
     « Agence de … » (gris). Données : App\Domain\CustomerPortal\Messages\MyMessages ; carte
     d'avis sur la dernière location clôturée (L-19) : App\Domain\CustomerPortal\Reviews\MyReviews. --}}
@php
    /** @var list<\App\Domain\CustomerPortal\Messages\MessageThread> $threads */
    $f = \App\Support\Ui\Format::class;
    $bodyField = \App\Domain\CustomerPortal\Messages\MyMessages::FIELD_BODY;
@endphp
<x-client.layout :title="__('Messages')">
    <section class="flex flex-col gap-3.5 px-4 py-4">
        <h1 class="font-display text-title-1 font-extrabold text-marine">{{ __('Messages') }}</h1>

        @if (session('review_sent'))
            <section aria-labelledby="avis-merci" class="flex flex-col gap-1.5 rounded-xl border border-cuivre-200 bg-surface p-3.5">
                <h2 id="avis-merci" class="text-title-3 font-semibold text-ink"><span aria-hidden="true">✓</span> {{ __('Merci pour votre avis') }}</h2>
                <span class="text-label text-ink-700">{{ __('Avis envoyé · :rating. Il aide Aviator à s\'améliorer.', ['rating' => session('review_sent')]) }}</span>
            </section>
        @elseif (session('status'))
            <x-av.alert tone="success">{{ session('status') }}</x-av.alert>
        @endif

        @if ($review !== null)
            <x-client.review-form :card="$review" retour="messages" />
        @endif

        <div class="flex items-center justify-between gap-3">
            <h2 class="text-title-3 font-semibold text-ink">{{ __('Mes demandes') }}</h2>
            @if ($canSend)
                <a href="{{ route('client.messages.create') }}"
                   class="flex h-11 items-center rounded-lg bg-lagon px-3.5 text-body font-semibold text-white hover:bg-lagon-700">{{ __('+ Nouveau message') }}</a>
            @endif
        </div>

        @if (! $canSend)
            <x-av.state kind="empty" :title="__('Messages après votre première réservation')" class="rounded-xl border border-line bg-surface">
                {{ __('Votre fiche client n\'existe pas encore : réservez un véhicule, ou rattachez vos locations depuis « Compte ».') }}
            </x-av.state>
        @endif

        @forelse ($threads as $thread)
            <details @if ($opened === $thread->publicId || $errors->reply->any() && old('_thread') === $thread->publicId) open @endif
                     class="group overflow-hidden rounded-xl border border-line bg-surface">
                <summary class="flex cursor-pointer list-none flex-col gap-1 px-3.5 py-3 text-ink [&::-webkit-details-marker]:hidden">
                    <span class="flex items-center justify-between gap-2">
                        <span class="text-caption font-semibold text-ink-700">{{ $thread->heading() }}</span>
                        <x-av.badge :status="$thread->status" />
                    </span>
                    <strong class="text-amount font-semibold">{{ $thread->subject }}</strong>
                    <span class="text-caption text-ink-700">
                        {{ $thread->lastActivity }}
                        @if ($thread->unread)
                            · <span class="font-semibold text-danger-700">{{ __('Nouvelle réponse') }}</span>
                        @endif
                    </span>
                </summary>
                <div class="flex flex-col gap-2 border-t border-line-soft px-3.5 pt-1 pb-3.5">
                    @foreach ($thread->entries as $entry)
                        <div @class([
                            'mt-2 flex max-w-[85%] flex-col gap-1 rounded-xl px-3 py-2.5',
                            'self-end bg-lagon text-white' => $entry->fromCustomer,
                            'self-start bg-neutral-50 text-ink' => ! $entry->fromCustomer,
                        ])>
                            <span class="text-body whitespace-pre-line">{{ $entry->body }}</span>
                            <span class="text-caption opacity-80">{{ $entry->author }} · {{ $entry->at->timezone(config('app.timezone'))->format('d/m H:i') }}</span>
                        </div>
                    @endforeach

                    @if ($thread->canReply)
                        <form method="POST" action="{{ route('client.messages.reply', ['thread' => $thread->publicId]) }}" class="mt-2 flex flex-col gap-2">
                            @csrf
                            <input type="hidden" name="_thread" value="{{ $thread->publicId }}">
                            <label for="reponse-{{ $thread->publicId }}" class="text-label font-semibold text-ink-700">{{ __('Répondre') }}</label>
                            <textarea id="reponse-{{ $thread->publicId }}" name="{{ $bodyField }}" rows="3" required maxlength="{{ \App\Domain\CustomerPortal\Messages\MyMessages::MAX_BODY }}"
                                      class="w-full rounded-lg border border-line-strong bg-surface px-3 py-2.5 text-input text-ink focus:outline-2 focus:outline-offset-0 focus:outline-lagon">{{ old('_thread') === $thread->publicId ? old($bodyField) : '' }}</textarea>
                            @if (old('_thread') === $thread->publicId && $errors->reply->has($bodyField))
                                <span class="text-caption font-semibold text-danger-700" role="alert">{{ $errors->reply->first($bodyField) }}</span>
                            @endif
                            <x-av.button type="submit" size="lg" block>{{ __('Envoyer') }}</x-av.button>
                        </form>
                    @else
                        <p class="mt-2 text-caption text-muted">{{ __('Demande close. Pour une autre question, écrivez un nouveau message.') }}</p>
                    @endif
                </div>
            </details>
        @empty
            @if ($canSend)
                <x-av.state kind="empty" :title="__('Aucune demande')" class="rounded-xl border border-line bg-surface">
                    {{ __('Une question, une réclamation ? Écrivez à l\'agence : elle vous répond ici.') }}
                </x-av.state>
            @endif
        @endforelse
    </section>
</x-client.layout>
