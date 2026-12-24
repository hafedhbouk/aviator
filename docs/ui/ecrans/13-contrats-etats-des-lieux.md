# Écrans · Contrats, états des lieux et restitution (module D)

Profils : **SA** · **AS** (toutes agences) · **AG** (son agence, RG-13). Un contrat clôturé n'est plus modifiable : correction par avenant ou facture complémentaire (D-11).

---

## BO-Contrat-Liste · Contrats

| | |
| --- | --- |
| Maquette | `BO-Contrat-Liste` · 1 440 px (vue agence de Sousse) · capture : [BO-Contrat-Liste.png](../captures/BO-Contrat-Liste.png) |
| Profils | SA, AS, AG |
| Filament | `ContractResource` · `ListContracts` |
| Exigences | D-01, D-11, E-01 |

**Structure.** H1 « Contrats », sous-titre « Agence de Sousse · un contrat clôturé n'est plus modifiable : correction par avenant ou facture complémentaire (D-11) » ; action « + Nouveau contrat au comptoir ». Pastilles : Tous · Brouillons · En cours · En retard · Clôturés. Tableau : N° (lien) · Client · Véhicule (vignette, modèle, immatriculation) · Période (départ → retour prévu) · Montant HT · Statut (▶ En cours, ! Retour en retard, ▣ Clôturé, ◷ Remise à approuver) · Action de ligne : « Reprendre l'assistant » (brouillon), « Enregistrer le retour » (principal, en cours ou en retard), « Voir le contrat » (clôturé).

**États.** Vide : « Aucun contrat · + Nouveau contrat au comptoir ».

**Responsive.** Smartphone : cartes avec action principale en bas de carte.

**Dépendances.** BO-Contrat-Wizard, BO-Contrat-Detail, BO-Restitution.

---

## BO-Contrat-Wizard · Création de contrat (7 étapes)

| | |
| --- | --- |
| Maquette | `BO-Contrat-Wizard` · 1 440 px (CT-00218, étape 4) ; déclinaison `R-Contrat-Mobile` · 390 px (étape 2) · capture : [BO-Contrat-Wizard.png](../captures/BO-Contrat-Wizard.png), [R-Contrat-Mobile.png](../captures/R-Contrat-Mobile.png) |
| Profils | SA, AS, AG (son agence) |
| Filament | `ContractResource` · `CreateContract` avec `Wizard` ; brouillon persistant |
| Exigences | D-01 à D-06, D-10, F-01, F-07, RG-03, RG-10, RG-15, 5.1 |

**Objectif.** Établir le contrat au comptoir, depuis une réservation confirmée ou directement (RG-03), étape par étape, sans perte.

**Structure.** En-tête : H1 « Contrat CT-00218 », sous-titre « Créé depuis la réservation RS-00342 · brouillon enregistré à chaque étape », résumé collant (véhicule, période, agence). Barre des 7 étapes (`x-av.wizard`). Zone de l'étape : titre numéroté + aide. Pied : « ← étape précédente » · « Continuer : <étape suivante> → ».

