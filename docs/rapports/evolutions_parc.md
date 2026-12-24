# Rapport de fin d'avenant — Évolutions du parc

| Élément | Valeur |
| --- | --- |
| Avenant | Évolutions du parc, lots E0 à E10 et E3b (plan `docs/plans/evolutions_parc.md`) |
| Branche | `phase/12-evolutions-parc`, depuis `main` (`5a3a45f`) ; pull request n° 23 |
| Dates | 22/12/2026 au 23/12/2026 |
| Prix | 10 000 DT HT, accord oral de la direction (D147) ; **accord écrit attendu** (Q131) |
| Statut | **Validé** le 24/12/2026 par le responsable technique (Hafedh) ; pull request n° 23 fusionnée dans `main` |
| Critère d'acceptation | Chaque écran reproduit la vidéo qui le présente, sans les éléments « à décider » : **en partie**, écarts au §5. Aucun chiffre calculé dans une vue : oui (services de `app/Domain`). Aucune règle fiscale ni juridique inventée : oui, la refacturation des amendes reste désactivée (Q135). Droits par agence respectés : oui, revue E9 et tests (§4) |

**En bref** :

- **Livré** : les 7 sujets des vidéos (rentabilité et valeur nette sur la fiche, santé du véhicule et du parc, check-list mécanique, photos comparées, sinistre de bout en bout, amendes, transferts entre agences, aide à la cession).
- **Écarts aux vidéos** : les écrans livrés font l'essentiel du parcours, mais pas tout ce que montrent les vidéos (frises d'étapes, calque photo, coût des transferts, tableaux de bord récapitulatifs ; §5). À décider : les accepter, ou un complément.
- **Tests** : 2 426 tests, 2 424 réussis, 2 ignorés (les mêmes depuis la phase 2).
- **Charge** : environ 28,5 j pour 28,5 j prévus (seuil d'alerte 34,2 j) ; estimation reprise du plan lot par lot, faute de relevé horaire (§6).
- **Ce que la validation n'établit pas** : l'usage réel par les agences, le comportement sur tablette (seul le navigateur du poste a été utilisé) et les réponses juridiques et fiscales attendues (Q134, Q135).

---

## 1. Exigences traitées

| Lot | Statut | Remarque |
| --- | --- | --- |
| E0 Cadrage | **Fait** | Fiches d'écran au fil des lots (`docs/ui/ecrans/11`, `13`, `16`) ; questions Q131 à Q142, puis Q143 (§8) |
| E1 Rentabilité sur la fiche | **Fait** | Carte « Rentabilité · 12 mois », détail mois par mois, filtre « Véhicule » des dépenses ; lu dans l'agrégat `kpi_monthly_vehicle` |
| E2 Valeur nette de gestion | **Fait** | Même répartition que les statistiques (Q19) ; libellée « estimation de gestion, pas un amortissement comptable » |
| E3 Santé | **Fait** | Onglet « Santé » de la fiche, page « Santé du parc » (bouton de la liste des véhicules), réglages « Parc » |
| E3b Check-list mécanique | **Fait** | Liste par défaut ; **à confirmer avec les agences** (Q133) |
| E4 Photos comparées | **Fait** | Angle de chaque photo (Q132), écran « Photos départ / retour » côte à côte ; photos anciennes « non classées » |
| E5 Sinistre de bout en bout | **Fait** | Réparation rattachée, journal daté, relance de l'assureur (15 jours, Q139), bilan, sinistralité du véhicule |
| E6 Amendes | **Fait**, sans refacturation | Contrat retrouvé d'après la date et l'heure (marge 2 h, Q136), décision, paiement, alerte (7 jours, Q140). Refacturation **désactivée** (Q135, bloquante) ; désignation enregistrée sans document (Q134) |
| E7 Transferts | **Fait** | Demande par l'agence, accord du super admin, départ et réception, « ⇄ Transfert » au planning, écart de kilométrage (tolérance 50 km, Q138) |
| E8 Quand céder | **Fait** | Liste « Renouvellement du parc », fiche de décision, garder ou céder, fin de leasing ; seuils Q137, règles Q142 |
| E9 Droits et sécurité | **Fait** | Revue du plan §7 : deux fuites entre agences corrigées, chacune avec un test |
| E10 Revue et rapport | **Fait** | Ce rapport ; captures comparées aux vidéos (§5) ; guides d'utilisation complétés (§2) |

Accès : livrés d'abord par des boutons en haut de la liste des véhicules, les quatre écrans sont **entrés au menu Parc** le 23/12/2026, à la demande de Hafedh : Santé du parc, Transferts entre agences, Amendes, Renouvellement du parc (`docs/ui/03-navigation.md` §2, `NavigationTest`, guides). Les boutons sont retirés.

## 2. Fichiers créés ou modifiés

157 fichiers depuis `main` avant E10 (102 créés, 55 modifiés), en 14 commits :

| Commit | Contenu |
| --- | --- |
| `e3952be` | league/commonmark 2.11.1 (avis de sécurité) |
| `fec78f4`, `9098ef9` | Plan validé ; accord de la direction |
| `38abf2b` | E1, E2 |
| `b58bea0`, `6b2fe2c` | E3, E3b |
| `fb41283` | E4 |
| `6c05bd4` | Avis openspout : exception temporaire documentée (D148), limite de taille des imports |
| `37a1bdc` | Sauvegarde robuste à un dossier brièvement bloqué sous Windows |
| `1c4f459`, `0d511ff`, `7a1e667`, `5d153ee` | E5, E6, E8, E7 |
| `b98412d` | E9 |

Domaine : `app/Domain/Fines`, `app/Domain/Transfers`, `app/Domain/Maintenance` (journal, relances, bilan), `app/Domain/Statistics` (rentabilité, valeur nette, renouvellement), `app/Domain/Fleet` (santé). Écrans : `app/Filament/Resources/Fines`, `Transfers`, pages de santé, de renouvellement et de comparaison des photos. Réglages : `FleetSettings` (page « Parc »).

E10 ajoute ou modifie :

- `docs/rapports/evolutions_parc.md` (ce rapport) ;
- `docs/guides/guide_admin_siege.md` (§4 : rentabilité et santé, quand céder, transferts, amendes ; §6 : sinistre), `guide_utilisateur_agence.md` (§12 : santé, amendes, transferts), `guide_super_admin.md` (§2 : demande de transfert), avec trois captures dans `docs/guides/captures/` (base de développement, données fictives). Les deux captures du guide de l'admin du siège sont prises avec le compte du super admin, comme à la phase 10 : leur menu montre « Approbations », absent pour l'admin ; le menu et les droits du guide restent prouvés par `UserGuidesTest` ;
- `docs/questions_ouvertes.md` (Q143) ; `docs/plans/evolutions_parc.md` (avancement) ;
- deux défauts d'affichage trouvés aux captures (§4).

## 3. Tests

**Commande** : `composer check`, avant chaque commit. Résultat du 23/12/2026, avant le commit d'E10 : Pint OK, Larastan 0 erreur, **2 426 tests, 2 424 réussis, 2 ignorés (les mêmes depuis la phase 2), 14 837 assertions**, `composer audit` sans vulnérabilité hors l'avis ignoré D148, `npm audit` 0 vulnérabilité, build OK.

Le dernier contrôle complet avant E10 (commit E7) : Pint OK, Larastan 0 erreur, **2 424 tests, 2 422 réussis, 2 ignorés, 14 822 assertions**, audits sans vulnérabilité hors l'avis ignoré D148, build OK. CI GitHub verte jusqu'au commit E9 (`b98412d`, envoi et pull request) ; celle d'E10 est à vérifier après l'envoi.

| Fichier | Ce qu'il prouve |
| --- | --- |
| `tests/Feature/Statistics/VehicleProfitabilitySheetTest.php` | E1, E2 : chiffres de la fiche égaux à ceux des statistiques ; droits |
| `tests/Feature/Fleet/VehicleHealthTest.php` | E3 : échéances, entretien, immobilisations, classement par urgence, portée d'agence |
| `tests/Feature/Rental/MechanicalChecklistTest.php` | E3b |
| `tests/Feature/Rental/PhotoComparisonTest.php` | E4 : photos par angle, non classées, droits |
| `tests/Feature/Maintenance/IncidentJourneyTest.php` | E5 : réparation rattachée qui bloque le planning, journal, relance, bilan ; fuite E9 corrigée |
| `tests/Feature/Fines/FineTest.php` | E6 : contrat trouvé, à vérifier, hors location ; décisions ; alerte ; droits ; fuite E9 corrigée |
| `tests/Feature/Transfers/TransferTest.php` | E7 : demande, refus, décision du super admin, départ qui bloque le planning, occupation qui refuse le départ, réception, écart, annulation, écrans, droits et photos |
| `tests/Feature/Fleet/FleetRenewalTest.php` | E8 |
| `tests/Feature/Rights/RouteSweepTest.php` | Chaque nouvelle page classée par profil |
| `tests/Feature/Docs/UserGuidesTest.php` | Guides : droits, menu, captures et titres cités |

**Hors tests (E10)** : parcours des écrans dans le navigateur du poste, à 1 440 px, avec les comptes locaux de recette visuelle (`qa.ui.agence`, `qa.ui.admin`, `qa.ui.sa` avec double authentification). 18 pages ouvertes sans erreur de console. Une seule erreur 500, sur « Santé du parc » : l'incident connu du poste (phase 9, §10 : environnement lu sans `.env` sous des requêtes simultanées). La page rechargée répond normalement.

## 4. Défauts trouvés et corrigés

| Défaut | Où | Correction | Preuve |
| --- | --- | --- | --- |
| L'agent voyait les sinistres du même véhicule enregistrés par une autre agence | Fiche du sinistre (E5) | Ne restent que ceux qu'il peut ouvrir | `IncidentJourneyTest` (E9) |
| L'agent voyait des contrats d'une autre agence dans « Contrats à vérifier » | Fiche de l'amende (E6) | Idem (ContractPolicy) | `FineTest` (E9) |
| Section « Client » vide sur la demande d'approbation d'un transfert | Fiche de l'approbation (E7) | Section masquée pour un transfert | `TransferTest`, premier test |
| Troisième colonne de la carte « Tendance » coupée au bord droit | Fiche de décision « Garder ou céder » (E8) | Largeurs des colonnes bornées | Capture avant et après (rendu seulement, pas de test automatisé) |

## 5. Écarts aux vidéos et décisions

Captures du poste comparées aux sept vidéos de `docs/presentations/videos/` (une image toutes les 6 secondes). Les écrans livrés suivent les lots du plan ; les vidéos montrent davantage. Rien de ce qui suit n'est commencé.

| Vidéo | Ce qui est livré | Ce que la vidéo montre en plus |
| --- | --- | --- |
| 1. Photos départ / retour | Angle de chaque photo, écran côte à côte par angle | Calque de la photo du départ dans le viseur au retour ; curseur qui superpose les deux photos ; bandeau kilométrage, carburant, dommages ; dossier photo imprimable |
| 2. État général | Onglet « Santé », « Santé du parc » | — (conforme à l'échelle de la comparaison) |
| 3. Sinistre | Réparation rattachée, journal, bilan, sinistralité | Frise horizontale des étapes ; photos du départ et du retour jointes d'office au sinistre ; pièces du dossier cochées |
| 4. Amendes | Registre, recherche du contrat, décision, paiement | Frise des étapes ; frise des contrats autour de l'infraction ; facture de refacturation (exclue, Q135) ; tableau « toutes agences » avec récidivistes |
| 5. Transferts | Demande, accord, départ, réception, planning, écart | Détection du manque de véhicules au planning, avec les véhicules libres des autres agences ; frise des étapes et carte du trajet ; signatures de l'agent et du convoyeur ; comparaison des dommages à l'arrivée ; frais du trajet ; tableau mensuel (km, coûts) |
| 6. Quand céder | Liste, fiche de décision, garder ou céder, fin de leasing | Rien de plus : marge mois par mois sur 24 mois, coût au kilomètre et jours d'immobilisation par année sont livrés en graphiques ; ces deux derniers en barres horizontales, la vidéo les montre verticales |
| 7. Tableau de bord | Hors avenant | — |

Observation : au planning, un transfert court (quelques heures) apparaît comme une barre étroite, de la couleur des blocs « occupé » faute d'un token propre au transfert (décision prise en E7).

Décisions de l'avenant : D139 à D148 (`docs/decisions.md`). Aucune décision nouvelle en E10.

## 6. Charge consommée

| Lot | Prévu (j) | Estimé (j) |
| --- | --- | --- |
| E0 | 1 | 1 |
| E1, E2 | 3,5 | 3,5 |
| E3, E3b | 4 | 4 |
| E4 | 3 | 3 |
| E5 | 3,5 | 3,5 |
| E6 | 4 | 4 |
| E7 | 4 | 4 |
| E8 | 3 | 3 |
| E9 | 1 | 1 |
| E10 | 1,5 | 1 |
| Correctifs hors lots (openspout, sauvegarde) | — | 0,5 |
| **Total** | **28,5** | **≈ 28,5** |

Seuil d'alerte (+20 %) : 34,2 j, non atteint. Les estimations par lot sont celles du plan, sauf E10 ; le travail a été mené par deux sessions en parallèle, sans relevé horaire.

## 7. Risques

- **Réponses juridiques et fiscales** : sans Q134 et Q135, les amendes restent sans refacturation et sans document de désignation.
- **Photos anciennes sans angle** : la comparaison ne vaut que pour les états des lieux faits après la mise en service.
- **Agrégat statistique** : les cartes E1, E2 et E8 lisent `kpi_monthly_vehicle` ; elles affichent la date du dernier calcul.
- **Check-list mécanique** : une liste par défaut, pas encore confirmée par les agences (Q133).
- **Tablette** : les écrans de départ et de retour (angles, check-list) n'ont été vus qu'au navigateur du poste.

## 8. Questions ouvertes

| N° | Sujet | Valeur appliquée |
| --- | --- | --- |
| Q131 | Accord écrit de la direction, à déposer dans `docs/` | Accord oral du 22/12/2026 |
| Q133 | Contenu de la check-list mécanique | Liste par défaut |
| Q134 | Désignation du conducteur : procédure, document | Décision enregistrée, sans document |
| Q135 | Refacturation d'une amende (conseil juridique, cabinet) | **Bloquante** : désactivée |
| Q142 | Règles de la recommandation « Quand céder » | Valeurs par défaut, recommandation seulement |
| Q143 | Transfert d'un véhicule aux documents échus | **Répondue** le 23/12/2026 (D149) : assurance valide obligatoire au départ ; visite technique échue acceptée et notée ; véhicule indisponible pour ses seuls documents transférable. Testé dans `TransferTest` |

## 9. Commandes pour le responsable technique

```bash
git push origin phase/12-evolutions-parc
```

Après la validation : CI verte, fusion de la pull request n° 23 vers `main`. En recette, l'installation habituelle (`docs/mise_en_production.md` §3) applique les migrations de l'avenant (tables `transfers`, `transfer_photos`, `fines`, `incident_steps`, `inspection_checks`, `vehicle_resale_estimates`, réglages « Parc »).

Sur le poste, la base de développement a reçu ces migrations et des données fictives (3 amendes, 4 transferts) pour les captures ; les comptes `qa.ui.*` ont un nouveau mot de passe. Ces comptes et ces données sont refusés en production par `aviator:check-environment --go-live` (D103).

## 10. À valider

Réponses de Hafedh du 23/12/2026 :

- **Écarts aux vidéos** (§5) : un complément chiffré est demandé, dans `docs/plans/evolutions_parc_complement.md`, à valider avant tout code.
- **Menu** : les quatre écrans y sont ajoutés (§1).
- **Q143** : oui, contrôle des documents propre au transfert (D149).
- **Date de l'accord oral** de la direction : le 22/12/2026, confirmée.

L'avenant tel que livré, avec ces quatre réponses, est **validé le 24/12/2026** (Hafedh) ; pull request n° 23 fusionnée dans `main`. Reste à valider : le chiffrage du complément, par la direction.
