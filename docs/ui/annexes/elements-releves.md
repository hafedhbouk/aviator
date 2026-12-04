# Annexe · Éléments relevés dans les maquettes

Relevé automatique, écran par écran, des éléments présents dans l’état affiché par défaut de chaque maquette (titres, champs, contrôles, statuts). Il sert de liste de contrôle à l’implémentation : chaque libellé doit exister, à l’identique, dans l’écran livré. Les entrées du menu et de l’en-tête, communes à tous les écrans, sont décrites dans `03-navigation.md` et ne sont pas répétées. Les données (noms, montants) sont des exemples. **Les contrôles de démonstration (« Démo : … », « Démonstration : … », « Simuler une saisie simultanée… ») ne sont pas à implémenter.**

## Tableaux de bord

### BO-Dashboard-SA

- **Titre** : « Tableau de bord »
- **Sections** : « ◷ 3 demandes attendent votre approbation » · « Chiffre d'affaires HT par mois » · « Comparaison des 4 agences » · « Parc aujourd'hui » · « Rentabilité par véhicule » · « Retards et échéances »
- **Boutons** : « Mois Novembre ▾ » · « Année 2026 ▾ » · « Catégorie Toutes ▾ » · « Comparer N-1 ▾ » · « Refuser » · « Approuver »
- **Liens d’action** : « Tout voir » · « Voir en tableau » · « Ouvrir le planning »
- **Statuts affichés** : « ▲ +8,2 % » · « ▲ +5,1 % » · « ▲ +4 pts » · « ! 2 > 30 j » · « ● Disponible » · « ▶ Loué » · « ◆ Réservé » · « ▲ En maintenance » · « ■ Indisponible »

### BO-Dashboard-SA-Mobile

- **Titre** : « Tableau de bord »
- **Sections** : « ◷ 3 demandes attendent votre approbation » · « CA HT par agence » · « Rentabilité · 12 mois » · « Retards et échéances »
- **Boutons** : « Refuser » · « Approuver » · « Valider »
- **Liens d’action** : « Classement » · « Accueil » · « Recherche » · « Rentabilité »
- **Statuts affichés** : « ▲ +8,2 % » · « ▲ +5,1 % » · « ▲ +4 pts » · « ! 2 > 30 j »

### BO-Dashboard-Admin

- **Titre** : « Tableau de bord »
- **Sections** : « À traiter au siège » · « Chiffre d'affaires HT par mois » · « Comparaison des 4 agences » · « Parc aujourd'hui » · « Rentabilité par véhicule » · « Retards et échéances »
- **Boutons** : « Mois Novembre ▾ » · « Année 2026 ▾ » · « Catégorie Toutes ▾ » · « Comparer N-1 ▾ »
- **Liens d’action** : « Préparer l’export de novembre » · « Ouvrir les échéanciers » · « Voir les relances » · « Voir en tableau » · « Ouvrir le planning » · « Tout voir »
- **Statuts affichés** : « ▲ Novembre à préparer » · « ◆ 9 à pointer » · « ! 2 > 30 jours » · « ▲ +8,2 % » · « ▲ +5,1 % » · « ▲ +4 pts » · « ! 2 > 30 j » · « ● Disponible » · « ▶ Loué » · « ◆ Réservé » · « ▲ En maintenance » · « ■ Indisponible »

### BO-Dashboard-Agence

- **Titre** : « Aujourd'hui · samedi 28 novembre »
- **Sections** : « Départs du jour » · « Retours du jour » · « Mes demandes au super admin » · « Cautions à restituer » · « Activité de l'agence · novembre » · « Disponible ailleurs aujourd'hui »
- **Boutons** : « Encaisser » · « Nouveau contrat » · « + Nouvelle réservation » · « Voir le contrat » · « Ouvrir le brouillon » · « Démarrer le contrat » · « Voir l’état des lieux » · « Enregistrer le retour »
- **Liens d’action** : « Voir le contrat » · « Statistiques »
- **Statuts affichés** : « ● Parti » · « ◷ Remise à approuver » · « ◆ Confirmée » · « ● Rentré » · « ▶ En cours »

### R-Agence-Tablette

- **Titre** : « Aujourd’hui »
- **Sections** : « Tous les mouvements » · « Véhicules de l’agence »
- **Groupes de choix** : « Filtrer les mouvements »
- **Onglets et filtres** : « Départs du jour 2 » · « Retours du jour 3 » · « En retard 1 » · « Tous les mouvements 6 »
- **Boutons** : « Rechercher un client » · « + Nouvelle réservation » · « Appeler le client » · « Voir l’état des lieux » · « Voir le contrat » · « Établir le contrat » · « Restituer »
- **Statuts affichés** : « ! En retard depuis hier 18:00 » · « ● Restitué » · « ◷ Contrat établi · remise à approuver » · « ▲ Véhicule à affecter » · « ◆ Attendu » · « ● Disponible » · « ◐ En préparation » · « ◆ Départ 14:00 » · « ◆ En location » · « ! En retard »

## Parc et leasing

### BO-Parc-Liste

