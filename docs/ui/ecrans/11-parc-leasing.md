# Écrans · Parc automobile et leasing (module B)

Profils : **SA** super admin · **AS** admin siège · **AG** utilisateur d'agence. Données de démonstration non contractuelles.

---

## BO-Parc-Liste · Véhicules

| | |
| --- | --- |
| Maquette | `BO-Parc-Liste` · 1 440 px · capture : [BO-Parc-Liste.png](../captures/BO-Parc-Liste.png) |
| Profils | SA, AS (gestion) · AG (lecture de la disponibilité de toutes les agences, 3.1 ; déclarations D3) |
| Filament | `VehicleResource` · `ListVehicles` |
| Exigences | B-01, B-04, B-05, B-07, B-09, B-11, 5.1 |

**Objectif.** Retrouver un véhicule, voir son statut et ses échéances, filtrer le parc.

**Structure.**

1. H1 « Véhicules », sous-titre « 42 véhicules en service dans les 4 agences · 3 sortis du parc » ; actions « Exporter » (SA, AS) et « + Ajouter un véhicule » (SA, AS).
2. Pastilles de statut avec compteurs : Tous · ● Disponible · ▶ Loué · ◆ Réservé · ▲ En maintenance · ■ Indisponible · × Sorti du parc (`role="tablist"`).
3. Barre de filtres : recherche « Immatriculation, châssis, modèle… », Agence ▾, Catégorie ▾, Financement ▾ (comptant, crédit, leasing), Échéances ▾ (assurance, visite, entretien sous 30 jours), compteur « 10 affichés sur 42 ».
4. Tableau : Véhicule (vignette `thumb` + modèle + immatriculation) · Catégorie · Agence (rattachement ; mention de localisation si différente, B-04) · Kilométrage · Statut · Assurance (échéance ; ▲ si sous 30 jours, ! si expirée) · Visite technique · Financement (type + fin) · ⋯.
5. Pied : légende « ▲ Échéance sous 30 jours · ! Échu : le véhicule ne peut pas partir en location » ; pagination.

**Champs.** Filtres uniquement.

**Actions.** Ligne → BO-Vehicule-Fiche ; ⋯ : Ouvrir, Planifier un entretien, Voir le planning ; « + Ajouter un véhicule » → BO-Vehicule-Form.

**Règles d'affichage.** Statut **dérivé des opérations** (5.1), jamais modifiable dans la liste. Un véhicule dont l'assurance ou la visite est échue porte la mention bloquante.

**États.** Vide (aucun véhicule) : « Ajoutez votre premier véhicule » + action (SA, AS) ; filtres sans résultat : « Aucun véhicule ne correspond · Effacer les filtres ».

**Responsive.** Tablette : colonnes Véhicule, Agence, Statut, Échéances, ⋯. Smartphone : cartes (vignette, modèle, immatriculation, statut, prochaine échéance).

**Dépendances.** BO-Vehicule-Fiche, BO-Vehicule-Form, BO-Planning, BO-Maintenance.

---

## BO-Vehicule-Fiche · Fiche véhicule

| | |
| --- | --- |
| Maquette | `BO-Vehicule-Fiche` · 1 440 px ; déclinaison `BO-Vehicule-Fiche-Mobile` · 390 px · capture : [BO-Vehicule-Fiche.png](../captures/BO-Vehicule-Fiche.png), [BO-Vehicule-Fiche-Mobile.png](../captures/BO-Vehicule-Fiche-Mobile.png) |
| Profils | SA, AS (complète) · AG (sans les onglets Financement et Charges et rentabilité, 3.1) |
| Filament | `VehicleResource` · `ViewVehicle` (infolist + onglets) |
| Exigences | B-01 à B-08, B-11, I-01, I-07, I-08 |

**Objectif.** Tout savoir d'un véhicule : identité, échéances, financement, rentabilité, historique.

**Structure.**

