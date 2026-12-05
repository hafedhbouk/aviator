# Plan de la phase 8 — Maintenance, dépenses, exports

| Élément | Valeur |
| --- | --- |
| Phase | 8. Maintenance, dépenses, exports (lot 1) |
| Branche | `phase/08-maintenance-exports`, créée le 05/12/2026 depuis `main` (`53803bb`, fusion de la pull request n° 13) |
| Budget | **20 j** de référence + **2,75 j** de la demande d'évolution du cabinet (part indispensable : E16, E17 pour 0,25 j, E18, E20) = **22,75 j**. **Seuil d'alerte : 24 j** (référence + 20 %). Le plan prévoit **21,25 j** (§4), soit 1,5 j de marge |
| Statut | **Plan validé le 05/12/2026** (lots L1 à L12, décisions D67 à D77, questions Q100 et Q101, application par défaut de Q57, Q58, Q62, Q81 à Q83, mois de test sur données de développement) ; lots L1 à L9 réalisés |
| Critère d'acceptation | **Scénario 9** vert : export d'un mois rapproché à l'identique des factures, avoirs et encaissements. **Moitié « période clôturée » du scénario 8** (D53). **Exports acceptés par l'expert-comptable sur un mois de test** (cahier §8, phase 8) |
| Sources | Cahier, modules G (G-01 à G-08) et H (H-01 à H-08), §3.1, §5.1, RG-12, RG-17 ; référentiel v1.0 §8 et §9 ; `docs/analyse_ecarts_cabinet.md` (E16 à E21) ; D13, D26, D47, D53 ; Q1, Q57, Q58, Q62, Q80 à Q83 ; fiche UI `docs/ui/ecrans/16-maintenance-depenses-exports.md` (BO-Maintenance, BO-Intervention, BO-Sinistre, BO-Depenses, BO-Exports) ; `docs/modele_donnees.md` (tables de la phase 8, `export_periods`, `export_files`) |

## 0. Préalables et réserves héritées

**Préalables propres à cette phase**, signalés et non bloquants pour le développement :

1. **Format des exports (Q1, Q82).** Le référentiel v1.0 (§9) donne les colonnes des cinq journaux, les formats (XLSX, CSV UTF-8) et les identifiants stables. Restent ouverts : le logiciel du cabinet, le séparateur CSV, le format des dates et des nombres, une ligne par facture ou par facture et par taux, les codes comptables (H-07, H-08). Les exports sont écrits sur les valeurs par défaut de Q82 (§2, D71, D72), **réglables sans code**. **C'est le point qui peut empêcher l'acceptation de la phase** : sans réponse du cabinet, la phase est remise « avec réserve » sur ce critère.
2. **Mois de test pour le cabinet.** L'acceptation demande un mois d'exports examiné par l'expert-comptable. La recette n'étant pas installée, je produis au lot L11 un mois complet de journaux sur le jeu de données de développement (aucune donnée réelle), à transmettre au cabinet par Hafedh. L'acceptation sur des données réelles se fera en recette.

**Réserves héritées**, toujours prioritaires de ton côté : installation de la recette (phase 2) ; saisie du paramétrage (phase 3) ; atelier avec les agences et remesure du planning (phase 4) ; essai sur une vraie tablette (phase 5) ; mentions légales des factures (phase 6) ; cadre juridique de la liste noire et import du fichier réel des clients (phase 7).

## 1. Périmètre

### Déjà en place

- **Statuts du véhicule** (`VehicleStatusService`) : « En maintenance » et « Indisponible » non réservables ; `EndMaintenance` (D47) ramène un véhicule à « Disponible », en attendant les ordres de maintenance.
- **Occupations** (`vehicle_blocks`, `BlockRegistry`) : une occupation par source, lue par le service de disponibilité et le planning.
- **Fournisseurs** (`suppliers`, phase 3) : type, nom, matricule fiscal, téléphone, e-mail, adresse (G-05 couvert ; écran repris dans BO-Depenses).
- **Financements** (`financing_installments`, phase 4) : charge de leasing ou de crédit imputée au mois de l'échéance (RG-17, scénario 15).
- **Documents du véhicule** (`vehicle_documents`) : assurance, contrôle technique, vignette, avec un montant facultatif.
- **Dossiers de dommage** (phase 5) : un par dommage constaté au retour.
- **Facturation** (phase 6) : factures, avoirs, encaissements et imputations (`payment_allocations`, banque, devise `TND`), cautions et mouvements ; `ClosedPeriodGuard` appelé par la validation, l'émission, les avoirs et les encaissements, **sans effet** tant que les périodes n'existent pas (D53).

