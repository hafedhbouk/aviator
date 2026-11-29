# Rapport de fin de phase 6 — Facturation, encaissements, cautions

| Élément | Valeur |
| --- | --- |
| Phase | 6. Facturation, encaissements, cautions (lot 1) |
| Branche | `phase/06-facturation-cautions`, créée le 27/11/2026 depuis `main` (`7262eeb`, fusion de la pull request n° 7) |
| Dates | 27/11/2026 au 29/11/2026 |
| Statut proposé | **Validée avec réserves** : réserves héritées (recette, paramétrage, atelier, tablette) et pièces fiscales attendues (§7, §9) |
| Critère d'acceptation (plan, en-tête) | Scénarios **5**, **6**, **7** : **atteints** ; scénario **8** : **première moitié atteinte** (facture validée non modifiable), seconde moitié (période clôturée) en phase 8 comme décidé (D53) ; tests de référence du référentiel (annexe B du plan) : **atteints** ; règles fiscales validées appliquées : **oui**, et rien d'autre (§4) |
| Valideur | Responsable technique ; expert-comptable pour les points du §7 |
| Plan | `docs/plans/phase_6.md` (validé le 27/11/2026 ; suivi de la charge au §7) |

**En bref** :
- **Livré et testé** :
  - numérotation par série (D27) ;
  - factures et avoirs : brouillon depuis le contrat, validation avec garde-fou fiscal, émission et PDF figé, annulation, avoirs plafonnés ;
  - facture complémentaire, encaissements et acomptes, impayés, relances, journal de caisse, cautions avec retenue approuvée ;
  - conditions de départ et de clôture du contrat ;
  - structure de la facturation électronique ;
  - écrans, y compris le retour au comptoir ou sur tablette.
