@extends('pdf.layout')

{{-- Reçu de caution (F-01, F-03, Q56) : document non fiscal ; la caution n'entre pas en chiffre d'affaires (F-07). --}}

@php
    /** @var \App\Models\Deposit $deposit */
    $tz = config('app.timezone');
@endphp

@section('title', 'Reçu de caution n° '.$deposit->receipt_number)

@section('content')
    <h1>Reçu de caution n° {{ $deposit->receipt_number }}</h1>
    <p class="muted">Agence {{ $agency?->name }} · reçue le {{ $deposit->received_at->timezone($tz)->format('d/m/Y à H:i') }} · contrat {{ $contractNumber }}</p>

    <table class="grid">
        <tr><td class="label">Client</td><td>{{ $customer?->displayName() }}</td></tr>
        <tr><td class="label">Montant reçu</td><td><strong>{{ $deposit->amount_received->format() }}</strong></td></tr>
        @if ($deposit->expected_amount && ! $deposit->expected_amount->equals($deposit->amount_received))
            <tr><td class="label">Caution prévue</td><td>{{ $deposit->expected_amount->format() }} — {{ $deposit->difference_reason }}</td></tr>
        @endif
        <tr><td class="label">Mode</td><td>{{ $method }}@if ($deposit->bank_name), {{ $deposit->bank_name }}@endif</td></tr>
        @if ($deposit->reference)
            <tr><td class="label">Référence</td><td>{{ $deposit->reference }}</td></tr>
        @endif
    </table>

    <p class="muted">Document non fiscal. La caution garantit la restitution du véhicule ; elle est rendue au retour, déduction faite des retenues justifiées et approuvées, qui font l'objet d'une facture.</p>
@endsection
