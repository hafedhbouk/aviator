# Rapport final du lot 1 — application de gestion

Pour : la direction d'Aviator et le responsable technique, à la fin du lot 1 (modules A à K).

| Élément | Valeur |
| --- | --- |
| Périmètre | Lot 1 du cahier des charges : back-office, modules A à K, phases 1 à 10 |
| Version | `v1.0.0`, après la recette signée ; versions candidates `v1.0.0-rc.N` d'ici là |
| Date | 12/12/2026 |
| État | **Développement terminé et testé sur le poste ; recette par les utilisateurs et mise en production à faire** (réserves, §5) |
| Rapports de phase | `docs/rapports/phase_1.md` à `phase_10.md` |

**En bref** :

- **Exigences** : sur les 133 exigences des modules A à K, 128 sont faites, 3 en partie (E-10, J-06, J-08), 1 n'est pas faite (K-12, faute de règles fixées par la direction), et 1 relève du lot 2 (K-18). Détail au §1.
- **Scénarios de recette** : les 18 scénarios du lot 1 (1 à 16, 19 et 21) ont chacun leur test automatisé, vert à chaque version. Il reste à les dérouler en recette, avec les utilisateurs (§2).
- **Tests** : 1 911 tests automatisés, sur MariaDB 10.11 comme en production ; contrôles de qualité, d'analyse et de sécurité des paquets à chaque version.
- **Charge** : environ 213 j consommés pour 245 j de référence, dont 16,75 j pour la phase 10 ; 216 j projetés avec la fin de la recette (§3).
- **Avant la mise en production** : installer la recette, former les utilisateurs, signer la recette, répéter la reprise des données et tester la restauration en recette, puis lever les préalables de la direction et du cabinet (§5).

---

## 1. Couverture des exigences

Statuts :

- **Fait** : développé et couvert par des tests automatisés. La remarque signale une valeur par défaut à confirmer, ou une vérification à faire en recette.
- **Partiel** : une partie de l'exigence seulement, pour la raison indiquée.
- **Non fait** : non développé, pour la raison indiquée.
- **Lot 2** : relève de l'espace client.

La colonne « Phase » renvoie au rapport de la phase. Le module L (espace client) relève du lot 2.

| Statut | Nombre |
| --- | ---: |
| Fait | 128 |
| Partiel | 3 |
| Non fait | 1 |
| Lot 2 | 1 |
| **Total** | **133** |

### A. Paramétrage

