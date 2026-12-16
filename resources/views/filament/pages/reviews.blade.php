{{-- « Avis clients » (L-19, D117) : lecture seule, super admin et admin. Données :
     App\Domain\Crm\ReviewBoard. --}}
@php
    /** @var \App\Filament\Pages\ReviewsPage $this */
    $board = $this->board();
    $reviews = $board->latest();
    $f = \App\Support\Ui\Format::class;
@endphp

<x-filament-panels::page>
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <x-av.card :title="'Note moyenne'">
            <p class="text-kpi font-semibold text-ink tabular">{{ $board->average() }}</p>
            <p class="text-caption text-ink-700"><span class="tabular">{{ $board->count() }}</span> avis reçus</p>
        </x-av.card>
        <x-av.card :title="'Répartition'">
            <dl class="flex flex-col gap-1">
                @foreach ($board->distribution() as $rating => $count)
                    <div class="flex items-center justify-between gap-3 text-body">
                        <dt class="text-cuivre-700" aria-label="{{ \App\Domain\CustomerPortal\Reviews\ReviewRating::aria($rating) }}">{{ \App\Domain\Crm\ReviewBoard::stars($rating) }}</dt>
                        <dd class="tabular text-ink">{{ $count }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-av.card>
    </div>

    <x-av.card :title="'Derniers avis'" class="av-reviews" flush>
        @forelse ($reviews as $review)
            @php($url = $this->customerUrl($review))
            <div class="flex flex-col gap-1 border-b border-line-soft px-5 py-3 last:border-b-0">
                <p class="flex flex-wrap items-baseline justify-between gap-2">
                    <span class="text-body font-semibold text-ink">
                        @if ($url !== null)
                            <a href="{{ $url }}" class="hover:underline">{{ $review->customer->displayName() }}</a>
                        @else
                            {{ $review->customer->displayName() }}
                        @endif
                        · {{ $review->contract->number }}
                    </span>
                    <span class="text-body text-cuivre-700" aria-label="{{ \App\Domain\CustomerPortal\Reviews\ReviewRating::aria($review->rating) }}">{{ \App\Domain\Crm\ReviewBoard::stars($review->rating) }}</span>
                </p>
                <p class="text-caption text-ink-700 tabular">Agence de {{ $review->agency->city }} · {{ $f::date($review->created_at) }}</p>
                @if ($review->comment !== null)
                    <p class="text-body text-ink whitespace-pre-line">{{ $review->comment }}</p>
                @endif
            </div>
        @empty
            <div class="px-5 py-4">
                <x-av.state kind="empty" title="Aucun avis">Les clients donnent leur avis dans leur espace, après une location clôturée.</x-av.state>
            </div>
        @endforelse
    </x-av.card>
</x-filament-panels::page>
