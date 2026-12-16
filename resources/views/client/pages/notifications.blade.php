{{-- Centre de notifications de l'espace client (L-20, D120) : « Tout reste consultable dans
     votre espace ». Textes génériques ; le détail est sur la page concernée. Données :
     App\Domain\CustomerPortal\Notifications\MyNotifications. --}}
@php
    /** @var list<\App\Domain\CustomerPortal\Notifications\NotificationItem> $items */
    $f = \App\Support\Ui\Format::class;
@endphp
<x-client.layout :title="__('Mes notifications')" :back="['url' => route('client.account'), 'label' => __('Mon compte')]">
    <section class="flex flex-col gap-3.5 px-4 py-4">
        <h1 class="font-display text-title-1 font-extrabold text-marine">{{ __('Mes notifications') }}</h1>

        @if ($items === [])
            <x-av.state kind="empty" :title="__('Aucune notification')" class="rounded-xl border border-line bg-surface">
                {{ __('Confirmations, rappels, factures et réponses de l\'agence s\'afficheront ici.') }}
            </x-av.state>
        @else
            <ul class="flex flex-col overflow-hidden rounded-xl border border-line bg-surface">
                @foreach ($items as $item)
                    <li class="border-b border-line-soft last:border-b-0">
                        @php($tag = $item->url !== null ? 'a' : 'div')
                        <{{ $tag }} @if ($item->url !== null) href="{{ $item->url }}" @endif
                            class="flex flex-col gap-0.5 px-3.5 py-3 {{ $item->url !== null ? 'hover:bg-bg' : '' }}">
                            <span class="flex items-baseline justify-between gap-3">
                                <strong class="text-body font-semibold text-ink">
                                    @if ($item->unread)
                                        <span class="text-danger-700" aria-hidden="true">●</span><span class="sr-only">{{ __('Nouvelle :') }} </span>
                                    @endif
                                    {{ $item->title }}
                                </strong>
                                <span class="shrink-0 text-caption text-muted tabular-nums">{{ $f::dateTime($item->at) }}</span>
                            </span>
                            <span class="text-label text-ink-700">{{ $item->body }}</span>
                        </{{ $tag }}>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-client.layout>
