# Rapport de fin de phase 10 — Recette et mise en production du lot 1

| Élément | Valeur |
| --- | --- |
| Phase | 10. Recette et mise en production du lot 1 |
| Branche | `phase/10-mise-en-production`, créée le 11/12/2026 depuis la tête de `phase/09-stats-mobile-securite` (`c8248da`) |
| Dates | 11/12/2026 au 12/12/2026 (partie A, sur le poste) |
| Statut | **En attente de validation**, avec réserves (§9). Décision du responsable technique du 12/12/2026 : clôturer la partie A et déclarer en réserves le lot L13 et les travaux de la partie B, faits en recette |
| Critère d'acceptation (plan, en-tête) | **Recette signée** : non, la recette n'est pas installée (réserve). **Reprise faite en recette avec rapprochement signé** : répétée sur le poste avec un jeu fictif ; en recette, à faire (réserve). **Sauvegarde et restauration testées sur la recette** : testées sur le poste, avec un vidage et une restauration réels ; essai en recette à faire (réserve). **Version v1.0.0 et liste de contrôle de mise en production prêtes** : oui |
| Valideur | Responsable technique |
| Plan | `docs/plans/phase_10.md` (validé le 11/12/2026 ; suivi de la charge au §8) |

**Attention** : le plan (§0.1) disait qu'une clôture « avec réserve » sans la recette viderait le critère d'acceptation de son sens. Ce rapport suit la décision du 12/12/2026, qui la retient malgré tout. **Les trois premiers points du critère restent donc à démontrer en recette** : la mise en production reste bloquée par la liste de contrôle (`docs/mise_en_production.md`) tant qu'ils ne le sont pas.

**En bref** :
- **Livré et testé sur le poste** :
  - reprise des données de l'ancien système : véhicules, financements, contrats en cours, cautions, impayés en créances reprises ; simulation obligatoire, import par paquets, idempotence, rapprochement à signer ;
  - sauvegarde et restauration par scripts, suivies dans l'application ;
  - contrôle de mise en production (`--go-live`) et sa liste de contrôle ;
  - version affichée dans l'application, versions candidates de recette ;
  - guides par profil, cahier de recette, procès-verbal, documentation technique, support de formation.
