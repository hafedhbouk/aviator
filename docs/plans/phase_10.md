# Plan de la phase 10 — Recette et mise en production du lot 1

| Élément | Valeur |
| --- | --- |
| Phase | 10. Recette et mise en production du lot 1 |
| Branche | `phase/10-mise-en-production`, créée le 11/12/2026 depuis la tête de `phase/09-stats-mobile-securite` (validation de la phase 9 comprise), dont la fusion dans `main` est en cours |
| Budget | **19 j** de référence. **Seuil d'alerte : 22,8 j** (référence + 20 %). Le plan prévoit **19,25 j** de réalisation (§4), plus **1,5 j de formation animée par Hafedh** (§4, L10), soit **20,75 j** (+9,2 %) |
| Statut | **Plan validé le 11/12/2026** (lots L0 à L14, décisions D95 à D107, questions Q109 à Q114 appliquées par défaut ; échéance de la recette : avant la fin du lot L5) |
| Critère d'acceptation | **Recette signée** par le super admin ; **reprise des données** faite en recette (répétition générale) avec rapport d'anomalies et rapprochement signé ; **sauvegarde et restauration testées** sur la recette ; version **v1.0.0** et **liste de contrôle de mise en production** prêtes. **Aucun déploiement en production par Claude Code** : les commandes sont préparées, Hafedh les exécute |
| Sources | Cahier §6.5, §7.1 (phase 10), §7.2 (scénarios 1 à 16, 19, 21), §7.3 (livrables), J-07, J-08 ; Q12, Q18, Q21, Q60, Q67 ; éléments reportés des 18 et 19/11/2026 (repris au §0.3, texte d'origine en annexe) ; D13, D14, D25, D26, D27 ; rapport de la phase 9 §9 ; `docs/installation_recette.md`, `scripts/install-release.sh`, `docs/import_clients_modele.md` |

## 0. Préalables et réserves

### 0.1 Chemin critique : la recette

Le critère d'acceptation (recette signée, restauration testée **sur la recette**) **dépend de l'installation de la recette**, réserve n° 1 de la phase 2, non levée depuis le 18/11/2026. Ce plan est découpé en deux parties :

- **Partie A, sur le poste** (L0 à L9, L11, L12) : tout ce qui se développe et se teste sans la recette ;
- **Partie B, en recette** (L10, L13, une partie de L5, L7 et L14) : répétition de la reprise, essai de restauration, formation, recette par les utilisateurs, remesures.

**Proposition** : recette installée par Hafedh **avant la fin du lot L5** (`docs/installation_recette.md`, étapes 0 à 13). Sinon, la partie A se termine, puis la phase s'arrête en attente : elle ne peut pas être clôturée sans la recette (la clôturer « avec réserve » viderait le critère d'acceptation de son sens).

### 0.2 Réserves de la phase 9 (validée avec réserves le 11/12/2026)

Reprises dans ce plan :

| Réserve (rapport de la phase 9, §9) | Traitement dans la phase 10 |
| --- | --- |
| 1. Push et installation sur de vrais téléphones | Essai en recette, au lot L13 (Android et iPhone), selon `docs/essai_push_appareils.md` |
| 2. Mise en service : `aviator:stats:rebuild`, clés VAPID, quota (Q108) | Dans la procédure de bascule (L5) et dans le contrôle de mise en production (L8) |
| 3. Poste Windows : `OPENSSL_CONF` | Action de Hafedh sur le poste, sans lien avec la production ; rappelée dans le rapport |
| 4. Logo et charte, icônes de la PWA provisoires | Non bloquant ; remplacement sans code dès réception |
| 5. Réserves héritées | Voir §0.3 |

**Écarts du rapport de la phase 9, §5, notés « À valider »** (natures de charges sans « pneus », « Calculé le … » et filtres de la page Statistiques, filtres des tableaux de bord, absence du réglage `billing.year_format_confirmation`) : **considérés comme acceptés avec la validation de la phase 9**, sauf avis contraire de ta part.

### 0.3 Préalables à la mise en production, hors développement

La liste de contrôle (L8) les reprend un par un. **Bloquant** : la mise en production est refusée tant que le point manque.

| Préalable | Porteur | Bloquant | Origine |
| --- | --- | --- | --- |
| Recette installée, paramétrage saisi | Hafedh, admin du siège | Oui | Réserves phases 2 et 3 |
| Mentions obligatoires des factures saisies sur la base de production | Super admin | Oui | Réserve phase 6 ; annexe |
| Rapport de configuration fiscale signé par la direction, copie versée dans `regles_fiscales_validees/` (fichier nouveau) | Direction | Oui | Décision du 18/11/2026 |
| Aucune règle fiscale non `CONFIRMED` utilisée sans justificatif ; ligne « Règles fiscales » de `aviator:check-environment` sans ERREUR en production | Hafedh | Oui | Décision du 18/11/2026 |
| Numérotation : format validé `AVI-{SEQUENCE}` / `AV-{SEQUENCE}`, sauf confirmation du cabinet versée (Q87) ; courriel de la direction sur la série des avoirs confirmé nominativement | Hafedh, direction | Oui (contrôle) | D27 |
| Déclaration INPDP (Q67) et cadre juridique de la liste noire (Q17) | Direction, conseil juridique | **Oui** (Q67 est marquée « bloque » depuis la phase 1) | Réserve phase 7 |
| Modèle de contrat validé juridiquement (Q15) ; sinon PDF marqué « Modèle non validé » | Conseil juridique | **À décider (Q113)** | Phase 5 |
| Exports acceptés par le cabinet (Q1, Q82, Q100, Q101, Q103, Q104) | Cabinet | Non pour la bascule ; oui avant la première clôture mensuelle | Réserve phase 8 |
| Preuve du dépôt de la demande d'adhésion TTN conservée | Direction | Non (situation B, Q84) | Décision du 18/11/2026 |
| Fichiers réels de reprise reçus (Q18, Q21) | Direction | Oui pour la reprise | Q21 |
| Titulaire du compte super admin connu (Q2) ; signataire du procès-verbal | Direction | Oui | Q2 |
| Sous-domaine de production choisi (Q114) | Direction | Oui | `docs/projet.md` §2 |
| Essai sur une vraie tablette, atelier avec les agences, remesure du planning | Hafedh, agences | Non (levés en recette, L13) | Réserves phases 4 et 5 |

