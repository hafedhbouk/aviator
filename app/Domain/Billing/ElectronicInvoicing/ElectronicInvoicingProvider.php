<?php

declare(strict_types=1);

namespace App\Domain\Billing\ElectronicInvoicing;

use App\Models\Invoice;

/**
 * Fournisseur de facturation électronique (E13, référentiel §7.4) : génération du
 * format TEIF, signature, transmission par un opérateur autorisé, référence unique,
 * accusés et rejets. Le connecteur TTN (avenant séparé, Q16, Q84) implémentera cette
 * interface sans modifier la facturation. **Aucune transmission n'est jamais simulée** :
 * tant qu'aucun connecteur n'est livré, le fournisseur est DisabledProvider.
 */
interface ElectronicInvoicingProvider
{
    /** Identifiant du fournisseur, enregistré sur chaque envoi. */
    public function key(): string;

    /** Faux tant qu'aucun connecteur réglementaire n'est livré et configuré. */
    public function isEnabled(): bool;

    /**
     * Transmet une facture émise et rend la réponse de l'opérateur.
     *
     * @throws ElectronicInvoicingDisabled fournisseur désactivé
     */
    public function submit(Invoice $invoice): SubmissionResult;
}
