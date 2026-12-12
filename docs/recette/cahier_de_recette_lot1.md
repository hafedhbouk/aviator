# Cahier de recette — lot 1

Pour : les utilisateurs qui recettent l'application (super admin, admin du siège, agents des 4 agences) et le responsable technique qui anime la recette.

| Élément | Valeur |
| --- | --- |
| Version recettée | `v1.0.0-rc.N`, affichée en bas de « Mon profil » |
| Environnement | Recette (sous-domaine protégé par mot de passe), comptes nominatifs |
| Données | Paramétrage réel ; clients et documents de test. Les répétitions de la reprise utilisent les vrais fichiers, sur la recette seulement (procédure de bascule) |
| Anomalies | Registre `docs/recette/anomalies.md` |
| Conclusion | Procès-verbal `docs/recette/pv_recette_lot1.md` |

## 1. Mode d'emploi

1. Le responsable technique installe la version candidate sur la recette. Il vérifie `aviator:check-environment` et indique le numéro de version dans l'en-tête de chaque feuille.
2. Chaque testeur se connecte avec **son** compte. Il ne prête pas son compte et ne fait pas de copie d'écran contenant des données réelles.
3. Pour chaque ligne, le testeur suit les étapes et compare avec le résultat attendu. Puis il coche :
   - **Conforme** : le résultat est celui attendu ;
   - **Anomalie** : il inscrit l'anomalie au registre, avec son numéro (A-001…), et reporte ce numéro dans la colonne.
4. Une anomalie corrigée est vérifiée de nouveau dans la version candidate suivante. La ligne est alors cochée de nouveau, avec la nouvelle version.

Les scénarios sont aussi vérifiés à chaque version par des tests automatisés (colonne « Test automatisé »). La recette vérifie qu'ils se déroulent de la même façon pour les utilisateurs, sur la recette, avec le paramétrage réel.

## 2. Scénarios du cahier des charges

Scénarios 1 à 16, 19 et 21. Les scénarios 17, 18 et 20 relèvent du lot 2 (espace client).