| Étape | Contenu | Règles |
| --- | --- | --- |
| 1. Client | Carte du client (initiales, type, ancienneté, badge de recommandation) reprise de la réservation ; pièce d'identité et permis | D-02 ; vigilance = alerte ; liste noire = blocage sans dérogation (RG-15) |
| 2. Conducteurs autorisés | Conducteur principal + « + Ajouter un conducteur (option facturable) » ; pour chacun : nom, pièce, n° de permis, date de délivrance, validité, photos des pièces | **Refus** d'un permis expiré ou trop récent (D-03) avec message : « ✕ Mehdi Ben Salah ne peut pas être ajouté. Permis délivré le 12/03/2026 : ancienneté inférieure au minimum paramétré. Retirez ce conducteur ou choisissez-en un autre. » |
| 3. Véhicule | Véhicule affecté (vignette, modèle, immatriculation, catégorie, kilométrage) ; « Changer de véhicule » | Départ refusé si assurance ou visite technique échue (5.1) : alerte `danger` « Départ impossible : assurance expirée » + « Changer de véhicule » |
| 4. Tarif, options et remise | Grille appliquée automatiquement (« Citadine confort · basse saison · 120,000 DT / jour »), durée, kilométrage (illimité ou forfait + prix du km, D-05), carburant (plein / plein), options, **remise** (`input-money`) ; estimation : location, options, remise, total HT ; « Taxes calculées à la facture » | Remise au-delà du seuil de l'agence : alerte `approval` « En attente d'approbation du super admin », badge ◷, le contrat reste en brouillon et ne peut pas aller au-delà de l'étape 6 tant que la décision n'est pas rendue (RG-10). Seuil : **[À DÉFINIR · Q10]** |
| 5. Caution | Montant selon la catégorie (« 800,000 DT », Q14), mode de réception (F-01 : espèces, chèque, empreinte de carte, virement), référence, date | Mode et référence obligatoires ; « La caution est suivie à part : elle n'entre jamais dans le chiffre d'affaires (F-07). Un reçu est imprimé avec le contrat. » |
| 6. Récapitulatif | Toutes les sections en lecture avec « Modifier » par section | — |
| 7. État des lieux et signature | Carte « État des lieux de départ sur la tablette » + « Ouvrir sur la tablette » ; aperçu PDF | « Le véhicule passe en « Loué » au départ, une fois l'état des lieux validé par les deux signatures. » |

**Interactions.** Chaque « Continuer » enregistre le brouillon (serveur). Les étapes faites sont cliquables. Le bouton « Démo : simuler l'approbation » de la maquette **n'existe pas en production**.

**États.** Brouillon repris : position à la dernière étape faite. Erreur serveur : `x-av.state error` « Vos saisies sont conservées ». Succès (après étape 7) : `success` « Contrat CT-00218 créé · Le véhicule est passé en « Loué » · Imprimer le contrat ».

**Responsive.** Tablette : identique, boutons 48 px. Smartphone (R-Contrat-Mobile) : sur-titre « Étape 2 sur 7 · Conducteurs », barre de 7 segments, ligne « Suivante : … », champs 48 px à 16 px, tuiles photo 2 × 2 (« Prendre une photo » / « ✓ photo prise »), interrupteur « Conducteur additionnel · option facturable », barre d'action collée « Retour » · « Continuer (2/4 photos) ».

> **Proposition P1 (à valider)** : photos des pièces obligatoires ou non. La maquette les compte sans bloquer.

**Dépendances.** BO-Resa-Detail (source), BO-EDL-Tablette, BO-Contrat-Detail, BO-Dashboard-SA (approbation), BO-Client-Fiche, BO-Parametres (grilles, seuil, ancienneté).

---

## BO-EDL-Tablette · État des lieux sur tablette

| | |
| --- | --- |
| Maquette | `BO-EDL-Tablette` · 768 px (portrait), **plein écran sans navigation** · capture : [BO-EDL-Tablette.png](../captures/BO-EDL-Tablette.png) |
| Profils | AG (comptoir et parking) ; SA, AS |
| Filament | Page libre `InspectionPage` (Livewire), ouverte depuis l'étape 7 ou la restitution |
| Exigences | D-06, J-10, RG-04, D7 (double signature) |

**Objectif.** Constater l'état du véhicule devant le client, au départ et au retour.

**Structure (sections empilées).**

1. En-tête : contrat, véhicule, moment (Départ / Retour), bouton de sortie.
2. **Kilométrage** : `input-km` 48 px ; au retour, contrôle ≥ départ (RG-04) avec message correctif.
3. **Carburant** : `x-av.fuel-gauge` 8 segments (1/8 … Plein), `role="radiogroup"` « Niveau de carburant en huitièmes ».
4. **Dommages** : `x-av.damage-map` ; dommages existants repris du départ, nouveaux en `danger`.
5. **Photos** : tuiles Avant ¾ · Arrière ¾ · Côté gauche · Côté droit (+ libre) ; « Prendre » ouvre l'appareil photo.
6. **Signatures** : `x-av.signature-pad` client puis agent ; « Valider l'état des lieux » actif seulement avec les deux signatures.

