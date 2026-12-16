# Documentation technique — index

Pour : le responsable technique d'Aviator et toute équipe qui reprend l'application.

Index de la documentation technique remise avec le lot 1 (cahier des charges §7.3, D106), complétée par celle de l'espace client (lot 2). Chaque document est tenu à jour dans le dépôt, à côté du code.

## Installation

| Document | Contenu |
| --- | --- |
| [installation_poste_dev.md](installation_poste_dev.md) | Poste de développement : Windows 11, Laragon, PHP 8.3, MariaDB 10.11, contrôles |
| [installation_hebergement_oxahost.md](installation_hebergement_oxahost.md) | Hébergement mutualisé : réglages cPanel, tâche cron, mises à jour (annexe A) |
| [installation_recette.md](installation_recette.md) | Première installation de la recette, pas à pas |
| [gestion_des_cles.md](gestion_des_cles.md) | Clés par environnement, copie en Tunisie, rechiffrement |
| [compatibilite_paquets.md](compatibilite_paquets.md) | Paquets et compatibilité avec PHP 8.3 et Filament v5 |

## Architecture et modèle de données

| Document | Contenu |
| --- | --- |
| [architecture.md](architecture.md) | Principes, arborescence, services de domaine, mécanismes critiques (disponibilité, numérotation, verrouillage), machine à états du véhicule, droits, tâches planifiées |
| [modele_donnees.md](modele_donnees.md) | Tables et colonnes |
| [decisions.md](decisions.md) | Registre des décisions (D1…) |
| [ui/README.md](ui/README.md) | Référence de l'interface : fondations, composants, navigation, écrans, jetons de thème |

## Règles de gestion et règles fiscales

| Document | Contenu |
| --- | --- |
| [regles_de_gestion.md](regles_de_gestion.md) | RG-01 à RG-21 : mise en œuvre et tests |
| [reference/regles_fiscales_validees/](reference/regles_fiscales_validees/) | Référentiel fiscal validé par le cabinet (seule source des règles de TVA, timbre, mentions et numérotation) |
| [reference/cahier_des_charges_aviator.md](reference/cahier_des_charges_aviator.md) | Cahier des charges (source fonctionnelle) |
| [questions_ouvertes.md](questions_ouvertes.md) | Questions ouvertes et valeurs par défaut paramétrables |

## Déploiement et mise en production

| Document | Contenu |
| --- | --- |
| [installation_hebergement_oxahost.md](installation_hebergement_oxahost.md), annexe A | Archive de version (D25), installation, retour arrière |
| [mise_en_production.md](mise_en_production.md) | Liste de contrôle de mise en production, `aviator:check-environment --go-live`, commandes |
| [mise_en_ligne_espace_client.md](mise_en_ligne_espace_client.md) | Lot 2 : domaine, essais, ouverture et fermeture de l'espace client |
| [../CHANGELOG.md](../CHANGELOG.md) | Journal des versions et numérotation (D107) |

## Sauvegarde et restauration

| Document | Contenu |
| --- | --- |
| [sauvegarde.md](sauvegarde.md) | Sauvegarde quotidienne et mensuelle, suivi, copie hors serveur en Tunisie, restauration, essais |

## Reprise des données

| Document | Contenu |
| --- | --- |
| [reprise/README.md](reprise/README.md) | Vue d'ensemble de la reprise |
| [reprise/modeles_fichiers.md](reprise/modeles_fichiers.md) | Modèles des fichiers à fournir |
| [reprise/procedure_bascule.md](reprise/procedure_bascule.md) | Répétition et bascule, rapprochement |
| [import_clients_modele.md](import_clients_modele.md) | Import des clients existants |

## Exploitation

| Sujet | Où |
| --- | --- |
| Tâche cron unique et tâches planifiées (files, alertes, recalcul des statistiques, purge des journaux) | [installation_hebergement_oxahost.md](installation_hebergement_oxahost.md) §3, [architecture.md](architecture.md) §10.3 |
| Contrôle de l'environnement | `php artisan aviator:check-environment` ([mise_en_production.md](mise_en_production.md) §2) |
| Sauvegardes et alerte « Sauvegarde manquante » | [sauvegarde.md](sauvegarde.md) §3 et §4 |
| Notifications push sur les appareils | [essai_push_appareils.md](essai_push_appareils.md) |
| Sécurité | [securite/revue_phase_9.md](securite/revue_phase_9.md) (back-office), [securite/revue_phase_11.md](securite/revue_phase_11.md) (espace client) |
| Paramétrage initial | [guide_saisie_parametrage.md](guide_saisie_parametrage.md) |

## Utilisateurs et recette

| Document | Contenu |
| --- | --- |
| [guides/README.md](guides/README.md) | Guides par profil (super admin, admin du siège, utilisateur d'agence), guide d'une page pour les clients, export en PDF |
| [recette/cahier_de_recette_lot1.md](recette/cahier_de_recette_lot1.md) | Cahier de recette : scénarios et parcours |
| [recette/cahier_de_recette_lot2.md](recette/cahier_de_recette_lot2.md) | Cahier de recette de l'espace client (lot 2) |
| [recette/anomalies.md](recette/anomalies.md) | Registre des anomalies |
| [recette/pv_recette_lot1.md](recette/pv_recette_lot1.md) | Modèle de procès-verbal de recette |
| [rapports/](rapports/) | Rapports de fin de phase |