- **Titre** : « Véhicules »
- **Groupes de choix** : « Filtrer par statut »
- **Onglets et filtres** : « Tous 42 » · « ● Disponible 18 » · « ▶ Loué 19 » · « ◆ Réservé 2 » · « ▲ En maintenance 2 » · « ■ Indisponible 1 » · « × Sorti du parc 3 »
- **Boutons** : « Exporter » · « Agence Toutes ▾ » · « Catégorie Toutes ▾ » · « Financement Tous ▾ » · « Échéances Toutes ▾ »
- **Statuts affichés** : « ◆ Réservé » · « ▶ Loué » · « ▲ En maintenance » · « ■ Indisponible » · « ● Disponible »
- **Liens vers d’autres écrans** : « + Ajouter un véhicule → BO-Vehicule-Form » · « Peugeot 208 214 TU 5873 · 2023 Citadine Sousse 48 350 ◆ Rése → BO-Vehicule-Fiche » · « Renault Clio 228 TU 9012 · 2024 Citadine Djerba 31 120 ▶ Lou → BO-Vehicule-Fiche » · « Hyundai Tucson 231 TU 1407 · 2024 SUV Djerba actuellement à  → BO-Vehicule-Fiche » · « Kia Sportage 226 TU 3318 · 2023 SUV Sfax 61 480 ▲ En mainten → BO-Vehicule-Fiche » · « VW Golf 219 TU 7720 · 2022 Berline Tunis 58 740 ◆ Réservé 30 → BO-Vehicule-Fiche » · « Renault Clio 233 TU 4105 · 2024 Citadine Sousse 22 640 ▶ Lou → BO-Vehicule-Fiche » · « Peugeot 208 240 TU 6611 · 2025 Citadine Sousse 9 870 ▶ Loué  → BO-Vehicule-Fiche » · « Dacia Logan 225 TU 2290 · 2023 Berline Tunis 74 310 ■ Indisp → BO-Vehicule-Fiche » · « Hyundai i10 236 TU 8054 · 2024 Citadine Djerba 18 220 ● Disp → BO-Vehicule-Fiche » · « Renault Kangoo 222 TU 5160 · 2023 Utilitaire Sfax 66 900 ● D → BO-Vehicule-Fiche »

### BO-Vehicule-Fiche

- **Titre** : « Peugeot 208 »
- **Sections** : « Identification » · « Assurance et visite technique » · « Acquisition » · « Financement en cours » · « Rentabilité · 12 mois » · « Kilométrage et entretien »
- **Groupes de choix** : « Sections de la fiche »
- **Onglets et filtres** : « Synthèse » · « Locations » · « Maintenance et dépenses » · « Charges et rentabilité » · « Financement » · « Documents et photos » · « Historique des statuts »
- **Boutons** : « + Photos » · « Planifier un entretien » · « Modifier » · « Plus d'actions : sortie du parc, correction de kilométrage »
- **Liens d’action** : « RS-00342 »
- **Statuts affichés** : « ◆ Réservé »
- **Liens vers d’autres écrans** : « Approbations → BO-Dashboard-SA » · « Ouvrir le contrat de leasing → BO-Leasing »

### BO-Vehicule-Fiche-Mobile

- **Titre** : « Peugeot 208 »
- **Sections** : « Rentabilité · 12 mois »
- **Boutons** : « Plus d'actions » · « + Photos » · « Assurance et visite ● à jour ▴ » · « Financement Leasing 34/36 ▾ » · « Locations 47 ▾ » · « Maintenance prochaine à 60 000 km ▾ » · « Identification VH-0017 ▾ » · « Planifier un entretien » · « Voir le planning »
- **Statuts affichés** : « ◆ Réservé »
- **Liens vers d’autres écrans** : « Retour à la liste des véhicules → BO-Parc-Liste » · « ◆ Fin du leasing dans 64 jours Levée d'option ou restitution → BO-Leasing »

### BO-Vehicule-Form

- **Titre** : « Ajouter un véhicule »
- **Sections** : « 1. Identification » · « 2. Rattachement et kilométrage » · « 3. Acquisition et financement » · « 4. Assurance et visite technique » · « 5. Documents et photos »
- **Champs** : « Immatriculation * » · « Numéro de châssis * » · « Identifiant interne » · « Marque * » · « Modèle * » · « Catégorie * » · « Année * » · « Couleur » · « Carburant * » · « Boîte * » · « Agence de rattachement * » · « Localisation actuelle * » · « Kilométrage à l'entrée * » · « Date d'acquisition * » · « Fournisseur » · « Prix d'achat HT * » · « Comptant » · « Crédit bancaire » · « Leasing » · « Société de leasing * » · « Référence du contrat * » · « Début * » · « Fin * » · « Apport initial (premier loyer majoré) * » · « Loyer mensuel HT * » · « Loyer mensuel TTC * » · « Valeur résiduelle » · « Compagnie d'assurance * » · « N° de police * » · « Échéance de l'assurance * » · « Échéance de la visite technique * »
- **Boutons** : « Enregistrer le véhicule »
- **Liens d’action** : « ! Identification » · « ✓ Rattachement » · « ✓ Financement » · « ✓ Assurance et visite » · « · Documents »
- **Liens vers d’autres écrans** : « Annuler → BO-Parc-Liste »

### BO-Leasing

- **Titre** : « Contrat de leasing LS-2024-0418 »
- **Sections** : « Conditions du contrat » · « ◆ Fin du leasing le 31/01/2027 · dans 64 jours » · « Échéancier des loyers (B-12) »
- **Champs** : « Lever l’option d’achat Le véhicule devient propriété d’Aviator pour 9 » · « Restituer le véhicule Le véhicule sort du parc à la date de restitutio »
- **Boutons** : « Exporter l'échéancier » · « Modifier » · « Enregistrer la décision » · « Marquer comme payé »
- **Statuts affichés** : « ● Payé » · « ○ À payer »
- **Liens vers d’autres écrans** : « Peugeot 208 · 214 TU 5873 → BO-Vehicule-Fiche »

## Réservations et planning

### BO-Planning

