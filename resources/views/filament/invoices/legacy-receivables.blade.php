{{-- Créances reprises de l'ancien système (phase 10, D100, Q110) : pas des factures de l'application. --}}
@php
    use App\Support\Ui\Format;
    $timezone = (string) config('app.timezone');
@endphp
<div class="mt-6 grid min-w-0 grid-cols-1">
<x-av.card :title="'Créances reprises de l’ancien système'" flush>
    <p class="px-5 pt-3 text-caption text-muted">Factures de l’ancien système non soldées à la bascule : numéro d’origine, hors numérotation et journal des ventes. Leurs encaissements figurent au journal des encaissements.</p>
    <div class="relative min-w-0 max-w-full overflow-x-auto">
        <table class="w-full text-label">
            <thead>
                <tr class="border-b border-line text-start text-caption text-ink-700">
                    <th scope="col" class="px-5 py-2 text-start font-medium">N° d’origine</th>
                    <th scope="col" class="px-3 py-2 text-start font-medium">Client</th>
                    <th scope="col" class="px-3 py-2 text-start font-medium">Agence</th>
                    <th scope="col" class="px-3 py-2 text-start font-medium">Date</th>
                    <th scope="col" class="px-3 py-2 text-start font-medium">Ancienneté</th>
                    <th scope="col" class="px-3 py-2 text-end font-medium">Reste dû</th>
                    <th scope="col" class="px-5 py-2"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    @php($receivable = $row['receivable'])
                    <tr class="border-b border-line last:border-b-0">
                        <td class="px-5 py-2.5 font-semibold text-ink tabular">{{ $receivable->legacy_number }}</td>
                        <td class="px-3 py-2.5 text-ink">{{ $receivable->customer->displayName() }}</td>
                        <td class="px-3 py-2.5 text-ink-700">{{ $receivable->agency->name }}</td>
                        <td class="px-3 py-2.5 text-ink-700 tabular">{{ $receivable->legacy_date->format('d/m/Y') }}</td>
                        <td class="px-3 py-2.5 text-ink-700">{{ \Illuminate\Support\Str::ucfirst($row['bucket']) }}</td>
                        <td class="px-3 py-2.5 text-end font-semibold text-ink tabular">{{ Format::money($row['remaining']) }}</td>
                        <td class="px-5 py-2.5">
                            <span class="flex justify-end gap-2">
                                {{ ($this->remindLegacyAction)(['receivable' => $receivable->id]) }}
                                {{ ($this->collectLegacyAction)(['receivable' => $receivable->id]) }}
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-av.card>
</div>
