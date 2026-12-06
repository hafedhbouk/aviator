# Rapport de fin de phase 8 — Maintenance, dépenses, exports

| Élément | Valeur |
| --- | --- |
| Phase | 8. Maintenance, dépenses, exports (lot 1) |
| Branche | `phase/08-maintenance-exports`, créée le 05/12/2026 depuis `main` (`53803bb`, fusion de la pull request n° 13) |
| Dates | 05/12/2026 au 06/12/2026 |
| Statut | **Validée avec réserves le 06/12/2026** par le responsable technique : acceptation des exports par l'expert-comptable en attente (mois de test à transmettre, Q1, Q82), réserves héritées (recette, paramétrage, atelier, tablette, mentions des factures) (§9) |
| Critère d'acceptation (plan, en-tête) | **Scénario 9** : **atteint**. **Moitié « période clôturée » du scénario 8** : **atteinte**. **Exports acceptés par l'expert-comptable sur un mois de test** : **non atteint à ce jour** ; le mois de test est produit, il reste à le transmettre et à recevoir la réponse du cabinet |
| Valideur | Responsable technique ; expert-comptable pour le format des journaux |
| Plan | `docs/plans/phase_8.md` (validé le 05/12/2026 ; écarts par lot et suivi de la charge au §8) |

**En bref** :
- **Livré et testé** :
  - interventions (planifier, démarrer, prolonger, terminer avec une dépense unique, annuler), occupation du planning, réservations touchées et réaffectation proposée ;
  - entretiens préventifs en km et en date, alerte « en retard » ;
  - sinistres et mises à l'écart, jours d'immobilisation ;
  - page « Maintenance et sinistres » ;
  - dépenses et fournisseurs, rapports de coûts avec export Excel ;
  - cinq journaux comptables en XLSX et en CSV, versionnés avec leur SHA-256 ;
  - clôture et réouverture des périodes, page « Exports comptables » ;
  - scénario 9, matrice des droits, mois de test pour le cabinet.