| N° | Exigence | Prio. | Phase | Statut | Remarque |
| --- | --- | --- | --- | --- | --- |
| A-01 | Fiche société : raison sociale, matricule fiscal, adresse, devise (TND), logo, mentions légales des factures | P1 | 3 | Fait | Validé le 19/11/2026 |
| A-02 | Les 4 agences (Djerba, siège ; Sfax ; Sousse ; Tunis) et leurs lieux de prise en charge et de restitution, avec horaires d'ouverture ; ajout d'agences possible sans développement | P1 | 3 | Fait |  |
| A-03 | Catégories de véhicules (ex. citadine, berline, SUV, utilitaire) | P1 | 3 | Fait |  |
| A-04 | Grilles tarifaires par catégorie, durée (jour, semaine, mois) et saison | P1 | 3 | Fait | Le calcul du prix d'une réservation relève de la phase 4 |
| A-05 | Options facturables : conducteur additionnel, siège enfant, GPS, livraison, franchise réduite | P1 | 3 | Fait |  |
| A-06 | Règles de réservation : durée minimale, préavis, tolérance de retard, délai d'expiration, délai de préparation entre deux locations | P1 | 3 | Fait |  |
| A-07 | Facturation : numérotation centralisée pour les 4 agences, continue et sans trou, sans remise à zéro annuelle (référentiel fiscal v1.0 validé par le cabinet) ; série distincte pour les avoirs ; format paramétrable ; conditions et modes de paiement | P1 | 3 | Fait | Numérotation D27 en phases 6 et 9 |
| A-08 | Taxes applicables aux factures (TVA, timbre fiscal), avec date d'effet, uniquement selon les règles validées par l'expert-comptable | P1 | 3 | Fait |  |
| A-09 | Notifications push : événements, destinataires et délais des alertes (assurance, visite technique, entretien, fin de leasing, retards, demandes d'approbation) ; aucun SMS | P2 | 3, 4, 5 | Fait | Délais à régler (Q90 d) |

### B. Parc, leasing

| N° | Exigence | Prio. | Phase | Statut | Remarque |
| --- | --- | --- | --- | --- | --- |
| B-01 | Fiche véhicule : identifiant interne, immatriculation (unique), numéro de châssis (unique), marque, modèle, catégorie, année, couleur, carburant, boîte | P1 | 4 | Fait |  |
| B-02 | Acquisition : date, fournisseur, prix d'achat, mode de financement (comptant, crédit, leasing), apport initial (données de gestion, sans calcul comptable d'amortissement) | P1 | 4 | Fait |  |
| B-03 | Kilométrage mis à jour aux départs et retours ; baisse interdite sauf correction tracée | P1 | 4 | Fait |  |
| B-04 | Agence de rattachement et localisation actuelle | P1 | 4 | Fait |  |
| B-05 | Assurance (compagnie, police, échéance) et visite technique (date, échéance) | P1 | 4 | Fait |  |
| B-06 | Historique consolidé : contrats, maintenances, dépenses, sinistres | P1 | 4 | Fait |  |
| B-07 | Alertes avant échéances d'assurance, de visite technique et d'entretien | P1 | 4 | Fait | Délais à régler (Q90 d) |
| B-08 | Pièces jointes : carte grise, attestation d'assurance, photos | P2 | 4 | Fait |  |
| B-09 | Statut piloté par une machine à états (section 5) | P1 | 4 | Fait |  |
| B-10 | Sortie du parc (vente, mise au rebut) avec date et prix de cession, pour information | P2 | 4 | Fait |  |
| B-11 | Contrat de leasing par véhicule : société de leasing, référence, dates de début et de fin, apport initial (premier loyer majoré), loyer mensuel HT et TTC, valeur résiduelle, option d'achat | P1 | 4 | Fait | Données réelles attendues (Q12) |
| B-12 | Échéancier des loyers généré automatiquement, avec pointage des loyers payés | P1 | 4 | Fait | Données réelles attendues (Q12) |
| B-13 | Alertes avant la fin du leasing et la date de levée d'option | P1 | 4 | Fait | Données réelles attendues (Q12); délais à régler (Q90 d) |
| B-14 | Fin de leasing : levée d'option (le véhicule devient propriété) ou restitution (sortie du parc) | P2 | 4 | Fait | Données réelles attendues (Q12) |
| B-15 | Crédit bancaire (si utilisé) : montant, durée, mensualités, échéancier | P2 | 4 | Fait | Données réelles attendues (Q12) |

### C. Réservations

| N° | Exigence | Prio. | Phase | Statut | Remarque |
| --- | --- | --- | --- | --- | --- |
| C-01 | Recherche des véhicules disponibles par période, agence et catégorie | P1 | 4 | Fait |  |
| C-02 | Planning visuel des réservations et contrats par véhicule (vue calendrier ou frise) | P1 | 4 | Fait | Remesure du planning en recette à faire |
| C-03 | Création, modification, annulation avec motif obligatoire | P1 | 4 | Fait |  |
| C-04 | Dates et heures de départ et de retour, agences de départ et de retour | P1 | 4 | Fait |  |
| C-05 | Réservation par catégorie ou véhicule précis ; affectation au plus tard au départ | P1 | 4 | Fait |  |
| C-06 | Estimation du prix (grille, options, remises) | P1 | 4 | Fait | Valeurs par défaut à confirmer à l'atelier |
| C-07 | Blocage côté serveur de tout chevauchement sur un même véhicule, y compris en saisies simultanées | P1 | 4 | Fait |  |
| C-08 | Statuts : brouillon, confirmée, annulée, expirée, convertie en contrat | P1 | 4 | Fait |  |
| C-09 | Expiration automatique des réservations non confirmées | P2 | 4 | Fait |  |
| C-10 | Acompte enregistré à la réservation | P2 | 4 | Fait |  |

