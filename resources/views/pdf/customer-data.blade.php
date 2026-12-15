{{-- Export des données personnelles du client (L-05, D119, lot L17) : mêmes données que l'export
     JSON, une section par rubrique. Gabarit autonome (pas de mention de modèle ni de règle fiscale),
     DejaVu Sans, aucune ressource distante. --}}
@php
    $title = fn (string $key): string => ucfirst(str_replace('_', ' ', $key));
    $value = function (mixed $v) use (&$value): string {
        if (is_bool($v)) {
            return $v ? 'oui' : 'non';
        }
        if (is_array($v)) {
            return implode(' ; ', array_map(fn ($item) => is_array($item) ? implode(' · ', array_map(fn ($x) => $value($x), $item)) : $value($item), $v));
        }

        return $v === null || $v === '' ? '—' : (string) $v;
    };
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Mes données personnelles</title>
    <style>
        @page { margin: 16mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #111827; line-height: 1.35; }
        h1 { font-size: 15pt; margin: 0 0 2mm 0; }
        h2 { font-size: 11pt; margin: 5mm 0 2mm 0; border-bottom: 0.4pt solid #9ca3af; padding-bottom: 1mm; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 2mm; }
        td, th { padding: 1mm 1.5mm; vertical-align: top; text-align: left; border: 0.4pt solid #d1d5db; }
        th { background: #f3f4f6; font-weight: bold; }
        .label { color: #4b5563; width: 34%; }
        .muted { color: #6b7280; font-size: 8pt; }
    </style>
</head>
<body>
    <h1>Mes données personnelles — Aviator</h1>
    <p class="muted">Export du {{ $data['export']['date'] }} pour {{ $data['export']['titulaire'] }}. Document personnel : à conserver en lieu sûr.</p>

    @foreach ($data as $section => $content)
        @continue($section === 'export')
        <h2>{{ $title($section) }}</h2>
        @if ($content === null || $content === [])
            <p class="muted">Aucune donnée.</p>
        @elseif (array_is_list($content))
            @foreach ($content as $row)
                <table>
                    @foreach ($row as $key => $field)
                        <tr><td class="label">{{ $title($key) }}</td><td>{{ $value($field) }}</td></tr>
                    @endforeach
                </table>
            @endforeach
        @else
            <table>
                @foreach ($content as $key => $field)
                    <tr><td class="label">{{ $title($key) }}</td><td>{{ $value($field) }}</td></tr>
                @endforeach
            </table>
        @endif
    @endforeach
</body>
</html>