- **Tests** : 1 580 tests, dont 1 578 réussis et 2 ignorés (les mêmes que depuis la phase 2), soit 101 de plus qu'à la fin de la phase 7. `composer check` est vert sur le poste ; la CI est verte sur chaque envoi des lots L1 à L11.
- **Revue de la branche** : 10 constats, dont 7 corrigés avec un test, 1 devenu la question Q104 et 2 conservés comme choix documentés (§10).
- **Charge** : 21,75 j estimés pour un budget de 22,75 j (seuil d'alerte 24 j).
- **Une question nouvelle pour le cabinet** : Q104, acompte imputé un mois suivant (§8). Q100 à Q103 restent ouvertes, avec leur valeur par défaut.

---

## 1. Exigences traitées

| Lot | Exigences | Statut | Où |
| --- | --- | --- | --- |
| L1. Données, droits, navigation | D67, D70 | **Fait** | 4 migrations (7 tables), modèles, policies, permissions `maintenance.manage`, `expenses.manage`, `exports.accounting` |
| L2. Interventions | **G-02**, **G-03**, D69 | **Fait** | `app/Domain/Maintenance/Actions/`, `MaintenanceVehicleState`, `MaintenanceOrderResource` |
| L3. Entretiens préventifs | **G-01**, D77 | **Fait** | `PreventiveSchedule`, `PreventiveDue`, onglet de la fiche véhicule |
| L4. Sinistres et immobilisations | **G-06**, **G-07**, D69 | **Fait** ; Q102 par défaut | `DeclareIncident`, `SetVehicleAside`, `ImmobilisationState`, `Immobilisations` |
| L5. Page « Maintenance et sinistres » | BO-Maintenance | **Fait** | `MaintenanceOverview`, page de liste des interventions |
| L6. Dépenses et fournisseurs | **G-04**, **G-05**, **RG-17**, D67 | **Fait** | `app/Domain/Expenses/`, `ExpenseResource`, `SupplierResource` |
| L7. Rapports de coûts | **G-08**, Q57, Q59 | **Fait** | `CostReport`, `CostReportExport` |
| L8. Journaux comptables | **H-01** à **H-05**, D71, D72, D74, E16 à E18, E20 | **Fait** ; format provisoire (Q1, Q82) | `app/Domain/AccountingExport/`, `GenerateJournal`, `JournalWriter` |
| L9. Périodes et clôture | **H-06**, **RG-12**, D73, Q83, Q101, **scénario 8** (2ᵉ moitié) | **Fait** | `ClosedPeriodGuard`, `ClosingChecks`, `ClosePeriod`, `ReopenPeriod` |
| L10. Page « Exports comptables » | **H-07**, **H-08**, D75 | **Fait** | `AccountingExportPage`, `ExportOverview`, `ExportFileController` |
| L11. Scénario 9, droits, mois de test | **scénario 9**, §3.1 | **Fait** ; acceptation du cabinet en attente | `AccountingMonthSample`, `aviator:exports:sample-month` |
| L12. Revue, navigateur, rapport | Revue de la branche | **Fait** | Ce rapport, §3 et §10 |

## 2. Fichiers créés ou modifiés

Environ 155 fichiers depuis `53803bb` (environ 13 300 lignes ajoutées), en 37 commits environ.

| Domaine | Principaux fichiers |
| --- | --- |
| Domaine | `app/Domain/Maintenance/` (interventions, entretiens, sinistres, immobilisations, vue d'ensemble), `app/Domain/Expenses/` (saisie, annulation, période, rapport de coûts et son export), `app/Domain/AccountingExport/` (cinq journaux, écriture CSV et XLSX, contrôles, clôture, réouverture, aperçu) ; `ClosedPeriodGuard` rempli dans `app/Domain/Billing` |
| Modèles | `MaintenanceOrder`, `MaintenancePlan`, `Incident`, `VehicleUnavailability`, `Expense`, `ExportPeriod`, `ExportFile` et leurs énumérations |
| Interface | Parc › Maintenance et sinistres (BO-Maintenance, BO-Intervention, BO-Sinistre), Parc › Dépenses et fournisseurs (BO-Depenses), Finances › Exports comptables (BO-Exports) ; onglet « Entretiens préventifs » et mise à l'écart sur la fiche véhicule |
| Base | Migrations des tables de la phase ; réglages `exports.*` (séparateurs, format de date) ; configuration `aviator.maintenance`, `aviator.immobilisation`, `aviator.exports` |
| Commande | `aviator:exports:sample-month` (poste local seulement) |
| Documentation | Plan (écarts par lot, suivi de la charge), `docs/questions_ouvertes.md` (Q100 à Q104), ce rapport |

## 3. Tests

| Commande | Résultat |
| --- | --- |
| `composer check` sur le poste, dernier lancement avant ce rapport | Pint passé ; Larastan 0 erreur ; Pest **1 580 tests, 1 578 réussis, 2 ignorés** (7 314 assertions) ; `composer audit` sans avis ; `npm run build` OK |
| CI GitHub (`composer check`, MariaDB 10.11) | **Verte** sur chaque envoi des lots L1 à L11 |

**Tests ignorés sur le poste** : les 2 mêmes que depuis la phase 2 (`tests/Feature/Release/ReleaseScriptsTest.php`), exécutés en CI.

Critère d'acceptation et règles clés :

| Exigence | Test | Fichier |
| --- | --- | --- |
| **Scénario 9** | Mois complet (4 factures, 1 avoir, 7 encaissements dont un acompte, 2 cautions, 2 dépenses) : les cinq journaux CSV sont relus depuis le fichier et rapprochés au millime des factures, de l'avoir et des encaissements ; puis clôture sans contrôle en défaut | `tests/Feature/AccountingExport/Scenario9Test.php` |
| **Scénario 8**, période clôturée | Toute écriture datée d'un mois clos refusée, par l'action, par le modèle et par une requête Livewire falsifiée ; correction par avoir dans la période ouverte ; réouverture par le super admin seul, avec motif | `PeriodClosingTest.php` |
| Clôture (D73) | Contrôles en défaut bloquants (brouillon, caisse ouverte, trou de numérotation) ; **journal périmé refusé** jusqu'à sa régénération (revue L12) | `PeriodClosingTest.php` |
| Journaux (D71, D72, D74, E20) | Colonnes et ordre du référentiel, identifiants stables, même contenu → même SHA-256, version suivante sinon ; **texte commençant par `=`, `+`, `-`, `@` neutralisé** en CSV et en XLSX, montants négatifs intacts (revue L12) | `JournalsTest.php` |
| G-03, D69 | Véhicule non réservable pendant l'intervention ; une seule dépense ; **sortie de maintenance vers « Indisponible » si un sinistre est ouvert**, vers « Réservé » si un départ est proche ; **motif de prolongation dans le journal d'audit** (revue L12) | `MaintenanceOrderTest.php` |
| G-06, G-07 | Sinistre de l'agence sur son véhicule seulement ; véhicule loué inchangé jusqu'au retour ; jours d'immobilisation par motif | `IncidentTest.php`, `ContractReturnTest.php` |
| G-01 | Échéance en km et en date ; **« en retard » seulement une fois l'échéance dépassée, en km comme en date** (revue L12) ; alerte unique par échéance | `PreventiveMaintenanceTest.php` |
| G-08 | Totaux par nature et par véhicule, financements une fois ; **véhicule transféré gardé dans le rapport de l'agence de ses dépenses** (revue L12) ; export Excel au siège seulement | `CostReportTest.php` |
| **Matrice des droits** | 7 écrans × 3 profils par requête réelle | `Phase8RightsMatrixTest.php` |
| Téléchargement | Lien signé de 5 minutes, 2FA, policy ; téléchargement journalisé (`export_downloaded`) | `ExportsPageTest.php` |
| Architecture | Aucun SQL brut hors `Domain/Statistics`, aucun `float`, aucun export générique | `tests/Arch/`, `CustomerLeakAuditTest.php` |

Matrice des écrans (code HTTP) :

| Écran | Super admin | Admin | Agent de Sfax |
| --- | :-: | :-: | :-: |
| Maintenance et sinistres | 200 | 200 | 200 |
| Intervention (création) | 200 | 200 | 200 |
| Sinistres (liste, déclaration) | 200 | 200 | 200 |
| Dépenses et fournisseurs | 200 | 200 | 403 |
| Fournisseurs (paramétrage) | 200 | 200 | 403 |
| Exports comptables | 200 | 200 | 403 |

**Vérification dans le navigateur** (poste, base de développement, compte local d'admin du siège avec double authentification, créé au lot L12) :
- BO-Exports : mois, contrôles, aperçu des journaux, génération et téléchargement par lien signé ; l'entrée `export_downloaded` est bien écrite dans le journal d'audit ;
- BO-Depenses : la liste des dépenses débordait de la carte à 1 440 px. Correction : colonne « Imputation » masquée par défaut, actions en icônes, véhicule et fournisseur sur deux lignes ;
- les écrans de maintenance et de sinistres ont été comparés à leur capture dans leurs lots (L2, L4, L5).

**Non vérifié** :
- l'ouverture des fichiers par le logiciel du cabinet (Q1) ;
- une vraie tablette ;
- la réouverture d'une période dans le navigateur : elle exige le super admin, couverte par les tests.

## 4. Défauts trouvés pendant la phase et corrigés

| Défaut | Comment il a été trouvé | Correction |
| --- | --- | --- |
| 1. **Véhicule remis « Disponible » malgré un sinistre ou une mise à l'écart ouverts**, à la fin d'une intervention ou par la fin de maintenance manuelle | Revue L12 | `MaintenanceVehicleState::leaveMaintenance` : « Indisponible » avec la cause ouverte ; utilisé aussi par `EndMaintenance` |
| 2. **Motif de prolongation d'une intervention perdu** (le plan annonçait un journal qui n'existait pas) | Revue L12 | Entrée d'audit `maintenance_rescheduled` : motif, ancienne et nouvelle fin. Fin contrôlée contre le début réel ; statut relu sous verrou |
| 3. **Clôture d'un mois avec un journal périmé** : une écriture ou un réglage modifié après la génération figeait un fichier faux comme référence | Revue L12 | `ClosePeriod` recalcule chaque dernière version et compare le SHA-256 ; clôture refusée en nommant les fichiers à régénérer |
| 4. **Injection de formules** dans les journaux : un nom ou un libellé commençant par `=` devenait une formule dans le XLSX | Revue L12 | `JournalWriter::neutralized` : apostrophe devant le texte saisi, jamais devant un montant |
| 5. Deux premiers exports simultanés d'un mois : erreur de clé unique | Revue L12 | `createOrFirst`, puis lecture sous verrou. **Non prouvé par un test** : la concurrence n'est pas reproductible dans un processus PHP unique |
| 6. « En retard » au kilomètre exact, mais pas le jour exact de l'échéance | Revue L12 | Règle alignée : dépassement strict dans les deux cas ; libellés « kilométrage atteint » et « aujourd'hui » |
| 7. Rapport de coûts filtré par agence : un véhicule transféré perdait la ligne de ses dépenses | Revue L12 | Véhicule ajouté au rapport de l'agence de ses dépenses, son financement restant à son agence actuelle |
| 8. Statut « Réservé » perdu jusqu'à la synchronisation horaire après la levée d'une immobilisation | Revue L12 | `ReservedStatusSync` appelé à la sortie de maintenance et à la levée |
| 9. Débordement de la liste des dépenses à 1 440 px | Navigateur (L12) | Voir §3 |
| 10. Références de clôture non enregistrées (instance non modifiée) | Test du lot L9 | Remise à zéro, relecture, puis marquage |

## 5. Écarts au plan et décisions

Le détail de chaque lot est dans `docs/plans/phase_8.md`, §8.

| Sujet | Écart ou décision | Statut |
| --- | --- | --- |
| D67 à D77 | Appliquées comme validées le 05/12/2026 | Validées |
| Entrées du menu (L1) | Ajoutées avec leur écran (L5, L6, L10) | Choix d'implémentation |
| Mise à l'écart (L4) | Pas d'occupation du planning : le statut « Indisponible » retire déjà le véhicule | À valider |
| BO-Depenses (L6) | Liste des dépenses ajoutée à la maquette (annulation, contrôle) | À valider |
| Rapport de coûts (L7) | « Intérêts de crédit » au lieu de « Mensualités de crédit » (Q59) | Conforme à la phase 4 |
| Journaux (L8) | Identifiant `C-RECU-<id>` pour la réception d'une caution ; montants en texte dans le XLSX ; facture annulée avec ses montants (Q103) | À valider par le cabinet |
| Clôture (L9) | Mois clôturable à partir du 1er du mois suivant ; **un journal au moins** exigé (D73), pas les cinq ; journal périmé refusé (revue L12) | À valider |
| BO-Exports (L10) | Cinq onglets (avoirs séparés) ; sélecteurs d'agence et de mois ; liste des fichiers générés ; lien vers la caisse au lieu de la clôturer depuis la page | À valider |
| Mois de test (L11) | Janvier 2027 (référentiel en vigueur depuis le 18/11/2026, numérotation chronologique) ; sans espèces | À valider |
| Imputation tardive d'un acompte | Absente des journaux ; lettrage par le cabinet par défaut | **Q104** |

## 6. Charge consommée

Budget 22,75 j, seuil d'alerte 24 j. Détail au plan §8.

| Lot | Prévu (j) | Estimé (j) |
| --- | ---: | ---: |
| L1. Données, droits, navigation | 1,5 | 1,25 |
| L2. Interventions | 2,5 | 2,5 |
| L3. Entretiens préventifs | 1,5 | 1,5 |
| L4. Sinistres et immobilisations | 1,5 | 1,75 |
| L5. Page « Maintenance et sinistres » | 1 | 1 |
| L6. Dépenses et fournisseurs | 2 | 2 |
| L7. Rapports de coûts | 1,5 | 1,5 |
| L8. Journaux comptables | 3 | 3 |
| L9. Périodes et clôture | 2,5 | 2,5 |
| L10. Page « Exports comptables » | 1,5 | 1,5 |
| L11. Scénario 9, droits, mois de test | 1,5 | 1,5 |
| L12. Revue, navigateur, rapport | 1,25 | 1,75 |
| **Total** | **21,25** | **21,75** |

Ce sont des estimations du temps passé, pas un relevé horaire. L12 dépasse de 0,5 j : 8 corrections issues de la revue, avec leurs tests.

## 7. Risques nouveaux

| Risque | Parade |
| --- | --- |
| **Format refusé par le cabinet** (Q1, Q82) | Colonnes isolées dans une classe par journal, réglages `exports.*` ; reprise à chiffrer à la réponse |
| Clôture refusée pour un journal périmé que l'utilisateur ne comprend pas | Le message nomme les fichiers à régénérer ; une régénération suffit |
| Apostrophe visible devant un texte commençant par `=`, `+`, `-` ou `@` | Cas rare (nom, libellé) ; recommandation OWASP ; à signaler au cabinet avec le mois de test |
| Données de test sur le poste : novembre 2026 « exporté » avec un journal des ventes v1, compte `qa.l12.admin`, compteur de reçus de caution 2027 à 0 | Base de développement seulement ; réinitialisable par `migrate:fresh --seed` |

## 8. Questions pour le cabinet et la direction

| Question | Pour | Objet |
| --- | --- | --- |
| **Q104** (nouvelle) | Expert-comptable | Acompte imputé un mois suivant : lettrage par le cabinet ou ligne d'imputation dans le mois de l'imputation |
| Q1, Q82 | Expert-comptable | Logiciel, codes et format des journaux : **réponse sur le mois de test attendue pour l'acceptation de la phase** |
| Q100, Q101, Q103 | Expert-comptable | Avoirs dans les ventes, portée de la clôture, facture annulée |
| Q102 | Direction | Décompte des jours d'immobilisation |
| Q57, Q58, Q62, Q81, Q83 | Direction, cabinet | Appliquées avec leur valeur par défaut |

## 9. Réserves

| Réserve | Origine | État |
| --- | --- | --- |
| **Acceptation des exports par l'expert-comptable** | Phase 8, critère d'acceptation | Mois de test produit (`php artisan aviator:exports:sample-month 2027-01`), à transmettre ; puis mois réel en recette |
| Mentions légales des factures | Phase 6 (D28) | À saisir |
| Saisie sur une vraie tablette | Phase 5, n° 1 | Non vérifiée |
| Atelier avec les agences | Phase 4, n° 1 | Non tenu |
| Remesure du planning en recette | Phase 4, n° 2 | Non faite |
| Installation de la recette | Phase 2, n° 1 | **Non levée**, prioritaire |
| Saisie du paramétrage en recette | Phase 3, n° 1 | Non levée |
| Cadre juridique de la liste noire, fichier réel des clients | Phase 7 | Inchangées |

Commandes de déploiement en recette, à exécuter par le responsable technique dans le terminal web de cPanel, après l'envoi d'une archive construite depuis cette branche (workflow « Release » ou `scripts/build-release.sh`). Les migrations, les réglages `exports.*` et les permissions de la phase 8 passent avec `install-release.sh`.

```bash
cd ~/deploiement
tar -xzf aviator-<version>.tar.gz ./scripts/install-release.sh ./scripts/rollback-release.sh
bash scripts/install-release.sh recette ~/deploiement/aviator-<version>.tar.gz
php ~/apps/recette/current/artisan aviator:check-environment
```

## 10. Revue de la branche (06/12/2026)

Revue de `phase/08-maintenance-exports` (`53803bb..HEAD`) par Claude Code, sur les défauts de comportement.

| Constat | Suite |
| --- | --- |
| 1. Sortie de maintenance vers « Disponible » malgré une cause d'immobilisation ouverte | Corrigé (§4, n° 1), testé |
| 2. Motif de prolongation non conservé | Corrigé (§4, n° 2), testé |
| 3. Clôture avec un journal périmé | Corrigé (§4, n° 3), testé. L'absence d'un des cinq journaux reste permise (D73 : un journal au moins) |
| 4. Imputation d'un acompte un mois suivant absente des journaux | **Q104**, `TODO(Q104)` ; choix voulu pour qu'un mois exporté ne change pas |
| 5. Filtre agence du rapport de coûts incohérent | Corrigé (§4, n° 7), testé |
| 6. « Réservé » perdu après une levée | Corrigé (§4, n° 8), testé à la sortie de maintenance |
| 7. Fin prolongée contrôlée contre le début prévu ; statut lu hors verrou | Corrigé (§4, n° 2), testé |
| 8. Injection de formules CSV et XLSX | Corrigé (§4, n° 4), testé |
| 9. Concurrence à la création d'une période | Corrigé (§4, n° 5), **non prouvé par un test** |
| 10. « En retard » incohérent entre km et date | Corrigé (§4, n° 6), testé |

**Observations non bloquantes** :

1. Le journal des cautions lit le statut actuel de la caution : régénéré après une restitution du mois suivant, il change. La clôture le signale désormais comme périmé : il faut le régénérer avant de clôturer.
2. À la sortie de maintenance, les documents obligatoires ne sont pas recontrôlés tout de suite : un véhicule dont l'assurance a expiré pendant l'intervention redevient « Disponible » jusqu'au passage planifié de `fleet:check-status`. Comportement antérieur à la phase, inchangé.
3. La neutralisation ne s'applique pas aux identifiants (`F-12`, `E-3-NI`) : ils sont produits par l'application.

**Conclusion** : aucun défaut bloquant restant. La branche peut être fusionnée dans `main` après validation de ce rapport ; l'acceptation de la phase reste suspendue à la réponse du cabinet sur le mois de test.

## 11. Validation (06/12/2026)

Phase **validée avec réserves** par Hafedh (responsable technique).

| Point | Décision |
| --- | --- |
| Écarts du §5 marqués « À valider » (mise à l'écart, liste des dépenses, clôture, page des exports, mois de test) | Validés |
| Dépassement de 0,5 j du lot L12 | Validé |
| Q102 (jours d'immobilisation) | Répondue par la direction : jour entamé = un jour (D78) |
| Q57, Q58, Q62, Q81, Q83 | Valeurs par défaut validées par la direction jusqu'à la vérification finale |
| Réserve propre à la phase | Acceptation des exports par l'expert-comptable : mois de test à transmettre ; Q1, Q82, Q100, Q101, Q103, Q104 ; apostrophe devant un texte commençant par `=`, `+`, `-` ou `@` à lui signaler |
| Réserves héritées | Maintenues (§9) |
