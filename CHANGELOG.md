# Journal des versions — Aviator

Versions de l'application de location de voitures d'Aviator. Le détail de chaque phase (exigences, tests, défauts corrigés, charge, réserves) est dans son rapport, `docs/rapports/phase_N.md`.

Numérotation (D107) :

- `vX.Y.Z` : version de production, étiquette posée par le responsable technique sur `main` ; seule acceptée par `install-release.sh prod` ;
- `vX.Y.Z-rc.N` : version candidate, installée en recette seulement ;
- archive d'une branche : `<branche>-<commit court>`, pour la recette ou un essai.

La version installée s'affiche en bas de la page « Mon profil » et dans la sortie de `php artisan aviator:check-environment`.

## [Non numérotée] — lot 2, à paraître après la mise en service du lot 1

Espace client en ligne (module L du cahier des charges, phase 11). **Fermé par défaut** : l'installer ne l'ouvre pas (`docs/mise_en_ligne_espace_client.md`). Le numéro est fixé par le responsable technique à la publication (D107).

- Client :
  - compte par e-mail ou téléphone, rattachement à une fiche existante après vérification par l'agence ;
  - catalogue, recherche, devis et réservation sans paiement en ligne ;
  - modification, annulation et prolongation ;
  - locations, contrat, états des lieux, factures et cautions ;
  - messages, avis, pièces envoyées, parrainage ;
  - notifications push, export et suppression de ses données.
- Agences : demandes en ligne sur « Aujourd'hui », messages dans « Suivi clients », pièces et rattachements à vérifier.
- Siège : catalogue en ligne par catégorie, avis des clients.
- Super admin : page de réglages « Espace client », suppressions de compte.
- `aviator:check-environment` contrôle le domaine et l'ouverture de l'espace client.
- **Changement pour le comptoir** : un départ est refusé tant qu'une pièce envoyée en ligne par le client n'est pas vérifiée.

## [1.0.0] — à paraître

Lot 1, application de gestion (modules A à K du cahier des charges). Étiquette `v1.0.0` posée **après le procès-verbal de recette signé** (D106) ; versions de recette avant cela : `v1.0.0-rc.1`, `v1.0.0-rc.2`…

### Phase 10 — Mise en production

- Reprise des données de l'ancien outil (D95 à D104) :
  - véhicules, financements, contrats en cours, cautions et créances ;
  - simulation, rapport d'anomalies, import par paquets ;
  - rapprochement des totaux et procédure de bascule.
- Sauvegarde quotidienne et mensuelle sur le serveur (`scripts/backup.sh`) :
  - état visible dans « Outils » ;
  - alerte push au-delà de 26 heures sans sauvegarde.
- Restauration d'une sauvegarde (`scripts/restore-backup.sh`), répétée sur une base réelle.
- Contrôle de mise en production : `aviator:check-environment --go-live` (D103) et liste des contrôles (`docs/mise_en_production.md`).
- Numéro de version dans l'archive et à l'écran ; ce journal (D107).

### Phase 9 — Statistiques, mobile et sécurité

- Statistiques :
  - agrégat mensuel par véhicule, recalculé la nuit et à la demande ;
  - quatre onglets de statistiques avec export Excel ;
  - tableaux de bord du siège et de l'agence.
- Mobile :
  - application installable (PWA) ;
  - notifications push par événement, avec les préférences et les appareils de chaque utilisateur ;
  - approbation depuis le smartphone.
- Préparation à la clôture mensuelle, écran de numérotation des factures, purge des journaux, alerte d'espace de stockage.
- Écrans des utilisateurs et du journal d'audit ; revue de sécurité.

### Phase 8 — Maintenance, dépenses, exports

- Interventions, entretiens préventifs, sinistres et jours d'immobilisation ; page « Maintenance et sinistres ».
- Dépenses et fournisseurs, rapports de coûts.
- Cinq journaux comptables en XLSX et en CSV, avec leur empreinte ; clôture et réouverture des périodes.

### Phase 7 — CRM et recommandations

- Recherche d'un client, fiche complète et modification journalisée.
- Carnet d'adresses et export réservés au super admin.
- Recommandations et liste noire avec approbation.
- Import des clients, interactions, réclamations, segments et rappels de suivi.

### Phase 6 — Facturation, encaissements, cautions

- Numérotation par série.
- Factures et avoirs : brouillon depuis le contrat, validation, émission et PDF figé, annulation.
- Facture complémentaire, encaissements et acomptes, impayés et relances.
- Journal de caisse ; cautions avec retenue approuvée.

### Phase 5 — Contrats et états des lieux

- Approbations du super admin (remise, dérogation).
- Contrats depuis une réservation ou au comptoir, conducteurs, conditions figées.
- États des lieux avec photos et signature ; départ, prolongation, retour et frais ; dossiers de dommage.

### Phase 4 — Parc, leasing et réservations

- Parc : véhicules, documents, statuts, kilométrage et historique ; leasing et crédit ; alertes.
- Disponibilité sous verrou.
- Clients au comptoir, devis, réservations avec l'assistant du comptoir, planning.

### Phase 3 — Paramétrage et référentiels

- Société, agences et lieux ; catégories, saisons et grilles ; options.
- Paramètres fiscaux du référentiel validé ; modes de paiement, fournisseurs, réglages.

### Phase 2 — Architecture et socle

- Socle Laravel et Filament, contrôles de la CI.
- Comptes, double authentification obligatoire pour le super admin et l'admin, portée par agence, carnet d'adresses réservé au super admin.
- Journaux d'audit, de sécurité et d'accès aux clients.
- Contrôle de l'environnement (`aviator:check-environment`), gestion des clés, déploiement par archive sur l'hébergement mutualisé (D25).

### Phase 1 — Analyse et maquettes

- Analyse du cahier des charges, maquettes des écrans, plan des phases et questions ouvertes.
