# Rapport de fin de phase 11 — Espace client (lot 2)

| Élément | Valeur |
| --- | --- |
| Phase | 11. Espace client en ligne, module L du cahier des charges |
| Branche | `phase/11-espace-client`, créée le 12/12/2026 depuis `main` (`2cd640b`) |
| Dates | 12/12/2026 au 16/12/2026 (partie A, sur le poste) |
| Statut | **Validée avec réserves** par le responsable technique le 16/12/2026 (réserves du §9) |
| Critère d'acceptation | **Scénarios 17, 18 et 20 verts en tests automatisés** : oui. **Revue de sécurité** : faite, 8 défauts corrigés. **Parcours complet sur smartphone** : fait au navigateur à la largeur d'un téléphone seulement ; **de vrais téléphones restent à essayer (réserve)** |
| Valideur | Responsable technique |
| Plan | `docs/plans/phase_11.md` (validé le 12/12/2026 ; suivi de la charge au §8) |

**En bref** :

- **Livré** : 22 des 24 exigences du module L. Les deux autres sont hors phase : paiement en ligne (L-10, exclu du périmètre) et fidélité (L-21, faute de règles).
- **Rien n'est ouvert au public.** L'espace client est fermé par défaut. Sa mise en ligne attend le lot 1 en production, les textes juridiques (Q23), la déclaration INPDP (Q67), l'adresse (Q115) et les essais en recette.
- **Tests** : 2 188 tests, dont 2 186 réussis et 2 ignorés (les mêmes depuis la phase 2).
- **Revue de la branche** : 3 défauts trouvés et corrigés, chacun avec un test (§4).
- **Charge** : 40,5 j estimés pour 45 j de référence ; 41,5 j projetés avec les essais en recette (seuil d'alerte 54 j).
- **Ce que la validation n'établit pas** : le comportement sur un vrai Android et un vrai iPhone, la réception des notifications, les temps de réponse du mutualisé et l'usage par les agences. La recette n'est toujours pas installée.

---

## 1. Exigences traitées

| Exigence | Statut | Remarque |
| --- | --- | --- |
| L-01 Compte | **Fait** | E-mail (code à 6 chiffres) ou téléphone, non vérifié faute de SMS (D113, Q117). Création fermée tant que Q23 est ouverte |
| L-02 Rattachement | **Fait** | Même réponse qu'une fiche existe ou non ; validé par l'agence (D112) |
| L-03 Profil et préférences | **Fait** | Coordonnées, conducteurs, consentement daté |
| L-04 Pièces envoyées | **Fait** | Vérifiées par l'agence ; bloquent le départ tant qu'elles attendent (D118) |
| L-05 Données personnelles | **Fait** | Export et suppression ; contenu de l'export et durées à confirmer (Q118, Q123) |
| L-06 Catalogue | **Fait** | Photos et équipements attendus de la direction (Q116) |
| L-07, L-08 Recherche et devis | **Fait** | Prix et disponibilité par les services du comptoir (RG-18) |
| L-09 Réservation en ligne | **Fait** | En attente de l'agence par défaut (Q22) ; expire sans réponse (RG-21) |
| L-10 Paiement en ligne | **Hors périmètre** | Cahier des charges |
| L-11 Modification et annulation | **Fait** | Directes jusqu'à 48 h avant le départ, sinon demande à l'agence (Q22) |
| L-12 Client à risque | **Fait** | Orienté vers l'agence, sans motif |
| L-13, L-14 Locations et documents | **Fait** | Contrat et état des lieux en PDF |
| L-15 Prolongation | **Fait** | Toujours une demande ; prix recalculé à l'accord |
| L-16, L-17 Factures et cautions | **Fait** | Factures émises seulement ; chronologie des cautions |
| L-18 Messages et réclamations | **Fait** | Sans pièce jointe : écart à la maquette |
| L-19 Avis | **Fait** | Lus par le siège, jamais publiés |
| L-20 Notifications | **Fait** sur le poste ; **réception sur téléphone : réserve** | Push et centre de notifications, textes génériques |
| L-21 Fidélité | **Non fait** | Dépend de K-12, sans règles fixées (Q98) |
| L-22 Parrainage | **Fait** | Sans avantage promis |
| L-23 Pages publiques | **Fait** | Conditions et confidentialité non publiées (Q23) |
| L-24 Langue | **Fait** en français | Libellés des pages prêts à traduire. Les messages des services métier resteraient à traduire si Q5 ajoute une langue |

Règles RG-18 à RG-21 : mise en œuvre et tests dans `docs/regles_de_gestion.md`.

| Scénario | Preuve automatisée |
| --- | --- |
| 17. Réservation en ligne et au comptoir en même temps | `tests/Feature/Concurrency/OnlineReservationConcurrencyTest.php` (processus distincts, un seul gagnant) |
| 18. Document d'un autre client | `MyRentalsTest`, `MyBillingTest`, `CustomerDocumentsTest` ; `ClientSecurityTest` sur toutes les routes qui désignent un enregistrement |
| 20. Client sur liste noire | `OnlineBookingTest` (liste noire et vigilance, sans motif) |

## 2. Fichiers créés ou modifiés

Environ 310 fichiers depuis `main`, en une soixantaine de commits.

| Domaine | Principaux fichiers |
| --- | --- |
| Espace client | `app/Domain/CustomerPortal/`, `app/Http/Controllers/Client/`, `app/Http/Middleware/Client/`, `routes/client.php`, `resources/views/client/`, `resources/views/components/client/`, `lang/fr.json` |
| Services partagés avec le comptoir | `SaveReservation`, `CloseReservation`, `ReservationHold`, `BlockRegistry`, `ReservationRules` (règles extraites), `StartingPrice`, `ReviewOnlineReservation`, `ReviewCustomerRequest`, `StartRental`, `IssueInvoice`, `DepositDesk` |
| Back-office | « Aujourd'hui », réservation, contrat, fiche client, « Suivi clients » ; pages « Rattachements en ligne », « Pièces envoyées en ligne », « Avis clients », « Suppressions de compte », réglages « Espace client » |
| Base | 15 migrations et 4 de réglages : 8 tables nouvelles, identifiant public sur contrats, factures, réservations et conducteurs |
| Documentation | `docs/mise_en_ligne_espace_client.md`, `docs/recette/cahier_de_recette_lot2.md`, `docs/guides/guide_client.md` et sections ajoutées aux trois guides, `docs/securite/revue_phase_11.md`, `docs/espace_client/` |

## 3. Tests

**Commande** : `composer check`, avant chaque commit. Dernier résultat, le 16/12/2026 : Pint OK, Larastan 0 erreur, **2 188 tests, 2 186 réussis, 2 ignorés, 12 503 assertions**, audits sans vulnérabilité, build OK. Un premier passage avait échoué sur un test : délai de connexion à MariaDB dépassé, sur un poste au processeur saturé. Relancé en entier sans modification du code.

CI GitHub verte jusqu'au lot L19 ; celle du lot L20 est à vérifier après l'envoi.

| Fichier | Ce qu'il prouve |
| --- | --- |
| `tests/Feature/Client/` (19 fichiers) | Chaque exigence, par requêtes HTTP réelles sur le domaine client |
| `tests/Feature/Client/ClientSecurityTest.php` | Défauts de la revue ; client d'un autre refusé sur chaque route |
| `tests/Feature/Concurrency/OnlineReservationConcurrencyTest.php` | Scénario 17 |
| `tests/Arch/CustomerPortalTest.php` | Aucun modèle métier dans les contrôleurs de l'espace client |
| `tests/Arch/ClientLangTest.php`, `ClientAccessibilityTest.php` | Aucun texte en dur ; cibles de 44 px et un titre par page |
| `tests/Feature/Environment/CheckEnvironmentCommandTest.php` | Contrôle du domaine et de l'ouverture de l'espace client |
| `tests/Feature/Docs/ClientDocsTest.php` | Libellés cités par les guides identiques à ceux des écrans |

**Hors tests** : au lot L19, contrôle d'accessibilité axe sur 35 adresses et parcours complet à 390 px, sans erreur.

**Points non élucidés** :

- un interblocage MariaDB est apparu une fois dans `ContractExtensionTest`, au lot L19. Il n'est pas revenu et sa cause n'est pas trouvée ;
- la bibliothèque de lecture des tableurs échoue parfois à effacer son dossier temporaire sur Windows. La production est sous Linux.

## 4. Défauts trouvés et corrigés

**Lot L19** : 8 défauts de sécurité et 5 d'accessibilité, détaillés dans `docs/securite/revue_phase_11.md`. Le plus sérieux : un tiers pouvait choisir d'avance le mot de passe du compte d'un client.

**Lot L20, revue de la branche** :

| N° | Défaut | Effet | Correction et test |
| --- | --- | --- | --- |
| 1 | Domaine client réglé par erreur sur celui du back-office | Plus personne n'aurait pu ouvrir le back-office (effet de bord de la correction du lot L19) | Le back-office reste joignable ; `aviator:check-environment` affiche une ERREUR. `ClientSecurityTest`, `CheckEnvironmentCommandTest` |
| 2 | Avis encore enregistrés dans un compte dont les données sont effacées | Trace nouvelle après une suppression demandée (numéro de réservation). Aucun push n'était envoyé | Plus aucun avis après l'effacement. `OnlineBookingTest` |
| 3 | « Aujourd'hui » n'affichait que cinq demandes en ligne, et son compteur aussi | Une sixième demande restait invisible et pouvait expirer sans réponse | Toutes affichées. `OnlineBookingTest` |

## 5. Écarts et décisions

| Écart | Décision |
| --- | --- |
| **Essais en recette non faits** (partie B du plan) | Recette non installée. Réserves du §9 ; validation possible avec réserves (plan, §0.2) |
| `/admin` fermé sur le domaine client dès le lot L19, alors que le plan (L1) le laissait joignable jusqu'à la réponse à Q115 | **À confirmer** : une page de connexion du personnel n'a pas d'utilité sur un site public |
| **Changement pour le comptoir** : départ refusé tant qu'une pièce envoyée en ligne n'est pas vérifiée | D118 ; à expliquer aux agences |
| Pas de pièce jointe aux messages, pas de tri « Populaires », pas de retour dans une autre agence | Maquettes non suivies faute de règle ou de réponse (Q3) ; `docs/espace_client/contenus_et_ecarts.md` §2 |
| Pièces et comptes fermés jamais purgés automatiquement | Durée inconnue (Q20, Q118) |
| Droit « Envoyer des notifications groupées aux clients » présent dans la matrice, sans écran | Non demandé par le module L ; le guide du super admin le dit |
| Connexion bloquée 15 minutes après 5 échecs, même provoqués par un tiers | D111, gardée |
| Site public de présentation (D122) | Non développé : accord de la direction attendu (Q121) |

Décisions de la phase : D108 à D125 (`docs/decisions.md`). Aucune nouvelle au lot L20.

## 6. Charge consommée

| Lot | Prévu (j) | Réel estimé (j) | Cumul (j) |
| --- | ---: | ---: | ---: |
| Plan et L0 | 0,5 | 1 | 1 |
| L1 à L5 | 13,5 | 12 | 13 |
| L6 à L12 | 16,5 | 15 | 28 |
| L13 à L18 | 9,5 | 9 | 37 |
| L19 | 2 | 2 | 39 |
| L20, sur le poste | 1,5 | 1,5 | 40,5 |
| **Reste, en recette** (L20) | 1 | — | **41,5 projetés** |
| Aléas | 1,5 | 0 | |

**40,5 j estimés pour 45 j de référence** (46 j prévus). Les corrections que demanderait la recette s'imputent sur les aléas (1,5 j).

## 7. Risques

| Risque | Effet | Parade |
| --- | --- | --- |
| Recette toujours pas installée | Ni téléphones, ni push, ni essai des agences ; mise en ligne bloquée | `docs/installation_recette.md`, puis `docs/mise_en_ligne_espace_client.md` §2 |
| Deux lots non éprouvés en recette en même temps | Anomalies du lot 1 et du lot 2 mêlées | Recette du lot 1 d'abord, espace client fermé |
| Agence qui ne répond pas à une demande en ligne | Demande expirée, client perdu | Notifications activées sur les postes ; suivi des demandes expirées les premiers jours |
| Pièces d'identité conservées sans limite | Conformité à la loi 2004-63 | Réponse à Q20 et Q118 |

## 8. Questions ouvertes

| Question | Destinataire | Objet | Bloque la mise en ligne |
| --- | --- | --- | --- |
| Q23 | Conseil juridique | Conditions de réservation et confidentialité | **Oui** |
| Q67 | Direction | Déclaration INPDP | **Oui** |
| Q115 | Direction | Adresse de l'espace client | **Oui** |
| Q20, Q118, Q123 | Conseil juridique, direction | Durées de conservation, suppression, contenu de l'export | Non |
| Q22, Q117, Q122 | Direction | Confirmation, délais, comptes par téléphone, heure des rappels | Non |
| Q6, Q116 | Direction | Logo, photos et équipements | Non |
| Q3, Q5 | Direction | Retour dans une autre agence ; langues | Non |
| Q119 à Q121 | Direction | Site public de présentation (avenant de 9 j) | Non |

## 9. Réserves

1. **Vrais téléphones** (Android et iPhone) : parcours, installation, notifications reçues (`docs/recette/cahier_de_recette_lot2.md` §3).
2. **Lecteur d'écran** : un parcours avec TalkBack ou VoiceOver (§4 du même cahier).
3. **Temps de réponse** sur le mutualisé : moins de 3 secondes en 4G (cahier des charges §6.4), et courriel envoyé après la réponse.
4. **Essai par les agences** : scénarios 17, 18 et 20, parcours P1 à P12.
5. **Préalables de la mise en ligne** : `docs/mise_en_ligne_espace_client.md` §1.

Ces réserves supposent la recette installée, réserve ouverte depuis la phase 2. **Elles bloquent la mise en ligne, pas la fusion dans `main`** : l'espace client y reste fermé.

## 10. Revue de la branche (16/12/2026)

**Périmètre** : les services du lot 1 modifiés par la phase, relus par leurs différences avec `main`, et la réservation, la modification et l'effacement en ligne, relus en entier. Le reste du code nouveau avait été relu à son lot, puis au lot L19 pour la sécurité.

| Point relu | Constat |
| --- | --- |
| `SaveReservation`, `ReservationRules` | Règles de période déplacées sans changement pour le comptoir. Création, confirmation et modification en ligne contrôlent la capacité sous verrou ; devis annoncé conservé à la confirmation |
| `ReservationHold::freeUnits`, `BlockRegistry::isFree` | Lectures sans verrou, pour l'affichage seulement ; le contrôle sous verrou reste celui de l'enregistrement |
| `CloseReservation` | Annulation en ligne limitée aux réservations en attente ou confirmées ; avis envoyé après la fermeture |
| `ReviewCustomerRequest` | Droits de l'agence vérifiés ; demande verrouillée avant la décision ; échec de l'action : la demande reste ouverte |
| `IssueInvoice`, `DepositDesk` | Seul ajout : l'avis au client, après la transaction. Calculs, numéros et mouvements inchangés |
| `StartRental` | Un contrôle de plus, sur les pièces en attente |
| Modèles | Identifiant public ajouté ; clé primaire numérique inchangée |
| `AccountErasure` | Fichiers effacés après l'enregistrement ; valeurs effacées jamais recopiées au journal. Défaut n° 2 en aval |
| « Aujourd'hui » | Défaut n° 3 |

**Défauts trouvés : les trois du §4, corrigés.**

## 11. Commandes pour le responsable technique

```bash
git push origin phase/11-espace-client
```

Après la validation : pull request vers `main`, CI verte, fusion. Installation en recette, puis mise en ligne : `docs/mise_en_ligne_espace_client.md` §2 et §4.

## 12. À valider

1. La phase **avec les réserves** du §9, ou son maintien en attente jusqu'aux essais en recette.
2. La fermeture de `/admin` sur le domaine client (§5).
3. Le refus du départ tant qu'une pièce envoyée en ligne n'est pas vérifiée (§5).
