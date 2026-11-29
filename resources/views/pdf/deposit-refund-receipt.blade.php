@extends('pdf.layout')

{{-- Reçu de restitution de caution (F-03, Q56) : document non fiscal. --}}

@php
    /** @var \App\Models\Deposit $deposit */
    /** @var \App\Models\DepositMovement $movement */
    $tz = config('app.timezone');
@endphp

@section('title', 'Reçu de restitution n° '.$movement->receipt_number)

@section('content')
    <h1>Reçu de restitution de caution n° {{ $movement->receipt_number }}</h1>
    <p class="muted">Agence {{ $agency?->name }} · le {{ $movement->created_at?->timezone($tz)->format('d/m/Y à H:i') }} · contrat {{ $contractNumber }} · caution n° {{ $deposit->receipt_number }}</p>

    <table class="grid">
        <tr><td class="label">Client</td><td>{{ $customer?->displayName() }}</td></tr>
        <tr><td class="label">Caution reçue</td><td>{{ $deposit->amount_received->format() }}</td></tr>
        @foreach ($retentions as $retention)
            <tr><td class="label">Retenue</td><td>{{ $retention->amount->format() }} — {{ $retention->reason }}</td></tr>
        @endforeach
        <tr><td class="label">Montant restitué</td><td><strong>{{ $movement->amount->format() }}</strong></td></tr>
        <tr><td class="label">Mode</td><td>{{ $refundMethod }}@if ($movement->reference) — {{ $movement->reference }}@endif</td></tr>
        <tr><td class="label">Reste de la caution</td><td>{{ $deposit->remaining()->format() }}</td></tr>
    </table>

    <p class="muted">Document non fiscal.</p>
@endsection
