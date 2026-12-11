{{-- x-av.diff-table (docs/ui/02-composants.md §4) : tableau Champ / Avant / Après du journal d'audit
     (J-05) ; avant barré en danger-700, après en success-700 600. Valeurs en texte échappé.
     Props : rows (list<array{field: string, before: string, after: string}>). --}}
@props(['rows' => []])
<table {{ $attributes->class('w-full text-label') }}>
    <thead class="bg-bg text-caption font-semibold text-ink-700">
        <tr>
            <th scope="col" class="px-2.5 py-2 text-start">Champ</th>
            <th scope="col" class="px-2.5 py-2 text-start">Avant</th>
            <th scope="col" class="px-2.5 py-2 text-start">Après</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $row)
            <tr class="border-b border-line align-top">
                <th scope="row" class="px-2.5 py-2 text-start font-normal text-ink">{{ $row['field'] }}</th>
                <td class="px-2.5 py-2 break-all text-danger-700 line-through tabular">{{ $row['before'] }}</td>
                <td class="px-2.5 py-2 break-all font-semibold text-success-700 tabular">{{ $row['after'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
