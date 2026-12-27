<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Types de notification (J-12, J-13, D86 à D88) : clé des préférences push par utilisateur
 * (`notification_preferences.type`) et étiquette (`tag`) du push, qui remplace sur l'appareil
 * une notification précédente du même type. Les six premiers sont les alertes A-09 réglées
 * dans Paramétrage › Notifications (NotificationSettings::ALERTS, mêmes clés).
 */
enum NotificationType: string
{
    case InsuranceExpiry = 'insurance_expiry';
    case TechnicalInspection = 'technical_inspection';
    case MaintenanceDue = 'maintenance_due';
    case LeasingEnd = 'leasing_end';
    case LateReturn = 'late_return';
    case ApprovalRequest = 'approval_request';
    case ApprovalDecision = 'approval_decision';
    case CustomerSearchLimit = 'customer_search_limit';
    case DailyReservations = 'daily_reservations';
    case RecommendationAlert = 'recommendation_alert';
    case StorageSpace = 'storage_space';
    case BackupMissing = 'backup_missing';
    case OnlineReservation = 'online_reservation';
    case CustomerRequest = 'customer_request';
    case IncidentReminder = 'incident_reminder';
    case FineDue = 'fine_due';
    case TransferDamage = 'transfer_damage';

    public function label(): string
    {
        return match ($this) {
            self::InsuranceExpiry => 'Fin d\'assurance d\'un véhicule',
            self::TechnicalInspection => 'Visite technique à faire',
            self::MaintenanceDue => 'Entretien à faire',
            self::LeasingEnd => 'Fin de leasing',
            self::LateReturn => 'Retard de restitution',
            self::ApprovalRequest => 'Demande d\'approbation',
            self::ApprovalDecision => 'Réponse à mes demandes d\'approbation',
            self::CustomerSearchLimit => 'Limite de recherches de clients',
            self::DailyReservations => 'Départs et retours du jour',
            self::RecommendationAlert => 'Alerte sur un client d\'une réservation à venir',
            self::StorageSpace => 'Espace de stockage',
            self::BackupMissing => 'Sauvegarde manquante',
            self::OnlineReservation => 'Demande de réservation en ligne',
            self::CustomerRequest => 'Demande de prolongation en ligne',
            self::IncidentReminder => 'Relance de l\'assureur d\'un sinistre',
            self::FineDue => 'Échéance de paiement d\'une amende',
            self::TransferDamage => 'Dommage constaté à l\'arrivée d\'un transfert',
        };
    }
}