1. Bandeau : image principale 4:3 (`x-av.vehicle-image` `main`, galerie, « + Photos »), H1 « Peugeot 208 », immatriculation, badge de statut, catégorie, agence ; prochaine réservation liée (« RS-00342 ») ; actions « Planifier un entretien », « Modifier » (SA, AS), « Plus d'actions » (sortie du parc B-10, correction de kilométrage B-03).
2. Onglets (`role="tablist"`) : Synthèse · Locations · Maintenance et dépenses · Charges et rentabilité · Financement · Documents et photos · Historique des statuts.
3. Onglet Synthèse : cartes **Identification** (B-01) · **Assurance et visite technique** (B-05, échéances avec badges) · **Acquisition** (B-02) · **Financement en cours** (type, société, fin, loyers payés / total avec barre) · **Rentabilité · 12 mois** (CA HT, charges, marge, rentabilité ; mention d'estimation) · **Kilométrage et entretien** (km actuel, prochain entretien, historique court).

**Champs (lecture).** Identifiant interne, immatriculation, châssis, marque, modèle, catégorie, année, couleur, carburant, boîte ; agence de rattachement et localisation ; assurance (compagnie, police, échéance) ; visite technique (date, échéance) ; acquisition (date, fournisseur, prix, mode de financement, apport) ; kilométrage.

**Actions.**

- Correction de kilométrage : modale avec nouvelle valeur et **motif obligatoire** ; seule voie pour baisser le compteur (B-03), inscrite au journal (J-04).
- Sortie du parc : modale (vente ou rebut, date, prix de cession) ; statut « Sorti du parc » définitif (5.1).
- « + Photos » : `x-av.file-upload` multiple ; la première photo devient l'image principale (DS 06).

**États.** Onglets vides : « Aucune location pour ce véhicule », etc. Véhicule sorti du parc : bandeau `neutral` « Sorti du parc le … », actions de modification masquées.

**Avenant « Évolutions du parc » (lots E1 et E2, plan `docs/plans/evolutions_parc.md`).** Pas de maquette dédiée (D139) : composants existants, tokens du thème.

- Carte **Rentabilité · 12 mois** : CA HT, charges, marge estimée (signée), rentabilité, taux d'utilisation, alerte si la marge est négative ; période et date de calcul ; lien « Voir dans les statistiques » vers BO-Stats-Renta filtré sur le véhicule et la même période.
- Carte **Valeur nette de gestion** (D140) : prix d'achat (ou apport du leasing), durée de répartition et mois couverts, part déjà comptée en charge, valeur restante ; mention « estimation de gestion, pas un amortissement comptable ».
- Onglet **Charges et rentabilité** : barres de la marge sur 24 mois (un emplacement par mois), tableau mensuel (CA HT, charges réelles, charges estimées, marge, jours loués, kilomètres) ; action « Détail » : modale listant les recettes (factures, avoirs), les charges réelles (dépenses, part du mois des charges réparties, loyers, intérêts) et les charges estimées, avec une alerte si les statistiques du mois ne sont pas à jour.
- Visibles des seuls profils autorisés à l'onglet « Rentabilité » des statistiques (SA, AS) ; l'utilisateur d'agence ne voit ni les cartes ni l'onglet.
- Liste des dépenses : filtre « Véhicule ».
- Onglet **Santé** (lot E3, premier onglet après Synthèse) : état d'ensemble (`VehicleHealthLevel` : ● Bon état, ▲ À surveiller, ! Action requise, le plus grave l'emporte) ; cartes Échéances (assurance, visite, vignette ; fin du leasing ou du crédit pour le siège seulement ; départ en location autorisé ou bloqué), Entretien (plans actifs, écart, date estimée d'après le kilométrage des 90 derniers jours, sinon de 12 mois), État mécanique (check-list du dernier retour validé, lot E3b), Kilométrage (12 mois en barres), Immobilisations et sinistres (jours sur 12 mois, immobilisation en cours, sinistres non clos, dossiers de dommage ouverts), Alertes triées. Visible de tous les profils qui voient le véhicule. Seuils : réglages « Parc » (`fleet.health_watch_days` 30 j, `fleet.health_financing_watch_days` 90 j).
- Page **Santé du parc** (`FleetHealthPage`, `/parc/sante`, lot E3) : bouton « Santé du parc » de la liste des véhicules, fil d'Ariane « Véhicules › Santé du parc », **hors menu** (le menu normatif de `03-navigation.md` §2 n'est pas modifié) ; tuiles par état (filtre), filtre Agence pour le siège, tableau Véhicule · Agence · Kilométrage · Prochaine échéance · Alertes · État, du plus urgent au moins urgent ; véhicules sortis du parc exclus.
- Page **Renouvellement du parc** (`FleetRenewalPage`, `/parc/renouvellement`, lot E8, vidéo du scénario 6) : bouton « Renouvellement du parc » de la liste des véhicules, fil d'Ariane « Véhicules › Renouvellement du parc », **hors menu** ; super admin et admin seulement (mêmes droits que la rentabilité). Ligne des seuils de la direction (lien « Modifier les seuils » vers Réglages › Statistiques pour le super admin), tuiles par recommandation (`RenewalRecommendation` : ! Céder, ▲ À examiner, ◷ Option à décider, ● Garder ; filtre), filtre Agence, tableau Véhicule (· leasing) · Agence · Âge · Kilométrage · Marge sur 12 mois · Recommandation et sa raison (« 3 seuils sur 3 », « marge », « 40 j ») ; valeur atteinte en rouge, proche en orange ; véhicules sortis du parc exclus. Règles : plan `docs/plans/evolutions_parc.md` §6.
- **Fiche de décision** (`VehicleRenewal`, `/parc/vehicules/{id}/renouvellement`, lot E8) : depuis la liste ; titre « Marque Modèle · immatriculation · agence de … », fil d'Ariane « Véhicules › Renouvellement du parc › immatriculation ». Trois cartes (Âge et date d'achat, Kilométrage, Marge sur 12 mois et celle des 12 mois précédents) avec la phrase du seuil ; carte « Tendance » (marge mois par mois sur 24 mois, graphique de l'onglet Rentabilité ; coût au kilomètre et jours d'immobilisation par année, 4 ans) ; encart de recommandation ; « Garder un an de plus, ou céder maintenant ? » (véhicule acheté : deux colonnes, total, verdict, réservations à venir à réaffecter, mention de fiscalité) ; « Fin du leasing » (leasing en cours : lever l'option ou restituer, recommandation, lien vers le financement). Action « Saisir les prix de revente » : super admin seulement, véhicule acheté au parc. La sortie du parc reste l'action de la fiche du véhicule ; l'issue du leasing, celle du financement. **Écart à la vidéo** : pas de coût de restitution (inconnu de l'application) ni de ligne « dont distribution à 120 000 km » (les plans d'entretien n'ont pas de coût).

