# Écrans · Réservations et planning (module C)

Profils : **SA** · **AS** · **AG** (son agence ; disponibilité des autres agences en lecture). Toute disponibilité et tout prix sont calculés par les **services serveur** (disponibilité, tarification) ; l'interface n'en calcule aucun (RG-01, RG-02, RG-18).

---

## BO-Planning · Planning

| | |
| --- | --- |
| Maquette | `BO-Planning` · 1 440 px ; déclinaison `R-Planning-Mobile` · 390 px · capture : [BO-Planning.png](../captures/BO-Planning.png), [R-Planning-Mobile.png](../captures/R-Planning-Mobile.png) |
| Profils | SA, AS (toutes agences, modification) · AG (modification sur son agence, lecture ailleurs) |
| Filament | Page libre `PlanningPage` (composant Livewire `x-av.planning`) |
| Exigences | C-01, C-02, C-05, C-07, RG-01, RG-02, G-03, G-07 |

**Objectif.** Voir l'occupation de chaque véhicule (réservations, contrats, maintenance, préparation) et affecter les réservations par catégorie.

**Structure.**

1. En-tête : H1 « Planning », sous-titre « Réservations, contrats et immobilisations par véhicule · délai de préparation inclus (RG-01) » ; « + Nouvelle réservation ».
2. Barre d'outils : contrôle segmenté **Frise · Calendrier** ; navigation de période ‹ « 27/11 → 10/12/2026 » › ; « Aujourd'hui » ; pastilles d'agence **Toutes · Djerba · Sfax · Sousse · Tunis** (pastille de couleur) ; Catégorie ▾.
3. Encart `info` **« ◆ 2 réservations par catégorie à affecter à un véhicule »** : une ligne par réservation (n°, client, catégorie, départ, agence, délai « départ dans 2 h » en `warning`) + bouton « Affecter le Dacia Duster » (proposition du service de disponibilité) ; mention « Affectation au plus tard au départ (C-05) ».
4. Frise (04-tableaux-graphiques, section 3) : groupes par agence, une ligne par véhicule, 14 jours, aujourd'hui surligné.
5. Légende sous la frise : contrat en cours · réservation confirmée · brouillon · en attente d'approbation · maintenance · délai de préparation · retard · indisponible.

**Actions.**

- Clic sur une barre : panneau latéral (`x-av.drawer`) avec le résumé et « Ouvrir ».
- Glisser une barre (autre véhicule, autres dates) : demande de modification au serveur ; refus possible (« Chevauchement avec RS-00351 », « Véhicule indisponible ») ; alternative clavier par formulaire.
- Clic sur une case vide : « Nouvelle réservation » pré-remplie (véhicule, date).
- « Affecter le … » : affectation immédiate après contrôle ; toast.

**États.** Chargement : squelettes de lignes. Aucun véhicule pour le filtre : `no-result`. Conflit concurrent : toast `danger` « Le véhicule vient d'être réservé par une autre agence · Actualiser » (RG-02).

