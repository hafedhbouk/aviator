# Rapport de fin de phase 13 — Complément « Évolutions du parc »

> **Brouillon du 27/12/2026** : les captures comparées aux vidéos (§5) et l'essai sur tablette (§7) restent à faire ; ce rapport sera complété avant d'être soumis à la validation.

| Élément | Valeur |
| --- | --- |
| Complément | Lots C1 à C6 (plan `docs/plans/evolutions_parc_complement.md`) : écarts aux vidéos relevés au rapport de l'avenant (`docs/rapports/evolutions_parc.md` §5) |
| Branche | `phase/13-complement-parc`, depuis `main` (`eff410c`) ; `main` fusionnée le 26/12/2026 (`395047e`, Carbon 3.17.0) |
| Dates | 25/12/2026 au 27/12/2026 |
| Prix | 8 000 DT HT, accord oral de la direction du 25/12/2026 (D150, Q144) ; **accord écrit attendu** |
| Statut | **Brouillon** : en attente des captures, de l'essai sur tablette, puis de la validation du responsable technique |
| Critère d'acceptation | Chaque écart du rapport de l'avenant §5 traité par un lot, sans les éléments « à décider » ; aucun chiffre calculé dans une vue (services de `app/Domain`) ; aucune règle fiscale ni juridique inventée (récidivistes masqués, Q149 ; pas de refacturation, Q135, Q154) ; droits par agence respectés (revue C6, §4) |

**En bref** :

