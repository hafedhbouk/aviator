# Écrans · Tableaux de bord et « Aujourd'hui » (module I, J-09)

Lien des maquettes : `https://claude.ai/artifact/GwkVCtsiib6Ab2TTFTKi6m#artboard-<ID>`. Les données affichées sont des **données de démonstration** ; elles illustrent les cas à gérer, elles ne sont pas des données de départ.

Légende des profils : **SA** super admin · **AS** admin siège · **AG** utilisateur d'agence.

---

## BO-Dashboard-SA · Tableau de bord du super admin

| | |
| --- | --- |
| Module | I · Statistiques et tableau de bord ; J-09 (approbations) |
| Maquette | `BO-Dashboard-SA` · 1 440 px ; déclinaison `BO-Dashboard-SA-Mobile` · 390 px · capture : [BO-Dashboard-SA.png](../captures/BO-Dashboard-SA.png), [BO-Dashboard-SA-Mobile.png](../captures/BO-Dashboard-SA-Mobile.png) |
| Profil | SA uniquement |
| Filament | Page d'accueil du panneau (`Dashboard`) avec widgets ; carte d'approbations = widget Livewire |
| Exigences | I-06, I-07, I-08, I-11, I-14, I-20, I-22, D-04, F-05, K-11, J-09 |

**Objectif.** Donner au super admin les indicateurs clés du mois et lui faire traiter les demandes d'approbation (remises, retenues, liste noire, dérogations) sans changer d'écran.

**Structure et zones.**

1. En-tête de page : H1 « Tableau de bord », sous-titre « Vue d'ensemble des 4 agences · novembre 2026, comparé à novembre 2025 » ; filtres à droite : Mois ▾, Année ▾, Catégorie ▾, Comparer N-1 ▾ (le filtre d'agence est celui de l'en-tête global).
2. **File d'approbations** (`approval` 50, bordure `approval-200`) : titre « ◷ 3 demandes attendent votre approbation », lien « Tout voir » ; une ligne par demande : type (Remise, Retenue sur caution, Liste noire), objet, agence, demandeur, heure, justification, montant à droite, « Refuser » + « Approuver ».
3. **Tuiles d'indicateurs** (5) : Chiffre d'affaires HT, Marge estimée, Taux d'utilisation, Impayés, Cautions en cours (mention « Hors CA », F-07). Chaque tuile : valeur, variation vs N-1, note.
4. Rangée de deux cartes : **CA HT par mois** (courbe 12 mois, N et N-1, survol) · **Comparaison des 4 agences** (tableau Agence / CA HT / Marge estimée / Utilisation / Contrats / Impayés + barre de répartition du CA).
5. Rangée de trois cartes : **Parc aujourd'hui** (barre empilée par statut + compteurs, lien « Ouvrir le planning ») · **Rentabilité par véhicule** (3 plus rentables, 2 « à revoir » I-10, mention « estimation de gestion ») · **Retards et échéances** (I-22 : retours en retard, assurances, visites, fins de leasing, entretiens, avec délai à droite).

**Composants.** `x-av.approval-card`, `x-av.kpi-tile`, `x-av.chart` (courbe, barre de répartition), `x-av.table` compact, `x-av.badge` (famille `vehicle`), `x-av.vehicle-image` `thumb`, `x-av.progress`.

**Champs.** Filtres : Mois (select, défaut mois en cours), Année (select), Catégorie (select : Toutes + catégories A-03), Comparer à N-1 (bascule). Aucun champ de saisie.

**Actions et interactions.**

- Approuver / Refuser : ouvre une confirmation ; « Refuser » exige un motif. Résultat : la ligne disparaît, toast, notification push à l'agence demandeuse, inscription au journal (J-04).
- Clic sur une demande : détail (document concerné : contrat, caution, fiche client).
- Clic sur une tuile ou une ligne d'agence : statistiques filtrées (BO-Stats-*).
- Survol de la courbe : info-bulle mois, N, N-1, variation. « Voir en tableau ».
- Clic sur un retard ou une échéance : document ou véhicule concerné.

**États.**

| État | Comportement |
| --- | --- |
| Normal | Comme la maquette |
| Chargement | Squelettes par carte (les widgets se chargent indépendamment) |
| Vide | File d'approbations absente s'il n'y a aucune demande ; « Aucun retard ni échéance dans les 30 jours » |
| Erreur | Erreur par carte : « Indicateur indisponible · Réessayer », le reste de la page reste utilisable |
| Succès | Toast « Remise approuvée · L'agence de Sousse a été prévenue » |
| Conflit | Demande déjà traitée ailleurs : « Cette demande a déjà été traitée » et rafraîchissement de la file |