- **Tests** : 1 911 tests, dont 1 909 réussis et 2 ignorés (les mêmes depuis la phase 2), soit 135 de plus qu'à la fin de la phase 9.
- **Revue** : un défaut trouvé pendant la phase et corrigé avec un test (§4) ; aucun à la revue de la branche (§10).
- **Charge** : 16,75 j à ce jour pour 19 j de référence ; 19,75 j projetés avec les réserves (seuil d'alerte 22,8 j).
- **Rapport final du lot 1** : `docs/rapports/rapport_final_lot_1.md`.

---

## 1. Exigences traitées

| Lot | Exigences | Statut | Où |
| --- | --- | --- | --- |
| L0. Préparation | §0.3 du plan, Q21 | **Fait** | `docs/mise_en_production.md` §1, `docs/reprise/modeles_fichiers.md`, `docs/reprise/demande_direction.md` |
| L1. Cadre de reprise | **J-07**, D95 | **Fait** | `app/Domain/Migration/` (`Migrator`, `MigrationReport`), `aviator:migrate`, bloc « Reprise des données » d'« Import et sauvegarde » |
| L2. Véhicules et financements | **J-07**, D96 | **Fait** | `Types/VehicleMigration.php`, `Types/FinancingMigration.php` |
| L3. Contrats en cours et cautions | **J-07**, D97 à D99, Q109, Q111 | **Fait** | `Types/ActiveContractMigration.php`, `Types/DepositMigration.php`, `DepositDesk::receiveLegacy` |
| L4. Créances reprises | D100, Q110, E-07, E-08, H-02 | **Fait** | `Types/ReceivableMigration.php`, `LegacyReceivableDesk`, `PaymentsJournal` |
| L5. Rapprochement, répétition, bascule | D104 | **Fait** sur le poste ; **répétition en recette avec les fichiers réels : réserve** | `Reconciliation`, `aviator:migrate:reconcile`, `docs/reprise/procedure_bascule.md` |
| L6. Sauvegarde | **J-08**, D101, §6.5 | **Fait** ; sans bouton dans l'application (D101) | `scripts/backup.sh`, `BackupStatus`, `BackupAlert`, `docs/sauvegarde.md` |
| L7. Restauration | **J-08**, D102 | **Fait** sur le poste ; **essai en recette : réserve** | `scripts/restore-backup.sh`, `docs/sauvegarde.md` §6 |
| L8. Contrôle de mise en production | D103, §6.5 | **Fait** | `aviator:check-environment --go-live`, `GoLiveChecker`, `docs/mise_en_production.md` |
| L9. Guides utilisateurs | §7.3, D105 | **Fait** | `docs/guides/`, `scripts/guides-pdf.sh` |
| L10. Formation | §7.1 (formation des 6 utilisateurs) | **Support fait** ; **séances en recette : réserve** | `docs/formation/plan_de_formation.md`, `docs/formation/exercices.md` |
| L11. Recette et documentation technique | §7.1, §7.2, §7.3, D106 | **Fait** ; **recette par les utilisateurs : réserve** | `docs/recette/`, `docs/regles_de_gestion.md`, `docs/documentation_technique.md` |
| L12. Version v1.0.0 | D107 | **Fait** ; étiquette `v1.0.0-rc.1` à poser par le responsable technique | `CHANGELOG.md`, `ReleaseInfo`, `scripts/build-release.sh`, workflow « Release » |
| L13. Accompagnement de la recette | Anomalies, réserves levées en recette | **Non commencé : réserve** (la recette n'est pas installée) | — |
| L14. Revue et rapports | — | **Fait** | Ce rapport (§10), `docs/rapports/rapport_final_lot_1.md` |

## 2. Fichiers créés ou modifiés

Environ 125 fichiers depuis `c8248da`, en une quarantaine de commits.

| Domaine | Principaux fichiers |
| --- | --- |
| Domaine | `app/Domain/Migration/` (cadre, cinq types, rapprochement), `app/Domain/Billing/LegacyReceivables/`, `app/Domain/Administration/BackupStatus.php` et `BackupAlert.php` ; `DepositDesk`, `CancelPayment`, `PaymentsJournal`, `VehicleStatusService` et `QuoteCalculator` complétés pour la reprise |
| Environnement et version | `app/Support/Environment/GoLiveChecker.php`, `EnvironmentChecker` (`GO_LIVE_STRICT`), `app/Support/Release/ReleaseInfo.php`, `app/Support/Import/SpreadsheetFile.php` (lecture des tableurs mise en commun) |
| Interface | « Import et sauvegarde » : reprise, rapprochement, sauvegardes ; créances reprises dans « Impayés et relances » et sur la fiche client ; numéro d'origine sur le contrat ; version en bas de « Mon profil » |
| Base | `migration_runs`, `migration_rows`, `legacy_receivables` et ses imputations et relances ; colonnes `legacy_reference` ; réglages `migration` |
| Commandes et scripts | `aviator:migrate`, `aviator:migrate:reconcile`, `aviator:migrate:sample` (poste seulement) ; `scripts/backup.sh`, `scripts/restore-backup.sh`, `scripts/guides-pdf.sh` ; `build-release.sh` et workflow « Release » pour les versions candidates |
| Documentation | `docs/mise_en_production.md`, `docs/sauvegarde.md`, `docs/reprise/`, `docs/guides/`, `docs/recette/`, `docs/formation/`, `docs/regles_de_gestion.md`, `docs/documentation_technique.md`, `CHANGELOG.md`, ce rapport, le rapport final du lot 1 |

## 3. Tests

**Commande** : `composer check` (Pint, Larastan, Pest sur MariaDB 10.11, `composer audit`, `npm audit`, `npm run build`), lancée avant chaque commit. Dernier résultat, au lot L10 : Pint OK, Larastan 0 erreur, **1 911 tests, 1 909 réussis, 2 ignorés**, audits sans vulnérabilité, build OK. CI GitHub verte jusqu'au commit `7596225`.

| Fichier | Ce qu'il prouve |
| --- | --- |
| `tests/Feature/Migration/MigratorTest.php` | Simulation sans écriture ; fichier modifié refusé ; relance sans doublon ; prérequis ; super admin seul (policy, action, HTTP) ; journalisation |
| `tests/Feature/Migration/FleetMigrationTest.php` | Véhicules et financements par les actions de la saisie ; échéancier identique à une saisie manuelle ; aucune charge passée créée |
| `tests/Feature/Migration/RentalMigrationTest.php` | Contrat repris rendu par le flux normal jusqu'à la facture (retard, frais, caution restituée et retenue) ; chevauchement rejeté ; encaissement repris hors caisse ; aucune donnée de carte |
| `tests/Feature/Migration/ReceivableMigrationTest.php` | Aucune facture ni numéro `AVI-` ; journal des ventes inchangé ; encaissement imputé au journal avec le numéro d'origine ; portée par agence |
| `tests/Feature/Migration/RehearsalTest.php` | Répétition complète à petite échelle ; rapprochement égal aux attendus |
| `tests/Feature/Release/BackupScriptTest.php`, `RestoreScriptTest.php` | Vidage réel par `mariadb-dump` et restauration dans une base jetable : nombres de lignes et `CHECKSUM TABLE` identiques ; jeu altéré refusé ; production refusée sans confirmation |
| `tests/Feature/Admin/BackupStatusTest.php` | État lu par l'écran ; alerte envoyée une fois, sans donnée sensible ; refus pour l'admin et l'agence |
| `tests/Feature/Environment/CheckEnvironmentCommandTest.php` | Chaque contrôle `--go-live` en cas positif et négatif ; sans l'option, comportement inchangé |
| `tests/Feature/Release/ReleaseInfoTest.php`, `ReleaseScriptsTest.php` | Version lue et affichée ; étiquettes candidates ; commit désigné par l'étiquette ; rc refusée en production |
| `tests/Feature/Docs/UserGuidesTest.php` | Droits et menu de chaque guide égaux à l'application ; liens, captures, ancres, conversion en PDF |
| `tests/Feature/Docs/TechnicalDocsTest.php` | Index de la documentation technique ; tests et fichiers cités comme preuves ; scénarios 1 à 16, 19 et 21 au cahier de recette |
| `tests/Feature/Docs/TrainingDocsTest.php` | Liens du support de formation ; exercices numérotés sans trou et tous programmés |

**Tests ignorés** : les deux mêmes que depuis la phase 2, sur le poste Windows (scripts Linux, essayés par la CI). Sur la CI, ce sont les tests qui exigent les outils de MariaDB (vidage et restauration réels), absents de son image : ils tournent sur le poste.

**Essai réel, hors tests** : archive `v1.0.0-rc.1` construite par `scripts/build-release.sh` le 12/12/2026, sur une étiquette locale non poussée, puis supprimée ; `composer check` interne vert ; fichier `RELEASE` correct.

## 4. Défauts trouvés pendant la phase et corrigés

| N° | Défaut | Trouvé par | Correction et test |
| --- | --- | --- | --- |
| 1 | `RELEASE` portait, dans `commit=`, l'identifiant de l'objet étiquette au lieu de celui du commit (vrai aussi pour `vX.Y.Z`) | Construction réelle de l'archive `v1.0.0-rc.1` (L12) | `release_commit` résout `<ref>^{commit}` ; test sur un dépôt Git réel avec une étiquette annotée (`ReleaseScriptsTest`) |

Les « précisions » relevées lot par lot (plan, §8) sont des limites assumées, pas des défauts : par exemple, un doublon de châssis à l'intérieur d'un même fichier n'est détecté qu'à l'import, ou les échéances de leasing pointées avant la bascule apparaissent dans les charges des mois passés.

## 5. Écarts au plan et décisions

| Écart | Décision |
| --- | --- |
| La phase est présentée sans la recette (partie B) | Décision du responsable technique du 12/12/2026 ; contraire à la proposition du plan (§0.1). Réserves du §9 |
| J-08 « déclenchable par l'administrateur » : pas de bouton dans l'application | D101 : `exec` désactivé chez Oxahost ; sauvegarde immédiate par le terminal de cPanel. **Écart P2 à valider** |
| L'import de reprise ne passe pas par la file | Il avance par paquets, une requête par paquet, arrêtés à 200 lignes ou à 20 s (`aviator.migration.batch_seconds`), sous la limite de 120 s du mutualisé |
| Formation : l'atelier des agences reporté depuis la phase 4 en devient la séance 1 | `docs/formation/plan_de_formation.md` §4 |
| Captures de l'admin du siège prises avec le compte du super admin, recadrées | Mot de passe du compte local de l'admin inconnu ; menu et droits prouvés par `UserGuidesTest` |

Décisions de la phase : D95 à D107, validées avec le plan le 11/12/2026 (`docs/decisions.md`). Aucune nouvelle.

## 6. Charge consommée

| Lot | Prévu (j) | Réel estimé (j) | Cumul (j) |
| --- | ---: | ---: | ---: |
| Plan | — | 0,25 | 0,25 |
| L0 à L8 | 11 | 11 | 11,25 |
| L12 | 0,5 | 0,75 | 12 |
| L9 | 2 | 2 | 14 |
| L11 | 1 | 1 | 15 |
| L10 (support) | 0,5 | 0,5 | 15,5 |
| L14 | 1,5 | 1,25 | 16,75 |
| **Reste, en recette** : L13 (1,5 j), séances de formation par le responsable technique (1,5 j) | 3 | — | **19,75 projetés** |

**16,75 j consommés pour 19 j de référence** ; avec les réserves, 19,75 j projetés pour 20,75 j prévus (+3,9 % sur la référence), sous le seuil d'alerte de 22,8 j. L13 est une **provision** : la durée de la recette par les utilisateurs n'est pas imputée tant qu'elle n'appelle pas de correction.

## 7. Risques nouveaux

| Risque | Effet | Parade |
| --- | --- | --- |
| La recette n'est toujours pas installée (réserve ouverte depuis la phase 2, le 18/11/2026) | Formation, recette, répétition de la reprise et essai de restauration impossibles ; mise en production bloquée | Installation selon `docs/installation_recette.md` ; tout est prêt côté code |
| Données réelles de la répétition présentes pendant la formation | Exposition de données personnelles | Formation avant la répétition, ou après la purge de la recette (plan de formation, préalable n° 5) |
| Fichiers réels de reprise très différents des modèles (Q18, Q21) | Anomalies nombreuses, bascule repoussée | Simulation et rapport d'anomalies ; correspondance des colonnes ; répétition en recette avant la date |

## 8. Questions pour le cabinet et la direction

Toujours ouvertes, avec leur valeur par défaut appliquée (`docs/questions_ouvertes.md`) :

| Question | Destinataire | Objet |
| --- | --- | --- |
| Q109 | Cabinet | Sommes déjà reçues dans l'ancien système pour un contrat en cours |
| Q110 | Cabinet | Impayés de l'ancien système en créances reprises, hors séries `AVI-` |
| Q111 | Cabinet, direction | Cautions en espèces à la bascule, hors fond de caisse |
| Q112 | Direction | Date de bascule, gel de l'ancien système, gardien de la copie mensuelle |
| Q113 | Direction, conseil juridique | Démarrage avec un modèle de contrat non validé |
| Q114 | Direction | Sous-domaine de la production |

Bloquantes pour la mise en production (liste de contrôle) : Q2 (titulaire du super admin), Q15 ou Q113 (modèle de contrat), Q17 et Q67 (liste noire, déclaration INPDP), Q21 (fichiers de reprise), Q114.

## 9. Réserves

1. **Installer la recette** (`docs/installation_recette.md`) en `v1.0.0-rc.1`, puis lancer `aviator:check-environment`. C'est la réserve n° 1 de la phase 2.
2. **L13, accompagnement de la recette** : correction des anomalies, un test par anomalie (provision de 1,5 j).
3. **Formation** (L10) : les quatre séances animées par le responsable technique, dont l'atelier des agences reporté depuis la phase 4. Compte rendu attendu : `docs/rapports/formation_lot1.md`.
4. **Recette par les utilisateurs** : déroulé du cahier de recette, puis procès-verbal signé par le super admin (`docs/recette/pv_recette_lot1.md`), sans anomalie bloquante ouverte.
5. **Reprise** (L5) : répétition générale en recette avec les fichiers réels, puis rapprochement signé par la direction.
6. **Restauration** (L7) : essai réel sur la recette (`docs/sauvegarde.md` §6), avec la sauvegarde de la nuit.
7. **Réserves levées en recette** : push et installation sur de vrais téléphones (phase 9) ; vraie tablette (phase 5) ; remesure du planning (phase 4) et des statistiques.
8. **Préalables de la mise en production** : les points bloquants de `docs/mise_en_production.md` §1 (paramétrage, mentions des factures, rapport fiscal signé, questions du §8).
9. **Poste du développeur** : `OPENSSL_CONF` (phase 9), et le mot de passe du compte local de l'admin du siège.

## 10. Revue de la branche (12/12/2026)

**Périmètre** : les commits de la phase depuis `c8248da`. Les fichiers existants modifiés ont été relus en entier ; le code nouveau, sur ses points sensibles. Chaque lot avait déjà été relu à son commit.

| Point relu | Constat |
| --- | --- |
| Statut du véhicule (`VehicleStatusService`) | Contrôle des documents levé seulement par le paramètre `checkDocuments`, que seule la reprise d'un contrat en cours passe à faux ; documents manquants inscrits au journal d'audit du contrat |
| Encaissements et créances reprises | Verrous pris dans le même ordre (encaissement, puis créance) à l'imputation et à l'annulation ; imputation plafonnée au non-imputé de l'encaissement et au reste dû ; même client exigé ; reste dû rendu à l'annulation (`CancelPayment`) ; liste limitée par la portée d'agence |
| Journal des encaissements | Une ligne par imputation sur une créance reprise, avec le numéro d'origine ; encaissements annulés exclus, comme pour les factures |
| Caution reprise (`DepositDesk::receiveLegacy`) | Contrat en cours repris seulement ; une seule caution par contrat ; espèces hors caisse sauf réglage (Q111), et alors caisse ouverte exigée |
| Cadre de reprise (`Migrator`) | Verrou nommé et transaction par paquet ; point de sauvegarde par ligne : une règle refusée n'annule que sa ligne ; exceptions du domaine converties en lignes rejetées ; fichier relu et comparé à son empreinte avant l'import ; super admin seul |
| Contrat repris | Véhicule loué ou mis à l'écart refusé ; occupation inscrite (un chevauchement rejette la ligne) ; numéro `CTR-` de l'application, numéro d'origine conservé |
| Scripts de sauvegarde et de restauration | Identifiants par `--defaults-extra-file`, jamais sur la ligne de commande (fichier en `chmod 600` selon la procédure d'installation) ; dossiers de la sauvegarde en `chmod 700` ; production refusée sans `--confirm-production` et le nom exact de la base |

**Aucun défaut nouveau.**

**Parcours au navigateur** : chaque écran nouveau de la phase a été parcouru à son lot, à 1 440 px et à 390 px, sans erreur de console. Écrans : « Import et sauvegarde » (reprise, rapprochement, sauvegardes), impayés avec les créances reprises, fiche client, contrat repris, « Mon profil » avec la version.

**Incident du poste, déjà connu** : une erreur 500 au lot L9, pendant une capture d'écran, prise alors que des tests tournaient. Le journal montre deux requêtes en `production`, sans clé de chiffrement. C'est l'incident décrit au rapport de la phase 9 (§10) : sous des requêtes simultanées, PHP en mode multithread sur Windows lit parfois l'environnement sans `.env`. La page rechargée répond normalement. Il ne concerne pas le serveur Linux de production.

## 11. Commandes pour le responsable technique

Sur le poste, pour la version candidate :

```bash
git tag -a v1.0.0-rc.1 -m "Version candidate 1 du lot 1"
git push origin v1.0.0-rc.1      # déclenche le workflow « Release » : archive en artefact, sans GitHub Release
```

En recette, dans le terminal de cPanel : première installation selon `docs/installation_recette.md` (étapes 0 à 13), puis `docs/mise_en_production.md` §3.1. L'installation passe par l'empreinte, une sauvegarde de la base, les migrations, les permissions, les caches et `aviator:check-environment` :

```bash
cd ~/deploiement
tar -xzf aviator-v1.0.0-rc.1.tar.gz ./scripts/install-release.sh ./scripts/rollback-release.sh
bash scripts/install-release.sh recette ~/deploiement/aviator-v1.0.0-rc.1.tar.gz
mkdir -p ~/backups/recette        # avant la première sauvegarde, puis tâche cron de 01:30 (docs/sauvegarde.md §2)
```

## 12. À valider

1. Le statut « en attente de validation » et les réserves du §9, en particulier l'écart au §0.1 du plan.
2. L'écart D101 sur J-08 (pas de bouton de sauvegarde dans l'application).
3. Le rapport final du lot 1 (`docs/rapports/rapport_final_lot_1.md`).