- **Livré** : frises d'étapes (sinistre, amende, transfert) ; manque de véhicules au planning ; photos départ / retour superposées, bandeau et dossier photo en PDF ; pièces du dossier de sinistre ; frise et tableau de l'année des amendes ; transferts complets (schéma du trajet, signatures, dommages comparés à l'arrivée, frais, tableau du mois, glyphe au planning).
- **Pas encore livré** : le calque au retour (C2a), au-delà de la page d'essai, attend l'essai sur une tablette d'agence.
- **Valeurs par défaut** : Q151 à Q159 sont ouvertes ; leurs valeurs par défaut s'appliquent derrière des paramètres isolés (`config/aviator.php`, `transfers.*`), avec `TODO(Q…)`.
- **Tests** : 2 491 tests, 2 489 réussis, 2 ignorés (les mêmes depuis la phase 2), au dernier contrôle complet (avant le commit de C6).
- **Charge** : 18,5 j réalisés sur C1 à C5 pour 20,5 j prévus ; C6 en cours (§6). Seuil d'alerte 30,6 j, non atteint.

---

## 1. Exigences traitées

| Lot | Statut | Remarque |
| --- | --- | --- |
| C1 Frises d'étapes | **Fait** | Composant `x-av.steps` ; sinistre, amende, transfert ; fins alternatives (refusé, annulé) |
| C5a Manque de véhicules | **Fait** | Bandeau du planning, 7 jours, par catégorie, affichage seul (Q145) ; lien « Demander un transfert » prérempli |
| C2a Calque au retour | **Page d'essai seulement** | `parc/essai-appareil-photo` ; le calque ou le repli (0,5 j) se décide après l'essai sur tablette |
| C2 Photos départ / retour | **Fait** | Curseur de superposition, bandeau kilométrage, carburant et dommages, dossier photo PDF (Q147) |
| C3 Pièces du sinistre | **Fait** | Photos du contrat jointes d'office ; liste des pièces cochée au fil des étapes |
| C4 Amendes | **Fait** | Frise du véhicule autour de l'infraction ; tableau de l'année ; récidivistes absents (Q149) |
| C5b Schéma du trajet | **Fait** | Dessin des agences, sans carte ni service extérieur ; place réglable par le super admin (Q159) |
| C5c Signatures | **Fait** | Agent et convoyeur, au départ et à l'arrivée ; motif si absence ; réception bloquée sans elles (Q151, Q152) |
| C5d Dommages à l'arrivée | **Fait** | Sans schéma ; état de départ repris du dernier retour, figé par la signature ; nouveau dommage signalé au siège ; sinistre E5 déclaré par le siège (Q153, Q154) |
| C5e Frais du trajet | **Fait** | Dépenses rattachées au transfert ; natures « Péage » et « Convoyage » (Q155) ; agence demandeuse (Q156) |
| C5f Tableau du mois | **Fait** | Kilomètres réels (Q157) ; l'agent sans les frais (Q158, D70) |
| C5g Transfert au planning | **Fait** | Glyphe ⇄ et style propre, sans couleur nouvelle tant que Q150 est ouverte |
| C6 Revue | **En cours** | Droits (§4) et guides faits ; captures et essai sur tablette à faire |

## 2. Fichiers créés ou modifiés

Commits de la phase, hors fusions de `main` :

| Commit | Contenu |
| --- | --- |
| `05b0546` | C1 |
| `3a7046e` | C5a |
| `9c1d781` | C2 et page d'essai de C2a |
| `ae5e55a`, `c6506c2` | C3, tests après relecture |
| `3ed83cf`, `bff491d` | C4, tests après relecture |
| `4888750` (par `main`), `395047e` | Carbon 3.17.0 (avis de sécurité du 26/12/2026), fusion dans la phase |
| `c461a55`, `6c40b3a`, `f87104d`, `d0a34de` | C5b, C5e, C5f, C5g |
| `f49a536`, `1a9950b` | C5c, droits revérifiés sous verrou et tests après relecture |
| `07a3325`, `b863a15` | C5d, tests après relecture |

Domaine : `app/Domain/Transfers` (signatures, dommages, frais, tableau du mois, schéma, frise), `app/Domain/Fines` (frise du véhicule, tableau de l'année), `app/Domain/Maintenance` (pièces du dossier, frise), `app/Domain/Availability` (manque de véhicules), `app/Domain/Rental` (bandeau départ contre retour, dossier photo). Migrations : place des agences sur le schéma, dépense rattachée à un transfert, signatures et dommages du transfert, transfert d'origine d'un sinistre.

C6 ajoute ou modifie : la revue des droits (plan §18), ses deux corrections (§4) et un test de la double authentification sur la route des signatures ; les guides `guide_utilisateur_agence.md` (planning, photos départ / retour, sinistres, amendes, transferts), `guide_admin_siege.md` (transferts, amendes, sinistres), `guide_super_admin.md` (place des agences) ; ce rapport.

## 3. Tests

**Commande** : `composer check`, avant chaque commit. Dernier contrôle complet (avant le commit de C6, 27/12/2026) : Pint OK, Larastan 0 erreur, **2 491 tests, 2 489 réussis, 2 ignorés, 15 602 assertions**, `composer audit` sans vulnérabilité hors l'avis ignoré D148, `npm audit` 0 vulnérabilité, build OK. CI GitHub verte à chaque envoi, jusqu'à `b863a15` compris (run 52112384294).

| Fichier | Ce qu'il prouve |
| --- | --- |
| `tests/Feature/Transfers/TransferTest.php` | Schéma, frais, tableau du mois, glyphe, signatures (droits par étape, audit, motif, verrou), dommages (reprise, figement, droits, notification au siège, sinistre réservé au siège), paramètres isolés de Q151 à Q159 |
| `tests/Feature/Fines/FineTest.php` | Frise du véhicule (blocs d'une autre agence sans numéro), tableau de l'année, récidivistes masqués |
| `tests/Feature/Maintenance/IncidentJourneyTest.php` | Pièces du dossier, photos jointes d'office, liens réservés à qui voit le contrat |
| `tests/Feature/Rental/PhotoComparisonTest.php` | Curseur, bandeau, dossier photo PDF, hors de portée : 404 |
| `tests/Feature/Rights/RouteSweepTest.php` | Page d'essai de l'appareil photo classée par profil |

## 4. Défauts trouvés et corrigés

| Défaut | Où | Correction | Preuve |
| --- | --- | --- | --- |
| L'agence de départ voyait le numéro du sinistre déclaré depuis le transfert, qu'elle ne peut pas ouvrir | Fiche du transfert, carte « Dommages » (C5d) | Seuls les sinistres que l'utilisateur peut ouvrir | `TransferTest` (C6) |
| Le transfert gardait le style des blocs « occupé » dans la frise de l'amende | Fiche de l'amende (C4) | Style propre du transfert (C5g) | `FineTest` (C6) |
| Une signature envoyée au moment de la réception pouvait s'enregistrer sur un transfert reçu ; image orpheline si l'écriture échouait | Signatures (C5c) | Droits revérifiés sous verrou ; image effacée en cas d'échec | `1a9950b` (conflit simultané sans test dédié) |
| Un transfert au planning de bureau montrait le glyphe ○ des blocs « occupé » | Planning (C5g) | Classe propre au transfert | `TransferTest` |

## 5. Écarts aux vidéos et décisions

*À compléter avec les captures*, **reportées à l'essai sur tablette** (décision de Hafedh, 27/12/2026) : le site local sert `D:\aviator`, sur une autre branche. Points à vérifier sur les captures (plan §12 et §15) : glyphe ⇄ au planning ; deux agences de la même ville superposées sur le schéma du trajet ; libellé d'une ville inconnue qui déborde du schéma.

Écarts connus, voulus :

- **Dommages du transfert sans schéma** (C5d) : zone, description, gravité ; un schéma complet demanderait une réponse de la direction à Q153.
- **Couleur du transfert au planning** (C5g) : glyphe et style neutre, sans couleur nouvelle tant que la charte n'a pas de token (Q150).
- **Récidivistes** (C4) : colonne absente tant que la base légale n'est pas confirmée (Q149).

Décision de la phase : D150 (accord et prix). Aucune décision nouvelle en C6.

## 6. Charge consommée

| Lot | Prévu (j) | Estimé (j) |
| --- | --- | --- |
| C1 | 1,5 | 1,5 |
| C5a | 3 | 2,5 |
| C2a (page d'essai) | 0,5 sur 3 | 0,5 |
| C2 | 3,5 | 2,5 |
| C3, tests après relecture | 2 | 2 |
| C4, tests après relecture | 2,5 | 2,25 |
| C5b à C5g, tests après relecture | 7,5 | 7,25 |
| C6 (droits et guides, à ce jour) | 2,5 | 0,75 |
| **Total à ce jour** | | **19,25** |

Reste prévu : C6 (captures, essai sur tablette, rapport final : 1,75 j) et le reste de C2a (2,5 j si le calque est retenu, 0 j avec le repli). Prévision de fin : 21 à 23,5 j pour 25,5 j prévus ; seuil d'alerte 30,6 j, non atteint. Estimations sans relevé horaire.

## 7. Risques

- **Tablette** : le calque (C2a) et les signatures au doigt (C5c) n'ont été vus qu'au navigateur du poste ; l'essai avec une agence reste à faire.
- **Réception bloquée** : sans signature ni motif, la réception est refusée (valeur par défaut de Q152) ; à confirmer par la direction avant la mise en service.
- **Dommage d'un transfert non repris par le contrat suivant** : l'état des lieux de départ d'un contrat ne reprend que les dommages du dernier retour de contrat ; un dommage noté à l'arrivée d'un transfert se reporte à la main (plan §17, guide de l'agence). À présenter avec Q153 et Q154.
- **Manque de véhicules** : un calcul de plus à chaque affichage du planning, à mesurer sur un mois de 50 véhicules (plan §4).

## 8. Questions ouvertes

Par ordre de priorité. Q152 à Q154 d'abord : elles changent ce que font les agences à chaque transfert.

| N° | Sujet | À qui | Valeur appliquée (paramètre isolé) |
| --- | --- | --- | --- |
| **Q152** | Signatures obligatoires ? Que faire en cas de refus ou d'absence ? | Direction | Les quatre demandées ; motif si l'une manque ; **la réception est refusée** tant qu'une case n'est ni signée ni motivée (`transfers.signatures.required`) |
| **Q153** | État de départ des dommages : schéma au départ, ou repris du dernier état des lieux ? | Direction, agences | Repris du dernier retour validé, complété par l'agence de départ, figé par la signature de l'agent au départ ou son motif (`transfers.damages.carry_from_last_inspection`) ; sans schéma |
| **Q154** | Nouveau dommage à l'arrivée : sinistre, retenue sur le prestataire, ou note ? | Direction | Noté sur le transfert, signalé au siège ; sinistre E5 déclaré par le siège depuis le transfert ; aucune refacturation (`transfers.damages.notify_head_office`, `incident_from_transfer`) |
| Q151 | Le convoyeur prestataire signe-t-il avec son nom saisi ? | Direction | Oui (`transfers.signatures.contractor_signs`) |
| Q155 | Natures « Péage » et « Convoyage » | Direction, cabinet pour information | Ajoutées (`transfers.costs.toll_and_conveyance`) |
| Q156 | Frais au nom de l'agence demandeuse, même si une autre a payé ? | Direction | Oui (`transfers.costs.charged_to`) |
| Q157 | Tableau du mois : kilomètres prévus ou réels ? | Direction | Réels ; prévus pour un transfert en route (`transfers.month_board.kilometres`) |
| Q158 | Tableau du mois : que voit l'agent ? | Direction | Les transferts de ses agences, **sans les frais** (`transfers.month_board.agent_costs` faux) : voir l'écart D70 ci-dessous |
| Q159 | Place des agences sur le schéma du trajet | Direction | D'après la ville, ajustable par le super admin (`transfers.route_diagram.cities`) |
| Q149 | Base légale du signalement des récidivistes (amendes) | Conseil juridique | Colonne absente pour tous |
| Q150 | Token de couleur du transfert au planning | Responsable de la charte | Aucun : style neutre, glyphe ⇄ |
| Q144 | Accord écrit de la direction, à déposer dans `docs/` | Direction | Accord oral du 25/12/2026 |

**Écart D70 / Q158** : la valeur proposée à Q158 donnait à l'agent les frais à la charge de ses agences. Or D70 réserve les dépenses au siège (cahier des charges §3.1). L'application suit D70 : l'agent voit le nombre de transferts et les kilomètres de ses agences, jamais les frais ; la carte « Frais du trajet » de la fiche est réservée au siège. Pour montrer les frais à l'agent, il faut que la direction revienne sur D70 ; le paramètre `agent_costs` le permet sans code. Q158 a été reformulée en ce sens dans le message à la direction.

**Limite de l'état des lieux suivant** (plan §17) : l'état des lieux de départ d'un contrat reprend les dommages du dernier retour de contrat, pas ceux notés à l'arrivée d'un transfert. Un dommage découvert à l'arrivée et non réparé se reporte donc à la main au départ suivant (guide de l'agence). Le relier demanderait de modifier l'état des lieux du contrat, hors de ce complément. À présenter avec Q153 et Q154.

Les questions Q151 à Q159 figurent dans `docs/questions_ouvertes.md` sur la branche `docs/questions-par-destinataire`, pas encore fusionnée.

## 9. Commandes pour le responsable technique

```bash
git push origin phase/13-complement-parc
```

Après la validation : CI verte, pull request vers `main`, fusion. En recette, l'installation habituelle (`docs/mise_en_production.md` §3) applique les migrations de la phase (`agencies.diagram_x`, `diagram_y` ; `expenses.transfer_id` ; tables `transfer_signatures`, `transfer_damages` ; `incidents.transfer_id`).

## 10. À valider

*À compléter après les captures et l'essai sur tablette.*
