{{-- « Pièces envoyées en ligne » (L-04, D118) : pièces en vérification des clients que
     l'utilisateur peut ouvrir, App\Domain\Crm\CustomerDocumentBoard ; décision :
     App\Domain\Crm\Actions\ReviewCustomerDocument. --}}
@php
    /** @var \App\Filament\Pages\CustomerDocumentsPage $this */
    $documents = $this->pending();
@endphp

<x-filament-panels::page>
    <x-av.card title="Pièces à vérifier" flush>
        <x-slot:aside><span class="tabular">{{ $documents->count() }}</span></x-slot:aside>
        @forelse ($documents as $document)
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-soft px-5 py-3 last:border-b-0">
                <div class="flex min-w-0 flex-col gap-1">
                    <p class="text-body font-semibold text-ink">
                        {{ $document->type->label() }}
                        <span class="font-normal text-ink-700">· {{ $document->customer->displayName() }}</span>
                    </p>
                    <p class="text-caption text-muted">
                        Envoyée le <span class="tabular">{{ \App\Support\Ui\Format::dateTime($document->created_at) }}</span>
                        · <a href="{{ route('filament.admin.private-files.customer-document', ['document' => $document->ulid]) }}" target="_blank" rel="noopener" class="font-semibold text-lagon-700 underline">Voir la pièce</a>
                    </p>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    {{ ($this->verifyAction)(['document' => $document->ulid]) }}
                    {{ ($this->rejectAction)(['document' => $document->ulid]) }}
                </div>
            </div>
        @empty
            <div class="px-5 py-4">
                <x-av.state kind="empty" title="Aucune pièce à vérifier">Les pièces que vos clients envoient depuis leur espace en ligne apparaissent ici, avant leur départ.</x-av.state>
            </div>
        @endforelse
    </x-av.card>
</x-filament-panels::page>