**Responsive.** Smartphone (BO-Vehicule-Fiche-Mobile) : image en tête, statut et actions, rentabilité 12 mois, puis sections repliables (Assurance et visite, Financement, Locations, Maintenance, Identification), boutons « Planifier un entretien » et « Voir le planning ».

**Dépendances.** BO-Parc-Liste, BO-Vehicule-Form, BO-Leasing, BO-Maintenance, BO-Intervention, BO-Planning, BO-Resa-Detail, BO-Stats-Renta.

---

## BO-Vehicule-Form · Ajouter ou modifier un véhicule

| | |
| --- | --- |
| Maquette | `BO-Vehicule-Form` · 1 440 px · capture : [BO-Vehicule-Form.png](../captures/BO-Vehicule-Form.png) |
| Profils | SA, AS |
| Filament | `VehicleResource` · `CreateVehicle` / `EditVehicle` |
| Exigences | B-01, B-02, B-03, B-04, B-05, B-08, B-11, B-15 |

**Objectif.** Saisir un véhicule complet en une fois, avec son financement.

**Structure.** H1 « Ajouter un véhicule » ; sommaire latéral collant des 5 sections avec leur état (! erreur, ✓ complète, · à faire) ; formulaire en sections numérotées ; barre d'action en bas « Annuler » · « Enregistrer le véhicule ».

**Champs.**

