@extends('pdf.layout')

{{-- Dossier photo du contrat (complément « Évolutions du parc », lot C2d, Q147) : relevés départ / retour, toutes les
     photos par angle, signatures des deux états des lieux. Données préparées par ContractDocuments::photoFilePdf(). --}}
@php
    /** @var \App\Models\Contract $contract */
    /** @var list<array{angle: string, departure: list<\App\Models\InspectionPhoto>, return: list<\App\Models\InspectionPhoto>}> $rows */
    /** @var array<string, \App\Models\Inspection|null> $inspections */
    /** @var \App\Domain\Rental\Documents\ContractDocuments $docs */
    $tz = config('app.timezone');
    $fuel = ['vide', '1/8', '1/4', '3/8', '1/2', '5/8', '3/4', '7/8', 'plein'];
    $km = fn (?int $value): string => $value === null ? '—' : number_format($value, 0, ',', ' ').' km';
    $sides = ['departure' => 'Départ', 'return' => 'Retour'];
@endphp

@section('title', 'Dossier photo — contrat '.$contract->number)

@section('content')
    <h1>Dossier photo</h1>
    <p class="muted">Contrat {{ $contract->number }} · {{ $docs->customer($contract)->displayName() }} · {{ $contract->vehicle->label() }}</p>

    <table class="grid">
        <tr><th></th><th>Départ</th><th>Retour</th></tr>
        <tr>
            <td class="label">État des lieux</td>
            @foreach ($sides as $side => $label)
                <td>{{ $inspections[$side]?->validated_at?->timezone($tz)->format('d/m/Y à H:i') ?? ($inspections[$side] === null ? 'non commencé' : 'non validé (brouillon)') }}</td>
            @endforeach
        </tr>
        <tr><td class="label">Kilométrage</td><td>{{ $km($delta['mileage']['departure']) }}</td><td>{{ $km($delta['mileage']['return']) }}</td></tr>
        <tr>
            <td class="label">Carburant</td>
            <td>{{ $delta['fuel']['departure'] === null ? '—' : $fuel[$delta['fuel']['departure']] }}</td>
            <td>{{ $delta['fuel']['return'] === null ? '—' : $fuel[$delta['fuel']['return']] }}</td>
        </tr>
        <tr>
            <td class="label">Dommages</td>
            <td>{{ $delta['damages']['departure'] ?? '—' }}</td>
            <td>{{ $delta['damages']['return'] ?? '—' }}@if ($delta['damages']['new'] !== null) dont {{ $delta['damages']['new'] }} nouveau(x)@endif</td>
        </tr>
    </table>

    @forelse ($rows as $row)
        <h2>{{ $row['angle'] }}</h2>
        <table>
            <tr>
                @foreach ($sides as $side => $label)
                    <td class="half">
                        <strong>{{ $label }}</strong>
                        @forelse ($row[$side] as $photo)
                            @php($uri = $docs->photoDataUri($photo))
                            <div>
                                @if ($uri !== null)
                                    <img src="{{ $uri }}" alt="{{ $label }} · {{ $row['angle'] }}" class="photo-large">
                                @else
                                    <p class="muted">Photo illisible.</p>
                                @endif
                                <p class="muted">Prise le {{ $photo->created_at?->timezone($tz)->format('d/m/Y à H:i') ?? '—' }}</p>
                            </div>
                        @empty
                            <p class="muted">Pas de photo.</p>
                        @endforelse
                    </td>
                @endforeach
            </tr>
        </table>
    @empty
        <p class="muted">Aucune photo d’état des lieux pour ce contrat.</p>
    @endforelse

    <h2>Signatures du client</h2>
    <table>
        <tr>
            @foreach ($sides as $side => $label)
                @php($signature = $docs->signatureDataUri($inspections[$side]))
                <td class="half">
                    <strong>{{ $label }}</strong><br>
                    @if ($signature)
                        <img class="signature" src="{{ $signature }}" alt="Signature du client · {{ $label }}">
                    @elseif ($inspections[$side]?->customer_absent_reason)
                        Client absent : {{ $inspections[$side]->customer_absent_reason }}
                    @else
                        <span class="muted">Non signé.</span>
                    @endif
                </td>
            @endforeach
        </tr>
    </table>
@endsection