### D. Contrats et états des lieux

| N° | Exigence | Prio. | Phase | Statut | Remarque |
| --- | --- | --- | --- | --- | --- |
| D-01 | Contrat créé à partir d'une réservation confirmée ou au comptoir | P1 | 5 | Fait |  |
| D-02 | Fiche client (particulier ou entreprise) et conducteurs autorisés : pièce d'identité, permis, dates | P1 | 5 | Fait |  |
| D-03 | Refus d'un conducteur au permis expiré ou trop récent selon l'ancienneté paramétrée | P1 | 5 | Fait |  |
| D-04 | Tarif et options ; remise au-delà du seuil soumise à l'approbation du super admin | P1 | 5 | Fait | Seuil de remise à 0 % (Q10, Q52) |
| D-05 | Conditions de kilométrage (illimité ou forfait et prix du km supplémentaire) et de carburant | P1 | 5 | Fait | Paramètres vides par défaut |
| D-06 | États des lieux au départ et au retour : kilométrage, carburant, dommages sur schéma, photos, signature sur tablette | P1 | 5 | Fait | Vérifié en émulation de tablette |
| D-07 | Prolongation après contrôle de disponibilité sur la nouvelle période | P1 | 5 | Fait |  |
| D-08 | Restitution anticipée selon la règle de remboursement validée | P2 | 5 | Fait |  |
| D-09 | Calcul des frais : retard, km supplémentaires, carburant manquant, dommages | P1 | 5 | Fait |  |
| D-10 | Impression du contrat, de l'état des lieux et des conditions générales en PDF | P1 | 5 | Fait | « Modèle non validé » tant que Q15 n'est pas réglée |
| D-11 | Contrat clôturé non modifiable ; correction par avenant ou facture complémentaire | P1 | 5 | Fait |  |

### E. Facturation

| N° | Exigence | Prio. | Phase | Statut | Remarque |
| --- | --- | --- | --- | --- | --- |
| E-01 | Facture générée depuis le contrat : location, options, frais, taxes | P1 | 6 | Fait |  |
| E-02 | Aucune facturation en double d'une même période d'un même contrat | P1 | 6 | Fait |  |
| E-03 | Numérotation chronologique continue ; une facture validée n'est jamais modifiée ni supprimée | P1 | 6 | Fait |  |
| E-04 | Avoirs total ou partiel, liés à la facture d'origine | P1 | 6 | Fait |  |
| E-05 | Factures complémentaires (retard, dommages, km supplémentaires) | P1 | 6 | Fait |  |
| E-06 | Encaissements : espèces, chèque, carte, virement, traite ; paiements partiels et acomptes imputés | P1 | 6 | Fait |  |
| E-07 | Suivi des factures impayées et de leur ancienneté | P1 | 6 | Fait |  |
| E-08 | Relances avec historique | P2 | 6 | Fait |  |
| E-09 | Journal de caisse par agence et par jour, avec clôture | P2 | 6 | Fait |  |
| E-10 | Envoi des factures par e-mail en PDF | P2 | 6 | Partiel | PDF de la facture, de l'avoir et des reçus fait ; envoi par e-mail désactivé (Q25 : notifications push seulement) |

### F. Encaissements et cautions