| N° | Scénario | Étapes en recette | Résultat attendu | Test automatisé | Profil | Résultat | Date, testeur |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | Deux réservations simultanées du même véhicule | Deux agents, sur deux postes, réservent le même véhicule sur la même période et valident à la même seconde | Une seule réservation aboutit ; l'autre reçoit un message clair ; aucun numéro perdu | `tests/Feature/Concurrency/ReservationConcurrencyTest.php` | Agence ×2 | ☐ Conforme ☐ Anomalie n° … | |
| 2 | Réservation annulée | Annuler une réservation confirmée avec un motif, puis réserver le même véhicule sur la même période | Le véhicule est de nouveau disponible ; la seconde réservation aboutit | `tests/Feature/Reservations/ReservationTest.php` | Agence | ☐ Conforme ☐ Anomalie n° … | |
| 3 | Prolongation avec contrôle de disponibilité | Prolonger un contrat en cours : (a) sur une période libre ; (b) jusque sur une réservation existante | (a) acceptée, prix recalculé ; (b) refusée, avec le motif | `tests/Feature/Rental/ContractExtensionTest.php` | Agence | ☐ Conforme ☐ Anomalie n° … | |
| 4 | Retour en retard | Enregistrer un retour après l'heure prévue, au-delà de la tolérance | Frais de retard calculés selon les paramètres et affichés avant clôture | `tests/Feature/Rental/ContractReturnTest.php` | Agence | ☐ Conforme ☐ Anomalie n° … | |
| 5 | Facture réglée en deux paiements partiels | Valider une facture ; encaisser une partie en espèces, puis le reste par chèque | « Partiellement payée », puis « Payée » ; un millime de plus est refusé | `tests/Feature/Billing/PaymentTest.php` | Agence | ☐ Conforme ☐ Anomalie n° … | |
| 6 | Caution partiellement restituée après retenue approuvée | Demander une retenue sur une caution ; le super admin l'approuve ; appliquer la retenue ; restituer le reste | Reste restitué avec un reçu ; une seconde restitution est refusée | `tests/Feature/Billing/DepositTest.php` | Agence, super admin | ☐ Conforme ☐ Anomalie n° … | |
| 7 | Avoir partiel, numérotation sans trou | Établir deux avoirs partiels sur des factures émises | Numéros d'avoirs consécutifs ; compteur des factures inchangé ; avoir plafonné au reste de la facture | `tests/Feature/Billing/CreditNoteTest.php` | Admin du siège | ☐ Conforme ☐ Anomalie n° … | |
| 8 | Modification d'une facture émise ou d'une période clôturée | Tenter de modifier une facture émise ; clôturer un mois, puis tenter d'y saisir une dépense | Refus dans les deux cas ; correction par avoir dans la période ouverte | `tests/Feature/Billing/InvoiceModelTest.php`, `tests/Feature/AccountingExport/PeriodClosingTest.php` | Agence, admin | ☐ Conforme ☐ Anomalie n° … | |
| 9 | Export d'un mois rapproché | Produire les cinq journaux d'un mois ; les rapprocher des factures, avoirs et encaissements du mois | Totaux identiques au millime ; clôture possible | `tests/Feature/AccountingExport/Scenario9Test.php` | Admin du siège, expert-comptable | ☐ Conforme ☐ Anomalie n° … | |
| 10 | Véhicule à l'assurance expirée | Saisir une assurance échue sur un véhicule, puis tenter un départ | Départ refusé, avec le motif ; kilométrage inchangé | `tests/Feature/Fleet/VehicleStatusTest.php`, `tests/Feature/Rental/InspectionTest.php` | Admin, agence | ☐ Conforme ☐ Anomalie n° … | |
| 11 | Utilisateur non autorisé sur une opération sensible | Un agent ouvre l'adresse d'un écran réservé (utilisateurs, paramètres fiscaux, exports) | Refus du serveur (page introuvable ou interdite), sans donnée affichée | `tests/Feature/Rights/RouteSweepTest.php` | Agence | ☐ Conforme ☐ Anomalie n° … | |
| 12 | Agent de Sfax modifiant un contrat de Sousse | Un agent de Sfax ouvre l'adresse d'un contrat de Sousse | Refus ; tentative journalisée | `tests/Feature/Rights/Phase5AccessMatrixTest.php` (et matrices des phases 4, 6, 8, 9) | Agence (Sfax) | ☐ Conforme ☐ Anomalie n° … | |
| 13 | Carnet complet ou export des clients par l'admin ou une agence | L'admin, puis un agent, ouvrent le carnet d'adresses et tentent un export | Accès refusé, aucune coordonnée ; tentative visible au journal d'audit | `tests/Feature/Crm/AddressBookTest.php` | Admin, agence, super admin (journal) | ☐ Conforme ☐ Anomalie n° … | |
| 14 | Client sur liste noire à Tunis | Le super admin inscrit un client sur liste noire depuis Tunis ; un agent de Djerba le recherche et tente une réservation | Alerte dès la recherche ; réservation bloquée sans dérogation du super admin | `tests/Feature/Crm/RecommendationTest.php` | Super admin, agence (Djerba) | ☐ Conforme ☐ Anomalie n° … | |
| 15 | Loyer de leasing compté une seule fois | Saisir un leasing ; consulter les dépenses et la rentabilité du véhicule sur le mois d'une échéance | Le loyer apparaît une seule fois dans les charges et dans la rentabilité | `tests/Feature/Fleet/VehicleFinancingTest.php` | Admin du siège | ☐ Conforme ☐ Anomalie n° … | |
| 16 | Rentabilité d'un véhicule sur un mois | Calculer à la main la marge d'un véhicule sur un mois (CA net des avoirs, charges) ; comparer à l'écran | Montants identiques | `tests/Feature/Statistics/ProfitabilityTest.php` | Super admin, admin | ☐ Conforme ☐ Anomalie n° … | |
| 19 | Demande de remise approuvée depuis le téléphone | Un agent saisit une remise au-delà du seuil ; le super admin reçoit le push sur son smartphone et approuve | Push reçu sans montant ni nom de client dans le texte ; approbation depuis le téléphone ; l'agent est notifié | `tests/Feature/Approvals/MobileApprovalTest.php` | Agence, super admin (smartphone) | ☐ Conforme ☐ Anomalie n° … | |
| 21 | Rentabilité sur Android et iPhone | Installer l'application sur un Android et un iPhone ; consulter la rentabilité d'un véhicule | Application installée ; écran lisible, sans débordement | `tests/Feature/Rights/Phase9AccessMatrixTest.php` (rendu au navigateur émulé) | Super admin | ☐ Android ☐ iPhone ☐ Anomalie n° … | |

