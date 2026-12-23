# Plan — Complément « Évolutions du parc » (écarts aux vidéos)

| Élément | Valeur |
| --- | --- |
| Origine | Rapport `docs/rapports/evolutions_parc.md` §5 : ce que les vidéos montrent et que l'avenant ne livre pas. Complément chiffré demandé par Hafedh le 23/12/2026 |
| Périmètre | Lots C1 à C6 ci-dessous ; rien d'autre. La refacturation des amendes reste exclue (Q135, bloquante) |
| Charge estimée | **22,5 j**, seuil d'alerte **27 j** (+20 %) |
| Prix | À fixer par la direction (Q144) ; travail nouveau, hors lots 1 et 2 et hors avenant D147 |
| Accord | **Aucun code avant** l'accord de la direction sur la charge et le prix, et la validation de ce plan |
| Branche | `phase/13-complement-parc`, depuis `main` une fois la pull request n° 23 fusionnée |
| Statut | **Proposé**, à valider |

## 1. Lots

| Lot | Contenu | Vidéo | Charge (j) |
| --- | --- | --- | --- |
| **C1** | **Frises d'étapes** : un composant `x-av.steps` (étapes numérotées, date sous chaque étape faite, étape en cours mise en avant), posé sur la fiche du sinistre (Déclaré, Expertisé, Indemnisé, Clos), de l'amende (Reçue, Conducteur identifié, Payée) et du transfert (Demandé, Accordé, Parti, Arrivé, Réceptionné). Les étapes sont lues dans les données existantes, sans nouveau statut | 3, 4, 5 | 1,5 |
| **C2** | **Photos départ / retour** : (a) au retour, sur la tablette, la photo du départ du même angle en calque dans le viseur ; (b) sur l'écran de comparaison, un curseur qui superpose les deux photos ; (c) bandeau kilométrage, carburant et nombre de dommages, départ contre retour ; (d) dossier photo imprimable en PDF (contrat, angles, dates), depuis l'écran de comparaison et le dossier de dommage | 1 | 5 |
| **C3** | **Sinistre** : photos du départ et du retour du contrat jointes d'office au dossier ; liste des pièces du dossier cochée au fil des étapes (constat, devis, facture de réparation, photos) | 3 | 2 |
| **C4** | **Amendes** : frise des contrats du véhicule autour de l'infraction (quelques jours avant et après, l'heure de l'infraction marquée) ; tableau de l'année, toutes agences : nombre à traiter, échéances proches, montant à la charge d'Aviator, clients récidivistes signalés | 4 | 2,5 |
| **C5** | **Transferts** : (a) au planning, **manque de véhicules** détecté par agence et par catégorie (réservations confirmées sans véhicule libre), avec les véhicules libres des autres agences et un lien « Demander un transfert » prérempli ; (b) schéma du trajet entre les agences (dessin des quatre agences, sans fond de carte ni service extérieur) ; (c) signatures de l'agent et du convoyeur au départ et à l'arrivée ; (d) dommages comparés à l'arrivée (même schéma que l'état des lieux) ; (e) frais du trajet (carburant, péage, prestataire) enregistrés comme dépenses rattachées au transfert ; (f) tableau du mois : nombre de transferts, kilomètres, frais | 5 | 10 |
| **C6** | Droits et sécurité des nouveaux écrans, captures comparées aux vidéos, guides, rapport | — | 1,5 |
| | **Total** | | **22,5** |

« Quand céder » (vidéo 6) : rien à compléter, la vérification du rapport §5 le confirme.

Ordre proposé : C1 (réutilisé par C3, C4, C5), C5a (le plus utile aux agences), C2, C3, C4, le reste de C5, C6.

## 2. Règles et contraintes

- Aucun calcul dans les vues : le manque de véhicules (C5a) est calculé par un service de `app/Domain/Availability`, à partir des mêmes règles que la disponibilité (RG-01).
- Les frais d'un transfert (C5e) passent par le module des dépenses existant (TVA et justificatif comme une dépense ordinaire) ; aucune règle fiscale nouvelle.
- Le schéma du trajet (C5b) est un dessin de l'application : aucune carte ni aucun service hors de Tunisie.
- Le PDF du dossier photo (C2d) est produit sur le serveur, comme les PDF existants, sans service extérieur.
- Couleurs et composants : tokens et `x-av.*` uniquement ; frises et badges avec glyphe et libellé.

## 3. Questions

À reporter dans `docs/questions_ouvertes.md` à la validation du plan.

| N° | Question | À qui | Valeur par défaut |
| --- | --- | --- | --- |
| Q144 | Accord et prix du complément | Direction | Aucun développement sans accord |
| Q145 | Manque de véhicules (C5a) : horizon (combien de jours à l'avance), par catégorie ou par modèle, alerte push à l'agence ou affichage seul | Direction, agences | 7 jours, par catégorie, affichage seul |
| Q146 | Frais d'un transfert (C5e) : quelles natures (carburant, péage, prestataire, autre), à la charge de quelle agence | Direction | Les trois natures, à la charge de l'agence demandeuse |
| Q147 | Dossier photo imprimable (C2d) : contenu (toutes les photos ou seulement les angles avec dommage), signatures | Direction | Toutes les photos, signatures de l'état des lieux |
| Q148 | Clients récidivistes (C4) : à partir de combien d'amendes, sur quelle période | Direction | 2 amendes sur 12 mois |

## 4. Risques

- **Calque au retour (C2a)** : le viseur dépend de l'appareil photo des tablettes ; à essayer sur une vraie tablette des agences avant d'en dépendre. Repli : la photo du départ affichée à côté du viseur.
- **Manque de véhicules (C5a)** : sur le planning, un calcul de plus par affichage ; à mesurer sur un mois de 50 véhicules (condition 3 de D35).
- **Charge C5** : 10 j, le plus gros lot ; il peut être découpé (C5a seul : 3 j).

## 5. Charge par lot, si une partie seulement est retenue

| Choix | Lots | Charge (j) |
| --- | --- | --- |
| Minimal | C1, C5a, C6 | 6 |
| Agences d'abord | C1, C5 (tout), C6 | 13 |
| Complet | C1 à C6 | 22,5 |