| N° | Exigence | Prio. | Phase | Statut | Remarque |
| --- | --- | --- | --- | --- | --- |
| F-01 | Caution liée à un contrat : montant, mode (espèces, chèque, empreinte de carte, virement), date, référence | P1 | 6 | Fait |  |
| F-02 | États : reçue, à restituer, restituée, partiellement compensée | P1 | 6 | Fait |  |
| F-03 | Restitution totale ou partielle avec reçu imprimable | P1 | 6 | Fait |  |
| F-04 | Retenue documentée : motif, montant, justificatif, lien vers la facture de frais | P1 | 6 | Fait |  |
| F-05 | Retenue soumise à l'approbation du super admin | P1 | 6 | Fait |  |
| F-06 | Restitué + retenu ≤ reçu ; double restitution impossible | P1 | 6 | Fait |  |
| F-07 | Les cautions n'apparaissent jamais dans le chiffre d'affaires ; elles sont exportées à part | P1 | 6 | Fait |  |
| F-08 | Liste des cautions en cours et de leur ancienneté | P2 | 6 | Fait |  |

### G. Maintenance et dépenses

| N° | Exigence | Prio. | Phase | Statut | Remarque |
| --- | --- | --- | --- | --- | --- |
| G-01 | Entretiens préventifs planifiés par kilométrage ou par date | P1 | 8 | Fait |  |
| G-02 | Ordres de réparation et contrôles techniques, avec fournisseur, montant et pièce justificative | P1 | 8 | Fait |  |
| G-03 | Véhicule passé en maintenance pendant l'intervention et non réservable | P1 | 8 | Fait |  |
| G-04 | Dépenses par véhicule : réparations, pièces, assurance, vignette, carburant selon périmètre | P1 | 8 | Fait |  |
| G-05 | Fournisseurs : fiche simple (nom, matricule fiscal, contact) | P1 | 3, 8 | Fait |  |
| G-06 | Sinistres : date, circonstances, constat, tiers, assureur, montants estimé et indemnisé | P2 | 8 | Fait | Q102 par défaut |
| G-07 | Périodes d'immobilisation et leur motif | P2 | 8 | Fait | Q102 par défaut |
| G-08 | Rapports : coût total par véhicule, dépenses par période et par nature, jours d'immobilisation | P1 | 8 | Fait |  |

### H. Exports comptables

| N° | Exigence | Prio. | Phase | Statut | Remarque |
| --- | --- | --- | --- | --- | --- |
| H-01 | Journal des ventes par période : factures et avoirs, avec numéro, date, client, matricule fiscal, montants HT, taxes par taux, TTC | P1 | 8 | Fait | Format provisoire (Q1, Q82) |
| H-02 | Journal des encaissements par période et par mode de paiement | P1 | 8 | Fait | Format provisoire (Q1, Q82) |
| H-03 | État des cautions : reçues, restituées, retenues, en cours | P1 | 8 | Fait | Format provisoire (Q1, Q82) |
| H-04 | Journal des dépenses par véhicule, fournisseur et nature | P1 | 8 | Fait | Format provisoire (Q1, Q82) |
| H-05 | Exports en Excel et en CSV, au format validé par l'expert-comptable | P1 | 8 | Fait | Format provisoire (Q1, Q82) |
| H-06 | Clôture d'une période exportée : plus aucune facture ni encaissement ne peut y être ajouté ou modifié | P1 | 8 | Fait |  |
| H-07 | Correspondance avec les comptes du plan comptable de l'expert-comptable (si demandée) | P2 | 8 | Fait |  |
| H-08 | Export au format d'import du logiciel de l'expert-comptable (si demandé) | P3 | 8 | Fait |  |

### I. Statistiques