## 3. Parcours par profil

Les parcours suivent les guides de `docs/guides/`. Un parcours est conforme quand chaque étape se déroule comme le guide le décrit.

### 3.1 Utilisateur d'agence (une feuille par agence)

| Parcours | Guide | Résultat attendu | Résultat | Date, testeur |
| --- | --- | --- | --- | --- |
| Connexion, changement du mot de passe, page « Aujourd'hui » | §1, §2 | Arrivée sur « Aujourd'hui » de son agence | ☐ Conforme ☐ Anomalie n° … | |
| Recherche exacte et création d'un client, doublon signalé | §3 | Aucune recherche partielle ; doublon signalé avant création | ☐ Conforme ☐ Anomalie n° … | |
| Réservation confirmée, puis brouillon confirmé ; affectation d'un véhicule depuis le planning | §4 | Estimation calculée ; véhicule bloqué | ☐ Conforme ☐ Anomalie n° … | |
| Départ complet : contrat, conducteur, caution, état des lieux, signature, PDF | §5 | Contrat « En cours » ; documents imprimés | ☐ Conforme ☐ Anomalie n° … | |
| Départ refusé : état des lieux incomplet, caution absente | §5 | Message disant ce qui manque | ☐ Conforme ☐ Anomalie n° … | |
| Prolongation, ajout d'un conducteur, déclaration d'un sinistre | §6 | Prix recalculé ; sinistre enregistré | ☐ Conforme ☐ Anomalie n° … | |
| Retour avec frais, dommage nouveau, clôture | §7 | Frais affichés ; contrat clôturé non modifiable | ☐ Conforme ☐ Anomalie n° … | |
| Facture : brouillon, validation, émission, PDF ; annulation sans avoir d'une facture non émise | §8 | Numéro attribué à la validation ; facture validée non modifiable | ☐ Conforme ☐ Anomalie n° … | |
| Encaissement depuis la facture, acompte sur réservation | §9 | Statut de paiement à jour | ☐ Conforme ☐ Anomalie n° … | |
| Caution : restitution totale, retenue demandée puis appliquée | §10 | Reçus produits ; retenue après approbation seulement | ☐ Conforme ☐ Anomalie n° … | |
| Caisse : ouverture, encaissements en espèces, clôture avec écart motivé | §11 | Écart sans motif refusé ; caisse clôturée | ☐ Conforme ☐ Anomalie n° … | |
| Recommandation « Vigilance » et proposition de liste noire | §13 | Vigilance immédiate ; liste noire en attente du super admin | ☐ Conforme ☐ Anomalie n° … | |
| Notifications : cloche, push sur la tablette ou le smartphone | §14 | Notification reçue, sans donnée personnelle | ☐ Conforme ☐ Anomalie n° … | |
| Menu et droits conformes au guide | §15, §16 | Aucune entrée en plus ou en moins | ☐ Conforme ☐ Anomalie n° … | |

### 3.2 Admin du siège

