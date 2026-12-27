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

    /*
    |--------------------------------------------------------------------------
    | Fichiers importés (import de clients, reprise des données)
    |--------------------------------------------------------------------------
    |
    | Contrôlés côté serveur avant toute lecture (D148) : taille du fichier
    | envoyé, et, pour un fichier Excel (archive ZIP), taille totale une fois
    | décompressé. Garde-fou contre un fichier piégé qui saturerait la mémoire
    | (avis openspout GHSA-84qc-g7hh-cwgg, sans correctif pour PHP 8.3).
    |
    */

    'import' => [
        'max_file_kb' => 5120,
        'max_xlsx_uncompressed_mb' => 40,
    ],

    'maintenance' => [
        'upcoming_days' => 30,
        'upcoming_km_percent' => 15,
        // Seuil I-10 des réparations sur 12 mois : réglage stats.repair_alert_threshold (phase 9).
    ],

    /*
    |--------------------------------------------------------------------------
    | Amendes : clients récidivistes (complément « Évolutions du parc », lot C4)
    |--------------------------------------------------------------------------
    |
    | Signalement, au siège seulement, des clients qui cumulent les amendes : une
    | information, qui ne déclenche rien (ni liste noire, ni refus, ni notification).
    | Seuil et période : valeurs par défaut acceptées par la direction (Q148, D150).
    | TODO(Q149) : base légale et durée de conservation à confirmer par écrit par le
    | conseil juridique ; tant que ce n'est pas fait, rien n'est calculé ni affiché.
    |
    */

    'fines' => [
        'repeat_offenders' => [
            'enabled' => false,
            'min_fines' => 2,
            'months' => 12,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Schéma du trajet d'un transfert (complément « Évolutions du parc », C5b)
    |--------------------------------------------------------------------------
    |
    | Dessin des agences, sans fond de carte ni service extérieur. Une agence sans
    | place réglée par le super admin (fiche agence) est placée selon sa ville : du
    | nord au sud par la latitude, d'ouest en est par la longitude, en millièmes de
    | degré (entiers). Une ville absente de la liste reste à placer à la main.
    | TODO(Q159) : place des agences à confirmer par la direction.
    |
    */

    'transfers' => [
        /*
         * Frais du trajet (C5e, Q146) : dépenses rattachées au transfert, saisies par le siège
         * (expenses.manage). TODO(Q155) : natures « Péage » et « Convoyage » ajoutées tant que la
         * direction ne dit pas autre chose (false : carburant et autre seulement). TODO(Q156) :
         * dépense au nom de l'agence demandeuse (« requesting », agence d'arrivée), même si
         * l'agence de départ ou le convoyeur a payé ; « departure » : agence de départ.
         */
        'costs' => [
            'toll_and_conveyance' => true,
            'charged_to' => 'requesting',
        ],

        /*
         * Tableau du mois des transferts (C5f). TODO(Q157) : kilomètres réels (arrivée − départ)
         * d'un transfert reçu, distance prévue pour un transfert encore en route (« actual ») ;
         * « planned » : distance prévue partout. TODO(Q158) : l'agent voit les transferts au départ
         * ou à l'arrivée de ses agences ; les frais, seulement si `agent_costs` est vrai (et ceux à
         * la charge de ses agences) : faux tant que la direction ne revient pas sur D70 (dépenses
         * réservées au siège, cahier des charges §3.1).
         */
        'month_board' => [
            'kilometres' => 'actual',
            'agent_costs' => false,
        ],

        /*
         * Signatures du transfert (C5c) : l'agent et le convoyeur, au départ et à l'arrivée.
         * TODO(Q151) : le convoyeur prestataire, sans compte, signe sur la tablette avec son nom
         * saisi (false : sa signature n'est pas demandée). TODO(Q152) : une signature manquante
         * exige un motif, noté sur le transfert ; la réception attend les quatre cases (signée ou
         * motif) (false : signatures facultatives).
         */
        'signatures' => [
            'contractor_signs' => true,
            'required' => true,
        ],

        /*
         * Dommages du trajet (C5d), relevés sans schéma : zone, description, gravité.
         * TODO(Q153) : l'état de départ reprend les dommages du dernier état des lieux de retour
         * validé du véhicule ; l'agent de départ le confirme (sa signature au départ le fige) ou le
         * complète (false : liste de départ vide, saisie entière par l'agent). TODO(Q154) : un
         * nouveau dommage à l'arrivée est noté sur le transfert et signalé au siège (fleet.manage) ;
         * un sinistre (E5) peut être déclaré depuis le transfert ; aucune refacturation.
         */
        'damages' => [
            'carry_from_last_inspection' => true,
            'notify_head_office' => true,
            'incident_from_transfer' => true,
        ],

        'route_diagram' => [
            'cities' => [
                'tunis' => ['latitude' => 36806, 'longitude' => 10181],
                'sousse' => ['latitude' => 35825, 'longitude' => 10636],
                'sfax' => ['latitude' => 34740, 'longitude' => 10760],
                'djerba' => ['latitude' => 33876, 'longitude' => 10857],
            ],
        ],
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
    | Reprise des données (phase 10, D95, lot L5)
    |--------------------------------------------------------------------------
    |
    | Un paquet de reprise s'arrête à 200 lignes ou après ce nombre de secondes,
    | au premier des deux (au moins une ligne par paquet) : chaque paquet est une
    | requête web, sous la limite max_execution_time du mutualisé (120 s,
    | docs/installation_recette.md). Mesuré à la répétition : un financement
    | (échéancier de 36 à 48 lignes) prend environ 0,7 s.
    |
    */

    'migration' => [
        'batch_seconds' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Sauvegardes (phase 10, lot L6, D101, J-08)
    |--------------------------------------------------------------------------
    |
    | scripts/backup.sh, lancé chaque nuit à 01:30 par la tâche cron de cPanel,
    | écrit ce fichier d'état (shared/storage/app, commun à toutes les versions) ;
    | l'application ne fait que le lire (bloc « Sauvegardes », alerte, contrôle de
    | l'environnement). Au-delà de stale_hours sans sauvegarde réussie : alerte
    | « Sauvegarde manquante » aux super admins, une fois par épisode.
    |
    */

    'backup' => [
        'status_file' => storage_path('app/backup-status.json'),
        'stale_hours' => 26,
    ],

    /*
    |--------------------------------------------------------------------------
    | Version installée (phase 10, lot L12, D107)
    |--------------------------------------------------------------------------
    |
    | Fichier RELEASE écrit par scripts/build-release.sh à la racine de l'archive
    | (version, commit, date de construction). Absent d'une copie de développement.
    |
    */

    'release_file' => base_path('RELEASE'),

    /*
    |--------------------------------------------------------------------------
    | Espace client (lot 2, phase 11, D109)
    |--------------------------------------------------------------------------
    |
    | Même application que le back-office, sur son propre domaine (Q115 :
    | www.aviator.tn en production). Sans domaine (poste de développement), les
    | pages sont servies sous le chemin « path » du domaine du back-office. Le
    | cookie de session porte un autre nom que celui du back-office : un client et
    | un utilisateur ne partagent jamais de session, même sur un seul domaine.
    |
    */

    'client' => [
        'domain' => env('AVIATOR_CLIENT_DOMAIN') ?: null,
        'path' => 'client',

        // Moteurs de recherche (D130) : vrai sur l'adresse de production seulement. La recette
        // porte aussi APP_ENV=production : sans ce réglage, rien n'est indexé.
        'indexable' => (bool) env('AVIATOR_SITE_INDEXABLE', false),
        'session_cookie' => 'aviator_client_session',

        // Formulaires publics (D111) : durée minimale de saisie et âge maximal d'un formulaire.
        'min_fill_seconds' => 3,
        'max_form_age_minutes' => 120,

        // Comptes (L-01, lot L2) : codes à 6 chiffres, mot de passe, verrouillage après échecs.
        'code_ttl_minutes' => 15,
        'code_max_attempts' => 5,
        'emails_per_hour' => 5, // par compte et par sorte de courriel, quelle que soit l'adresse IP
        'password_min_length' => 10,
        'lockout_attempts' => 5,
        'lockout_minutes' => 15,

        // Limitation des tentatives (§6.2 du cahier, D111) : par minute, sauf mention.
        'rate_limits' => [
            'pages' => 120,
            'login_per_ip' => 10,
            'register_per_hour' => 5,
            'forms' => 10,
            'contact_per_hour' => 10, // chaque message alerte l'agence (D128, revue S8)
        ],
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