**Responsive.** Tablette : 7 jours, glisser au doigt. Smartphone (R-Planning-Mobile) : consultation, vues **Agenda** (7 pastilles de jours avec point d'activité, liste des mouvements du jour : heure, sens, client, véhicule, statut, barre de couleur à gauche) et **Véhicules** (bandeau de 7 cases par véhicule avec glyphes, légende), mention « Pour déplacer une réservation, ouvrez-la ou passez sur tablette ou ordinateur ».

**Dépendances.** BO-Resa-Creation, BO-Resa-Detail, BO-Contrat-Detail, BO-Intervention, BO-Vehicule-Fiche.

---

## BO-Resa-Liste · Réservations

| | |
| --- | --- |
| Maquette | `BO-Resa-Liste` · 1 440 px ; déclinaison `R-Resa-Mobile` · 390 px · capture : [BO-Resa-Liste.png](../captures/BO-Resa-Liste.png), [R-Resa-Mobile.png](../captures/R-Resa-Mobile.png) |
| Profils | SA, AS (toutes) · AG (son agence) |
| Filament | `ReservationResource` · `ListReservations` |
| Exigences | C-03, C-04, C-05, C-08, C-09, C-10, K-10 |

**Structure.**

1. En-tête : H1 « Réservations », sous-titre ; actions « Voir le planning », « + Nouvelle réservation ».
2. Tuiles : Départs aujourd'hui · À affecter (réservations par catégorie) · Brouillon expirant (sous 24 h) · Taux de conversion du mois (I-17).
3. Pastilles de statut : Toutes · Brouillon · Confirmée · Convertie en contrat · Expirée · Annulée (compteurs).
4. Filtres : recherche « N° de réservation, client, immatriculation… », Agence ▾, Départ ▾ (« À partir d'aujourd'hui »), Catégorie ▾.
5. Tableau : N° · Client (avec badge de recommandation si ★ ou ▲, K-10) · Véhicule ou catégorie (« Citadine · véhicule à affecter ») · Période (départ → retour) · Agences (départ → retour) · Estimation (HT + acompte éventuel) · Statut (+ précision : « départ dans 2 h », « expire le 29/11 à 09:00 », « CT-00218 · remise à approuver », motif d'annulation) · ⋯.

**Actions.** Ligne → BO-Resa-Detail ; ⋯ : Modifier, Convertir en contrat (si confirmée), Annuler… (motif obligatoire).

**États.** Vide : « Aucune réservation pour le moment » + « + Nouvelle réservation ». Une réservation expirée par la tâche planifiée (C-09) apparaît avec ◌ Expirée.

**Responsive.** Smartphone (R-Resa-Mobile) : champ de recherche 48 px, pastilles défilantes (« Départs du jour · 2 », « À venir · 1 », « Brouillons · 1 », « Toutes »), une carte par réservation (n°, statut, vignette, client, véhicule, période, montant, note d'alerte en `warning` ou `approval`), bouton flottant « + Nouvelle ».

**Dépendances.** BO-Resa-Detail, BO-Resa-Creation, BO-Planning, BO-Contrat-Wizard.

---

## BO-Resa-Creation · Nouvelle réservation

| | |
| --- | --- |
| Maquette | `BO-Resa-Creation` · 1 440 px (agence de Sousse) · capture : [BO-Resa-Creation.png](../captures/BO-Resa-Creation.png) |
| Profils | SA, AS (toute agence) · AG (départ depuis son agence) |
| Filament | `ReservationResource` · `CreateReservation` (page personnalisée, Livewire) |
| Exigences | C-01, C-03 à C-07, C-10, A-05, A-06, K-04, K-05, K-10, K-11, RG-01, RG-02, RG-15 |

**Objectif.** Créer une réservation au comptoir ou au téléphone, avec disponibilité et prix vérifiés par le serveur.

**Structure.** Deux colonnes : formulaire à gauche (sections numérotées), **estimation collante** à droite.

| Section | Contenu |
| --- | --- |
| 1. Période et agences | Agence de départ, Date de départ, Heure, Agence de retour, Date de retour, Heure ; contrôle segmenté « Réserver : Un véhicule précis · Une catégorie » ; aide « Le véhicule est bloqué dès la confirmation » |
| 2. Véhicules | Titre dynamique « Véhicules · citadines à Sousse » + « 2 disponibles sur 4 » ; une carte par véhicule de la catégorie : vignette, modèle, immatriculation, disponibilité (● Disponible · retour prévu 16:30, préparation incluse ; ■ Indisponible avec raison ; ◆ Réservé avec n°), bouton « Choisir » / « ✓ Choisi » ; mention « Disponible ailleurs (lecture seule) : Djerba 4 · Sfax 2 · Tunis 1 » |
| 3. Client | `x-av.customer-search` (K-04) ; résultats en cartes avec badge de recommandation ; Vigilance ▲ = alerte `warning` non bloquante ; **Liste noire ■ = alerte `dark`, réservation impossible sans dérogation** (bouton « Demander une dérogation », RG-15) ; « + Créer un nouveau client » avec détection des doublons (K-05) |
| 4. Options facturables (A-05) | `checkbox-card` : Siège enfant (5,000 DT / jour), GPS (4,000 DT / jour), Conducteur additionnel (20,000 DT forfait), Livraison (30,000 DT forfait), Franchise réduite (12,000 DT / jour) : prix de démonstration lus dans le paramétrage |
| Estimation (C-06) | Image du véhicule choisi ; lignes « Location · 3 j × 95,000 DT (basse saison) », options ; **Total HT estimé** ; « Caution demandée au départ » ; champ « Acompte encaissé (C-10) » ; mention « Taxes appliquées à la facture » et « Aucun paiement en ligne : règlement en agence au départ » ; boutons « Confirmer la réservation » (principal) et « Enregistrer en brouillon » |

**Champs.** Agences (select A-02), dates (`date-time`, pas de 30 min, heures hors ouverture grisées), type de réservation (segmenté), véhicule (radio-card), client (recherche serveur), options (cases), acompte (`input-money`, facultatif).

**Actions et règles.**

- Chaque changement de période, d'agence ou de catégorie relance la **recherche de disponibilité côté serveur** (C-01).
- « Confirmer » : verrou de ligne et contrôle de chevauchement (RG-02) ; en cas de conflit : toast « Le véhicule vient d'être réservé par une autre agence · Actualiser », la liste se met à jour, les saisies restent.
- Le lien « Simuler une saisie simultanée (recette, scénario 1) » de la maquette **n'existe pas en production** ; il illustre le scénario de recette.

**États.** Aucun véhicule disponible : `no-result` « Aucun véhicule disponible du … au … en citadine à Sousse » + « Élargir la recherche ». Erreur de validation : sous le champ. Succès : redirection vers BO-Resa-Detail + toast.

**Responsive.** Tablette : estimation sous le formulaire, barre d'action collée en bas. Smartphone : 1 colonne, sections repliées après validation, barre d'action collée avec le total.

**Dépendances.** BO-Resa-Detail, BO-Planning, BO-Client-Fiche, BO-Recos (dérogation), BO-Parametres (grilles, options, règles A-06).

---

## BO-Resa-Detail · Réservation

| | |
| --- | --- |
| Maquette | `BO-Resa-Detail` · 1 440 px (RS-00351) · capture : [BO-Resa-Detail.png](../captures/BO-Resa-Detail.png) |
| Profils | SA, AS · AG (son agence) |
| Filament | `ReservationResource` · `ViewReservation` |
| Exigences | C-03, C-04, C-06, C-08, C-10, D-01, J-05 |

**Structure.**

1. En-tête : H1 « Réservation RS-00351 » + badge de statut ; « Créée le 24/11/2026 à 11:20 par l'agence de Sousse · confirmée le 24/11 à 11:24 » ; actions « Annuler la réservation » (`danger-soft`), « Modifier », « Convertir en contrat → » (principal, si confirmée).
2. Carte véhicule : image 4:3, modèle, immatriculation, badge ◆ Réservé, catégorie, carburant, boîte, kilométrage ; « ● Assurance et visite technique valides à la date de départ ».
3. **Période et agences** : départ, retour, durée, agences.
4. **Client** : initiales, nom, badge de recommandation, type, nombre de locations, permis (fin du numéro, validité), conducteur additionnel ; « Ouvrir la fiche client ».
5. **Estimation (C-06)** : location (durée × tarif), kilométrage, remise, total HT estimé, acompte versé, caution prévue au départ.
6. **Historique** (`x-av.timeline`, J-05) : créée en brouillon, confirmée, retour décalé…

**Annulation (C-03).** Modale « Annuler la réservation RS-00351 ? » : conséquence (« La Renault Clio redeviendra disponible du 01/12 au 05/12/2026 »), « L'annulation est tracée et ne peut pas être défaite », **motif obligatoire** en `radio-card` (Demande du client · Véhicule indisponible (sinistre, panne) · Réservation en double · Autre motif (à préciser) + champ texte), information sur l'acompte ; boutons « Garder la réservation » / « Annuler la réservation » (`danger`, désactivé tant qu'aucun motif). Après annulation : bandeau `danger` avec motif, statut × Annulée, actions retirées.

**États.** Brouillon : bandeau « Brouillon · expire le … » + « Confirmer ». Convertie : lien vers le contrat. Expirée : lecture seule.

**Responsive.** Smartphone : sections empilées, actions dans la barre basse (« Convertir en contrat ») et ⋯ (Modifier, Annuler).

**Dépendances.** BO-Contrat-Wizard, BO-Client-Fiche, BO-Planning, BO-Caisse (acompte).