| Section | Champ | Type | Règle |
| --- | --- | --- | --- |
| 1. Identification | Immatriculation * | texte | Unique (erreur : « Déjà utilisée par la Renault Clio du parc de Tunis ») |
| | Numéro de châssis * | texte | Unique |
| | Identifiant interne | texte | Généré si vide (VH-0017) |
| | Marque *, Modèle * | texte | — |
| | Catégorie * | select (A-03) | — |
| | Année * | nombre | — |
| | Couleur | select de couleurs | Alimente l'illustration de repli |
| | Carburant *, Boîte * | select | — |
| 2. Rattachement et kilométrage | Agence de rattachement * | select (A-02) | — |
| | Localisation actuelle * | select | — |
| | Kilométrage à l'entrée * | `input-km` | — |
| 3. Acquisition et financement | Date d'acquisition * | date | — |
| | Fournisseur | select (G-05) | — |
| | Prix d'achat HT * | `input-money` | — |
| | Mode | radio-card : Comptant · Crédit bancaire · Leasing | Affiche les champs du mode choisi |
| | *Leasing :* Société *, Référence *, Début *, Fin *, Apport initial (premier loyer majoré) *, Loyer mensuel HT *, Loyer mensuel TTC *, Valeur résiduelle | texte, dates, montants | Échéancier généré à l'enregistrement (B-12) |
| | *Crédit :* montant, durée, mensualité | montants, nombre | B-15 |
| 4. Assurance et visite technique | Compagnie *, N° de police *, Échéance de l'assurance *, Échéance de la visite technique * | texte, dates | Alerte si échéance < 30 jours |
| 5. Documents et photos | Carte grise, attestation d'assurance, photos | `file-upload` | PDF, JPG, PNG · 10 Mo |

**États.** Erreur de validation : section marquée ! dans le sommaire, champ en erreur, focus sur le premier champ en erreur. Succès : redirection vers la fiche + toast « Véhicule enregistré ».

**Responsive.** Tablette : 2 colonnes, sommaire en haut. Smartphone : 1 colonne, sommaire remplacé par des sections repliables, barre d'action collée.

**Dépendances.** BO-Parc-Liste, BO-Vehicule-Fiche, BO-Leasing, BO-Depenses (fournisseurs), BO-Parametres (catégories, agences).

---

## BO-Leasing · Contrat de leasing

| | |
| --- | --- |
| Maquette | `BO-Leasing` · 1 440 px · capture : [BO-Leasing.png](../captures/BO-Leasing.png) |
| Profils | SA, AS |
| Filament | `VehicleFinancingResource` · `ViewVehicleFinancing` |
| Exigences | B-11, B-12, B-13, B-14, I-03 |

**Objectif.** Suivre un contrat de leasing, pointer les loyers payés et décider de la fin du contrat.

**Structure.**

1. En-tête : H1 « Contrat de leasing LS-2024-0418 », véhicule lié (vignette, modèle, immatriculation), société de leasing ; actions « Exporter l'échéancier », « Modifier ».
2. **Conditions du contrat** : société, référence, début, fin, apport initial, loyer mensuel HT et TTC, valeur résiduelle, option d'achat ; barre « Loyers payés 34 / 36 ».
3. **Fin du leasing** (B-13, B-14), affichée à l'approche de l'échéance : titre « ◆ Fin du leasing le 31/01/2027 · dans 64 jours » ; choix en `radio-card` : « Lever l'option d'achat » (le véhicule devient propriété d'Aviator pour la valeur résiduelle) · « Restituer le véhicule » (sortie du parc à la date de restitution) ; « Enregistrer la décision ».
4. **Échéancier des loyers (B-12)** : N° · Échéance · Loyer HT · TTC · Statut (● Payé / ○ À payer) · action « Marquer comme payé » (avec date de paiement).

**Règles.** Un loyer n'est compté qu'une fois dans les charges (RG-17). La décision de fin de leasing est journalisée.

**États.** Échéancier entièrement payé : bandeau `success`. Contrat terminé : lecture seule.

**Responsive.** Smartphone : conditions en liste, échéancier en cartes (échéance, montant, statut, action).

**Dépendances.** BO-Vehicule-Fiche, BO-Stats-Charges, BO-Dashboard-Admin (loyers à pointer).
