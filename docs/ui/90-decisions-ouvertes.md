# 90 · Décisions ouvertes et choix faits dans la maquette

Ce que Claude Code doit faire pour chaque point **tant qu'il n'est pas tranché** : implémenter le comportement de la colonne « Maquette » **derrière un paramètre ou une constante isolée** (jamais en dur dispersé), et laisser un `TODO(Q…)` dans le code. Ne pas inventer de règle de remplacement.

## Questions du cahier des charges (section 9)

| Réf. | Question | Écrans | Ce que montre la maquette | Qui décide |
| --- | --- | --- | --- | --- |
| Q1 | Logiciel et format des exports de l'expert-comptable | BO-Exports | Excel et CSV, colonnes provisoires signalées | Expert-comptable |
| Q2 | Compte super admin de secours | BO-Users | Un seul super admin, 2FA obligatoire | Direction |
| Q3 | Retour dans une autre agence, transferts | C-Accueil, BO-Resa-Creation | Option « Retour dans une autre agence » affichée : **à retirer si refusé** | Direction |
| Q4 | Téléphone du client visible par l'agence pendant la location | R-Agence-Tablette, BO-CRM-Recherche | Bouton « Appeler le client » sur un retard : **suppose un oui** | Direction |
| Q5 | Anglais et arabe (espace client, documents) | Espace client | Français seul ; mise en page tolérante aux textes longs ; l'arabe imposera le sens droite-à-gauche dans les PDF | Direction |
| Q9 | Téléphones Android ou iPhone | Notifications | Rappel iOS 16.4 et application ajoutée à l'écran d'accueil | Direction |
| Q10 | Grilles tarifaires, seuil de remise des agences | BO-Parametres, BO-Contrat-Wizard | Grilles de démonstration ; seuil « [À DÉFINIR] » ; catégorie « Citadine confort » ajoutée pour la Peugeot 208 | Direction |
| Q11 | Année dans le numéro de facture, série des factures complémentaires | BO-Parametres, BO-Factures | Série FA- continue sans année | Expert-comptable |
| Q12 · Q13 | Contrats de leasing ; sens du mot « apports » | BO-Leasing, BO-Stats-Charges | Apport initial à l'achat ou au leasing, réparti sur la durée | Direction |
| Q14 | Retards, montants et modes de caution par catégorie | BO-Restitution, C-Devis | Tolérance 1 h, retard facturé à la journée ; cautions 800 à 1 000 DT | Direction |
| Q16 | Facturation électronique TEIF / TTN | BO-Factures | Non représentée ; à ajouter si obligatoire | Expert-comptable |
| Q17 | Niveaux de recommandation, motifs, durée de la liste noire | BO-Recos, BO-Client-Fiche | 4 niveaux (K-08) ; motif jamais montré au client | Conseil juridique |
| Q18 · Q21 | Fichier clients actuel ; données à reprendre | BO-Outils | Rapport d'import avant écriture : doublons, manques, rejets | Direction |
| Q19 | Méthode de rentabilité par véhicule | BO-Stats-Renta, tableaux de bord | Estimation de gestion, mention « pas un résultat comptable » | Expert-comptable |
| Q20 | Durée de conservation des pièces d'identité | C-Compte, BO-Client-Fiche | Suppression de compte sur demande ; documents légaux conservés | Conseil juridique |
| Q22 | Confirmation en ligne ; conditions d'annulation | C-Devis | Les deux modes de confirmation prévus ; conditions « à définir » | Direction |
| Q23 | Conditions en ligne et politique de confidentialité | C-Connexion | Case à cocher avec liens | Conseil juridique |

Q6 (logo, fourni), Q7, Q8 et Q15 ne changent pas les écrans.

## Propositions de conception à valider

| Réf. | Sujet | Écrans | Proposition |
| --- | --- | --- | --- |
| P1 | Photos des pièces obligatoires au contrat | R-Contrat-Mobile, BO-Contrat-Wizard | Compteur de photos, sans blocage |
| P2 | Travail sans connexion | 06-responsive | Brouillon conservé sur l'appareil jusqu'à l'envoi |
| P3 | Inscription par téléphone sans SMS | C-Connexion | E-mail recommandé ; sinon numéro confirmé par l'agence |
| P4 | Prix en HT ou TTC pour les particuliers | Espace client | HT, comme au comptoir |
| P5 | Écrans disponibles par appareil | 06-responsive | Paramétrage, import et exports réservés à l'ordinateur |
| P6 | Onglets mobiles de l'admin siège | 03-navigation | Accueil · Planning · Factures · Véhicules · Plus (non maquetté) |
| P7 | Rafraîchissement de « Aujourd'hui » | BO-Dashboard-Agence | Toutes les 60 s en plus du rafraîchissement après action |
| D14 | Journal d'audit pour l'admin siège | BO-Audit | Réservé au super admin |
| D15 | Segmentation des clients | BO-CRM | Réservée au super admin |

## Décisions déjà prises (à respecter)

| Réf. | Décision |
| --- | --- |
| DA | Direction artistique B « Marine & Lagon » |
| D1 | Logo posé sur `marine-900` ; cuivre réservé aux moments de marque |
| D2 | Interface en français uniquement (back-office) |
| D3 | Les agences peuvent déclarer dommages, sinistres et interventions sur leurs véhicules |
| D7 | Double signature de l'état des lieux : client **et** agent |
| Menu | Menu sombre sur tous les écrans ; illustrations de catégorie tant qu'il n'y a pas de photos |
