<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Comptes super admin
    |--------------------------------------------------------------------------
    |
    | Nombre maximal de comptes super admin : le compte principal et un
    | compte de secours (Q2). La direction peut ramener cette valeur à 1.
    |
    */

    'max_super_admins' => (int) env('AVIATOR_MAX_SUPER_ADMINS', 2),

    /*
    |--------------------------------------------------------------------------
    | Empreintes de recherche (D8)
    |--------------------------------------------------------------------------
    |
    | Clé HMAC des empreintes qui permettent la recherche exacte sur des
    | numéros stockés chiffrés (pièce d'identité, permis). Secret propre à
    | chaque environnement, dans .env uniquement. La changer impose de
    | recalculer toutes les empreintes.
    |
    */

    'blind_index_key' => env('AVIATOR_BLIND_INDEX_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Facturation électronique (E13)
    |--------------------------------------------------------------------------
    |
    | Fournisseur de facturation électronique (TEIF / TTN). Seul « disabled »
    | existe : aucune transmission, aucune simulation. Le connecteur TTN relève
    | d'un avenant séparé (Q16, Q84) et ajoutera son fournisseur ici.
    |
    */

    'electronic_invoicing' => [
        'provider' => 'disabled',
    ],

    /*
    |--------------------------------------------------------------------------
    | Jours d'immobilisation (G-07, I-15, Q102)
    |--------------------------------------------------------------------------
    |
    | true : tout jour calendaire entamé en maintenance ou indisponible compte
    | pour un jour (valeur par défaut, en attente de Q102) ; false : durée
    | exacte, en jours, arrondie à une décimale.
    |
    */

    'immobilisation' => [
        'count_started_days' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Entretiens bientôt dus (G-01, BO-Maintenance, Q62)
    |--------------------------------------------------------------------------
    |
    | Affichage seulement (tuile et barre orange) : échéance dans ce nombre de
    | jours, ou kilomètres restants sous ce pourcentage de l'intervalle.
    | Valeurs de la maquette, en attendant les seuils de Q62 ; aucune alerte
    | « bientôt dû » n'est envoyée tant que Q62 n'est pas tranchée (D77).
    |
    */

    'maintenance' => [
        'upcoming_days' => 30,
        'upcoming_km_percent' => 15,
        // I-10 : réparations HT sur 12 mois au-delà desquelles le véhicule est signalé
        // (▲ dans le coût par véhicule, G-08). Vide tant que Q62 n'est pas tranchée :
        // alerte désactivée. TODO(Q62) : saisie dans le paramétrage (phase 9).
        'repair_alert_threshold' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Journaux comptables (H-01 à H-05, phase 8)
    |--------------------------------------------------------------------------
    |
    | Montants d'une facture annulée dans le journal des ventes : « document »
    | (montants du document, statut « Annulée ») ou « zero » (ligne à zéro).
    | TODO(Q103) : à confirmer par le cabinet.
    |
    */

    'exports' => [
        'cancelled_invoice_amounts' => 'document',
        // BO-Exports : bandeau « Format provisoire » tant que le cabinet n'a pas confirmé
        // son logiciel, ses colonnes et ses codes (Q1, H-05, H-07). TODO(Q1) : passer à
        // false à la confirmation écrite du cabinet.
        'provisional_format' => true,
        // Durée de validité du lien signé de téléchargement d'un journal (minutes).
        'download_link_minutes' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications push (J-12, D86)
    |--------------------------------------------------------------------------
    |
    | Services de push acceptés pour un abonnement : le serveur n'envoie jamais
    | de requête vers une autre adresse (un abonnement falsifié ne peut pas lui
    | faire appeler un service interne). Chrome et Android : Google ; Safari et
    | iPhone : Apple ; Firefox : Mozilla ; Edge : Microsoft. Un nom commençant
    | par « . » accepte ses sous-domaines.
    |
    */

    'push' => [
        'enabled' => (bool) env('AVIATOR_PUSH_ENABLED', true),
        'allowed_hosts' => [
            'fcm.googleapis.com',
            'android.googleapis.com',
            '.push.apple.com',
            'updates.push.services.mozilla.com',
            '.notify.windows.com',
        ],
    ],

];