- **Tests** : 1 248 tests, dont 1 246 réussis et 2 ignorés (les mêmes que depuis la phase 2), soit 188 de plus qu'à la fin de la phase 5. `composer check` est vert sur le poste et la CI est verte.
- **Sept défauts trouvés et corrigés pendant la phase** (§4), dont trois failles de concurrence révélées par les tests sur processus distincts.
- **Charge** : 28,5 j estimés pour un budget de 37 j (seuil d'alerte 37,2 j).
- **Trois nouvelles questions pour le cabinet** : Q95 à Q97 (§7).
- **Revue de la branche** : aucun défaut bloquant (§10).

---

## 1. Exigences traitées

| Lot | Exigences | Statut | Où |
| --- | --- | --- | --- |
| L1. Numérotation | **D27-1 à D27-3**, RG-07, N4 | **Fait** | `app/Support/Sequences/`, `app/Domain/Billing/Numbering/`, commande `aviator:numbering` |
| L2. Factures (modèle) | **RG-06**, E11, D26, D56, D59 | **Fait** | `app/Models/Invoice.php`, `InvoiceLine.php`, `InvoiceTax.php`, `app/Support/Billing/` |
| L3. Brouillon depuis le contrat | **E-01**, **E-02**, **RG-05**, Q50, D52, D54 | **Fait** | `app/Domain/Billing/ContractBilling/`, `Actions/DraftContractInvoice.php`, `EditInvoiceDraft.php` |
| L4. Validation et émission | **E-03**, **RG-07**, E6, N2, N3, N5, D53, D55, référentiel §3 et §5 | **Fait** | `Actions/ValidateInvoice.php`, `IssueInvoice.php`, `ManageLineJustifications.php`, `ClosedPeriodGuard.php` |
| L5. Facture complémentaire et annulation | **E-05**, Q79, Q87 c | **Fait** | `Actions/DraftSupplementaryInvoice.php`, `CancelInvoice.php` |
| L6. Avoirs | **E-04**, **D27-4**, E19, N14, référentiel §6 | **Fait** | `Actions/CreateCreditNote.php`, `SettleCreditNote.php`, `InvoiceTaxWriter.php` |
| L7. Encaissements | **E-06**, **E-07**, E17, Q81, D37, D57, RG-11 | **Fait** | `app/Domain/Billing/Payments/`, `InvoiceBalance.php` |
| L8. Journal de caisse | **E-09** (P2), Q55 | **Fait** | `app/Domain/Billing/Cash/CashRegister.php` |
| L9. Relances | **E-08** (P2), Q53 | **Fait** | `Payments/RecordReminder.php` |
| L10. Cautions | **F-01 à F-08**, **RG-08**, Q51, Q52, Q54, Q56, D46, D58, E23 | **Fait** | `app/Domain/Billing/Deposits/` |
| L11. Conditions du contrat | D49, D58 | **Fait** | `app/Domain/Rental/Actions/StartRental.php`, `ContractClosingConditions.php` |
| L12. Facturation électronique | **E13**, référentiel §7.4 | **Fait** (structure seulement) | `app/Domain/Billing/ElectronicInvoicing/` |
| L13. PDF | **E-10**, E8, E6, F-03, Q56 | **Fait** | `app/Domain/Billing/Documents/`, `resources/views/pdf/` |
| L14. Écrans | Modules E et F, parcours P4 étapes 5 à 8 | **Fait**, vérifié dans le navigateur | `app/Filament/Resources/{Invoices,Payments,CashSessions,Deposits}/`, `Contracts/ContractBillingActions.php` |
| L15. Droits | **RG-13**, **scénario 12** par type de document | **Fait** | `tests/Feature/Rights/Phase6AccessMatrixTest.php`, `tests/Arch/BillingWritesTest.php` |

**Hors phase, comme prévu** :
- exports comptables et clôture des périodes exportées (phase 8) ;
- écran de réglage de la numérotation (phase 9 ; commande Artisan en attendant) ;
- connecteur TEIF / TTN (avenant séparé, Q16, Q84) ;
- notifications push (phase 9).

## 2. Fichiers créés ou modifiés

160 fichiers depuis `7262eeb` (environ 14 600 lignes ajoutées), en 19 commits.

| Domaine | Principaux fichiers |
| --- | --- |
| Domaine | `app/Domain/Billing/` : numérotation, découpage du contrat, brouillon, validation, émission, annulation, avoirs et leurs règlements, encaissements, caisse, relances, cautions, facturation électronique, documents ; conditions de clôture et de départ dans `app/Domain/Rental/` ; `TaxCalculator::fromBases()` |
| Modèles | `SequenceSeries`, `SequenceSeriesChange`, `Invoice`, `InvoiceLine`, `InvoiceTax`, `InvoiceLineJustification`, `CreditNoteSettlement`, `Payment`, `PaymentAllocation`, `PaymentReminder`, `CashSession`, `Deposit`, `DepositMovement`, `ElectronicInvoiceSubmission` ; verrous et ajout seul tenus par les modèles et par le constructeur de requêtes (`InvoiceBuilder`, `InvoiceChildBuilder`) |
| Interface | Groupe « Facturation » (factures et avoirs, encaissements, journal de caisse, cautions) ; fiche du contrat (facturer, caution, synthèse) ; acompte sur la réservation ; PDF servis par `BillingDocumentController` après la policy |
| Base | 10 migrations et 1 migration de réglages (`billing.long_rental_period_days`) |
| Commande | `aviator:numbering` (format des séries, refusée en production sans `--force`) |
| Documentation | Plan (suivi de la charge), `docs/decisions.md` (D52 à D59), `docs/questions_ouvertes.md` (Q95 à Q97), `docs/modele_donnees.md` (réalisé en phase 6), `docs/projet.md` |

## 3. Tests

| Commande | Résultat |
| --- | --- |
| `composer check` sur le poste, dernier lancement avant ce rapport | Pint passé ; Larastan 0 erreur ; Pest **1 248 tests, 1 246 réussis, 2 ignorés** (4 994 assertions) ; `composer audit` sans avis ; `npm run build` OK |
| CI GitHub (`composer check`, MariaDB 10.11) | **Verte** sur chaque envoi de la phase, sauf celui du lot L9 : défaut de deux tests anciens, corrigé (§4, défaut 6) |

**Tests ignorés sur le poste** : les 2 mêmes que depuis la phase 2 (`tests/Feature/Release/ReleaseScriptsTest.php`), exécutés en CI.

Critère d'acceptation et règles clés :

| Exigence | Test | Fichier |
| --- | --- | --- |
| **Scénario 5** : facture réglée en deux paiements partiels | 137,850 : 50,000 en espèces puis 87,850 par chèque ; non payée → partiellement payée → payée ; 0,001 de plus refusé | `tests/Feature/Billing/PaymentTest.php` |
| **Scénario 6** : caution partiellement restituée après retenue approuvée | Caution 500,000 ; retenue de 120,000 approuvée par le super admin, qui règle la facture de frais ; restitution des 380,000 restants avec reçu `CAU-` ; double restitution refusée | `tests/Feature/Billing/DepositTest.php` |
| **Scénario 7** : avoir partiel, numérotation sans trou | Avoirs AV-000001 puis AV-000002 ; compteur des factures inchangé | `tests/Feature/Billing/CreditNoteTest.php` |
| **Scénario 8**, première moitié | Facture validée non modifiable par le modèle, par une requête en masse, par l'interface et par une action Livewire falsifiée ; jamais supprimée | `InvoiceModelTest.php`, `Phase6AccessMatrixTest.php` |
| **Scénario 12** par type de document | Facture, avoir, encaissement, caisse, caution : policy, 16 actions du domaine, pages et actions Livewire directes | `tests/Feature/Rights/Phase6AccessMatrixTest.php` |
| Annexe B : exemple chiffré §5 | 115,000 HT, TVA 21,850, TTC 136,850, timbre 1,000, net 137,850, identiques en base et dans le PDF ; à l'écran, mêmes montants que la facture enregistrée sur le parcours du retour (net 477,000) | `InvoiceValidationTest.php`, `BillingScreensTest.php`, `BillingDocumentsTest.php` |
| Annexe B : libellé « assurance » | Jamais exonéré d'office ; code obligatoire ; `INSURANCE_PREMIUM` sans justificatif refusé | `InvoiceValidationTest.php` |
| Annexe B : hors champ sans justificatif | `LATE_RETURN_PENALTY`, `VEHICLE_DAMAGE_COMPENSATION`, `INSURANCE_EXCESS_COMPENSATION` refusés sans justificatif, acceptés hors TVA avec un dossier de dommage complet | `InvoiceValidationTest.php` |
| Annexe B : timbre d'une facture impayée | Timbre maintenu ; exonération jamais automatique ; règle PENDING_DOCUMENTATION refusée | `InvoiceValidationTest.php` |
| Annexe B : avoirs plafonnés | 50,000 puis 87,850 acceptés, 0,001 refusé ; deux avoirs simultanés : un seul passe (deux processus) | `CreditNoteTest.php`, `Concurrency/CreditNoteConcurrencyTest.php` |
| Annexe B : D27 (année, verrous, commande, séries indépendantes) | Passage d'année, format avec l'année et remise à zéro verrouillés, commande journalisée, refusée en production sans `--force` | `NumberingSeriesTest.php`, `NumberingCommandTest.php` |
| Annexe B : dinar seul (D26) | EUR refusé sur facture, encaissement et caution ; rien d'enregistré | `InvoiceModelTest.php`, `PaymentTest.php` |
| RG-05 sous concurrence | Deux brouillons simultanés du même contrat : un seul | `Concurrency/InvoiceDraftConcurrencyTest.php` |
| RG-07 sous concurrence | Trois validations simultanées : AVI-000001 à 000003, sans doublon ni trou | `Concurrency/InvoiceValidationConcurrencyTest.php` |
| Imputations sous concurrence (D57) | Deux encaissements simultanés sur le même reste dû : un seul passe | `Concurrency/PaymentAllocationConcurrencyTest.php` |
| RG-08 sous concurrence | Deux restitutions simultanées dépassant la caution : une seule | `Concurrency/DepositConcurrencyTest.php` |
| Architecture | Documents de facturation écrits seulement depuis `App\Domain` ; aucun `float` | `tests/Arch/BillingWritesTest.php`, `NoFloatAmountsTest.php` |

**Vérification dans le navigateur** (poste, base de développement, compte d'agence, largeur de tablette), sur un contrat restitué avec un frais de retard :
- facture établie depuis la fiche du contrat, puis code fiscal choisi pour le frais ;
- validation (AVI-000001 : HT 400,000, TVA 76,000, timbre 1,000, net 477,000), puis émission ;
- encaissement en espèces (facture « Payée »), PDF téléchargé (200, vrai PDF), puis clôture du contrat ;
- listes des factures, encaissements, caisses et cautions affichées.

Aucune erreur de console ni requête en échec.

**Non vérifié** :
- une vraie tablette ;
- le PDF de facture lu à l'œil (seul son contenu HTML est testé, et l'en-tête `%PDF` du fichier) ;
- la retenue sur caution dans le navigateur (couverte par les tests d'écran et du domaine).

## 4. Défauts trouvés pendant la phase et corrigés

| Défaut | Comment il a été trouvé | Correction |
| --- | --- | --- |
| 1. Interblocage MariaDB (1213) à la création simultanée des compteurs (lot L1) | Test sur trois processus, au contrôle du lot L3 | Création des compteurs (INSERT IGNORE idempotent) reprise jusqu'à cinq fois ; deux tests de la reprise |
| 2. Attente de son propre verrou (1205) : un compteur créé après l'instantané de la transaction était recréé (lot L1) | Tests du lot L5 (deux numéros dans la même transaction) | Existence lue aussi par la connexion en validation automatique ; test qui échoue sans le correctif |
| 3. Interblocage (1213) entre deux validations simultanées : DELETE des taxes d'un brouillon qui n'en a pas (verrou d'intervalle) (lot L4) | Test sur trois processus | DELETE seulement s'il existe des taxes ; 10 lancements sans échec |
| 4. **Imputations simultanées au-delà du reste dû** : la somme lue dans l'instantané de la transaction ignorait l'imputation concurrente (lot L7) | Test sur deux processus : 4 échecs sur 5 | Cumuls tenus sur les lignes verrouillées (`paid_amount`, `settled_amount`, `allocated_amount`) ; 5 sur 5 puis toutes les exécutions suivantes |
| 5. Fiche de facture restée sur l'état d'avant l'action (lot L14) | Test d'écran puis navigateur | Relecture de la même instance ; test du parcours complet |
| 6. CI rouge sur l'envoi du lot L9 : deux tests de concurrence des phases 3 et 4 comparaient l'heure de fin du concurrent à une heure prise **après** le COMMIT | Signalé par Hafedh | Borne prise avant le COMMIT, comme dans le test de numérotation ; défaut du test, pas de l'application |
| 7. Libellés des listes de la fiche en anglais pour les lecteurs d'écran (lot L14) | Navigateur | Libellés en français |

## 5. Écarts au plan et décisions

| Sujet | Écart ou décision | Statut |
| --- | --- | --- |
| D52 à D59 | Appliquées comme validées le 27/11/2026 ; reportées dans `docs/decisions.md` | Validées |
| Verrou de la facture validée « en base » | Sans déclencheur MariaDB (exclus par `docs/architecture.md`) : verrou par le modèle et par le constructeur de requêtes (modifications et suppressions en masse refusées) ; SQL direct déjà interdit dans `app/` | Fait autrement, à valider |
| PENDING_DOCUMENTATION | Refusée **partout**, pas seulement en production (comportement de `TaxRuleResolver` depuis la phase 3) | Plus strict que le plan |
| Justificatif d'une ligne taxable à règle CONDITIONAL | Exigé (lecture littérale de N5) | À confirmer : **Q96** |
| Timbre d'un avoir | Aucun sur un avoir partiel ; l'avoir qui solde la facture reprend son timbre (cohérent avec l'annexe B) | À confirmer : **Q97** |
| Remise du contrat et location longue | Remise répartie au prorata des lignes ; période : jours exacts du devis pour la location, prorata des jours pour le reste ; période intermédiaire facturable dès le départ | À confirmer : **Q95** |
| Factures complémentaires | Série `AVI-`, sans série propre (format réglable par la commande sur la série des factures) | Conforme à Q87 c (valeur par défaut) |
| Encaissement « retenue sur caution » | Mode système **inactif**, jamais proposé à la saisie ; encaissement d'une retenue non annulable comme un encaissement ordinaire | Choix d'implémentation |
| Espèces d'une caisse clôturée | Encaissement plus annulable : son montant attendu est figé | Choix d'implémentation, correction par l'admin sans écran pour l'instant |
| Reçu d'encaissement | Sans numéro (le modèle de données n'en prévoit pas) ; référence interne | À confirmer si le cabinet demande une numérotation |

## 6. Charge consommée

Budget 37 j, seuil d'alerte 37,2 j. Détail au plan §7.

| Lot | Prévu (j) | Estimé (j) |
| --- | ---: | ---: |
| L0. Plan | 0,5 | 0,5 |
| L1. Numérotation (D27) | 1 | 1 |
| L2. Factures (modèle) | 2,5 | 2 |
| L3. Brouillon depuis le contrat | 3 | 2,5 |
| L4. Validation et émission | 3 | 3 |
| L5. Facture complémentaire et annulation | 1 | 1 |
| L6. Avoirs | 2,5 | 2,5 |
| L7. Encaissements | 3,5 | 3,5 |
| L8. Journal de caisse | 2 | 1,5 |
| L9. Relances | 0,5 | 0,5 |
| L10. Cautions | 4 | 3,5 |
| L11. Conditions du contrat | 0,5 | 0,5 |
| L12. Facturation électronique | 0,75 | 0,5 |
| L13. PDF | 1,5 | 1 |
| L14. Écrans | 3 | 2,5 |
| L15. Droits et tests transverses | 1,25 | 1 |
| L16. Rapport et revue | 1,5 | 1,5 |
| **Total** | **32** | **28,5** |

Ce sont des estimations du temps passé, pas un relevé horaire. Les correctifs de concurrence (§4) sont compris dans leurs lots.

## 7. Risques nouveaux

| Risque | Parade |
| --- | --- |
| **Mentions légales des factures vides** : aucune facture ne peut être validée en production tant qu'elles le sont (garde-fou E6) | Saisie par le super admin quand le cabinet les aura fournies (D28) |
| **Pièces fiscales manquantes** : toutes les exonérations du timbre et plusieurs points de la §14 sont PENDING_DOCUMENTATION | Refus explicite ; codes taxables proposés à la place quand la nature le permet ; liste au §8 |
| Q96 appliquée strictement : une ligne de réparation ou de protection commerciale exige un justificatif | Le devis ou la facture de réparation sert de justificatif ; réponse du cabinet attendue |
| PDF de la facture généré dans la transaction de l'émission | Rapide sur le poste (environ 27 Ko) ; à remesurer en recette avec la limite de mémoire d'Oxahost |
| Tests plus lents sur le poste (9 à 18 minutes selon les passages) | La CI reste entre 3 et 6 minutes |
| Données de test dans la base de développement : compte `qa.facturation@aviator.test`, contrat `CTR-2026-09001`, facture AVI-000001 et son encaissement | Base de développement seulement ; réinitialisable par `migrate:fresh --seed` |

## 8. Questions pour la direction et l'expert-comptable

| Question | Pour | Objet |
| --- | --- | --- |
| **Q95** (nouvelle) | Expert-comptable, direction | Remise répartie entre les lignes ; facturation par période d'une location longue ; période intermédiaire facturable dès le départ |
| **Q96** (nouvelle) | Expert-comptable | Justificatif exigé ou non pour une ligne taxable à règle CONDITIONAL |
| **Q97** (nouvelle) | Expert-comptable | Timbre d'un avoir partiel et de l'avoir qui solde la facture |
| Q50 à Q56, Q79, Q81, Q87, Q89 | Direction, expert-comptable | Valeurs par défaut appliquées par le plan, toujours à confirmer |
| Q86 | Expert-comptable | Mode d'arrondi de la TVA (demi supérieur par défaut) |
| Q30 / D27 | Direction | Confirmation nominative du courriel du 18/11/2026 (avoirs dans une série distincte) |

**Pièces attendues** pour lever des PENDING_DOCUMENTATION (référentiel §14) :
- conditions des exonérations de timbre (article 118) ;
- contrats d'assurance ;
- clauses de retard et de franchise ;
- preuve du dépôt TTN.

## 9. Réserves

| Réserve | Origine | État |
| --- | --- | --- |
| Mentions légales des factures | Décision du 19/11/2026 (D28) | Bloque la validation des factures en production ; à saisir |
| Saisie sur une vraie tablette (retour : facture, encaissement, caution, clôture) | Phase 5, n° 1, étendue | Vérifiée en largeur de tablette dans le navigateur seulement |
| Atelier avec les agences | Phase 4, n° 1 | Non tenu |
| Remesure du planning en recette | Phase 4, n° 2 | Non faite |
| Installation de la recette | Phase 2, n° 1 | **Non levée**, prioritaire |
| Saisie du paramétrage en recette | Phase 3, n° 1 | Non levée |

Commandes de déploiement en recette, à exécuter par le responsable technique dans le terminal web de cPanel, après l'envoi d'une archive construite depuis cette branche (workflow « Release » ou `scripts/build-release.sh`). Les migrations de la phase 6 passent avec `install-release.sh`. Les données de référence n'ont pas changé ; le mode système « retenue sur caution » se crée à la première retenue.

```bash
cd ~/deploiement
tar -xzf aviator-<version>.tar.gz ./scripts/install-release.sh ./scripts/rollback-release.sh
bash scripts/install-release.sh recette ~/deploiement/aviator-<version>.tar.gz
php ~/apps/recette/current/artisan aviator:check-environment
php ~/apps/recette/current/artisan aviator:numbering invoice
```

La dernière commande affiche le réglage de la série des factures (`AVI-{SEQUENCE}`, 6 chiffres, sans remise à zéro) et ne change rien.

**À valider** :
1. Ce rapport, au statut proposé « Validée avec réserves ».
2. Les écarts du §5, en particulier le verrou sans déclencheur et l'application stricte de Q96.
3. La conclusion de la revue (§10).
4. La pull request `phase/06-facturation-cautions` vers `main`.
5. Les questions Q95 à Q97, à transmettre au cabinet avec les pièces attendues (§8).

## 10. Revue de la branche (29/11/2026)

Revue de `phase/06-facturation-cautions` (`7262eeb..HEAD`) par Claude Code, sur cinq axes.

| Axe | Constat | Preuve |
| --- | --- | --- |
| Sécurité | Toutes les écritures des documents de facturation passent par `app/Domain`. Aucun SQL brut, aucun `float`. Un seul `{!! !!}` dans les vues ajoutées, sur une valeur échappée par `e()` (mentions légales). Justificatifs et pièces : contrôlés sur leur contenu, empreinte SHA-256, servis seulement après la policy. Aucune donnée de carte (référence d'autorisation seulement, suite de chiffres refusée). PDF sans ressource distante | `BillingWritesTest`, `DatabaseAccessTest`, `NoFloatAmountsTest`, `DepositTest`, `BillingDocumentsTest` |
| Fiscalité | Seules les règles du référentiel validé s'appliquent, résolues par code exact, jamais par libellé. PENDING_DOCUMENTATION refusée partout ; CONDITIONAL avec justificatif ; garde-fou en production. Aucune règle inventée : les choix sans règle écrite sont des questions (Q95 à Q97) avec une valeur par défaut | `InvoiceValidationTest`, `docs/questions_ouvertes.md` |
| Droits par profil | 14 écrans et documents × 3 profils ; listes limitées à l'agence ; personne ne modifie ni ne supprime un document numéroté ; toute retenue passe par le super admin | `Phase6AccessMatrixTest`, `DepositTest` |
| Concurrence | Verrous en base sur le contrat, la facture, l'encaissement, l'avoir, la caution et la caisse. Plafonds contrôlés sur des cumuls de lignes verrouillées. Six nouveaux tests sur processus distincts (compteurs, brouillon, validation, avoirs, imputations, restitutions) ; deux tests anciens corrigés (§4, défaut 6) | `tests/Feature/Concurrency/` |
| Documentation et tests | Chaque « fait » renvoie à un test ; ce qui n'a pas été vérifié est nommé (§3) ; les défauts trouvés sont tracés (§4) | Ce rapport, plan §7 |

**Observations non bloquantes** :

1. La fiche d'une facture lit, hors de la portée par agence, le numéro d'un avoir imputé et la date, le mode et le montant d'un encaissement imputé. C'est le cas quand le document a été saisi dans une autre agence pour le même client. La facture elle-même reste visible seulement dans son agence ; rien d'autre n'est affiché.
2. Le verrou d'une facture validée repose sur le modèle et sur le constructeur de requêtes, pas sur la base : une requête SQL directe le contournerait. Elle est interdite dans `app/` par le test d'architecture, mais pas pour un accès direct à la base.
3. Le test d'écriture hors du domaine repère les appels statiques sur les modèles, pas un `->save()` sur une instance chargée ailleurs. La même limite existait en phase 5.
4. Le filtre « en cours » de la liste des cautions charge toutes les cautions pour calculer leur reste : sans effet aux volumes d'Aviator, à revoir au-delà de quelques milliers.
5. Le PDF de facture n'a pas été lu à l'œil : seuls son contenu HTML et l'en-tête du fichier sont testés.

**Conclusion** : aucun défaut bloquant. La branche peut être fusionnée dans `main` après validation de ce rapport.