**Responsive.** Ordinateur : grille 12 colonnes (5 tuiles sur une ligne, cartes 6/6 puis 4/4/4). Tablette : tuiles 3 + 2, cartes en une colonne. Smartphone : voir BO-Dashboard-SA-Mobile.

**Dépendances.** BO-Contrat-Wizard (remise), BO-Caution-Detail (retenue), BO-Recos (liste noire), BO-Stats-Renta, BO-Stats-Activite, BO-Planning, BO-Factures (impayés), BO-Cautions, BO-Leasing, BO-Vehicule-Fiche.

---

## BO-Dashboard-SA-Mobile · Tableau de bord du super admin sur smartphone

| | |
| --- | --- |
| Maquette | `BO-Dashboard-SA-Mobile` · 390 px · capture : [BO-Dashboard-SA-Mobile.png](../captures/BO-Dashboard-SA-Mobile.png) |
| Profil | SA |
| Exigences | J-09, J-11, J-12 |

**Objectif.** Rendre le pilotage et les approbations **pleinement utilisables sur smartphone** (J-09).

**Structure.** En-tête `marine-900` (logo, sélecteur « Toutes ▾ », cloche) ; H1 « Tableau de bord » + période ; cartes d'approbation empilées (type, agence, objet, montant, « Refuser » / « Approuver » pleine largeur, 48 px) ; tuiles 2 × 2 (CA HT, Marge, Utilisation, Impayés) ; « CA HT par agence » en barres horizontales ; « Rentabilité · 12 mois » (classement court + lien « Classement ») ; « Retards et échéances » ; barre d'onglets Accueil · Approbations · Recherche · Rentabilité · Plus.

**Interactions.** Identiques à l'ordinateur ; confirmation d'approbation en panneau du bas ; motif de refus obligatoire. L'ouverture d'une notification push mène directement à la demande.

**États.** Mêmes que l'ordinateur ; hors connexion : bandeau « Hors connexion · les décisions seront envoyées au retour du réseau » *(dépend de la proposition P2)*.

**Dépendances.** BO-Dashboard-SA, BO-Stats-Renta, BO-CRM-Recherche.

---

## BO-Dashboard-Admin · Tableau de bord de l'admin siège

| | |
| --- | --- |
| Maquette | `BO-Dashboard-Admin` · 1 440 px · capture : [BO-Dashboard-Admin.png](../captures/BO-Dashboard-Admin.png) |
| Profil | AS |
| Exigences | I-06 à I-08, I-14, I-20, I-22, H-01 à H-06, B-12, E-07 |

**Objectif.** Mêmes indicateurs que le super admin, sans les approbations, avec les tâches de gestion du siège.

**Structure.** Identique à BO-Dashboard-SA, sauf la zone 2 remplacée par **« À traiter au siège »** : trois cartes :

| Carte | Contenu | Action |
| --- | --- | --- |
| Exports pour l'expert-comptable | Mois à exporter, badge « ▲ Novembre à préparer », factures et avoirs, encaissements, dernier export | « Préparer l'export de novembre » → BO-Exports |
| Loyers de leasing du mois | Loyers du mois, pointés, à pointer (badge « ◆ 9 à pointer »), total des loyers HT | « Ouvrir les échéanciers » → BO-Leasing |
| Impayés à relancer | Par agence, montant, badge « ! 2 > 30 jours » | « Voir les relances » → BO-Factures (filtre impayés) |

**Différences de droits.** Pas de carte d'approbation, pas d'accès au carnet d'adresses ; menu sans Approbations, Carnet, Utilisateurs, Journal d'audit, Import (03-navigation).

**États, responsive, dépendances.** Comme BO-Dashboard-SA ; dépendances supplémentaires : BO-Exports, BO-Leasing.

---

## BO-Dashboard-Agence · Aujourd'hui (utilisateur d'agence)

| | |
| --- | --- |
| Maquette | `BO-Dashboard-Agence` · 1 440 px ; déclinaison `R-Agence-Tablette` · 1 024 px · capture : [BO-Dashboard-Agence.png](../captures/BO-Dashboard-Agence.png), [R-Agence-Tablette.png](../captures/R-Agence-Tablette.png) |
| Profil | AG (son agence) ; SA et AS peuvent l'ouvrir pour une agence choisie |
| Filament | Page libre `TodayPage`, page d'accueil des utilisateurs d'agence |
| Exigences | I-22 (fin du 4.9), C-02, D-01, E-09, F-08, J-12 |