| N° | Exigence | Prio. | Phase | Statut | Remarque |
| --- | --- | --- | --- | --- | --- |
| I-01 | Charges par véhicule, par mois et par année | — | 9 | Fait |  |
| I-02 | Apport initial par véhicule | — | 9 | Fait |  |
| I-03 | Suivi du leasing | — | 9 | Fait |  |
| I-04 | Entretiens | — | 9 | Fait |  |
| I-05 | Coût au kilomètre | — | 9 | Fait |  |
| I-06 | Chiffre d'affaires | — | 9 | Fait |  |
| I-07 | Marge par véhicule | — | 9 | Fait |  |
| I-08 | Rentabilité par véhicule | — | 9 | Fait |  |
| I-09 | Point mort | — | 9 | Fait |  |
| I-10 | Alerte « véhicule à revoir » | — | 9 | Fait |  |
| I-11 | Taux d'utilisation | — | 9 | Fait |  |
| I-12 | Revenu par jour disponible | — | 9 | Fait |  |
| I-13 | Prix moyen par jour et durée moyenne de location | — | 9 | Fait |  |
| I-14 | Comparaison des 4 agences | — | 9 | Fait |  |
| I-15 | Immobilisation | — | 9 | Fait |  |
| I-16 | Âge et kilométrage du parc | — | 9 | Fait |  |
| I-17 | Réservations | — | 9 | Fait |  |
| I-18 | Clients | — | 9 | Fait |  |
| I-19 | Meilleurs clients | — | 9 | Fait |  |
| I-20 | Impayés | — | 9 | Fait |  |
| I-21 | Cautions et sinistres | — | 9 | Fait |  |
| I-22 | Retards et échéances | — | 9 | Fait |  |

### J. Exigences transverses