### Dans la phase

| Exigence | Contenu |
| --- | --- |
| G-02, G-03, D69, D70 | **Ordres de réparation et contrôles techniques** (BO-Intervention, numéros `OR-`) : véhicule, type, fournisseur, dates, description, devis ou facture, justificatif ; démarrage → véhicule « En maintenance » et occupation dans le planning ; réservations touchées listées avec la proposition de réaffectation du service de disponibilité ; fin → « Disponible » et **dépense** créée au mois d'imputation. Création depuis la restitution avec dommage (phase 5) |
| G-01, D77 | **Entretiens préventifs** par kilométrage et/ou par date : plan par véhicule, échéance calculée, écart, « en retard » ; création de l'intervention depuis l'échéance ; alerte `maintenance_due` branchée (réglage existant de la phase 4) |
| G-06, D76 | **Sinistres** (BO-Sinistre, numéros `SN-`) : date, lieu, circonstances, tiers, assureur, n° de déclaration, constat, montants estimé et indemnisé ; véhicule « Indisponible » jusqu'à l'expertise ; lien facultatif au contrat et au dossier de dommage |
| G-07 | **Immobilisations** : périodes et motif (maintenance, sinistre, autre), calculées depuis les interventions, les sinistres et les mises à l'écart manuelles ; jours d'immobilisation |
| G-04, G-05, RG-17, E18, D67, D68 | **Dépenses** (BO-Depenses) : véhicule, nature (liste fermée, sans loyer de leasing), fournisseur, n° de pièce, date, **HT, taux, TVA, TTC**, mode de paiement, **mois d'imputation obligatoire**, justificatif ; contrôle des doublons (fournisseur, n° de pièce, montant) ; fiche fournisseur |
| G-08 | **Rapports** : coût total par véhicule (leasing ou crédit, entretiens, réparations, assurance, autres, jours d'immobilisation), dépenses par période et par nature ; export Excel |
| H-01 à H-05, E16, E17, E20, D71 à D75 | **Journaux** des ventes, des avoirs, des encaissements, des cautions et des dépenses, aux colonnes du référentiel (§9.1 à §9.5) ; XLSX et CSV ; par mois, par agence et consolidés ; identifiant stable par ligne ; fichiers conservés en versions (privés, SHA-256) |
| H-06, RG-12, D53, D73 | **Clôture de la période exportée** (BO-Exports) : contrôles avant export, confirmation, clôture ; `ClosedPeriodGuard` rempli : plus aucune facture, aucun avoir, aucun encaissement, aucune caution ni aucune dépense ne peut y être ajouté ou modifié ; réouverture exceptionnelle par le super admin (Q83) |
| Scénarios 8 (2ᵉ moitié) et 9 | Saisie refusée dans une période close (modèle, action, requête falsifiée) ; export d'un mois rapproché à l'identique des factures, avoirs et encaissements |

### Hors phase

| Exigence | Raison |
| --- | --- |
| H-07 (P2), H-08 (P3) | Correspondance avec le plan comptable et format d'import du logiciel du cabinet : « si demandé », logiciel inconnu (Q1). Les colonnes restent prêtes à recevoir un code comptable |
| E21 | Exports quotidiens automatiques : **reportés** (décision du 18/11/2026, Q80) ; exports manuels par période |
| E26, E27 | Clôture mensuelle exigée par le référentiel : **phase 9** (décision du 18/11/2026). La clôture d'une période exportée (H-06) est faite ici |
| Répartition des charges annuelles (Q58) | Assurance et vignette réparties sur leur période de couverture : calcul des **statistiques** (phase 9). En phase 8, chaque dépense a un seul mois d'imputation (RG-17) |
| Seuils I-10, I-16 (Q62) | Alertes de réparations sur 12 mois et de renouvellement : phase 9 ; le pied du tableau G-08 n'affiche l'alerte que si le seuil est saisi |
| Rapprochement bancaire, comptabilité générale | Hors périmètre (cahier §2) |

## 2. Décisions proposées (à valider)

| N° | Décision proposée | Raison |
| --- | --- | --- |
| **D67** | **Source unique des charges d'un véhicule** : la table `expenses`, plus les échéances de financement (déjà en place, scénario 15). Une intervention terminée crée **une** dépense, liée à l'intervention (clé unique). Le montant d'un document du véhicule (assurance, vignette, contrôle technique) reste informatif : l'action « Enregistrer la dépense » du document crée une dépense pré-remplie, liée au document (clé unique). Les rapports ne lisent que `expenses` et les échéances | RG-17 : une charge comptée une seule fois ; pas de double saisie entre la fiche du véhicule et les dépenses |
| **D68** | **TVA des dépenses (E18)** : transcription de la pièce du fournisseur, sans règle fiscale propre à Aviator. Saisie du HT et du taux figurant sur la pièce (nombre libre de 0 à 100 %) ; TVA calculée et arrondie à 3 décimales, modifiable pour coller à la pièce ; TTC = HT + TVA, contrôlé. Pièce à plusieurs taux : une dépense par taux, même n° de pièce (le contrôle des doublons inclut le taux). Les statistiques utilisent le HT (Q57, par défaut) | Le référentiel (§9.4) demande HT, taux, TVA, TTC ; aucun taux d'achat n'est fixé par le référentiel : on recopie la pièce, on n'invente rien |
| **D69** | **Statuts et occupations** : intervention **démarrée** → « En maintenance » et occupation du début à la fin prévue (prolongeable, motif) ; **terminée** → « Disponible » et occupation libérée. Sinistre **déclaré** sur un véhicule non loué → « Indisponible » ; sur un véhicule loué → le statut ne change qu'au retour du contrat. Réservations touchées : listées, avec la réaffectation proposée par `AvailabilityQuery` ; aucune réaffectation automatique. `EndMaintenance` (D47) reste pour les véhicules mis en maintenance hors ordre | G-03, cahier §5.1 ; machine à états inchangée |
| **D70** | **Droits** : utilisateur d'agence : créer, démarrer et suivre une intervention et déclarer un sinistre **pour les véhicules de son agence** (fiche UI) ; ni montant, ni fin d'intervention, ni dépense, ni export. Admin du siège et super admin : tout le module G et le module H (cahier §3.1, « Exports : oui, oui, non »). Clôture de période : admin et super admin ; réouverture : super admin seul | Fiche UI 16 ; cahier §3.1 ; le montant engage la dépense |
| **D71** | **Journaux** (référentiel §9) : **ventes** = factures, **une ligne par facture et par code fiscal et taux** (Q82 par défaut), plus une ligne « Timbre fiscal » par facture qui en porte un ; « Net à payer » de la facture porté sur chaque ligne, pour contrôle. **Avoirs** dans leur propre journal (§9.5), jamais en double dans les ventes. **Encaissements** : une ligne par imputation, plus une ligne pour la part non imputée (E17). **Cautions** : une ligne par opération (réception, restitution, retenue) ; jamais dans les ventes (F-07). **Dépenses** : une ligne par dépense. Client : code interne, nom et matricule fiscal seulement (D13) | Référentiel §9 ; H-01 demande « factures et avoirs » : le journal des avoirs les couvre sans risque de double import (Q100) |
| **D72** | **Formats** : XLSX et CSV UTF-8 avec BOM ; par défaut séparateur `;`, dates `JJ/MM/AAAA`, montants à 3 décimales avec la **virgule** ; réglages `exports.csv_separator`, `exports.date_format`, `exports.decimal_separator` (super admin). Devise toujours `TND` (D26). Nom de fichier : `aviator_ventes_2026-11_djerba_v1` (journal, mois, agence ou « consolide », version) | Q82 par défaut ; changement sans code à la réponse du cabinet |
| **D73** | **Périodes** : mois civil, à l'heure de Tunis. États `open` → `exported` (au moins un journal généré) → `closed`. **Contrôles avant clôture** : factures en brouillon datées du mois, caisses non clôturées, trou de numérotation des factures et des avoirs, dépense sans mois ; tout contrôle en défaut **bloque** la clôture. Clôture : case de confirmation, journalisée ; elle fige les journaux générés à cet instant (version de référence). **Effet** (RG-12, H-06) : refus de toute création ou modification datée du mois clos, pour les factures (date d'émission), avoirs, encaissements, mouvements de caution **et dépenses** (mois d'imputation). Réouverture : super admin, motif obligatoire, journalisée ; nouvelle version des journaux à la clôture suivante (Q83 par défaut) | RG-12 ne cite que factures, avoirs et encaissements : cautions et dépenses ajoutées pour que les journaux d'une période close restent rejouables à l'identique (E20) |
| **D74** | **Identifiants stables (E20)** : chaque ligne porte un identifiant tiré de l'opération, jamais de l'ordre : `F-<id facture>-<code>-<taux>`, `F-<id>-TIMBRE`, `AV-<id avoir>-<code>-<taux>`, `E-<id encaissement>-<id imputation>` ou `E-<id>-NI`, `C-<id mouvement>`, `D-<id dépense>`. Lignes triées par date puis identifiant. Même période, même agence, mêmes données → **même fichier, même SHA-256** (test). Chaque génération est conservée (`export_files`, disque privé) avec son empreinte et son auteur | Référentiel §9.6 ; exports rejouables |
| **D75** | **Portée** : journaux d'une agence ou consolidés (les 4 agences), au choix ; page et fichiers réservés à l'admin et au super admin ; téléchargement par une route signée, journalisé ; aucune coordonnée client (D13) | Cahier §3.1 ; RG-14 |
| **D76** | **Sinistre et facturation** : le sinistre suit la déclaration à l'assureur (montants estimé et indemnisé). La facturation au client (franchise, dégâts) reste dans la facturation de la phase 6 (facture complémentaire, retenue sur caution, codes fiscaux CONDITIONAL avec justificatif) ; le sinistre n'en calcule aucune. Le coût non couvert est saisi en dépense de nature « Sinistre non couvert » | Aucune règle fiscale nouvelle ; G-06 |
| **D77** | **Entretiens préventifs (G-01)** : plan par véhicule (libellé, intervalle en km et/ou en mois, dernier entretien) ; échéance = dernier entretien + intervalle, la plus proche des deux ; « en retard » dès l'échéance dépassée (affichage, tuile, alerte `maintenance_due`). L'alerte « bientôt dû » attend ses seuils (Q62 : vides par défaut, désactivée). Le plan est mis à jour à la fin de l'intervention préventive liée | G-01 ; Q62 par défaut |

## 3. Modèle de données

Tables prévues par `docs/modele_donnees.md` pour la phase 8, avec les ajouts signalés :

| Table | Contenu |
| --- | --- |
| `maintenance_plans` | `vehicle_id`, `label`, `interval_km` N, `interval_months` N, `last_done_on` N, `last_done_mileage` N, `active` |
| `maintenance_orders` | `number` U **[ajout]** (`OR-`), `vehicle_id`, `agency_id`, `type` (`preventive`, `repair`, `inspection`), `supplier_id` N, `maintenance_plan_id` N **[ajout]**, `contract_id` N **[ajout]** (restitution), `planned_start_at`, `planned_end_at`, `started_at` N, `ended_at` N, `amount_kind` (`quote`, `invoice`) **[ajout]**, `amount` N, `charge_month` N **[ajout]**, `file_path` N **[ajout]**, `status` (`planned`, `in_progress`, `done`, `cancelled`), `description`, `created_by` |
| `incidents` | `number` U **[ajout]** (`SN-`), `vehicle_id`, `agency_id` **[ajout]**, `contract_id` N, `damage_file_id` N **[ajout]**, `occurred_at`, `location` **[ajout]**, `description`, `third_party` N, `insurer_supplier_id` N, `report_reference` N, `report_file_path` N **[ajout]**, `estimated_amount` N, `indemnified_amount` N, `status` (`open`, `assessed`, `indemnified`, `closed`), `created_by` |
| `vehicle_unavailabilities` | `vehicle_id`, `reason`, `starts_at`, `ends_at` N, `notes`, `source_type`/`source_id` N ; crée un `vehicle_block` |
| `expenses` | `vehicle_id` N **[écart : N pour les frais d'agence]**, `agency_id`, `supplier_id` N, `nature`, `document_number`, `spent_on`, `amount_excl_tax`, `tax_rate`, `tax_amount`, `amount_incl_tax` **[ajout E18]**, `payment_method_id` N **[ajout E18]**, `charge_month` NN, `file_path` N, `maintenance_order_id` N U, `vehicle_document_id` N U **[ajout D67]**, `created_by` ; index (`vehicle_id`, `charge_month`), (`supplier_id`, `document_number`) |
| `export_periods` | `month` U, `status`, `closed_at` N, `closed_by` N, `reopened_at` N, `reopened_by` N, `reopen_reason` N **[ajout Q83]** |
| `export_files` | `export_period_id`, `journal`, `agency_id` N (N = consolidé) **[ajout]**, `format`, `version` **[ajout]**, `path` (privé), `sha256`, `rows_count` **[ajout]**, `is_closing_reference` **[ajout]**, `generated_by`, `generated_at` |

Montants en `DECIMAL(15,3)`, calculs avec `brick/math`. Aucune suppression : annulation avec motif pour les interventions et les dépenses (une dépense d'une période close ne s'annule pas).

## 4. Lots

| Lot | Contenu | Tests principaux | Charge |
| --- | --- | --- | --- |
| **L1. Données, droits, navigation** | Migrations du §3 ; énumérations (`label()`, `glyph()`, `tone()`) ; policies et permissions (D70) ; entrées « Maintenance et sinistres », « Dépenses et fournisseurs », « Exports comptables » de `MainNavigation` | Policies par profil ; entrées absentes et protégées | 1,5 j |
| **L2. Interventions** | `App\Domain\Maintenance` : créer, démarrer, prolonger, terminer, annuler (D69) ; occupation et statut ; réservations touchées et proposition de réaffectation ; dépense créée à la fin ; création depuis la restitution ; écran BO-Intervention | **G-03** : véhicule non réservable pendant l'intervention (disponibilité réelle) ; fin → disponible ; une seule dépense ; agence limitée à ses véhicules ; montant refusé à l'agence | 2,5 j |
| **L3. Entretiens préventifs** | Plans par véhicule ; échéance km et date (D77) ; « en retard » ; intervention depuis l'échéance ; alerte `maintenance_due` | Échéances sur un jeu connu (km, date, les deux) ; plan mis à jour à la fin ; alerte sans donnée sensible | 1,5 j |
| **L4. Sinistres et immobilisations** | BO-Sinistre ; statuts ; véhicule indisponible (D69, cas du véhicule loué) ; immobilisations et leurs jours (G-07) | Déclaration par l'agence sur son véhicule, refus sur un autre ; véhicule loué inchangé jusqu'au retour ; jours d'immobilisation | 1,5 j |
| **L5. Page Maintenance et sinistres** | BO-Maintenance : tuiles, véhicules immobilisés, entretiens planifiés, interventions et sinistres avec pastilles ; portée par agence | Rendu comparé à la capture ; portée de l'agence | 1 j |
| **L6. Dépenses et fournisseurs** | `RecordExpense` (D67, D68, RG-17) ; doublons ; annulation motivée ; dépense depuis un document du véhicule ; BO-Depenses et fiche fournisseur | TVA et TTC (arrondi, contrôle) ; doublon refusé ; un seul mois ; pas de double comptage document + dépense | 2 j |
| **L7. Rapports de coûts** | G-08 : coût total par véhicule (financements compris, une seule fois), dépenses par période et par nature ; export Excel | Totaux sur un jeu connu ; leasing compté une fois (rappel scénario 15) | 1,5 j |
| **L8. Journaux** | `App\Domain\AccountingExport` : cinq journaux (D71), formats (D72), identifiants (D74), portée (D75) ; fichiers en versions | Colonnes du référentiel ; une ligne par taux ; timbre ; imputations et part non imputée ; cautions hors ventes ; **même SHA-256 à la régénération** ; aucune coordonnée client | 3 j |
| **L9. Périodes et clôture** | `export_periods` ; contrôles avant clôture ; clôture et réouverture (D73) ; `ClosedPeriodGuard` rempli et appelé aussi par les cautions et les dépenses | **Scénario 8, 2ᵉ moitié** : création et modification refusées dans un mois clos (modèle, action, requête falsifiée) ; contrôle en défaut bloquant ; réouverture par le super admin seul | 2,5 j |
| **L10. Page Exports** | BO-Exports : contrôles avec action directe, aperçu du journal, téléchargements, clôture, historique ; mention « Format provisoire » tant que Q1 n'est pas répondue (réglage) | Rendu comparé à la capture ; téléchargement signé et journalisé ; refus pour l'agence | 1,5 j |
| **L11. Scénario 9, droits, mois de test** | **Scénario 9** : un mois complet (factures, avoirs partiels, encaissements multiples, acompte, cautions, dépenses) ; totaux des journaux = totaux des documents ; matrice des droits de la phase ; jeu de journaux d'un mois à transmettre au cabinet | Scénario 9 ; matrice par profil | 1,5 j |
| **L12. Revue, rapport** | Revue de la branche ; parcours au navigateur ; rapport `docs/rapports/phase_8.md` | `composer check` | 1,25 j |
| **Total** | | | **21,25 j** |

## 5. Risques

| Risque | Effet | Parade |
| --- | --- | --- |
| Format non confirmé par le cabinet (Q1, Q82) | Acceptation de la phase reportée ; reprise des colonnes | Valeurs par défaut réglables (D72) ; mois de test transmis au lot L11 ; ordre et colonnes isolés dans une classe par journal |
| Clôture trop stricte (cautions, dépenses) | Correction impossible d'une erreur découverte tard | Réouverture motivée par le super admin (Q83) ; correction par avoir dans la période ouverte |
| Régénération différente après clôture | Doublons chez le cabinet | Données figées par la clôture ; test d'empreinte identique ; version de référence conservée |
| Double comptage des charges (document, intervention, dépense) | Coûts et rentabilité faux (phase 9) | Source unique (D67), clés uniques en base |
| Fichiers lourds sur l'hébergement mutualisé | Délai dépassé | Un mois × une agence : quelques centaines de lignes ; génération en flux (`openspout`, déjà présent) |

## 6. Questions nouvelles

| N° | Question | Destinataire | Valeur par défaut |
| --- | --- | --- | --- |
| **Q100** | H-01 demande « factures et avoirs » dans le journal des ventes ; le référentiel (§9.5) prévoit un journal des avoirs séparé. Le cabinet veut-il les avoirs **seulement** dans leur journal, ou **aussi** en négatif dans les ventes ? | Expert-comptable | Avoirs seulement dans leur journal (D71) |
| **Q101** | La clôture d'une période exportée doit-elle aussi bloquer les **mouvements de caution** et les **dépenses** du mois (RG-12 ne cite que factures, avoirs et encaissements) ? | Expert-comptable, direction | Oui (D73) |

Q1, Q57, Q58, Q62, Q80 à Q83 restent ouvertes et sont appliquées avec leur valeur par défaut.

## 7. À valider

1. Les lots L1 à L12 (21,25 j pour 22,75 j de budget, seuil 24 j).
2. Les décisions D67 à D77.
3. Les questions Q100 et Q101, et l'application par défaut de Q57, Q58, Q62, Q81, Q82, Q83.
4. Le mode d'acceptation du critère « exports acceptés par l'expert-comptable » : mois de test sur données de développement en phase 8, mois réel en recette.

## 8. Suivi de la charge

| Lot | Prévu (j) | Réel estimé (j) | Cumul (j) | Commentaire |
| --- | ---: | ---: | ---: | --- |
| Plan | — | 0,25 | 0,25 | Inclus dans L12 |
| L1. Données, droits, navigation | 1,5 | 1,25 | 1,5 | 4 migrations (7 tables), 10 énumérations, 7 modèles, 7 policies, 3 permissions (D70) ; 10 tests. **Écart** : les entrées du menu arrivent avec leur écran (L5, L6, L10), une entrée sans page n'ayant pas de sens (décision C24) |
| L2. Interventions (BO-Intervention) | 2,5 | 2,5 | 4,0 | Planification, démarrage, report, montant, fin avec dépense unique et justificatif obligatoire, annulation, ordre ouvert depuis un retour en réparation ; occupation prioritaire du planning (`BlockRegistry::occupyOverriding`), réservations touchées listées avec véhicules candidats, réaffectation manuelle (D69) ; fin de maintenance manuelle refusée tant qu'un ordre est en cours ; entrée « Maintenance et sinistres » du menu. 19 tests. **Avance sur L6** : `RecordExpense` (doublons, TVA recopiée, mois d'imputation) livré ici, l'écran des dépenses reste en L6 |
| L3. Entretiens préventifs | 1,5 | 1,5 | 5,5 | Plans par véhicule (onglet « Entretiens préventifs » de la fiche véhicule, écriture par maintenance.manage) ; échéance en km et/ou en date, écart, état ◆ Planifié / ▲ En retard (D77) ; « Planifier l’intervention » préremplit une intervention liée au plan, une seule ouverte par plan, type « Entretien » imposé ; le plan repart de l’intervention terminée ; alerte `maintenance_due` pour un entretien en retard seulement, une fois par échéance, aux destinataires de l’agence du véhicule (l’alerte « bientôt dû » attend Q62) ; 10 tests |
| L4. Sinistres et immobilisations | 1,5 | 1,75 | 7,25 | BO-Sinistre (déclaration, fiche, compléter, expertise, indemnisation, clôture ; constat sur le disque privé) ; véhicule non loué « Indisponible » jusqu’à l’expertise, loué : « Indisponible » au retour du contrat (D69, `RegisterReturn`) ; mise à l’écart manuelle et levée depuis la fiche véhicule ; réservations touchées avec réaffectation proposée (bloc partagé avec BO-Intervention) ; jours d’immobilisation par motif lus dans l’historique des statuts (Q102 ouverte, jour entamé par défaut) ; 8 tests. **Écart** : la mise à l’écart ne crée pas de `vehicle_block` (le statut « Indisponible » retire déjà le véhicule de toute disponibilité ; elle n’a pas de fin prévue). **Dépassement** de 0,25 j : partage du bloc des réservations touchées et branchement du retour de contrat |
| L5. Page « Maintenance et sinistres » | 1 | 1 | 8,25 | BO-Maintenance remplace la liste des interventions (Parc › Maintenance) : tuiles (immobilisés et jours cumulés du mois, entretiens en retard, entretiens sous 30 jours, sinistres ouverts), véhicules immobilisés avec retour prévu, entretiens planifiés avec barre de progression (rouge en retard, orange bientôt dû, vert sinon), interventions et sinistres filtrés par pastille (`?onglet=`), le tout lu par `MaintenanceOverview` dans la portée de l’utilisateur ; seuils « bientôt dû » de la maquette (30 jours ou 15 % de l’intervalle) dans `aviator.maintenance`, affichage seulement, `TODO(Q62)` ; 4 tests ; rendu vérifié à 1 440 et 390 px |
| L6. Dépenses et fournisseurs | 2 | 2 | 10,25 | `RecordExpense` complété : TTC de la pièce contrôlé (HT + TVA), justificatif rangé sous le dossier de la dépense, dépense depuis un document du véhicule (pré-remplie, une seule par document, D67) ; `CancelExpense` (motif obligatoire, jamais de suppression ; la dépense annulée ne compte plus) ; lecture par période (`ExpensePeriod`, `ExpenseLedger`, total HT, Q57) ; écran BO-Depenses (période mois, trimestre, année, agence, fournisseur, total, dépenses de la période, fournisseurs avec « + Fournisseur » et fiche en modale) ; action « Enregistrer la dépense » sur les documents du véhicule ; entrée « Dépenses et fournisseurs » du menu (SA, AS) ; 12 tests. **Écarts** : (1) la liste des dépenses de la période, absente de la maquette, est ajoutée pour l’annulation et le contrôle ; les synthèses par nature et par véhicule et « Exporter le rapport » arrivent en L7 ; (2) une dépense annulée garde son lien avec l’intervention ou le document (clé unique) : la saisie corrigée se fait depuis BO-Depenses ; (3) l’entrée « Fournisseurs » du Paramétrage est conservée ; (4) le refus d’annuler une dépense d’un mois clos arrive avec `ClosedPeriodGuard` (L9, `TODO(L9)`). Rendu non vérifié au navigateur : le compte de recette du siège exige la 2FA ; couvert par les tests Livewire |
| L7. Rapports de coûts | 1,5 | 1,5 | 11,75 | `CostReport` (G-08) sur la période de mois d’imputation, en HT (Q57) : par nature (loyers de leasing, intérêts de crédit, réparations, assurance, entretiens, sinistres non couverts, vignette-visite-autres) avec part en %, et par véhicule (leasing / crédit, entretiens, réparations dont sinistres non couverts, assurance, autres, jours d’immobilisation, total), trié du plus coûteux ; financements lus par `FinancingCharges::forMonths` (mêmes règles que le scénario 15 : leasing HT, crédit en intérêts, une fois au mois de l’échéance) ; dépenses annulées exclues ; frais d’agence sans véhicule comptés dans la nature et signalés à part ; filtres agence et fournisseur ; total de la barre de filtres = dépenses + financements ; « Exporter le rapport » : classeur Excel à trois feuilles (par nature, par véhicule, dépenses), siège seulement ; alerte I-10 (▲) seulement si `aviator.maintenance.repair_alert_threshold` est renseigné (vide par défaut, Q62, saisie au paramétrage en phase 9) ; 5 tests. **Écart** : la ligne « Mensualités de crédit » de la maquette devient « Intérêts de crédit » (Q59 : le capital n’est pas une charge, règle de la phase 4) |
| L8. Journaux comptables | 3 | 3 | 14,75 | Cinq journaux du référentiel v1.0 §9 (`App\Domain\AccountingExport`), colonnes et ordre du référentiel précédés d’un « Identifiant » stable (D74) : ventes (une ligne par facture, code fiscal et taux, plus une ligne « Timbre fiscal », net à payer sur chaque ligne, avoirs exclus, D71, Q100), avoirs (`AV-`, timbre remboursé sur sa ligne), encaissements (une ligne par imputation existante à la fin du mois, plus la part non imputée `E-<id>-NI`, devise TND, E17), cautions (réception `C-RECU-<id>`, restitution et retenue `C-<mouvement>`), dépenses (mois d’imputation, dépenses annulées exclues) ; client réduit à son code, son nom, son matricule fiscal et son type (aucune coordonnée) ; agence ou consolidé ; `GenerateJournal` (exports.accounting : admin et SA) : CSV UTF-8 avec BOM ou XLSX, réglages `exports.*` (séparateur `;`, dates `d/m/Y`, virgule décimale, Q82), fichier `aviator_ventes_2027-03_sfax_v1` sur le disque privé avec SHA-256, nombre de lignes et auteur ; même contenu → même fichier et même empreinte (XLSX normalisé : dates du classeur et de l’archive fixées au mois exporté), contenu changé → version suivante, l’ancienne conservée ; la période passe à « exportée » ; 8 tests. **Écarts** : (1) identifiant `C-RECU-<id>` ajouté à D74 pour la réception d’une caution, qui n’est pas un mouvement ; (2) montants écrits en texte dans le XLSX (jamais de flottant) ; (3) Q103 ouverte : facture annulée listée avec ses montants et le statut « Annulée » (`aviator.exports.cancelled_invoice_amounts`) |
| L9. Périodes et clôture | 2,5 | 2,5 | 17,25 | `ClosedPeriodGuard` rempli : une période close (mois civil, heure de Tunis) refuse factures, avoirs, encaissements (création et annulation), cautions (réception, restitution, retenue) et dépenses (saisie et annulation sur le mois d’imputation, Q101 par défaut) ; filet de sécurité sur les modèles (encaissement, caution, mouvement de caution, dépense, y compris une dépense sortie d’un mois clos) ; refus affiché en notification dans BO-Depenses. `ClosingChecks` (D73) : brouillons créés dans le mois, caisses du mois non clôturées, trou de numérotation des factures et des avoirs (par compteur, jusqu’à la fin du mois), dépense sans mois d’imputation ; pièces citées pour l’action directe de BO-Exports (L10). `ClosePeriod` (admin et SA) : mois terminé, au moins un journal généré, confirmation, contrôles réussis ; la dernière version de chaque journal, agence et format devient la version de référence. `ReopenPeriod` (SA seul, motif de 10 caractères au moins, journalisée) : période de nouveau « exportée », nouvelle référence à la clôture suivante (Q83 par défaut). Correction ordinaire : avoir dans la période ouverte ; 6 tests (scénario 8, 2ᵉ moitié). **Écarts** : (1) un mois ne se clôture qu’une fois terminé (à partir du 1er du mois suivant), pour ne pas bloquer les écritures du jour ; (2) une régénération après clôture rend le même fichier (données figées) ; si un réglage d’export change, elle crée une version qui n’est pas la référence |

## Annexe — Éléments reportés de la demande d'évolution du cabinet (18/11/2026)

Source : `docs/analyse_ecarts_cabinet.md`, validée le 18/11/2026 avec décisions provisoires.

| Élément (analyse) | Charge (j) | Lot de la phase 8 |
| --- | ---: | --- |
| E16. Colonnes des journaux des ventes et des cautions | 0,5 | L8 |
| E17. Encaissements : une ligne par imputation, plus la part non imputée | 0,25 | L8 |
| E18. TVA des dépenses | 1 | L6 |
| E20. Identifiants stables, exports rejouables, versions | 1 | L8, L9 |
| **Total** | **2,75** | |

Dinar uniquement (D26) : colonne « Devise » du journal des encaissements toujours à `TND`. Clôture mensuelle (E26, E27) : phase 9. Exports quotidiens automatiques (E21) : reportés.