**Objectif.** L'activité du jour de l'agence : départs, retours, retards, et les actions du comptoir à un clic.

**Structure et zones.**

1. En-tête : H1 « Aujourd'hui · samedi 28 novembre », sous-titre « Agence de Sousse · ouverte de 08:00 à 19:00 » ; actions « Encaisser » (secondaire), « Nouveau contrat » (secondaire), « + Nouvelle réservation » (principal).
2. Bandeau d'alerte `danger` s'il y a un retard : « 1 retour en retard · Hyundai Tucson 231 TU 1407 · Sami Jaziri · prévu hier à 18:00 », lien « Voir le contrat ».
3. Quatre tuiles : Départs (dont partis), Retours (dont rentrés), Retard, Disponibles (sur le parc de l'agence).
4. Deux colonnes : **Départs du jour** et **Retours du jour** : une ligne par mouvement : heure, vignette, client, véhicule, statut (Parti, Remise à approuver, Confirmée, Rentré, En cours), action de la ligne : « Voir le contrat », « Ouvrir le brouillon », « Démarrer le contrat » (principal), « Voir l'état des lieux », « Enregistrer le retour » (principal).
5. Rangée : **Mes demandes au super admin** (statut ◷ en attente / ● approuvée, avec heure) · **Cautions à restituer** (client, contrat, mode, montant, délai) · **Activité de l'agence · novembre** (CA HT, contrats, taux d'utilisation, impayés, lien « Statistiques »).
6. **Disponible ailleurs aujourd'hui** : tableau catégorie × autres agences (lecture seule, 3.1).

**Champs.** Aucun.

**Actions.** « Démarrer le contrat » → BO-Contrat-Wizard pré-rempli depuis la réservation ; « Enregistrer le retour » → BO-Restitution ; « Encaisser » → BO-Caisse (nouvel encaissement) ; lignes cliquables vers le document.

**États.** Vide : « Aucun départ aujourd'hui » / « Aucun retour aujourd'hui » dans la colonne concernée ; chargement : squelettes de lignes ; erreur : par carte ; mise à jour : la liste se rafraîchit après chaque action (et toutes les 60 s, à valider).

**Responsive.** Tablette (R-Agence-Tablette, ci-dessous). Smartphone : tuiles 2 × 2 cliquables comme filtres, une seule liste chronologique, bouton flottant « + Nouvelle réservation ».

**Dépendances.** BO-Resa-Creation, BO-Contrat-Wizard, BO-Restitution, BO-Contrat-Detail, BO-Caisse, BO-Cautions, BO-Stats-Activite, BO-Planning.

---

## R-Agence-Tablette · Aujourd'hui sur tablette

| | |
| --- | --- |
| Maquette | `R-Agence-Tablette` · 1 024 × 768 (paysage) · capture : [R-Agence-Tablette.png](../captures/R-Agence-Tablette.png) |
| Profil | AG |
| Exigences | J-10 |

**Structure.** Rail 88 px (Aujourd'hui avec compteur de retards, Planning, Réservations, Contrats, Clients, Véhicules, Caisse, Plus) ; en-tête 64 px (fil d'Ariane, agence fixe, cloche, avatar d'agence) ; H1 + date et heure ; actions « Rechercher un client » et « + Nouvelle réservation » (48 px).

1. **Quatre tuiles-filtres** (`role="tab"`) : Départs du jour, Retours du jour, En retard (valeur `danger-700`), Tous les mouvements. La tuile active a une bordure `lagon` 2 px.
2. **Liste des mouvements** filtrée, triée par heure (retards en tête) : heure + sens (DÉPART en `lagon-700`, RETOUR en `muted`), vignette 88 × 56, client et n°, véhicule, badge, **bouton d'action 48 px** (min. 170 px) : principal pour « Établir le contrat » et « Restituer », secondaire pour « Voir le contrat », « Voir l'état des lieux », « Appeler le client ». Ligne en retard sur fond `row-late`.
3. **Véhicules de l'agence** : grille de 3 cartes (image 96 px, modèle, immatriculation, badge : Disponible, En préparation, Départ 14:00, En location, En retard).

**Interactions.** Le bouton d'action ouvre l'écran correspondant (contrat, restitution, état des lieux). « Appeler le client » dépend de la réponse à **Q4** (téléphone visible par l'agence pendant la location) : à retirer si la réponse est non.

**États.** Liste vide pour un filtre : « Aucun mouvement de ce type aujourd'hui ».

**Dépendances.** BO-Contrat-Wizard, BO-Restitution, BO-EDL-Tablette, BO-CRM-Recherche, BO-Resa-Creation.