- **Titre** : « Planning »
- **Sections** : « ◆ 2 réservations par catégorie à affecter à un véhicule »
- **Groupes de choix** : « Vue »
- **Onglets et filtres** : « Frise » · « Calendrier »
- **Boutons** : « Période précédente » · « Période suivante » · « Aujourd'hui » · « Toutes » · « Djerba » · « Sfax » · « Sousse » · « Tunis » · « Catégorie Toutes ▾ » · « Affecter le Dacia Duster » · « Affecter la Renault Clio »
- **Liens vers d’autres écrans** : « + Nouvelle réservation → BO-Resa-Creation » · « Renault Clio 228 TU 9012 ▲ assurance le 10/12 → BO-Vehicule-Fiche » · « Hyundai i10 236 TU 8054 → BO-Vehicule-Fiche » · « Kia Sportage 226 TU 3318 ▲ visite le 15/12 → BO-Vehicule-Fiche » · « Renault Kangoo 222 TU 5160 → BO-Vehicule-Fiche » · « Peugeot 208 214 TU 5873 ◷ remise à approuver → BO-Vehicule-Fiche » · « Renault Clio 233 TU 4105 → BO-Vehicule-Fiche » · « Hyundai Tucson 231 TU 1407 rattaché à Djerba → BO-Vehicule-Fiche » · « Hyundai Creta 238 TU 4471 → BO-Vehicule-Fiche » · « Dacia Duster 242 TU 1190 → BO-Vehicule-Fiche » · « Peugeot 208 240 TU 6611 → BO-Vehicule-Fiche » · « VW Golf 219 TU 7720 → BO-Vehicule-Fiche » · « Dacia Logan 225 TU 2290 ! assurance expirée → BO-Vehicule-Fiche »

### R-Planning-Mobile

- **Titre** : « Planning »
- **Sections** : « Samedi 28 novembre · 6 mouvements »
- **Groupes de choix** : « Affichage » · « Jour »
- **Onglets et filtres** : « Agenda » · « Véhicules » · « samedi 28 novembre » · « dimanche 29 novembre » · « lundi 30 novembre » · « mardi 1er décembre » · « mercredi 2 décembre » · « jeudi 3 décembre » · « vendredi 4 décembre »
- **Statuts affichés** : « ! En retard » · « ● Restitué » · « ◷ Remise à approuver » · « ▲ Véhicule à affecter » · « ◆ Prévu »

### BO-Resa-Liste

- **Titre** : « Réservations »
- **Groupes de choix** : « Filtrer par statut »
- **Onglets et filtres** : « Toutes 10 » · « Brouillon 1 » · « Confirmée 6 » · « Convertie en contrat 1 » · « Expirée 1 » · « Annulée 1 »
- **Boutons** : « Agence Toutes ▾ » · « Départ À partir d’aujourd’hui ▾ » · « Catégorie Toutes ▾ »
- **Statuts affichés** : « ★ Recommandé » · « ● Confirmée » · « ▲ Vigilance » · « ○ Brouillon » · « → Convertie en contrat » · « ◌ Expirée » · « × Annulée »
- **Liens vers d’autres écrans** : « Voir le planning → BO-Planning » · « + Nouvelle réservation → BO-Resa-Creation » · « RS-00362 Mehdi Karoui ★ Recommandé Citadine véhicule à affec → BO-Resa-Detail » · « RS-00360 Société Médina Services SUV véhicule à affecter 28/ → BO-Resa-Detail » · « RS-00355 Nadia Chebbi ▲ Vigilance Hyundai Creta 238 TU 4471  → BO-Resa-Detail » · « RS-00353 Société Kerkennah Pêche Renault Kangoo 222 TU 5160  → BO-Resa-Detail » · « RS-00351 Youssef Mabrouk Renault Clio 233 TU 4105 01/12/2026 → BO-Resa-Detail » · « RS-00349 Mehdi Karoui ★ Recommandé Hyundai i10 236 TU 8054 0 → BO-Resa-Detail » · « RS-00348 Ines Jaziri VW Golf 219 TU 7720 30/11/2026 11:00 →  → BO-Resa-Detail » · « RS-00342 Amine Ben Salah ★ Recommandé Peugeot 208 214 TU 587 → BO-Resa-Detail » · « RS-00339 Walid Saïdi Citadine non affectée 26/11/2026 10:00  → BO-Resa-Detail » · « RS-00336 Sonia Brahmi Dacia Logan 225 TU 2290 27/11/2026 09: → BO-Resa-Detail »

### R-Resa-Mobile

- **Titre** : « Réservations »
- **Champs** : « Rechercher une réservation N°, client, téléphone, immatriculation »
- **Groupes de choix** : « Filtrer »
- **Onglets et filtres** : « Départs du jour · 2 » · « À venir · 1 » · « Brouillons · 1 » · « Toutes »
- **Boutons** : « Nouvelle réservation »
- **Liens d’action** : « RS-00360 ◆ Confirmée Société Médina Services SUV · véhicule à affecter 28/11 16: » · « RS-00342 ✓ Convertie en contrat Amine Ben Salah Peugeot 208 · 214 TU 5873 28/11 »
- **Statuts affichés** : « ◆ Confirmée » · « ✓ Convertie en contrat »

### BO-Resa-Creation

- **Titre** : « Nouvelle réservation »
- **Sections** : « 1. Période et agences » · « 2. Véhicules · citadines à Sousse » · « 3. Client » · « 4. Options facturables (A-05) » · « Estimation (C-06) »
- **Champs** : « Agence de départ » · « Date de départ » · « Heure » · « Agence de retour » · « Date de retour » · « Siège enfant 5,000 DT / jour » · « GPS 4,000 DT / jour » · « Conducteur additionnel 20,000 DT forfait » · « Livraison 30,000 DT forfait » · « Franchise réduite 12,000 DT / jour » · « Acompte encaissé (C-10) »
- **Groupes de choix** : « Type de réservation »
- **Options** : « Un véhicule précis » · « Une catégorie »
- **Boutons** : « ✓ Choisi » · « Choisir » · « RA Rania Ayari Particulière · permis se terminant par 271 · 3 locations ○ Standard » · « NC Nadia Chebbi Particulière · CIN se terminant par 088 · 2 locations ▲ Vigilance » · « KT Karim Trabelsi Particulier · permis se terminant par 908 ■ Liste noire » · « Confirmer la réservation » · « Enregistrer en brouillon » · « Simuler une saisie simultanée (recette, scénario 1) »
- **Statuts affichés** : « ■ Indisponible » · « ◆ Réservé » · « ○ Standard » · « ▲ Vigilance » · « ■ Liste noire »

### BO-Resa-Detail

