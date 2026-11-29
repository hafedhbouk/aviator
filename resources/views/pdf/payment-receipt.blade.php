@extends('pdf.layout')

{{-- Reçu d'encaissement (E-06, E-10) : document non fiscal ; il règle les factures imputées sans en être une. --}}

@php
    /** @var \App\Models\Payment $payment */
    $tz = config('app.timezone');
@endphp

@section('title', 'Reçu d\'encaissement')

@section('content')
    <h1>Reçu d'encaissement</h1>
    <p class="muted">Agence {{ $agency?->name }} · reçu le {{ $payment->received_at->timezone($tz)->format('d/m/Y à H:i') }} · référence interne {{ $payment->id }}</p>

    @if ($payment->isCancelled())
        <p><strong>Encaissement annulé</strong> — {{ $payment->cancellation_reason }}</p>
    @endif

    <table class="grid">
        <tr><td class="label">Client</td><td>{{ $customer?->displayName() }}</td></tr>
        <tr><td class="label">Montant</td><td><strong>{{ $payment->amount->format() }}</strong></td></tr>
        <tr><td class="label">Mode</td><td>{{ $method }}@if ($payment->bank_name), {{ $payment->bank_name }}@endif</td></tr>
        @if ($payment->reference)
            <tr><td class="label">Référence</td><td>{{ $payment->reference }}</td></tr>
        @endif
        @foreach ($allocations as $allocation)
            <tr><td class="label">Facture {{ $allocation['number'] }}</td><td>{{ $allocation['amount']->format() }}</td></tr>
        @endforeach
        @if ($unallocated && $unallocated->isPositive())
            <tr><td class="label">Acompte non imputé</td><td>{{ $unallocated->format() }}</td></tr>
        @endif
    </table>

    <p class="muted">Document non fiscal : les factures réglées portent les montants HT, la TVA et le timbre.</p>
@endsection
