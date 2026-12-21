<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Espace client en ligne (module L, lot 2), modifiable par le super admin.
 */
class OnlineSettings extends Settings
{
    /** D109 : espace client ouvert au public ; fermé, toutes ses pages répondent 404 (false). */
    public bool $enabled;

    /** D126 : site public ouvert, séparément de l'espace client (false). */
    public bool $site_enabled;

    /** D128, Q67 : formulaire de contact des visiteurs ouvert, site public ouvert (false). */
    public bool $site_contact_enabled;

    /** D128, Q124 : messages des visiteurs supprimés après cette durée, en mois (12). */
    public int $site_message_months;

    /** D136, Q127 : numéro WhatsApp du site public ; vide, bouton masqué. */
    public ?string $site_whatsapp;

    /** D114, L-09, Q22 : réservation en ligne confirmée sans l'agence (false : l'agence valide). */
    public bool $auto_confirm;

    /** D114, RG-21 : expiration d'une demande en attente non traitée, en heures (24). */
    public int $pending_expiry_hours;

    /** D116, Q22 : modification ou annulation en ligne jusqu'à ce délai avant le départ, en heures (48). */
    public int $change_deadline_hours;

    /** D121, Q23 : conditions et confidentialité publiées (false : pages « en préparation »). */
    public bool $public_texts_published;

    /** D120, Q122 : heure d'envoi des rappels de la veille du départ et du retour, de 0 à 23 (18). */
    public int $reminder_hour;

    /** D121, L-23, Q23 : conditions de réservation en ligne (null : non saisies). */
    public ?string $terms_text;

    /** D121, L-23, Q23 : politique de confidentialité (null : non saisie). */
    public ?string $privacy_text;

    /** D121, L-23 : mot d'accueil de la page Contact, au-dessus des agences (null : aucun). */
    public ?string $contact_text;

    /** D119, Q118 : délai de traitement d'une demande de suppression de compte, en jours (30). */
    public int $deletion_due_days;

    public static function group(): string
    {
        return 'online';
    }
}