- **Titre** : « Réservation RS-00351 »
- **Sections** : « Période et agences » · « Client » · « Estimation (C-06) » · « Historique »
- **Boutons** : « Annuler la réservation » · « Modifier » · « Convertir en contrat → »
- **Liens d’action** : « Ouvrir la fiche client »
- **Statuts affichés** : « ● Confirmée » · « ◆ Réservé » · « ○ Standard »
- **Liens vers d’autres écrans** : « Renault Clio · 233 TU 4105 → BO-Vehicule-Fiche »

## Contrats

### BO-Contrat-Liste

- **Titre** : « Contrats »
- **Groupes de choix** : « Filtrer par statut »
- **Onglets et filtres** : « Tous 7 » · « Brouillons 1 » · « En cours 3 » · « En retard 1 » · « Clôturés 2 »
- **Statuts affichés** : « ◷ Remise à approuver » · « ! Retour en retard » · « ▶ En cours » · « ▣ Clôturé »
- **Liens vers d’autres écrans** : « + Nouveau contrat au comptoir → BO-Contrat-Wizard » · « CT-00218 → BO-Contrat-Detail » · « Reprendre l’assistant → BO-Contrat-Wizard » · « CT-00211 → BO-Contrat-Detail » · « Enregistrer le retour → BO-Restitution » · « CT-00216 → BO-Contrat-Detail » · « CT-00215 → BO-Contrat-Detail » · « CT-00214 → BO-Contrat-Detail » · « CT-00212 → BO-Contrat-Detail » · « Voir le contrat → BO-Contrat-Detail » · « CT-00209 → BO-Contrat-Detail »

### BO-Contrat-Wizard

- **Titre** : « Contrat CT-00218 »
- **Sections** : « 4. Tarif, options et remise »
- **Boutons** : « ✓ Client » · « ✓ Conducteurs » · « ✓ Véhicule » · « 4 Tarif et options » · « 5 Caution » · « 6 Récapitulatif » · « 7 État des lieux et signature » · « Démo : simuler l'approbation » · « ← Véhicule » · « Continuer : caution → »
- **Statuts affichés** : « ◷ Remise à approuver »

### R-Contrat-Mobile

- **Titre** : « Conducteur principal »
- **Sections** : « Photos des pièces »
- **Champs** : « Nom et prénom Hichem Ayadi » · « Pièce d’identité (CIN ou passeport) CIN · 0•••••42 » · « Numéro de permis •••••118 » · « Permis délivré le 14/03/2015 ● Ancienneté contrôlée selon le paramétra » · « Permis valable jusqu’au 13/03/2030 ● Valable pendant toute la location »
- **Interrupteurs** : « Conducteur additionnel »
- **Boutons** : « Permis · recto ✓ photo prise » · « Permis · verso Prendre une photo » · « Pièce d’identité · recto Prendre une photo » · « Pièce d’identité · verso Prendre une photo » · « Retour » · « Continuer (1/4 photos) »
- **Liens vers d’autres écrans** : « RS-00360 → R-Resa-Mobile »

### BO-EDL-Tablette

- **Sections** : « Kilométrage » · « Carburant » · « Dommages » · « Photos » · « Signatures »
- **Groupes de choix** : « Niveau de carburant en huitièmes »
- **Options** : « 1/8 » · « 1/4 » · « 3/8 » · « 1/2 » · « 5/8 » · « 3/4 » · « 7/8 » · « Plein »
- **Boutons** : « ● Avant ¾ » · « Prendre ○ Arrière ¾ » · « Prendre ○ Côté gauche » · « Prendre ○ Côté droit » · « Signature : Client · Amine Ben Salah » · « Signature : Agent · agence de Sousse » · « Valider l’état des lieux »
- **Liens vers d’autres écrans** : « ← Contrat → BO-Contrat-Wizard »

### BO-Contrat-Detail

- **Titre** : « Contrat CT-00216 »
- **Sections** : « Conditions et montants » · « État des lieux de départ » · « Documents (D-10) » · « Historique »
- **Boutons** : « Restitution anticipée » · « Prolonger »
- **Statuts affichés** : « ▶ En cours »
- **Liens vers d’autres écrans** : « Enregistrer le retour → BO-Restitution »

### BO-Restitution

- **Titre** : « Restitution · CT-00211 »
- **Sections** : « Comparaison départ et retour (D-06) » · « Frais calculés (D-09) » · « Caution · 1 000,000 DT · chèque »
- **Groupes de choix** : « Traitement de la caution »
- **Options** : « ○ Restituer toute la caution Le client règle la facture complémentaire au comptoir ; le ch » · « ○ Retenir les frais sur la caution La retenue, montant de la facture complémentaire TTC, e »
- **Boutons** : « Générer la facture et clôturer le contrat »
- **Statuts affichés** : « ! Retour en retard »
- **Liens vers d’autres écrans** : « Voir l'état des lieux de retour → BO-EDL-Tablette »

### R-Restitution-Mobile

