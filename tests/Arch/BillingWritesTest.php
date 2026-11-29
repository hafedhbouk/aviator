<?php

use Symfony\Component\Finder\Finder;

/*
 * Documents de facturation (phase 6, lot L15) : factures, lignes, taxes, justificatifs,
 * avoirs et leurs règlements, encaissements et imputations, relances, caisses, cautions
 * et leurs mouvements, envois électroniques, séries de numérotation. Écrits uniquement
 * par App\Domain (droits, état, verrous, cumuls, journal). Aucune création, modification
 * ni suppression par appel statique de leurs modèles ailleurs dans app/ (ressources
 * Filament, contrôleurs, commandes). Le SQL brut est déjà interdit par DatabaseAccessTest.
 */

const BILLING_MODELS = 'Invoice|InvoiceLine|InvoiceTax|InvoiceLineJustification|CreditNoteSettlement|Payment|PaymentAllocation|PaymentReminder|CashSession|Deposit|DepositMovement|ElectronicInvoiceSubmission|SequenceSeries|SequenceSeriesChange';

const BILLING_WRITE_PATTERN = '/\b('.BILLING_MODELS.')::(query|where|whereKey|find|findOrFail|create|forceCreate|insert|update|upsert|firstOrCreate|updateOrCreate|withoutGlobalScopes)\b[^;]*->(create|forceCreate|insert|insertOrIgnore|update|upsert|delete|forceDelete|firstOrCreate|updateOrCreate|increment|decrement)\(/s';

const BILLING_STATIC_CREATE_PATTERN = '/\b('.BILLING_MODELS.')::(create|forceCreate|insert|upsert|firstOrCreate|updateOrCreate|destroy)\(/';

it('n\'écrit les documents de facturation que depuis App\\Domain', function () {
    $offenders = [];

    foreach (Finder::create()->files()->in(app_path())->exclude(['Domain', 'Models'])->name('*.php') as $file) {
        $code = $file->getContents();

        if (preg_match(BILLING_WRITE_PATTERN, $code) === 1 || preg_match(BILLING_STATIC_CREATE_PATTERN, $code) === 1) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});

it('détecte bien une écriture hors du domaine (contrôle des motifs)', function (string $code) {
    expect(preg_match(BILLING_WRITE_PATTERN, $code) === 1 || preg_match(BILLING_STATIC_CREATE_PATTERN, $code) === 1)->toBeTrue();
})->with([
    "Invoice::query()->whereKey(\$id)->update(['status' => 'validated']);",
    "PaymentAllocation::query()->where('payment_id', 1)\n    ->delete();",
    "Deposit::create(['contract_id' => 1]);",
    "CashSession::query()->withoutGlobalScopes()->whereKey(1)->update(['closed_at' => now()]);",
]);

it('ne confond pas une action du domaine avec une écriture (contrôle des motifs)', function (string $code) {
    expect(preg_match(BILLING_WRITE_PATTERN, $code) === 1 || preg_match(BILLING_STATIC_CREATE_PATTERN, $code) === 1)->toBeFalse();
})->with([
    'app(ValidateInvoice::class)->handle($invoice, $actor);',
    "Invoice::query()->where('contract_id', 1)->get();",
    'app(CashRegister::class)->close($session, $counted, null, $actor);',
]);