**États.** Photo en cours d'envoi : barre de progression sur la tuile ; échec : « Réessayer » sur la tuile. Validation impossible : raison affichée (« Il manque la signature de l'agent »).

**Avenant « Évolutions du parc », lot E4 (D141, Q132).** Carte « 3. Photos » : boutons radio « Angle de la photo » (liste réglée par le super admin, réglages « Parc », par défaut Avant · Arrière · Côté gauche · Côté droit · Compteur · Intérieur ; facultatif, un second appui retire le choix) au-dessus de « Prendre une photo » ; sous chaque photo, liste « Non classée / angle » pour la reclasser tant que l'état des lieux n'est pas validé ; aucun calque sur la caméra. Écran **Photos départ / retour** (`ComparePhotos`, `/contrats/{contrat}/photos`) : une carte par angle (ordre du réglage, puis angles retirés de la liste, puis « Non classées »), colonnes Départ et Retour, case « Pas de photo » quand un côté manque, photo ouverte en grand dans un nouvel onglet ; accès par le bouton « Photos départ / retour » de la fiche du contrat (dès qu'une photo existe) et le lien « Comparer les photos départ / retour » de la section des dossiers de dommage ; mêmes droits que la fiche du contrat.

**Avenant « Évolutions du parc », lot E3b (Q133).** Au **retour** seulement, carte « Contrôle mécanique » entre Photos et Signature : un point par ligne de la liste réglée par le super admin (réglages « Parc », par défaut Pneus · Freins · Niveaux · Voyants du tableau de bord, à confirmer avec les agences), trois boutons radio de 48 px « ● Bon », « ▲ À surveiller », « ! À réparer » ; champ « Précision » quand le point n'est pas bon. Facultative : la validation du retour n'en dépend pas. Une fois le retour validé, le résultat apparaît dans la carte « État mécanique » de l'onglet « Santé » de la fiche du véhicule (BO-Vehicule-Fiche). Liste vide : carte absente.

**Dépendances.** BO-Contrat-Wizard (étape 7), BO-Restitution, BO-Contrat-Detail (PDF).

---

## BO-Contrat-Detail · Contrat en cours

| | |
| --- | --- |
| Maquette | `BO-Contrat-Detail` · 1 440 px (CT-00216) · capture : [BO-Contrat-Detail.png](../captures/BO-Contrat-Detail.png) |
| Profils | SA, AS, AG (son agence) |
| Filament | `ContractResource` · `ViewContract` |
| Exigences | D-05, D-06, D-07, D-08, D-10, D-11, F-01, J-05 |

**Structure.**

1. En-tête : H1 « Contrat CT-00216 » + ▶ En cours ; « Nour Hammami · Renault Clio 233 TU 4105 · départ le 24/11/2026 à 12:00 de Sousse » ; actions « Restitution anticipée », « Prolonger », « Enregistrer le retour » (principal).
2. Carte véhicule (image, modèle, immatriculation, départ, retour prévu, conducteur).
3. **Conditions et montants** : grille (« Citadine · basse saison · 95,000 DT/jour »), kilométrage, carburant, location, avenants, facturé à ce jour, total HT estimé.
4. **État des lieux de départ** : kilométrage, carburant, dommages, « 4 photos · signé par le client et l'agent le 24/11/2026 à 12:08 », « ● Caution reçue : 800,000 DT en espèces · reçu REC-S-0392 ».
5. **Documents (D-10)** : contrat de location, état des lieux de départ, conditions générales, reçu de caution : `x-av.doc-link` « Imprimer ».
6. **Historique** (`x-av.timeline`).

**Prolongation (D-07).** Modale « Prolonger le contrat CT-00216 » : retour actuel, nouvelle date et heure, contrôle de disponibilité serveur sur la nouvelle période (délai de préparation compris), complément estimé ; « Prolonger et créer l'avenant ». Succès : bandeau `success` « Contrat prolongé jusqu'au … Avenant n° 1 créé ; complément estimé … HT, réglé à la restitution. Le planning est mis à jour. » Refus : « Le véhicule est réservé à partir du … ».

**Restitution anticipée (D-08).** Ouvre la restitution avec la règle de remboursement validée (P2 du cahier, à paramétrer).

**Dépendances.** BO-Restitution, BO-Planning, BO-Facture-Detail, BO-Caution-Detail.

---

## BO-Restitution · Restitution

| | |
| --- | --- |
| Maquette | `BO-Restitution` · 1 440 px (CT-00211, retour en retard) ; déclinaison `R-Restitution-Mobile` · 390 px · capture : [BO-Restitution.png](../captures/BO-Restitution.png), [R-Restitution-Mobile.png](../captures/R-Restitution-Mobile.png) |
| Profils | SA, AS, AG (son agence) |
| Filament | Page `ReturnContract` (Livewire) liée au contrat |
| Exigences | D-06, D-09, E-05, F-03, F-04, F-05, RG-04, RG-08, RG-09, 5.1 |

**Objectif.** Comparer départ et retour, calculer les frais, traiter la caution et clôturer.

**Structure.**

1. En-tête : H1 « Restitution · CT-00211 » + « ! Retour en retard » ; « Sami Jaziri · Hyundai Tucson 231 TU 1407 · retour enregistré le 28/11/2026 à 15:30 à Sousse » ; « Voir l'état des lieux du retour ».
2. **Comparaison départ et retour (D-06)** : tableau Élément / Départ / Retour / Écart pour Date et heure, Kilométrage, Carburant, Dommages, Signatures ; écarts en `warning` ou `danger` (« +21 h 30 après le retour prévu », « 1 180 km · forfait 1 000 km », « 3/8 manquants », « photo et schéma joints »).
3. **Frais calculés (D-09)** : une ligne par frais (glyphe, libellé, calcul en clair, montant) : Retard (« 21 h 30 au-delà de la tolérance de 1 h · facturé 1 jour au tarif SUV de 160,000 DT »), Kilomètres supplémentaires (« 180 km × 0,250 DT/km »), Carburant manquant (« 3/8 de 50 L × 2,525 DT/L »), Dommage (« montant selon le barème des dommages ou devis à joindre ») ; **Total des frais HT** ; mention « Ces frais feront l'objet d'une facture complémentaire liée au contrat (E-05) ; taxes et numéro attribués à la validation (A-08, RG-07) ».
4. **Caution** (« 1 000,000 DT · chèque ») : `radio-card` « Restituer toute la caution » (le client règle la facture complémentaire au comptoir ; le chèque est rendu) ou « Retenir les frais sur la caution » (retenue = montant TTC de la facture complémentaire, **soumise à l'approbation du super admin avec justificatifs**, F-04, F-05) ; bouton « Générer la facture et clôturer le contrat », désactivé tant qu'aucun choix n'est fait, avec la raison.

**Règles.** Tous les montants viennent du service de tarification (RG-09) ; restitué + retenu ≤ reçu (RG-08) ; retour avec dommage → véhicule « En maintenance » (5.1).

**États.** Après clôture : statut ▣ Clôturé (ou ◷ retenue à approuver), facture complémentaire en brouillon, message « Véhicule en maintenance (retour avec dommage) ».

**Responsive.** Smartphone (R-Restitution-Mobile) : sections 1. Relevés (kilométrage avec écart au forfait, jauge 8 segments recalculant le carburant manquant, retour constaté), 2. Dommages (nouveau dommage, 4 tuiles photo, « + Déclarer un autre dommage », schéma et signature sur tablette ou en paysage), 3. Frais calculés (total HT), 4. Caution (deux cartes radio) ; barre collée avec le statut et « Générer la facture et clôturer ».

**Dépendances.** BO-EDL-Tablette, BO-Facture-Detail, BO-Caution-Detail, BO-Dashboard-SA (retenue), BO-Intervention (dommage).