| Parcours | Guide | Résultat attendu | Résultat | Date, testeur |
| --- | --- | --- | --- | --- |
| Double authentification : mise en place, codes de récupération | §1 | Connexion par code ; codes notés | ☐ Conforme ☐ Anomalie n° … | |
| Sélecteur d'agence, tableau de bord | §2, §3 | Chiffres limités à l'agence choisie | ☐ Conforme ☐ Anomalie n° … | |
| Véhicule : création, documents, kilométrage, correction motivée | §4 | Statut automatique ; alerte d'échéance | ☐ Conforme ☐ Anomalie n° … | |
| Leasing : échéancier, clôture | §5 | Charges mensuelles justes | ☐ Conforme ☐ Anomalie n° … | |
| Intervention : planification, montant et justificatif ; sinistre | §6 | Véhicule non réservable pendant l'intervention ; dépense créée | ☐ Conforme ☐ Anomalie n° … | |
| Dépense et fournisseur ; rapport exporté | §7 | Coût par véhicule à jour | ☐ Conforme ☐ Anomalie n° … | |
| Avoir : création, validation, émission, remboursement | §8 | Avoir plafonné, numéro sans trou | ☐ Conforme ☐ Anomalie n° … | |
| Exports : contrôles, journaux, clôture du mois | §9 | Clôture impossible avec un contrôle bloquant | ☐ Conforme ☐ Anomalie n° … | |
| Paramétrage courant modifié ; paramètres fiscaux en lecture seule | §11 | Modification fiscale impossible | ☐ Conforme ☐ Anomalie n° … | |
| Menu et droits conformes au guide | §13, §14 | Aucune entrée en plus ou en moins | ☐ Conforme ☐ Anomalie n° … | |

### 3.3 Super admin

| Parcours | Guide | Résultat attendu | Résultat | Date, testeur |
| --- | --- | --- | --- | --- |
| Approbations : remise, dérogation, retenue, liste noire ; refus motivé | §2 | Demandeur notifié ; motif de refus obligatoire | ☐ Conforme ☐ Anomalie n° … | |
| Utilisateurs : création, désactivation, réinitialisation, remplacement daté | §3 | Lien reçu par e-mail ; accès coupé à la fin du remplacement | ☐ Conforme ☐ Anomalie n° … | |
| Journal d'audit : filtres, détail, export | §4 | Consultations de données clients visibles | ☐ Conforme ☐ Anomalie n° … | |
| Carnet d'adresses et export complet | §5 | Consultation et export journalisés | ☐ Conforme ☐ Anomalie n° … | |
| Paramètres fiscaux et rapport de configuration, numérotation | §7 | Conformes aux règles validées par le cabinet | ☐ Conforme ☐ Anomalie n° … | |
| Réouverture d'un mois clôturé avec motif | §8 | Réouverture journalisée | ☐ Conforme ☐ Anomalie n° … | |
| Import des clients ; répétition de la reprise ; état de rapprochement signé | §10 | Totaux rapprochés ; état téléchargé | ☐ Conforme ☐ Anomalie n° … | |
| Bloc « Sauvegardes » à jour ; notification d'essai | §10 | Dernière sauvegarde de moins de 26 heures | ☐ Conforme ☐ Anomalie n° … | |
| Menu et droits conformes au guide | §11, §12 | Aucune entrée en plus ou en moins | ☐ Conforme ☐ Anomalie n° … | |

## 4. Contrôles techniques (responsable technique)

| Contrôle | Référence | Résultat |
| --- | --- | --- |
| `aviator:check-environment` sans erreur sur la recette | `docs/mise_en_production.md` §2 | ☐ |
| Restauration d'une sauvegarde réelle sur la recette | `docs/sauvegarde.md` §6 | ☐ |
| Répétition complète de la reprise, rapprochement signé | `docs/reprise/procedure_bascule.md` | ☐ |
| Push reçu sur Android et iPhone | `docs/essai_push_appareils.md` | ☐ |
| Saisie de l'état des lieux sur une vraie tablette | Réserve des phases 5 et 6 | ☐ |
| Remesure du planning et des statistiques sur les données de la recette | Réserve de la phase 9 | ☐ |