| N° | Exigence | Prio. | Phase | Statut | Remarque |
| --- | --- | --- | --- | --- | --- |
| J-01 | Gestion des utilisateurs : création, désactivation, réinitialisation du mot de passe | P1 | 2, 9 | Fait |  |
| J-02 | Rôles et permissions par profil et rattachement de chaque utilisateur à son agence (section 3), gérés par le super admin | P1 | 2, 9 | Fait |  |
| J-03 | Authentification à deux facteurs obligatoire pour le super admin et l'admin du siège | P1 | 2, 9 | Fait |  |
| J-04 | Journal d'audit des opérations sensibles : annulations, remises, retenues, tarifs, droits, corrections de kilométrage | P1 | 2, 9 | Fait |  |
| J-05 | Historique des modifications sur les documents métier (qui, quand, avant, après) | P1 | 2, 9 | Fait |  |
| J-06 | Interface en français ; documents clients en français, arabe à confirmer | P1 | 2 | Partiel | Interface et documents en français ; arabe à confirmer (Q5), non chiffré |
| J-07 | Import initial des données (véhicules, clients, contrats en cours) depuis Excel | P1 | 7, 10 | Fait | Clients en phase 7 ; véhicules, financements, contrats en cours, cautions et impayés en phase 10. Répétition avec les fichiers réels : en recette |
| J-08 | Sauvegarde et restauration documentées, déclenchables par l'administrateur | P2 | 10 | Partiel | Scripts de sauvegarde et de restauration, procédure ; déclenchement par le terminal de cPanel, pas par un bouton (D101, `exec` désactivé). Essai de restauration sur la recette à faire |
| J-09 | Back-office responsive : tableau de bord, statistiques (graphiques lisibles sur petit écran), approbations (remises, retenues, liste noire, dérogations), recherche de clients et de véhicules pleinement utilisables sur smartphone par le super admin | P1 | 9 | Fait |  |
| J-10 | Saisie au comptoir et état des lieux utilisables sur tablette, avec prise de photos et signature | P1 | 5 | Fait | Essai sur une vraie tablette à faire en recette |
| J-11 | Application web installable sur l'écran d'accueil du téléphone (Android et iPhone), sans magasin d'applications | P1 | 9 | Fait | Essai sur appareils à faire |
| J-12 | Notifications push, seul canal de notification : demandes d'approbation au super admin ; échéances, retards de restitution, réservations du jour et alertes de recommandation aux agences | P1 | 9 | Fait | Essai sur appareils à faire |
| J-13 | Préférences de notification par utilisateur (types d'alertes reçus) et centre de notifications dans l'application, pour retrouver une notification manquée | P1 | 9 | Fait |  |
| J-14 | Aucune donnée sensible dans le texte d'une notification (pas de montant détaillé, pas de motif de liste noire) : le détail s'affiche après connexion | P1 | 9 | Fait |  |

### K. Relation client

| N° | Exigence | Prio. | Phase | Statut | Remarque |
| --- | --- | --- | --- | --- | --- |
| K-01 | Fiche client complète : identité, type (particulier ou entreprise), matricule fiscal, coordonnées, pièces, permis, conducteurs associés, agence d'origine, source d'acquisition | P1 | 7 | Fait |  |
| K-02 | Vue d'ensemble du client : historique des réservations et contrats, factures, impayés, cautions, sinistres, interactions, recommandations | P1 | 7 | Fait |  |
| K-03 | **Carnet d'adresses complet** (liste de tous les clients avec coordonnées, filtres, export) **accessible uniquement au super admin** ; chaque consultation et chaque export sont journalisés | P1 | 7 | Fait |  |
| K-04 | Utilisateurs d'agence et admin : recherche d'un client par numéro de pièce, permis, téléphone ou nom exact ; affichage limité aux informations nécessaires au contrat ; aucune liste complète, aucun export | P1 | 7 | Fait |  |
| K-05 | Création d'un client au comptoir, avec détection des doublons (même pièce, permis ou téléphone) | P1 | 7 | Fait |  |
| K-06 | Import des \~1 000 clients existants depuis Excel, avec rapport des doublons et anomalies | P1 | 7 | Fait | Testé sur des données fictives ; fichier réel attendu (Q18) |
| K-07 | Consentement du client à recevoir des messages commerciaux, enregistré avec sa date | P1 | 7 | Fait |  |
| K-08 | Recommandation interne sur chaque client : niveau (recommandé, standard, vigilance, liste noire), motif factuel, date, auteur, contrat concerné | P1 | 7 | Fait |  |
| K-09 | Saisie d'une recommandation par tout utilisateur après une location ; historique conservé, aucune suppression | P1 | 7 | Fait |  |
| K-10 | Alerte automatique à la recherche, à la réservation et au contrat quand le client est en « vigilance » ou sur liste noire, dans toutes les agences | P1 | 7 | Fait |  |
| K-11 | Mise sur liste noire proposée par une agence et validée par le super admin ; une réservation pour un client sur liste noire exige une dérogation du super admin | P1 | 7 | Fait |  |
| K-12 | Avantages possibles pour les clients recommandés : remise ou caution réduite, selon des règles paramétrées | P2 | — | Non fait | Règles non définies par la direction (D65, Q98) |
| K-13 | Parrainage : client apporteur enregistré sur la fiche du nouveau client | P3 | 7 | Fait |  |
| K-14 | Journal des interactions : appels, e-mails, visites, réclamations, litiges, avec suite donnée | P1 | 7 | Fait |  |
| K-15 | Réclamations : enregistrement, responsable, statut, délai de traitement | P2 | 7 | Fait |  |
| K-16 | Segmentation : particuliers, entreprises, fidèles, inactifs depuis X mois, meilleurs clients | P2 | 7 | Fait |  |
| K-17 | Rappels de suivi (relancer un client inactif, proposer un renouvellement à une entreprise) | P2 | 7 | Fait |  |
| K-18 | Notifications push groupées aux clients consentants d'un segment (dès le lot 2), par le super admin uniquement ; aucun SMS | P3 | — | Lot 2 | Notifications groupées aux clients : espace client (D65) |

## 2. Scénarios de recette

Les scénarios 17, 18 et 20 relèvent du lot 2. Chaque scénario du lot 1 est vérifié par un test automatisé à chaque version. Le [cahier de recette](../recette/cahier_de_recette_lot1.md) le fait dérouler par les utilisateurs, sur la recette.

| N° | Scénario | Test automatisé | Test | Recette |
| --- | --- | --- | --- | --- |
| 1 | Deux réservations simultanées du même véhicule | `tests/Feature/Concurrency/ReservationConcurrencyTest.php` | Vert | À faire |
| 2 | Réservation annulée | `tests/Feature/Reservations/ReservationTest.php` | Vert | À faire |
| 3 | Prolongation avec contrôle de disponibilité | `tests/Feature/Rental/ContractExtensionTest.php` | Vert | À faire |
| 4 | Retour en retard | `tests/Feature/Rental/ContractReturnTest.php` | Vert | À faire |
| 5 | Facture réglée en deux paiements partiels | `tests/Feature/Billing/PaymentTest.php` | Vert | À faire |
| 6 | Caution partiellement restituée après retenue approuvée | `tests/Feature/Billing/DepositTest.php` | Vert | À faire |
| 7 | Avoir partiel, numérotation sans trou | `tests/Feature/Billing/CreditNoteTest.php` | Vert | À faire |
| 8 | Modification d'une facture émise ou d'une période clôturée | `tests/Feature/Billing/InvoiceModelTest.php`, `tests/Feature/AccountingExport/PeriodClosingTest.php` | Vert | À faire |
| 9 | Export d'un mois rapproché | `tests/Feature/AccountingExport/Scenario9Test.php` | Vert | À faire, avec l'expert-comptable |
| 10 | Véhicule à l'assurance expirée | `tests/Feature/Fleet/VehicleStatusTest.php`, `tests/Feature/Rental/InspectionTest.php` | Vert | À faire |
| 11 | Utilisateur non autorisé sur une opération sensible | `tests/Feature/Rights/RouteSweepTest.php` | Vert | À faire |
| 12 | Agent de Sfax modifiant un contrat de Sousse | `tests/Feature/Rights/Phase5AccessMatrixTest.php` | Vert | À faire |
| 13 | Carnet complet ou export des clients par l'admin ou une agence | `tests/Feature/Crm/AddressBookTest.php` | Vert | À faire |
| 14 | Client sur liste noire à Tunis | `tests/Feature/Crm/RecommendationTest.php` | Vert | À faire |
| 15 | Loyer de leasing compté une seule fois | `tests/Feature/Fleet/VehicleFinancingTest.php` | Vert | À faire |
| 16 | Rentabilité d'un véhicule sur un mois | `tests/Feature/Statistics/ProfitabilityTest.php` | Vert | À faire |
| 19 | Demande de remise approuvée depuis le téléphone | `tests/Feature/Approvals/MobileApprovalTest.php` | Vert jusqu'à l'envoi de la notification | À faire sur un vrai téléphone |
| 21 | Rentabilité sur Android et iPhone | `tests/Feature/Rights/Phase9AccessMatrixTest.php` | Vert, en navigateur émulé | À faire sur un Android et un iPhone |

## 3. Charge par phase

En jours. « Réel » : charge estimée à la fin de chaque phase, reportée dans son rapport.

| Phase | Référence | Réel | Écart |
| --- | ---: | ---: | ---: |
| 1. Analyse et maquettes | 12 | 12 (non renseigné : référence reprise) | 0 |
| 2. Architecture et socle | 19 | 22,2 | +3,2 |
| 3. Paramétrage et référentiels | 16 | 15 | −1 |
| 4. Parc, leasing et réservations | 39 | 29,1 | −9,9 |
| 5. Contrats et états des lieux | 30 | 24 | −6 |
| 6. Facturation, encaissements, cautions | 31 | 28,5 | −2,5 |
| 7. CRM et recommandations | 21 | 18 | −3 |
| 8. Maintenance, dépenses, exports | 20 | 21,75 | +1,75 |
| 9. Statistiques, mobile et sécurité | 38 | 26,25 | −11,75 |
| 10. Recette et mise en production | 19 | 16,75 à ce jour ; 19,75 projetés | +0,75 projetés |
| **Lot 1** | **245** | **213,55 à ce jour ; 216,55 projetés** | **−28,45 projetés (−11,6 %)** |

Les 3 j restants de la phase 10 sont l'accompagnement de la recette (1,5 j, provision) et les séances de formation animées par le responsable technique (1,5 j). Le temps d'attente de la recette n'est pas compté.

## 4. Livrables (cahier, §7.3)

| Livrable | Où | État |
| --- | --- | --- |
| Code source, avec tests automatisés | Dépôt Git, branche `phase/10-mise-en-production` ; CI GitHub | Fait |
| Documentation technique : installation, architecture, modèle de données, règles de gestion, déploiement, sauvegarde et restauration | [Index](../documentation_technique.md) | Fait |
| Modèles de documents : contrat, état des lieux, facture, avoir, reçu de caution | `resources/views/pdf/` | Faits ; modèle de contrat à valider juridiquement (Q15, Q113) ; mentions des factures à saisir |
| Format des exports, validé par l'expert-comptable | Colonnes des journaux : référentiel fiscal validé, §9 (`docs/reference/regles_fiscales_validees/`) ; écran « Exports comptables » | Fait ; **validation du cabinet attendue** (Q1, Q82) |
| Guides utilisateurs, un par profil | [Guides](../guides/README.md), en PDF par `scripts/guides-pdf.sh` | Faits |
| Procès-verbaux : validation de chaque phase et recette finale | Rapports des phases 1 à 9 validés ; [procès-verbal de recette](../recette/pv_recette_lot1.md) | Phases 1 à 9 validées avec réserves ; phase 10 en attente ; procès-verbal de recette à signer |

## 5. Réserves avant la mise en production

Le détail, avec le porteur et la preuve attendue de chaque point, est dans la [liste de contrôle de mise en production](../mise_en_production.md).

**En recette** (responsable technique, utilisateurs) :

1. Installer la recette (réserve n° 1 de la phase 2).
2. Saisir le paramétrage réel (phase 3) et les mentions des factures (phase 6).
3. Former les 6 utilisateurs, avec l'atelier des agences reporté depuis la phase 4 ([plan de formation](../formation/plan_de_formation.md)).
4. Dérouler le cahier de recette, puis signer le procès-verbal, sans anomalie bloquante ouverte.
5. Répéter la reprise avec les fichiers réels, puis faire signer le rapprochement par la direction.
6. Faire un essai réel de restauration.
7. Vérifier sur de vrais appareils : une tablette au comptoir (phase 5), les notifications push et l'installation sur Android et iPhone (phase 9). Mesurer de nouveau le planning (phase 4).

**Décisions et pièces attendues** (direction, cabinet, conseil juridique) :

- titulaire du compte super admin et signataire du procès-verbal (Q2) ;
- sous-domaine de la production (Q114) ;
- date de bascule et gel de l'ancien système (Q112) ;
- fichiers réels de reprise (Q18, Q21) ;
- validation du modèle de contrat (Q15), ou décision Q113 ;
- cadre juridique de la liste noire (Q17) et déclaration à l'INPDP (Q67) ;
- rapport de configuration fiscale signé par la direction ;
- acceptation des exports par le cabinet (Q1, Q82, Q100, Q101, Q103, Q104), avant la première clôture mensuelle ;
- traitement des sommes reprises (Q109 à Q111).

## 6. Questions ouvertes

`docs/questions_ouvertes.md` compte 114 questions :

- 94 ouvertes, chacune avec une valeur par défaut paramétrable déjà appliquée ;
- 15 répondues ;
- 3 dont la valeur par défaut est acceptée ;
- 2 closes.

Aucune règle fiscale n'a été inventée : les taux, le timbre, les mentions et la numérotation viennent du référentiel validé par le cabinet (`docs/reference/regles_fiscales_validees/`).

Les questions qui changent le périmètre ou la mise en production :

| Question | Objet | Effet |
| --- | --- | --- |
| Q16 | Facturation électronique (TEIF / TTN) | Non développée ; si elle devient obligatoire, 10 à 20 j hors cahier |
| Q5 | Documents clients en arabe | Non développés (J-06) ; 3 à 5 j |
| Q3 | Retour dans une autre agence | Non ; 3 à 4 j si demandé |
| Q98 | Avantages des clients recommandés (K-12) | Proposition sans code, en attente de la direction |
| Q2, Q15 ou Q113, Q17, Q21, Q67, Q114 | Préalables de la mise en production | Bloquants (§5) |

Les questions à trancher à l'atelier des agences (réservation, tarifs, alertes, états des lieux) sont regroupées dans la [préparation de l'atelier](atelier_phase_4_preparation.md), §4 et §6.