- **Titre** : « Restitution »
- **Sections** : « 1. Relevés au retour » · « 2. Dommages » · « 3. Frais calculés » · « 4. Caution · chèque de 1 000,000 DT »
- **Champs** : « Kilométrage 27 900 km ▲ 1 180 km parcourus · forfait 1 000 km (départ »
- **Options** : « 1 huitièmes » · « 2 huitièmes » · « 3 huitièmes » · « 4 huitièmes » · « 5 huitièmes » · « 6 huitièmes » · « 7 huitièmes » · « Plein » · « ○ Restituer toute la caution Le client règle la facture complémentaire au comptoir ; son c » · « ○ Retenir les frais sur la caution Retenue soumise à l’approbation du super admin, avec ju »
- **Boutons** : « + Déclarer un autre dommage » · « Générer la facture et clôturer »
- **Statuts affichés** : « ! Retour en retard · CT-00211 »
- **Messages d’état** : « Choisissez le traitement de la caution pour continuer. »
- **Liens vers d’autres écrans** : « CT-00211 → R-Agence-Tablette »

## Facturation et cautions

### BO-Factures

- **Titre** : « Factures et avoirs »
- **Sections** : « Impayés par ancienneté (E-07) »
- **Groupes de choix** : « Filtrer »
- **Onglets et filtres** : « Toutes 8 » · « Brouillons 1 » · « À encaisser 3 » · « Impayées > 30 j 2 » · « Payées 3 » · « Avoirs 1 »
- **Boutons** : « Exporter »
- **Statuts affichés** : « ○ Brouillon » · « ● Payée » · « ◐ Partiellement payée » · « ↺ Avoir » · « ! Impayée > 30 j »
- **Liens vers d’autres écrans** : « Journal de caisse → BO-Caisse » · « — brouillon 28/11/2026 Sami Jaziri CT-00211 Sousse 402,344 D → BO-Facture-Detail » · « ▣ FA-000126 27/11/2026 Rania Ayari CT-00207 Sousse 450,000 D → BO-Facture-Detail » · « ▣ FA-000125 26/11/2026 Hannibal Tours SARL CT-00205 Djerba 1 → BO-Facture-Detail » · « ▣ FA-000124 25/11/2026 Amine Ben Salah CT-00209 Sousse 590,0 → BO-Avoir » · « ▣ AV-000018 20/11/2026 Hannibal Tours SARL sur FA-000119 Dje → BO-Facture-Detail » · « ▣ FA-000123 24/11/2026 Youssef Mabrouk CT-00212 Sousse 504,2 → BO-Facture-Detail » · « ▣ FA-000118 21/10/2026 Sami Jaziri CT-00197 Sfax 807,186 DT  → BO-Facture-Detail » · « ▣ FA-000109 14/10/2026 Société Carthage Events CT-00183 Tuni → BO-Facture-Detail »

### BO-Facture-Detail

- **Titre** : « Facture FA-000125 »
- **Sections** : « Règlement » · « Encaissements (E-06) » · « Relances (E-08) »
- **Boutons** : « PDF » · « Envoyer par e-mail » · « Enregistrer un encaissement » · « Relancer »
- **Statuts affichés** : « ◐ Partiellement payée »
- **Liens vers d’autres écrans** : « Créer un avoir → BO-Avoir »

### BO-Avoir

- **Titre** : « Nouvel avoir »
- **Sections** : « Lignes de la facture à créditer » · « Aperçu de l'avoir »
- **Boutons** : « Totalité · 30,000 DT » · « Partiel · 15,000 DT » · « Prestation non effectuée » · « Erreur de tarif » · « Geste commercial » · « Restitution anticipée (D-08) » · « Valider l’avoir »

### BO-Caisse

- **Titre** : « Caisse du samedi 28/11/2026 »
- **Sections** : « Encaissements du jour » · « Mouvements de cautions » · « Clôture de la caisse espèces »
- **Boutons** : « ‹ 27/11 » · « + Encaissement » · « 513,500 DT Conforme » · « 508,500 DT Avec écart » · « Clôturer la caisse du jour »
- **Statuts affichés** : « ● Ouverte »

### BO-Cautions

- **Titre** : « Cautions »
- **Groupes de choix** : « Filtrer par état »
- **Onglets et filtres** : « Toutes 7 » · « Reçue 3 » · « À restituer 1 » · « Retenue à approuver 1 » · « Partiellement compensée 1 » · « Restituée 1 »
- **Statuts affichés** : « ◷ Retenue à approuver » · « ◆ Reçue » · « ● Restituée » · « ▲ À restituer » · « ◐ Partiellement compensée »
- **Liens vers d’autres écrans** : « CT-00211 Sami Jaziri Chèque Sousse 1 000,000 — 251,289 6 j ◷ → BO-Caution-Detail » · « CT-00218 Amine Ben Salah Chèque Sousse 800,000 — — 0 j ◆ Reç → BO-Caution-Detail » · « CT-00212 Youssef Mabrouk Espèces Sousse 800,000 800,000 — 5  → BO-Caution-Detail » · « CT-00199 Mehdi Karoui Chèque Sousse 1 000,000 — — 8 j ▲ À re → BO-Caution-Detail » · « CT-00205 Hannibal Tours SARL Virement Djerba 1 500,000 — — 9 → BO-Caution-Detail » · « CT-00201 Société Kerkennah Pêche Empreinte de carte Sfax 1 0 → BO-Caution-Detail » · « CT-00216 Nour Hammami Espèces Sousse 800,000 — — 4 j ◆ Reçue → BO-Caution-Detail »

### BO-Caution-Detail

- **Titre** : « Caution · CT-00211 »
- **Sections** : « ◷ Retenue en attente de votre approbation (F-05) » · « Restitution du solde » · « Mouvements »
- **Boutons** : « Reçu de restitution (PDF) » · « Refuser la retenue » · « Approuver la retenue de 251,289 DT » · « Restituer 748,711 DT »
- **Statuts affichés** : « ◷ Retenue à approuver »

## Relation client

### BO-CRM-Recherche

- **Titre** : « Rechercher un client »
- **Groupes de choix** : « Critère de recherche »
- **Options** : « Pièce d’identité » · « Permis » · « Téléphone » · « Nom exact »
- **Boutons** : « + Nouveau client » · « Rechercher » · « client trouvé » · « client en vigilance » · « aucun résultat »

### BO-Carnet

- **Titre** : « Carnet d'adresses »
- **Boutons** : « Voir en admin siège » · « Exporter en Excel » · « Segment Tous ▾ » · « Agence Toutes ▾ » · « Type Tous ▾ » · « Recommandation Toutes ▾ » · « Consentement Tous ▾ »
- **Statuts affichés** : « ★ Recommandé » · « ○ Standard » · « ▲ Vigilance » · « ■ Liste noire »
- **Liens vers d’autres écrans** : « HT Hannibal Tours SARL Entreprise +216 75 650 118 contact@ha → BO-Client-Fiche » · « AB Amine Ben Salah Particulier +216 98 412 305 amine.bs@exem → BO-Client-Fiche » · « MS Société Médina Services Entreprise +216 73 221 904 flotte → BO-Client-Fiche » · « LG Leïla Gharbi Particulier +216 55 318 742 leila.g@exemple. → BO-Client-Fiche » · « NC Nadia Chebbi Particulier +216 29 774 088 n.chebbi@exemple → BO-Client-Fiche » · « KP Société Kerkennah Pêche Entreprise +216 74 480 512 gestio → BO-Client-Fiche » · « RA Rania Ayari Particulière +216 22 615 271 rania.ayari@exem → BO-Client-Fiche » · « KT Karim Trabelsi Particulier +216 50 902 908 — Tunis 3 0,00 → BO-Client-Fiche »

### BO-Client-Fiche

- **Titre** : « Nadia Chebbi »
- **Sections** : « Identité et permis » · « Réservations, contrats et factures (K-02) » · « Recommandations » · « Interactions (K-14) »
- **Boutons** : « + Interaction » · « + Recommandation »
- **Statuts affichés** : « ▲ Vigilance » · « ○ Brouillon » · « ▣ Clôturé » · « ○ Standard »
- **Liens vers d’autres écrans** : « Recherche → BO-CRM-Recherche » · « Nouvelle réservation → BO-Resa-Creation »

### BO-Recos

- **Titre** : « Recommandations et liste noire »
- **Sections** : « ◷ 2 demandes attendent votre décision » · « Dernières recommandations · 4 agences »
- **Boutons** : « Refuser » · « Valider la liste noire » · « Accorder la dérogation »
- **Statuts affichés** : « ▲ Vigilance » · « ■ Liste noire » · « ★ Recommandé » · « ○ Standard »
- **Liens vers d’autres écrans** : « ★ Recommandé Hannibal Tours SARL Location sans incident · rè → BO-Client-Fiche » · « ▲ Vigilance Walid Saïdi Réservation non honorée sans préveni → BO-Client-Fiche » · « ★ Recommandé Amine Ben Salah Location sans incident 26/11 ·  → BO-Client-Fiche » · « ○ Standard Société Kerkennah Pêche Retenue de 200,000 DT rég → BO-Client-Fiche » · « ▲ Vigilance Nadia Chebbi Retour avec 2 jours de retard non s → BO-Client-Fiche »

### BO-CRM

- **Titre** : « Suivi clients »
- **Sections** : « Segments (K-16) » · « Réclamations (K-15) » · « Rappels de suivi (K-17) » · « Meilleurs clients · 12 mois (I-19) » · « Répartition (I-18) »
- **Champs** : « Proposer le renouvellement annuel à Hannibal Tours SARL Entreprise · 1 » · « Rappeler Sonia Brahmi après l’annulation du 27/11 réservation annulée » · « Appeler la Société Médina Services pour son retour d’expérience après » · « Relancer 38 clients inactifs depuis 6 mois segment « Inactifs » 05/12 »
- **Statuts affichés** : « ● Ouverte » · « ◆ En cours » · « ● Traitée »
- **Liens vers d’autres écrans** : « Ouvrir le carnet d'adresses → BO-Carnet » · « Voir la liste → BO-Carnet »

## Maintenance, dépenses, exports

### BO-Maintenance

- **Titre** : « Maintenance et sinistres »
- **Sections** : « Véhicules immobilisés (G-07) » · « Entretiens planifiés (G-01) » · « Interventions et sinistres »
- **Onglets et filtres** : « Tout » · « Réparations » · « Entretiens » · « Sinistres »
- **Statuts affichés** : « ▲ En maintenance » · « ■ Indisponible » · « ▲ En cours » · « ■ Sinistre ouvert » · « ● Terminé » · « ● Indemnisé » · « ◆ Planifié »
- **Liens vers d’autres écrans** : « Déclarer un sinistre → BO-Sinistre » · « + Nouvelle intervention → BO-Intervention » · « 28/11/2026 OR-0152 · Pare-chocs arrière · Hyundai Tucson Ret → BO-Intervention » · « 26/11/2026 OR-0151 · Embrayage · Kia Sportage Garage Ennour  → BO-Intervention » · « 25/11/2026 SN-0019 · Choc avant · Dacia Logan Constat amiabl → BO-Sinistre » · « 19/11/2026 OR-0148 · Vidange et filtres · Peugeot 208 Entret → BO-Intervention » · « 14/10/2026 SN-0016 · Bris de glace · Renault Clio Assurances → BO-Sinistre » · « 05/12/2026 OR-0153 · Vidange · VW Golf Planifié par kilométr → BO-Intervention »

### BO-Intervention

- **Titre** : « Ordre de réparation OR-0152 »
- **Sections** : « Intervention (G-02) » · « Montant et justificatif » · « Effet sur les réservations » · « Suivi »
- **Boutons** : « Terminer l'intervention » · « Devis · 150,000 DT » · « Facture · 168,000 DT » · « Ajouter le fichier » · « Réaffecter au Dacia Duster »
- **Statuts affichés** : « ▲ En cours »

### BO-Sinistre

- **Titre** : « Déclarer un sinistre »
- **Sections** : « 1. Véhicule et circonstances (G-06) » · « 2. Constat et tiers » · « 3. Assurance et montants » · « Conséquences »
- **Boutons** : « Oui » · « Non » · « Déclarer le sinistre »
- **Statuts affichés** : « ○ Brouillon »

### BO-Depenses

- **Titre** : « Dépenses par véhicule »
- **Sections** : « Par nature · novembre 2026 » · « Par véhicule · coût total (G-08) » · « Fournisseurs (G-05) »
- **Groupes de choix** : « Période »
- **Onglets et filtres** : « Novembre 2026 » · « Trimestre » · « 2026 »
- **Boutons** : « Exporter le rapport » · « + Dépense » · « Agence Toutes ▾ » · « Fournisseur Tous ▾ » · « + Fournisseur »

### BO-Exports

- **Titre** : « Exports · novembre 2026 »
- **Sections** : « 1. Contrôles avant export » · « 2. Journaux de la période » · « 3. Clôture de la période (H-06) » · « Historique des exports »
- **Champs** : « J'ai transmis les journaux à l'expert-comptable et je confirme que nov »
- **Onglets et filtres** : « Ventes (H-01) » · « Encaissements (H-02) » · « Cautions (H-03) » · « Dépenses (H-04) »
- **Boutons** : « Valider la facture » · « Clôturer la caisse de Sousse » · « Excel (.xlsx) » · « CSV » · « Clôturer novembre 2026 »
- **Statuts affichés** : « ● Période ouverte »

## Statistiques et administration

### BO-Stats-Renta

- **Titre** : « Statistiques »
- **Sections** : « Classement des véhicules · 12 mois (I-08) »
- **Champs** : « Comparer à N-1 »
- **Groupes de choix** : « Trier par »
- **Options** : « Rentabilité » · « Marge » · « Chiffre d’affaires »
- **Boutons** : « Exporter en Excel » · « Période Déc. 2025 → nov. 2026 ▾ » · « Agence Toutes ▾ » · « Catégorie Toutes ▾ » · « Véhicule Tous ▾ » · « Financement Tous ▾ »
- **Statuts affichés** : « ▲ réparations > seuil » · « ▲ marge négative »
- **Liens vers d’autres écrans** : « Rentabilité → BO-Stats-Renta » · « Activité et agences → BO-Stats-Activite » · « Charges et leasing → BO-Stats-Charges » · « Clients et risques → BO-CRM » · « 1 Hyundai Tucson 231 TU 1407 · Djerba 35 730,000 25 890,000  → BO-Vehicule-Fiche » · « 2 Peugeot 208 214 TU 5873 · Sousse 25 845,500 19 725,000 +6  → BO-Vehicule-Fiche » · « 3 Renault Clio 228 TU 9012 · Djerba 24 065,000 18 655,000 +5 → BO-Vehicule-Fiche » · « 4 Hyundai i10 236 TU 8054 · Djerba 20 050,000 16 170,000 +3  → BO-Vehicule-Fiche » · « 5 Hyundai Creta 238 TU 4471 · Sousse 26 370,000 22 350,000 + → BO-Vehicule-Fiche » · « 6 Renault Kangoo 222 TU 5160 · Sfax 15 260,000 14 000,000 +1 → BO-Vehicule-Fiche » · « 7 Kia Sportage 226 TU 3318 · Sfax 21 410,000 20 990,000 +420 → BO-Vehicule-Fiche » · « 8 VW Golf 219 TU 7720 · Tunis 17 300,000 18 405,000 −1 105,0 → BO-Vehicule-Fiche »

### BO-Stats-Activite

- **Titre** : « Statistiques »
- **Sections** : « Comparaison des 4 agences (I-14) » · « Prix moyen et durée par catégorie (I-13) » · « Réservations (I-17) » · « Immobilisations (I-15) »
- **Groupes de choix** : « Indicateur »
- **Options** : « Taux d’utilisation » · « CA HT » · « Revenu par jour disponible » · « Contrats »
- **Liens vers d’autres écrans** : « Rentabilité → BO-Stats-Renta » · « Activité et agences → BO-Stats-Activite » · « Charges et leasing → BO-Stats-Charges » · « Clients et risques → BO-CRM »

### BO-Stats-Charges

- **Titre** : « Statistiques »
- **Sections** : « Engagements de leasing et de crédit à venir, par mois (I-03) » · « Charges par nature · 12 mois (I-01) » · « Coût au kilomètre et entretiens (I-04, I-05) »
- **Boutons** : « déc. 2026 : 21 090,000 DT » · « janv. 2027 : 21 090,000 DT » · « févr. 2027 : 19 940,000 DT » · « mars 2027 : 19 940,000 DT » · « avr. 2027 : 19 940,000 DT » · « mai 2027 : 18 220,000 DT » · « juin 2027 : 18 220,000 DT » · « juil. 2027 : 18 220,000 DT » · « août 2027 : 16 930,000 DT » · « sept. 2027 : 16 930,000 DT » · « oct. 2027 : 15 180,000 DT » · « nov. 2027 : 15 180,000 DT »
- **Liens vers d’autres écrans** : « Rentabilité → BO-Stats-Renta » · « Activité et agences → BO-Stats-Activite » · « Charges et leasing → BO-Stats-Charges » · « Clients et risques → BO-CRM »

### BO-Users

- **Titre** : « Utilisateurs et droits »
- **Sections** : « Rôles et permissions (section 3.1) »
- **Boutons** : « + Nouvel utilisateur » · « Réinitialiser » · « Désactiver »
- **Statuts affichés** : « ● Actif »

### BO-Audit

- **Titre** : « Journal d'audit »
- **Sections** : « Modification de la grille tarifaire »
- **Boutons** : « Exporter » · « Tout » · « Données clients » · « Approbation » · « Accès refusé » · « Modification » · « Finance » · « Droits » · « 22:41 Super admin Consultation du carnet d’adresses 1 012 clients · aucun filtre Données c » · « 22:43 Super admin Export du carnet d’adresses Excel · 1 012 lignes Données clients » · « 18:06 Admin siège Modification de la grille tarifaire SUV · basse saison · 1 jour Modifica » · « 18:10 Admin siège Tentative d’ouverture du carnet d’adresses refusée par le serveur Accès » · « 14:12 Super admin Remise approuvée CT-00218 · 120,000 DT · agence de Sousse Approbation » · « 15:58 Agence de Sousse Retenue sur caution demandée CT-00211 · 251,289 DT Finance » · « 17:58 Admin siège Correction de kilométrage Peugeot 208 214 TU 5873 · 25/11/2026 Modificat » · « 19:05 Agence de Sousse Clôture de caisse 28/11/2026 · écart de −5,000 DT Finance » · « 11:20 Super admin Utilisateur désactivé Ancien compte de test Droits »

### BO-Parametres

- **Titre** : « Paramétrage »
- **Sections** : « Grilles tarifaires »
- **Boutons** : « Société et mentions A-01 » · « Agences et horaires A-02 » · « Catégories A-03 » · « Grilles tarifaires A-04 » · « Options facturables A-05 » · « Règles de réservation A-06 » · « Numérotation des factures A-07 » · « Taxes A-08 » · « Notifications A-09 » · « Enregistrer »

### BO-Outils

- **Titre** : « Import et sauvegarde »
- **Sections** : « Import des clients depuis Excel » · « Sauvegardes » · « Mes notifications (J-13) »
- **Interrupteurs** : « Demandes d’approbation » · « Retards de restitution » · « Échéances (assurance, visite, leasing) » · « Récapitulatif des réservations du jour » · « Alertes de recommandation »
- **Boutons** : « Importer 1 012 clients » · « Sauvegarder maintenant »
- **Statuts affichés** : « ✓ 1. Fichier » · « ✓ 2. Colonnes » · « ✓ 3. Contrôle »

## Espace client

### C-Accueil

- **Titre** : « Votre voiture de location, réservée en 2 minutes »
- **Sections** : « Nos catégories à Sousse »
- **Champs** : « Départ sam. 12/12 10:00 » · « Retour mar. 15/12 10:00 »
- **Options** : « Djerba » · « Sfax » · « Sousse » · « Tunis »
- **Interrupteurs** : « Retour dans une autre agence »
- **Liens d’action** : « Citadine Renault Clio, Hyundai i10 ou similaire Climatisation · 5 places · boîte » · « Berline VW Golf, Dacia Logan ou similaire Climatisation · 5 places · grand coffr » · « SUV Hyundai Tucson, Kia Sportage ou similaire Climatisation · 5 places · boîte a » · « Agences et horaires » · « Conditions de location » · « Confidentialité » · « Contact »
- **Liens vers d’autres écrans** : « Voir les véhicules disponibles → C-Resultats »

### C-Resultats

- **Titre** : « 3 catégories disponibles »
- **Sections** : « Citadine » · « Berline » · « SUV »
- **Groupes de choix** : « Trier »
- **Onglets et filtres** : « Prix » · « Populaires »
- **Liens d’action** : « Agences et horaires » · « Conditions de location » · « Confidentialité » · « Contact »
- **Liens vers d’autres écrans** : « Recherche → C-Accueil » · « Sousse → Sousse sam. 12/12 10:00 → mar. 15/12 10:00 · 3 jour → C-Accueil » · « Choisir → C-Devis »

### C-Devis

- **Sections** : « Options » · « Votre devis »
- **Interrupteurs** : « Conducteur additionnel 20,000 DT HT · forfait · démonstration » · « Siège enfant 5,000 DT HT / jour · démonstration » · « GPS 4,000 DT HT / jour · démonstration » · « Franchise réduite 12,000 DT HT / jour · démonstration »
- **Boutons** : « Confirmation immédiate » · « Validation par l’agence » · « Client non autorisé (L-12) » · « Réserver · 285,000 DT à régler en agence »
- **Liens vers d’autres écrans** : « Résultats → C-Resultats »

### C-Connexion

- **Titre** : « Créer mon compte »
- **Champs** : « Nom et prénom Amine Ben Salah » · « Adresse e-mail amine.bs@exemple.tn » · « Mot de passe •••••••••• Afficher ● 10 caractères ou plus » · « ✓ J’accepte les conditions de réservation en ligne et la politique de »
- **Groupes de choix** : « Identifiant »
- **Onglets et filtres** : « E-mail » · « Téléphone »
- **Boutons** : « Créer mon compte »
- **Liens d’action** : « conditions de réservation en ligne » · « politique de confidentialité » · « Se connecter » · « Mot de passe oublié » · « Agences et horaires » · « Conditions de location » · « Confidentialité » · « Contact »

### C-Locations

- **Titre** : « Mes locations »
- **Groupes de choix** : « Période »
- **Onglets et filtres** : « À venir » · « En cours » · « Passées »
- **Boutons** : « Demander une prolongation »
- **Liens d’action** : « PDF Contrat de location » · « PDF État des lieux de départ » · « Appeler l’agence de Sousse » · « Itinéraire vers l’agence »
- **Liens vers d’autres écrans** : « voir le détail → C-Factures »

### C-Factures

- **Titre** : « Factures et cautions »
- **Sections** : « Mes cautions » · « Mes factures »
- **Liens d’action** : « Télécharger la facture FA-000124 en PDF »
- **Statuts affichés** : « ◆ Reçue » · « ● Restituée » · « ◌ À venir » · « ● Payée »

### C-Messages

- **Titre** : « Messages »
- **Sections** : « Comment s’est passée votre dernière location ? » · « Mes demandes »
- **Groupes de choix** : « Note sur 5 »
- **Options** : « 1 sur 5 · Très déçu » · « 2 sur 5 · Déçu » · « 3 sur 5 · Correct » · « 4 sur 5 · Bien » · « 5 sur 5 · Excellent »
- **Boutons** : « + Nouveau message » · « Réclamation · CT-00209 ● Résolue Siège enfant mal fixé au départ Réponse de l’agence de So »
- **Statuts affichés** : « ● Résolue »

### C-Compte

- **Titre** : « Amine Ben Salah »
- **Sections** : « Coordonnées » · « Mes documents » · « Conducteurs supplémentaires » · « Notifications et préférences » · « Mes données personnelles »
- **Interrupteurs** : « Confirmation de réservation » · « Rappel la veille du départ » · « Rappel de retour » · « Facture disponible » · « Restitution de caution » · « Offres et messages commerciaux Votre consentement, modifiable à tout moment (L-03) »
- **Boutons** : « Voir » · « Mettre à jour » · « + Ajouter un conducteur » · « Télécharger mes données (L-05) » · « Demander la suppression de mon compte »
- **Liens d’action** : « Modifier » · « Changer mon mot de passe » · « Se déconnecter »
- **Statuts affichés** : « ● Vérifié · valable jusqu’en 06/2030 » · « ▲ Expire le 15/01/2027 »
