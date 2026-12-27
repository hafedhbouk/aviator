<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Models;

/**
 * Nom français des objets du journal d'audit : « Client n° 12 » au lieu de « Customer #12 ».
 * Chaque modèle journalisé doit y figurer (tests/Feature/Ui/DisplayedTextTest.php).
 */
final class SubjectNames
{
    /** @var array<class-string, string> */
    public const NAMES = [
        Models\Agency::class => 'Agence',
        Models\AgencyLocation::class => 'Lieu d\'agence',
        Models\ApprovalRequest::class => 'Demande d\'approbation',
        Models\CashSession::class => 'Caisse',
        Models\ClosingCheckAcknowledgement::class => 'Contrôle de clôture',
        Models\Company::class => 'Société',
        Models\Complaint::class => 'Réclamation',
        Models\Contract::class => 'Contrat',
        Models\ContractAmendment::class => 'Avenant',
        Models\ContractCharge::class => 'Frais de contrat',
        Models\ContractExtension::class => 'Prolongation',
        Models\CreditNoteSettlement::class => 'Règlement d\'avoir',
        Models\Customer::class => 'Client',
        Models\CustomerAccount::class => 'Compte de l\'espace client',
        Models\CustomerDocument::class => 'Pièce de client',
        Models\CustomerFollowUp::class => 'Rappel de suivi',
        Models\CustomerImport::class => 'Import de clients',
        Models\CustomerInteraction::class => 'Interaction',
        Models\CustomerMessage::class => 'Message de client',
        Models\CustomerRecommendation::class => 'Recommandation',
        Models\CustomerRequest::class => 'Demande de client',
        Models\DamageFile::class => 'Dossier de dommage',
        Models\Deposit::class => 'Caution',
        Models\DepositMovement::class => 'Mouvement de caution',
        Models\Driver::class => 'Conducteur',
        Models\ElectronicInvoiceSubmission::class => 'Envoi de facture électronique',
        Models\Expense::class => 'Dépense',
        Models\ExportFile::class => 'Fichier d\'export',
        Models\ExportPeriod::class => 'Période d\'export',
        Models\FinancingInstallment::class => 'Échéance de financement',
        Models\Fine::class => 'Amende',
        Models\Incident::class => 'Sinistre',
        Models\Inspection::class => 'État des lieux',
        Models\Invoice::class => 'Facture',
        Models\InvoiceLine::class => 'Ligne de facture',
        Models\InvoiceLineJustification::class => 'Justificatif de facture',
        Models\LegacyReceivable::class => 'Créance reprise',
        Models\LegacyReceivableAllocation::class => 'Imputation sur créance reprise',
        Models\LegacyReceivableReminder::class => 'Relance de créance reprise',
        Models\MaintenanceOrder::class => 'Intervention',
        Models\MaintenancePlan::class => 'Plan d\'entretien',
        Models\MigrationRun::class => 'Reprise de données',
        Models\Option::class => 'Option',
        Models\Payment::class => 'Encaissement',
        Models\PaymentAllocation::class => 'Imputation d\'encaissement',
        Models\PaymentMethod::class => 'Moyen de paiement',
        Models\PaymentReminder::class => 'Relance',
        Models\RatePlan::class => 'Grille tarifaire',
        Models\Reservation::class => 'Réservation',
        Models\Review::class => 'Avis de client',
        Models\Season::class => 'Saison',
        Models\SequenceSeries::class => 'Série de numérotation',
        Models\SiteMessage::class => 'Message de visiteur',
        Models\SiteOffer::class => 'Offre du site',
        Models\SiteTestimonial::class => 'Avis client du site',
        Models\SitePage::class => 'Page du site',
        Models\StampDutyRule::class => 'Règle de timbre',
        Models\Supplier::class => 'Fournisseur',
        Models\TaxCode::class => 'Code fiscal',
        Models\TaxRule::class => 'Règle de TVA',
        Models\Transfer::class => 'Transfert',
        Models\TransferDamage::class => 'Dommage de transfert',
        Models\TransferSignature::class => 'Signature de transfert',
        Models\User::class => 'Utilisateur',
        Models\Vehicle::class => 'Véhicule',
        Models\VehicleCategory::class => 'Catégorie de véhicules',
        Models\VehicleDocument::class => 'Document de véhicule',
        Models\VehicleFinancing::class => 'Financement',
        Models\VehicleUnavailability::class => 'Immobilisation',
    ];

    public static function of(string $class): string
    {
        return self::NAMES[$class] ?? class_basename($class);
    }
}