## 1. Périmètre

### Déjà en place

- **Déploiement par archive** (D25) : `build-release.sh`, workflow « Release » (étiquette `vX.Y.Z`), `install-release.sh` (sauvegarde `mysqldump` avant chaque installation, maintenance, migrations, bascule), `rollback-release.sh`.
- **Contrôle de l'environnement** : `aviator:check-environment` (PHP, MariaDB, planificateur, clés dont VAPID, règles fiscales et mentions, application, fichiers, e-mail).
- **Import des clients** (phase 7, D63) : simulation obligatoire, doublons par empreinte, rapport d'anomalies, traitement par paquets par la file, commande `aviator:import-customers`, écran BO-Outils (super admin). Testé sur 1 000 lignes fictives ; fichier réel attendu (Q18).
- **Rapport de configuration fiscale** (phase 3, E5) ; **contrôle du parc** (`CheckFleetStatusCommand`) ; **reconstruction des statistiques** (`aviator:stats:rebuild`).
- **Journal de caisse** et clôture quotidienne (phase 6) ; **clôture mensuelle** (phases 8 et 9).

### Dans la phase

| Exigence | Contenu |
| --- | --- |
| J-07, Q21, Q12 | **Reprise des données** : cadre commun (simulation, rapport d'anomalies, idempotence), véhicules et financements, contrats en cours, cautions détenues, impayés ; rapprochement des totaux ; répétition générale en recette ; procédure de bascule |
| J-08, §6.5 | **Sauvegarde** quotidienne (base et fichiers privés) par la tâche cron, état visible dans BO-Outils, alerte si elle manque ; copie mensuelle conservée par Aviator en Tunisie ; **restauration** par script, testée sur le poste puis sur la recette |
| §6.5 | **Liste de contrôle de mise en production** et contrôle automatique `aviator:check-environment --go-live` |
| §7.3 | **Guides utilisateurs** par profil (super admin, admin du siège, utilisateur d'agence) ; **documentation technique** complétée (sauvegarde et restauration, reprise, exploitation) |
| §7.1 | **Formation des 6 utilisateurs** : support et exercices en recette, sessions animées par Hafedh |
| §7.2, §7.3 | **Cahier de recette** (scénarios 1 à 16, 19, 21 rejoués en recette, parcours par profil) et **procès-verbal** de recette du lot 1 |
| Prompt de la phase | **Version v1.0.0** : `CHANGELOG.md`, numéro de version, commandes de déploiement préparées |
| §13 du prompt | **Rapport de la phase 10** et **rapport final du lot 1** (matrice de couverture des exigences A à K) |

### Hors phase

| Sujet | Raison |
| --- | --- |
| Déploiement en production | Interdit à Claude Code : commandes préparées, exécutées par Hafedh |
| Reprise de l'historique (CA, contrats terminés, factures soldées) | Q60 par défaut : pas de reprise ; comparaison N-1 disponible un an après la mise en service |
| Réservations à venir | Saisies à la main par les agences avant la bascule (D100, Q112) ; import seulement si leur nombre le justifie |
| Bouton « Sauvegarder maintenant » dans l'application | `exec` et `proc_open` désactivés chez Oxahost (D14) : voir D101 |
| Connecteur TTN | Avenant séparé (Q84) |
| K-12 (Q98), purges Q17 et Q20, compte de secours (Q2) | Inchangé depuis la phase 9 : en attente de décisions |
| Formation au-delà des 6 utilisateurs, assistance après la mise en service | Non chiffrées dans le lot 1 |

## 2. Décisions proposées (à valider)

| N° | Décision proposée | Raison |
| --- | --- | --- |
| **D95** | **Cadre commun de reprise** `App\Domain\Migration` (repris de l'import des clients, D63, sans le dupliquer) : un **lot de reprise** par fichier et par type (véhicules, financements, contrats en cours, cautions, impayés), simulation **obligatoire** sans écriture, rapport d'anomalies Excel (ligne, colonne, motif), import réel du fichier simulé seulement s'il n'a pas changé (SHA-256), paquets traités par la file `database`. **Idempotence** : chaque objet repris porte sa **référence d'origine** (`legacy_reference`, unique par type) ; une ligne dont la référence existe déjà est **ignorée et signalée**, jamais écrasée ; relancer un fichier ne crée aucun doublon. **Ordre imposé** : paramétrage → clients → véhicules → financements → contrats en cours → cautions → impayés ; un type refuse l'import si ses dépendances manquent. **Super admin seul**, écran BO-Outils et commande `aviator:migrate {type} {fichier}` pour le terminal (simulation par défaut, `--import` pour l'import réel, comme l'import des clients) ; chaque étape journalisée. Modèles de fichiers publiés dès L0 (`docs/reprise/`) | J-07 ; scripts « idempotents avec rapport d'anomalies » demandés ; un seul mécanisme à tester |
| **D96** | **Véhicules et financements** : véhicule avec catégorie, agence, immatriculation (clé de reprise), dates d'acquisition et prix, kilométrage au jour de la bascule (premier relevé du `MileageLedger`), échéances des documents (assurance, visite technique, vignette). Statut initial **Disponible**, sauf indication du fichier (Maintenance, Indisponible) ; les statuts Loué et Réservé ne s'importent pas : ils viennent des contrats et réservations (machine à états, `VehicleStatusService`). **Financements** (Q12) : en-tête (organisme, type, début, durée, loyer HT, apport, valeur résiduelle) ; échéancier **généré par le service de la phase 4**, échéances antérieures à la bascule marquées « payées avant la reprise » sans écriture de dépense ni d'encaissement | Machine à états ; RG-17 (charge comptée une fois) ; Q60 |
| **D97** | **Contrats en cours** : client et véhicule déjà repris, conducteur principal, dates et heures de départ et de retour prévu, agence de départ, tarif journalier convenu, options, kilométrage et carburant au départ ; numéro **`CTR-` de l'application** et numéro d'origine conservé (affiché sur le contrat). **Aucune facture créée à la reprise** : la facture est émise au retour par le flux normal (Q50). Le départ est enregistré comme **« départ repris »** : état des lieux de départ sans photos ni signature, avec la mention « Repris de l'ancien système le … » ; le véhicule passe à Loué par `VehicleStatusService`. Contrôles : disponibilité (RG-01) sur la période restante, assurance valide (scénario 10 signalé, non bloquant pour un véhicule déjà parti) | Le retour, les frais et la facture suivent les règles de l'application |
| **D98** | **Sommes déjà reçues sur un contrat en cours** (acompte, location payée d'avance dans l'ancien système) : **en attente du cabinet (Q109)**. Par défaut : saisies comme **« encaissement repris »** (mode `reprise`, référence du reçu d'origine, date d'origine), imputable sur la facture de retour, **exclu du journal de caisse** du jour de la bascule et **signalé à part** dans l'export des encaissements, pour que le cabinet ne le compte pas deux fois. Réglage isolé `migration.legacy_payments_mode` | Aucune règle comptable inventée (règle 3) : traitement paramétrable en attendant le cabinet |
| **D99** | **Cautions détenues à la bascule** : rattachées au contrat en cours repris, mode (espèces, chèque, empreinte avec sa référence d'autorisation, Q54 : **aucune donnée de carte**), montant ; statut « détenue » ; restitution et retenue par le flux de la phase 6. Caution en espèces : **hors fond de caisse par défaut** (Q111) | Phase 6 (cautions) ; RG-14 et données de carte interdites |
| **D100** | **Impayés repris = créances reprises**, **jamais des factures** : une facture de l'ancien système n'entre pas dans les séries `AVI-` / `AV-` (numérotation continue, D27) ni dans le journal des ventes. Table `legacy_receivables` (client, agence, numéro et date d'origine, montant restant dû TTC, pièce jointe éventuelle) ; encaissement imputable sur une créance reprise, présent dans l'export des encaissements avec le numéro d'origine (Q110) ; créances visibles dans les impayés, la fiche client, les relances et l'onglet « Clients et risques » (ligne « reprise » distincte) ; portée par agence (`AgencyScope`) | D27 ; référentiel §4 (série continue) ; RG-13 |
| **D101** | **Sauvegarde (J-08)** : script `scripts/backup.sh` lancé **par la tâche cron de cPanel** chaque nuit à 01:30 (un script shell n'est pas concerné par la désactivation d'`exec` dans PHP) : `mysqldump --single-transaction` de la base, archive des fichiers privés (`shared/storage/app/private`), empreintes SHA-256, rotation (14 quotidiennes, 6 mensuelles, réglables dans le script), fichier d'état `backup-status.json` (date, tailles, empreintes, résultat). **Dans l'application** : bloc « Sauvegardes » de BO-Outils (super admin, lecture seule) qui lit ce fichier ; push « Sauvegarde manquante » au super admin si la dernière réussie date de plus de 26 h (contrôle quotidien) ; ligne dans `aviator:check-environment`. **« Déclenchable par l'administrateur »** : par le terminal de cPanel (`backup.sh` à la main), pas par un bouton, faute d'`exec` ; écart à valider avec J-08 (P2). **Copie mensuelle** : téléchargée par la personne désignée par Aviator (Q112), conservée **en Tunisie** sur un support chiffré ; procédure écrite | §6.5 ; D14 ; données hors de Tunisie interdites |
| **D102** | **Restauration** : `scripts/restore-backup.sh` dans le terminal de cPanel ; contrôle de l'empreinte, mise en maintenance, base restaurée dans la base de l'environnement visé, fichiers privés restaurés, `aviator:check-environment`, sortie de maintenance. **Garde-fou** : sur l'environnement `production`, refus sans l'option `--confirm-production` et la saisie du nom de la base ; sur la recette, avertissement si la sauvegarde vient de la production (données réelles : accès protégé et comptes nominatifs uniquement). **Tests** : répétition automatisée sur le poste (sauvegarde de la base de développement, restauration dans une base jetable, comparaison table par table du nombre de lignes et de `CHECKSUM TABLE`, fichiers comparés par empreinte), puis **essai réel sur la recette** par Hafedh (critère d'acceptation), et procédure trimestrielle (§6.5) | Critère « sauvegarde et restauration testées » ; un test qui ne restaure rien ne prouve rien |
| **D103** | **Contrôle de mise en production** : option `aviator:check-environment --go-live`, qui ajoute des contrôles et passe en **ERREUR** ce qui n'est qu'un avertissement en recette : `APP_ENV=production`, `APP_DEBUG=false`, adresse en HTTPS ; aucun compte de développement ou de recette visuelle (`@aviator.test`, `qa.ui.*`) ni donnée du `DevSampleDataSeeder` ; au moins un super admin actif avec 2FA ; mentions des factures et règles fiscales (existant) ; format de numérotation validé ; clés VAPID ; quota d'espace saisi (Q108) ; dernière sauvegarde de moins de 26 h ; planificateur actif ; agrégat des statistiques construit ; `contracts.template_validated` selon Q113. **Liste de contrôle** `docs/mise_en_production.md` : chaque point du §0.3 et du contrôle, avec porteur, preuve attendue et case à signer | §6.5 « aucun déploiement sans sauvegarde vérifiée, tests réussis et autorisation explicite » |
| **D104** | **Rapprochement de la reprise** : après chaque import (répétition et bascule), état produit par l'application : nombre de véhicules par agence et par statut, contrats en cours, total des cautions détenues par mode, total des créances reprises par agence ; à comparer aux totaux de l'ancien système, **signé par la direction** (fichier versé dans `docs/reprise/`). Écart non expliqué = bascule suspendue | Contrôle exigé avant d'abandonner l'ancien système |
| **D105** | **Guides utilisateurs** : trois guides en Markdown dans `docs/guides/` (super admin, admin du siège, utilisateur d'agence), organisés par tâche (« Faire un départ », « Encaisser », « Clôturer la caisse »…), avec captures prises sur la base de développement (données fictives, jamais de données réelles) ; exportés en PDF pour la formation. Pas d'aide intégrée à l'application dans le lot 1 | §7.3 « un guide par profil » |
| **D106** | **Recette** : cahier de recette `docs/recette/cahier_de_recette_lot1.md` (scénarios 1 à 16, 19, 21, et parcours par profil, résultat attendu, case « conforme / anomalie ») ; anomalies tenues dans `docs/recette/anomalies.md` (gravité bloquante, majeure, mineure) ; procès-verbal `docs/recette/pv_recette_lot1.md`, signé par le super admin (Q2) : **aucune anomalie bloquante ouverte** ; les majeures acceptées sont listées avec leur échéance | §7.1 « recette signée » ; §7.3 procès-verbaux |
| **D107** | **Version v1.0.0** : `CHANGELOG.md` (lot 1 par phase), version lue dans l'archive (`build-release.sh`) et affichée dans le pied du profil ; étiquette `v1.0.0` posée **par Hafedh** sur `main` après la recette signée, ce qui déclenche le workflow « Release ». Versions de recette avant cela : `v1.0.0-rc.N` | Prompt de la phase ; D25 |

## 3. Modèle de données

| Table | Contenu |
| --- | --- |
| `migration_runs` | `type` (vehicles, financings, active_contracts, deposits, receivables), `file_path` (disque privé), `file_sha256`, `status` (simulated, running, done, failed), compteurs (lignes, importées, ignorées, en anomalie), `report_path`, `created_by`, `simulated_at`, `started_at`, `finished_at` |
| `migration_rows` | `migration_run_id`, `line`, `legacy_reference`, `outcome` (imported, skipped_existing, rejected), `messages` JSON, `subject_type` / `subject_id` N |
| Colonne `legacy_reference` N, unique | Sur `vehicles`, `vehicle_financings`, `contracts`, `deposits` (pour retrouver l'objet repris, et l'idempotence) |
| `legacy_receivables` | `customer_id`, `agency_id`, `legacy_number`, `legacy_date`, `amount_due` DECIMAL(15,3), `amount_paid` DECIMAL(15,3), `document_path` N, `migration_run_id` ; U (`legacy_number`) |
| Encaissements | Mode `reprise` (D98) ; imputation possible sur une créance reprise (D100) |
| Réglages | `migration.legacy_payments_mode` (D98), `migration.cash_deposits_in_float` (D99, faux), `backup.status_path`, `backup.max_age_hours` (26) |

Montants en `DECIMAL(15,3)`, calculs en `brick/math`. Les tables de reprise restent après la bascule (traçabilité) ; les fichiers d'origine sont conservés sur le disque privé, purgeables par le super admin une fois le procès-verbal signé.

## 4. Lots

| Lot | Contenu | Tests principaux | Charge |
| --- | --- | --- | --- |
| **L0. Préparation** | Inventaire des préalables (§0.3) et de leur état ; **modèles des fichiers de reprise** publiés dans `docs/reprise/` (colonnes, formats, exemples), à transmettre à la direction avec Q21 ; demande des fichiers réels | — | 0,75 j |
| **L1. Cadre de reprise (D95)** | `App\Domain\Migration` : lots, simulation, rapport Excel, idempotence par `legacy_reference`, ordre des types, file, écran BO-Outils, commande `aviator:migrate` ; mise en commun avec l'import des clients sans changer son comportement | Simulation sans aucune écriture ; fichier modifié refusé ; relance = zéro doublon ; dépendance manquante refusée ; AS et AG refusés (policy, action, HTTP) ; journalisation ; tests de l'import des clients toujours verts | 1,5 j |
| **L2. Véhicules et financements (D96)** | Import, statut initial, kilométrage, échéances des documents, financements et échéancier | Immatriculation en double ; statut Loué refusé ; échéancier identique à une saisie manuelle ; aucune charge passée créée ; alertes d'échéance des documents actives | 1,5 j |
| **L3. Contrats en cours et cautions (D97 à D99)** | Contrat repris, départ repris, statut Loué, encaissement repris, caution détenue | Contrat repris rendu par le flux normal jusqu'à la facture (retard, frais, caution restituée et retenue) ; conflit de disponibilité rejeté ; encaissement repris absent de la caisse et marqué dans l'export ; aucune donnée de carte | 2,5 j |
| **L4. Créances reprises (D100)** | `legacy_receivables`, imputation d'un encaissement, export des encaissements, impayés, fiche client, statistiques | Aucune facture ni numéro `AVI-` créé ; journal des ventes inchangé ; encaissement sur créance au journal des encaissements avec le numéro d'origine ; portée par agence ; scénario 9 toujours vert | 1,5 j |
| **L5. Rapprochement, répétition et bascule (D104)** | État de rapprochement ; **répétition complète sur le poste** avec un jeu fictif (1 000 clients, 50 véhicules, 30 contrats en cours, cautions, 100 créances) ; procédure de bascule `docs/reprise/procedure_bascule.md` (gel de l'ancien système, ordre des imports, contrôles, `aviator:stats:rebuild`, `CheckFleetStatusCommand`, critères d'abandon) ; **puis répétition en recette** avec les fichiers réels, si reçus | Rapprochement égal aux totaux du jeu ; durée de la répétition mesurée (paquets par la file, limite du mutualisé) | 1 j |
| **L6. Sauvegarde (D101)** | `backup.sh`, rotation, fichier d'état, bloc BO-Outils, alerte de 26 h, ligne de `check-environment`, procédure de copie mensuelle | Script exécuté sur le poste (base et fichiers, empreintes) ; état lu par l'écran ; alerte envoyée une fois, texte sans donnée sensible ; refus AS et AG | 1,25 j |
| **L7. Restauration (D102)** | `restore-backup.sh`, garde-fou de la production, procédure trimestrielle ; **répétition automatisée sur le poste** ; essai sur la recette par Hafedh | Comptages et `CHECKSUM TABLE` identiques après restauration ; empreinte altérée refusée ; production refusée sans confirmation | 1,25 j |
| **L8. Contrôle et liste de mise en production (D103)** | `--go-live`, `docs/mise_en_production.md`, commandes de déploiement préparées (recette, puis production) | Chaque contrôle en cas positif et négatif ; sans l'option, comportement actuel inchangé | 1 j |
| **L9. Guides utilisateurs (D105)** | Trois guides par profil, captures sur données fictives, export PDF | Liens et captures à jour ; relecture des droits décrits contre la matrice réelle (`PermissionMatrix`) | 2 j |
| **L10. Formation** | Support de formation et exercices pour la recette (0,5 j) ; **sessions animées par Hafedh** pour les 6 utilisateurs, en recette, avec l'atelier des agences reporté depuis la phase 4 (1,5 j, estimation à confirmer) | — | 0,5 j + 1,5 j (Hafedh) |
| **L11. Cahier de recette, procès-verbal, documentation technique (D106)** | Cahier, registre des anomalies, modèle de procès-verbal ; index de la documentation technique (§7.3 : installation, architecture, modèle de données, règles de gestion, déploiement, sauvegarde et restauration, reprise, exploitation) | — | 1 j |
| **L12. Version v1.0.0 (D107)** | `CHANGELOG.md`, numéro de version dans l'archive et à l'écran, `v1.0.0-rc.1` pour la recette | Archive construite (`build-release.sh`) avec le bon numéro | 0,5 j |
| **L13. Accompagnement de la recette** | Corrections des anomalies remontées par les utilisateurs ; levée des réserves en recette (push sur téléphones, tablette, remesure du planning et des statistiques) ; **provision** | Un test par anomalie corrigée | 1,5 j |
| **L14. Revue, rapports** | Revue de la branche ; parcours au navigateur ; `docs/rapports/phase_10.md` ; **rapport final du lot 1** (`docs/rapports/rapport_final_lot_1.md` : matrice de couverture des exigences A à K, scénarios, charge par phase, réserves, questions ouvertes) | `composer check` | 1,5 j |
| **Total** | | | **19,25 j** (+ 1,5 j de formation par Hafedh = **20,75 j**) |

Ordre : L0 d'abord (les fichiers réels mettent du temps à venir), puis la reprise (L1 à L5), la sauvegarde et la restauration (L6, L7), la mise en production (L8, L12), la documentation (L9, L11), enfin la recette (L10, L13) et les rapports (L14).

## 5. Risques

| Risque | Effet | Parade |
| --- | --- | --- |
| Recette toujours non installée | Critère d'acceptation inatteignable ; formation et recette impossibles | Échéance avant la fin de L5 (§0.1) ; arrêt de la phase après la partie A sinon |
| Fichiers réels de reprise tardifs ou de mauvaise qualité (Q18, Q21) | Bascule repoussée ; anomalies nombreuses | Modèles publiés en L0 ; simulation et rapport d'anomalies ; correspondance de colonnes ajustable |
| Traitement comptable des sommes reprises contesté (Q109 à Q111) | Double comptage chez le cabinet | Réglages isolés (D98, D99) ; reprises signalées à part dans les exports ; question au cabinet dès L0 |
| Données réelles sur la recette (répétition, restauration) | Exposition de données personnelles | Recette protégée par mot de passe, comptes nominatifs, aucune copie hors de Tunisie ; purge de la recette après la bascule (procédure) |
| Préalables juridiques non levés (Q67, Q17, Q15) | Mise en production refusée | Listés comme bloquants dès L0 ; relance de la direction |
| Sauvegarde sur le même serveur que la production | Perte simultanée | JetBackup d'Oxahost + copie mensuelle hors serveur, en Tunisie (D101) |
| Durée de la recette par les utilisateurs | Phase prolongée sans charge de développement | Provision L13 ; temps d'attente non imputé ; signalement si la projection dépasse 22,8 j |

## 6. Questions nouvelles

| N° | Question | Destinataire | Valeur par défaut |
| --- | --- | --- | --- |
| **Q109** | Contrats en cours à la bascule : comment traiter les sommes déjà reçues dans l'ancien système (acompte, location payée d'avance), pour qu'elles ne soient comptées qu'une fois ? | Cabinet | « Encaissement repris » imputable sur la facture de retour, hors caisse du jour, signalé à part dans l'export (D98) |
| **Q110** | Impayés de l'ancien système : le cabinet accepte-t-il qu'ils restent des **créances reprises** (numéro d'origine), hors des séries `AVI-` et du journal des ventes, avec leurs encaissements dans l'export des encaissements ? | Cabinet | Oui (D100) |
| **Q111** | Cautions en espèces détenues à la bascule : sont-elles comptées dans le fond de caisse de départ de chaque agence ? | Cabinet, direction | Non : suivies comme cautions détenues, hors fond de caisse (D99) |
| **Q112** | Bascule : date et heure, gel de l'ancien système (à partir de quand plus aucune saisie), réservations à venir saisies à la main par les agences ou importées ? Qui chez Aviator conserve la copie mensuelle des sauvegardes, sur quel support ? | Direction | Bascule un lundi matin, ancien système en lecture seule dès la veille ; réservations saisies à la main ; copie mensuelle par le super admin sur un disque chiffré, en Tunisie |
| **Q113** | Si le modèle de contrat n'est pas validé juridiquement (Q15) à la date de bascule, la production peut-elle démarrer avec le PDF marqué « Modèle non validé » ? | Direction, conseil juridique | Non : bloquant (contrôle `--go-live`) |
| **Q114** | Sous-domaine de la production du back-office (par exemple `gestion.aviator.tn`) ? | Direction | `gestion.aviator.tn` |

Q21 (données à reprendre et format) reçoit les modèles de L0. Q60 reste appliquée par défaut (pas d'historique). Q67 est bloquante pour la mise en production.

## 7. À valider

1. Le découpage en partie A (poste) et partie B (recette), et l'**échéance d'installation de la recette avant la fin du lot L5** (§0.1).
2. Les décisions **D95 à D107**, en particulier D97 (départ repris sans photos ni signature), D100 (impayés en créances reprises, hors factures) et D101 (J-08 sans bouton dans l'application).
3. Les questions **Q109 à Q114** et leurs valeurs par défaut.
4. La charge : 19,25 j de réalisation + 1,5 j de formation par Hafedh, soit 20,75 j pour 19 j (+9,2 %, sous le seuil de 22,8 j).
5. L'acceptation des écarts « À valider » du rapport de la phase 9, §5 (§0.2).

## 8. Suivi de la charge

| Lot | Prévu (j) | Réel estimé (j) | Cumul (j) | Remarque |
| --- | ---: | ---: | ---: | --- |
| Plan | — | 0,25 | 0,25 | |
| L0. Préparation | 0,75 | 0,5 | 0,75 | Inventaire des préalables (`docs/mise_en_production.md` §1, 24 points, état au 11/12/2026) ; modèles des fichiers de reprise (`docs/reprise/`) ; demande à la direction et au cabinet (`docs/reprise/demande_direction.md`, Q2, Q109 à Q114) ; fichiers réels exclus de Git (`.gitignore`). Aucun code |
| L1. Cadre de reprise | 1,5 | 1,25 | 2 | `App\Domain\Migration` (`Migrator`, `MigrationHandler`, `MigrationHandlers`, `MigrationReport`) ; tables `migration_runs`, `migration_rows` (`imported_key` unique : idempotence garantie en base) ; permission `data.migrate` (super admin) ; commande `aviator:migrate` (simulation par défaut, `--import`, `--resume`) ; bloc « Reprise des données » dans « Import et sauvegarde » (types dans l'ordre, prérequis, rapport, paquets). Lecture des tableurs mise en commun (`App\Support\Import\SpreadsheetFile`) : import des clients inchangé, ses 13 tests verts. 16 tests (`tests/Feature/Migration/MigratorTest.php`) sur un type factice ; les types réels arrivent en L2 à L4. **Précision** : une ligne dont l'écriture est refusée par une règle métier est rejetée seule (point de sauvegarde), sans arrêter le paquet |
| L2. Véhicules et financements | 1,5 | 1,25 | 3,25 | Types `vehicles` et `financings` (`App\Domain\Migration\Types`), branchés sur les actions de la saisie : fiche (`SaveVehicle`, relevé initial), documents (assurance, visite technique, vignette, carte grise), mise à l'écart (`SetVehicleAside`), financement et échéancier (`SaveFinancing`), pointage des échéances antérieures à la date de reprise (`MarkInstallmentPaid`, à la date d'échéance, sans dépense ni encaissement, D96). Colonne `legacy_reference` (unique) sur `vehicles` et `vehicle_financings`. Statuts « loué » et « réservé » refusés ; véhicule déjà saisi (même immatriculation normalisée ou même châssis) et financement en cours déjà saisi conservés. Échéancier identique à une saisie manuelle (test témoin). 11 tests (`tests/Feature/Migration/FleetMigrationTest.php`). **Précisions** : le statut « maintenance » devient une mise à l'écart de motif Maintenance, sans ordre de maintenance inventé ; un doublon de châssis à l'intérieur d'un même fichier n'est détecté qu'à l'import (ligne rejetée seule) ; les échéances pointées antérieures à la bascule apparaissent dans les charges des mois passés des statistiques, sans chiffre d'affaires en regard (mois antérieurs à l'application) |
| L3. Contrats en cours et cautions | 2,5 | 2 | 5,25 | Types `active_contracts` et `deposits` (`App\Domain\Migration\Types`). Contrat au numéro `CTR-` de l'application, numéro d'origine conservé (colonne `legacy_reference`, affiché sur la fiche et sur le PDF du contrat) ; location, tarif journalier et remise convenus à l'origine, options au tarif du paramétrage ; conditions de kilométrage, de carburant, de retard et de franchise figées comme à l'ouverture ; occupation du véhicule (un chevauchement rejette la ligne, RG-01) ; « départ repris » (état des lieux validé sans photos ni signature, mention « Repris de l'ancien système le … ») ; véhicule Loué par `VehicleStatusService` ; **aucune facture**. Somme déjà reçue : encaissement repris (D98, réglage `migration.legacy_payments_mode`) ; caution détenue par `DepositDesk::receiveLegacy` (mêmes contrôles du mode, aucune donnée de carte ; réglage `migration.cash_deposits_in_float`, faux). 15 tests (`tests/Feature/Migration/RentalMigrationTest.php`), dont le parcours complet d'un contrat repris : retour en retard, facture, encaissement repris imputé, caution restituée, clôture. **Précisions** : (1) l'encaissement repris prend un mode de paiement dédié et inactif, « Reprise de l'ancien système » (code `legacy`, créé à la première reprise) : il se lit dans la colonne « Mode de paiement » du journal des encaissements, dont les colonnes (référentiel §9.2) ne changent pas ; la référence porte le reçu d'origine, le mode d'origine et le contrat d'origine ; (2) documents manquants à la date du départ : non bloquants (`VehicleStatusService::transition`, paramètre `checkDocuments` à faux pour ce seul cas), gardés dans le journal d'audit (`contract_migrated`) ; un véhicule Indisponible ou en maintenance à la reprise rejette la ligne (documents à mettre à jour d'abord) ; (3) le kilométrage du départ reste sur l'état des lieux, sans relevé daté du passé (le relevé initial du véhicule, fait à la reprise du parc, est plus récent) ; (4) conducteur principal contrôlé aux dates du contrat, un refus gardé dans son résultat sans bloquer (le véhicule est déjà parti) ; (5) les deux réglages n'ont pas d'écran : leur valeur change par une migration de réglages, une fois Q109 et Q111 tranchées |
| L4. Créances reprises | 1,5 | 1,5 | 6,75 | Type `receivables` (`ReceivableMigration`) ; tables `legacy_receivables` (portée par agence, `AgencyScope`), `legacy_receivable_allocations` et `legacy_receivable_reminders` (ajout seul) ; `LegacyReceivableDesk` : créances ouvertes et ancienneté (mêmes tranches que les factures), encaissement par `RecordPayment` (caisse du jour pour les espèces) puis imputation sous verrou (Σ ≤ encaissé, ≤ reste dû), relance, reste dû rendu à l'annulation de l'encaissement (`CancelPayment`). Journal des encaissements : une ligne par imputation sur une créance reprise, numéro d'origine suivi de « (ancien système) » dans la colonne du numéro de facture, identifiant `E-<id>-R<id>`, colonnes inchangées. Écrans : bloc « Créances reprises de l'ancien système » sous la liste des factures (pastilles Toutes, À encaisser, Impayées > 30 j), actions « Encaisser » et « Relance » ; carte sur la fiche client ; ligne distincte dans « Impayés par ancienneté » (I-20, onglet Clients et risques), hors des tranches et du total des factures. Aucune facture, aucun numéro `AVI-`, rien au journal des ventes. 8 tests (`tests/Feature/Migration/ReceivableMigrationTest.php`). **Précisions** : (1) pas d'entrée de menu nouvelle (`docs/ui/03-navigation.md` §2 inchangé) : les créances se lisent dans « Impayés et relances » ; (2) les relances d'une créance ont leur propre table, pour ne pas rendre facultative la facture d'une relance existante ; (3) la recherche du client par pièce ou matricule fiscal est mise en commun (`Lookups::customer`) avec la reprise des contrats ; (4) les indicateurs du tableau de bord (impayés par agence) restent ceux des factures ; (5) rendu vérifié à 1 440 et 390 px (aucun débordement : le tableau défile dans sa carte), carte de la fiche client placée en fin de grille pour ne pas déplacer les cartes de la capture |
| L5. Rapprochement, répétition et bascule | 1 | 1 | 7,75 | État de rapprochement (`App\Domain\Migration\Reconciliation`, D104) : véhicules par agence et par statut, contrats en cours (dont repris), cautions détenues par mode, créances reprises par agence (reste dû) ; section « Rapprochement (D104) » dans « Import et sauvegarde » et bouton « Télécharger l'état à signer » (classeur avec colonnes « Ancien système », « Écart expliqué » et ligne de signature, journal d'audit `data_migration_reconciliation`) ; commande `aviator:migrate:reconcile` (`--export`, `--compare`). Jeu fictif de répétition (`Database\Seeders\Samples\MigrationRehearsalSample`, commande `aviator:migrate:sample`, poste local seulement) : six fichiers et `attendus.json`. **Répétition complète sur le poste** du 12/12/2026 (1 000 clients, 50 véhicules, 15 financements, 30 contrats, 30 cautions, 100 créances) : 0 ligne rejetée, rapprochement égal aux totaux attendus, ~1 min 30 d'import, second dépôt sans doublon. Procédure `docs/reprise/procedure_bascule.md`. 7 tests (`tests/Feature/Migration/RehearsalTest.php`), dont le parcours complet à petite échelle. **Précisions** : (1) l'import ne passe pas par la file : il avance par paquets, une requête web par paquet (rafraîchissement de la page, lot L1). La limite du mutualisé est donc la durée d'un paquet, et non la file ; (2) mesure : un financement prend ~0,7 s (échéancier de 36 à 48 lignes), donc un paquet de 200 financements dépasserait les 120 s de `max_execution_time`. Un paquet s'arrête désormais aussi au bout de 20 s (`aviator.migration.batch_seconds`, au moins une ligne) ; (3) la répétition en recette avec les fichiers réels reste à faire (partie B), à réception des fichiers (Q21) |

## Annexe — Éléments reportés en phase 10 (décidés les 18 et 19/11/2026, texte d'origine)

| Élément | Charge en phase 10 | Détail |
| --- | ---: | --- |
| **Aucune règle fiscale non `CONFIRMED` en production** | 0 (contrôle de la liste de mise en production) | Avant la mise en production : `php artisan aviator:check-environment` sur la production ne signale aucune ERREUR sur la ligne « Règles fiscales » ; le rapport de configuration fiscale est signé par la direction (ligne suivante) ; chaque règle `CONFIRMED` renvoie à un document de `docs/reference/regles_fiscales_validees/`. Sinon, la mise en production est refusée |
| **Rapport de configuration fiscale signé par la direction** | 0 (procédure ; le rapport est une fonction livrée en phase 3, E5) | Rapport produit par l'application (fonction de la phase 3) sur la **base de production** : chaque code fiscal, chaque règle de timbre, taux, nature, dates de validité, statut (CONFIRMED, CONDITIONAL, PENDING_DOCUMENTATION), référence de validation et SHA-256 du référentiel validé, exemple chiffré de la §5. La direction le signe **avant** la mise en production ; l'original signé est conservé par Aviator et une copie est versée dans `docs/reference/regles_fiscales_validees/` (fichier nouveau, sans modifier les précédents). Sans rapport signé, la mise en production est refusée |
| **Mentions obligatoires des factures renseignées** | 0 (contrôle) | **Décidé le 19/11/2026** (validation du lot L1 de la phase 3). Avant la mise en production : la fiche société de la base de production porte les mentions obligatoires des factures, saisies par le super admin à partir de la règle FACTURE validée (`docs/reference/regles_fiscales_validees/`). `aviator:check-environment` passe en ERREUR sur la ligne « Règles fiscales » si elles sont vides. Sinon, la mise en production est refusée |
| **Numérotation (D27)** | 0 (contrôle) | **Validé le 18/11/2026.** Avant la mise en production : vérifier si la confirmation écrite du cabinet sur le format avec l'année et le séquencement (Q87) est versée dans `docs/reference/regles_fiscales_validees/`. **Sans cette confirmation, la production démarre avec le format validé (`AVI-{SEQUENCE}`, `AV-{SEQUENCE}`), et non avec celui de l'année**. Vérifier aussi que le courriel de la direction sur la série des avoirs est confirmé nominativement (Faouzi Bannour) |
| Facturation électronique (TEIF / TTN) | Avenant séparé | Situation B (Q84) : pas un préalable à la mise en production ; vérifier avant la mise en service que la preuve du dépôt de la demande d'adhésion est conservée. Le connecteur doit être prêt dès la finalisation de l'adhésion |
