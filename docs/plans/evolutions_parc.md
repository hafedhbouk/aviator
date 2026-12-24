# Plan — Évolutions du parc (avenant)

| Élément | Valeur |
| --- | --- |
| Périmètre | Fiche du véhicule (rentabilité, valeur nette de gestion, santé), photos comparées au départ et au retour, sinistre de bout en bout, amendes, transferts entre agences, aide à la cession |
| Origine | Demande du responsable technique (22/12/2026), à partir des vidéos de présentation des scénarios 1 à 7 (`docs/presentations/videos/`) |
| Charge estimée | **28,5 j** (lots E0 à E10 et E3b, retenu le 22/12/2026), seuil d'alerte **34,2 j** (+20 %) |
| Prix | **10 000 DT HT** (accord oral de la direction du 22/12/2026, D147). Travail nouveau, hors lots 1 et 2 |
| Accord | **Accord oral** de la direction le 22/12/2026, rapporté par Hafedh, qui autorise le travail sur tous les lots ; **accord écrit attendu**, à déposer dans `docs/` (Q131) |
| Branche | `phase/12-evolutions-parc`, depuis `main` (`5a3a45f`) |
| Statut | **Validé** (22/12/2026, Hafedh), décisions D139 à D146. Lots E0 à E10 et E3b terminés le 23/12/2026 ; rapport validé le 24/12/2026 (Hafedh), pull request n° 23 fusionnée dans `main`. Accord écrit de la direction (Q131) toujours attendu |
| Avancement | E1 et E2 réalisés le 22/12/2026 (pull request n° 23) ; E3 réalisé le 22/12/2026 (onglet « Santé », page « Santé du parc » hors menu, réglages « Parc ») ; E3b réalisé le 23/12/2026 (check-list mécanique au retour, liste par défaut à confirmer avec les agences) ; E4 réalisé le 23/12/2026 (angle des photos, écran « Photos départ / retour ») ; E5 réalisé le 23/12/2026 (réparation rattachée au sinistre, journal daté, relance de l'assureur, bilan, sinistralité du véhicule) ; E6 réalisé le 23/12/2026 (amendes, conducteur retrouvé d'après la date et l'heure) ; E8 réalisé le 23/12/2026 (liste « Renouvellement du parc », fiche de décision, garder ou céder, fin de leasing ; seuils de Q137 dans les réglages « Statistiques », règles de recommandation Q142, §6) ; E9 réalisé le 23/12/2026 (revue des droits, deux fuites corrigées, §7 ; captures comparées aux vidéos reportées à E10) ; E10 réalisé le 23/12/2026 (rapport `docs/rapports/evolutions_parc.md`, captures comparées aux vidéos, guides complétés, Q143) ; E7 réalisé le 23/12/2026 (demande, accord du super admin, départ et réception avec photos, « Transfert » au planning, écart de kilométrage, tolérance 50 km dans les réglages « Parc ») ; E0 au fil des lots, fiche d'écran `docs/ui/ecrans/11-parc-leasing.md` (BO-Vehicule-Fiche) ; Q3 = oui (E7 retenu), E3b retenu ; suite : l'ordre du §2 |
| Critère d'acceptation | Chaque écran reproduit la vidéo qui le présente, sans les éléments marqués « à décider ». Aucun chiffre calculé dans une vue. Aucune règle fiscale ni juridique inventée : ce qui en dépend reste désactivé jusqu'à la réponse écrite. Droits par agence respectés (`AgencyScope`, policies), tests à l'appui |

## 1. Constat : ce qui existe et ce qui manque

Vérifié dans le code le 22/12/2026.

| Sujet | Existe déjà | Manque |
| --- | --- | --- |
| **Rentabilité d'une voiture** | Statistiques filtrées par véhicule : CA HT, charges, marge, rentabilité, charges par nature (`VehicleProfitability`, `ChargesReport`), agrégat mensuel `kpi_monthly_vehicle` | Carte sur la fiche du véhicule (prévue, non faite : commentaire de `VehicleInfolist`) ; marge mois par mois d'une voiture ; détail des factures et des dépenses ; filtre « Véhicule » dans la liste des dépenses |
| **Amortissement** | Le prix d'achat (ou l'apport du leasing) est réparti sur la durée de détention prévue, comme charge estimée des statistiques (`MonthlyVehicleKpis`, Q19). La fiche du véhicule ne calcule rien (`VehicleForm` : « sans calcul d'amortissement ») | Afficher sur la fiche le cumul de cette charge et la **valeur nette de gestion** restante, présentés comme une estimation de gestion, pas comme un amortissement comptable |
| **Santé du véhicule** | Échéances datées (assurance, visite technique, vignette : `VehicleDocument`), plans d'entretien, kilométrage, immobilisations, alertes (`DueDateAlerts`) | Un écran qui regroupe tout ; état mécanique (aucune check-list aujourd'hui) |
| **Photos départ et retour** | Photos jointes aux états des lieux (`inspection_photos`), verrouillées après validation ; dommages nouveaux comparés ; dossier de dommage | Angle de chaque photo (la table n'a que le fichier) ; écran qui met la photo du départ et celle du retour côte à côte |
| **Sinistre** | Déclaration (`DeclareIncident`), statuts ouvert, expertisé, indemnisé, clos ; franchise par le dossier de dommage ; ordre de réparation depuis le retour ; mise à l'écart et réservations touchées ; blocs « Maintenance » et « Immobilisation » dans le planning | Lien entre l'ordre de réparation et le sinistre ; devis du garage ; date de chaque étape (l'historique ne date que les statuts du véhicule) ; relance de l'assureur ; coût total du sinistre |
| **Amendes** | Rien | Tout : saisie de l'avis, contrat et conducteurs retrouvés d'après la date et l'heure, décision, registre, alerte d'échéance |
| **Transferts** | Rien. Q3 ouverte (réponse par défaut : non) ; l'agence courante du véhicule n'est fixée qu'à la création (`SaveVehicle`) | Tout : demande, accord, état des lieux de départ et d'arrivée, statut « en transfert » dans le planning, changement d'agence à la réception |
| **Quand céder** | Rentabilité, coût au kilomètre, alerte de fin de leasing, sortie du parc avec prix de cession (`RetireVehicle`), issue du financement (`FinancingOutcome`) | Seuils fixés par la direction, liste des véhicules à renouveler, tendance sur 24 mois, comparaison chiffrée garder ou céder, aide à la décision de fin de leasing |

## 2. Lots

| Lot | Contenu | Charge (j) |
| --- | --- | --- |
| **E0** | Cadrage : fiches d'écran courtes à partir des vidéos (`docs/ui/ecrans/`), questions Q131 à Q141, réglages par défaut | 1 |
| **E1** | **Rentabilité sur la fiche du véhicule** : carte « Rentabilité · 12 mois » (recettes HT, dépenses, gain net, rentabilité), marge mois par mois (12 ou 24 mois), lien vers les statistiques déjà filtrées sur la voiture ; détail d'un mois : factures et avoirs, dépenses, loyers, charges estimées ; filtre « Véhicule » dans la liste des dépenses. Tout est lu dans l'agrégat et les documents, aucun calcul dans la vue | 2,5 |
| **E2** | **Valeur nette de gestion** sur la fiche : prix d'achat (ou apport), durée de détention prévue, charge estimée cumulée à ce jour, valeur nette restante. Même méthode que les statistiques (Q19), dans un service unique `App\Domain\Statistics`. Libellé « estimation de gestion, pas un amortissement comptable » | 1 |
| **E3** | **Santé du véhicule** : un onglet de la fiche qui regroupe les échéances (assurance, visite technique, vignette), l'entretien préventif (prochaine vidange, prochaines pièces d'après les plans d'entretien), le kilométrage (mois par mois), les immobilisations et les alertes ; liste « Santé du parc » triée par urgence | 2,5 |
| E3b | *Facultatif* : **check-list mécanique** au retour (pneus, freins, niveaux, voyants), contenu fixé avec les agences (Q133) | *1,5* |
| **E4** | **Photos comparées** : angle de chaque photo (liste réglable, Q132), choix de l'angle à la prise de vue sur tablette, écran « Départ / Retour » côte à côte par angle, depuis le contrat et le dossier de dommage. Photos anciennes sans angle : affichées « non classées » | 3 |
| **E5** | **Sinistre de bout en bout** : ordre de réparation rattaché au sinistre, devis du garage (pièce et montant), journal daté des étapes, relance de l'assureur après un délai réglable (notification push, Q139), bilan du sinistre (réparations, franchise, indemnité, reste à charge, jours d'immobilisation), sinistralité par véhicule. Test qui prouve le blocage du planning pendant la réparation | 3,5 |
| **E6** | **Amendes** : saisie de l'avis (numéro, autorité, nature, date et heure, lieu, immatriculation, montant, échéance, pièce), recherche du contrat en cours à ce moment-là, du client et des conducteurs autorisés (marge réglable autour du départ et du retour), décision, registre, alerte avant l'échéance. **Désignation du conducteur** : décision enregistrée, document seulement après la réponse du conseil juridique (Q134). **Refacturation** : désactivée tant que le cabinet n'a pas confirmé par écrit son traitement fiscal (Q135, bloquante) | 4 |
| **E7** | **Transferts entre agences**, seulement si Q3 reçoit la réponse « oui » : demande d'une agence, accord du siège (approbations existantes), état des lieux de départ et d'arrivée avec photos, kilométrage et carburant, convoyeur, statut « en transfert » dans le planning, agence courante changée à la réception, écart de kilométrage signalé au-delà d'une tolérance réglable, suivi des transferts. Si Q3 reste « non » : lot retiré, charge rendue | 4 |
| **E8** | **Quand céder** : seuils de la direction (âge, kilométrage, marge sur 12 mois ; réglages du super admin, Q137), liste « Renouvellement du parc », fiche de décision (tendance de la marge, du coût au kilomètre et de l'immobilisation sur 24 mois), comparaison « garder un an ou céder maintenant » avec un prix de revente saisi par la direction, aide à la décision de fin de leasing (option contre restitution). Aucune fiscalité dans ces calculs (D145) | 3 |
| **E9** | Droits et sécurité de tous les écrans (policies, `AgencyScope`, recherche globale, exports), tests d'architecture, captures comparées aux vidéos | 1 |
| **E10** | Revue, `composer check`, rapport `docs/rapports/evolutions_parc.md`, documentation d'utilisation | 1,5 |
| | **Total** (E3b compris) | **28,5** |

Ordre : E0, E1, E2, E3, E3b, E4, E5, E8, E6, E7, E9, E10 (Q3 = oui le 22/12/2026). E1 et E2 n'attendent aucune réponse et répondent aux demandes déjà confirmées (« OK » du 22/12/2026).

## 3. Décisions proposées

| N° | Décision | Raison |
| --- | --- | --- |
| D139 | **Vidéos = maquettes** : les vidéos des scénarios 1 à 7 servent de maquettes ; une fiche d'écran courte par écran nouveau, avec une capture extraite de la vidéo | Évite une seconde série de maquettes ; la direction a vu ces écrans |
| D140 | **Valeur nette de gestion, pas amortissement** : la fiche reprend la répartition des statistiques (Q19), sans méthode nouvelle ; mention « estimation de gestion, pas un amortissement comptable » | Aucune règle comptable ou fiscale inventée ; un seul calcul pour la fiche et les statistiques |
| D141 | **Photos : un angle par photo**, liste réglable (par défaut : avant, arrière, côté gauche, côté droit, compteur, intérieur) ; pas de calque d'alignement sur la caméra dans cet avenant | Le calque de la vidéo demande un accès caméra en direct, fragile sur les tablettes ; l'angle suffit pour comparer |
| D142 | **Sinistre : journal des étapes** dans une table à part (étape, date, auteur, pièce) ; les statuts actuels ne changent pas | Garde l'existant, date chaque étape |
| D143 | **Amendes : refacturation bloquée** sans confirmation écrite du cabinet ; désignation enregistrée sans document jusqu'à la réponse du conseil juridique | CLAUDE.md, règle 3 ; référentiel v1.0 muet sur les amendes |
| D144 | **Transferts conditionnés à Q3** : rien n'est développé tant que la direction n'a pas répondu « oui » ; procédure actuelle des agences recueillie avant | Q3 ouverte, réponse par défaut « non » |
| D145 | **Aide à la cession = calcul de gestion** : projection sur la moyenne des 12 derniers mois, prix de revente saisi ; fiscalité de la cession et de la levée d'option exclue ; recommandation affichée, décision prise par la direction | Aucune règle inventée ; la décision reste humaine |
| D146 | **Seuils et délais réglables** par le super admin (table `settings`), valeurs des vidéos par défaut | CLAUDE.md, règle 4 |

## 4. Questions

Ajoutées à `docs/questions_ouvertes.md` (Q131 à Q142).

| N° | Question | À qui | Valeur par défaut |
| --- | --- | --- | --- |
| Q131 | Accord sur l'avenant (charge, prix) | Direction | Aucun développement sans accord écrit |
| Q132 | Angles de photos imposés, photos obligatoires (rejoint P1) | Direction, agences | Six angles proposés, aucun obligatoire |
| Q133 | Contenu de la check-list mécanique (E3b) | Agences | Lot E3b non réalisé |
| Q134 | Désignation du conducteur : procédure, document, délai | Conseil juridique | Décision enregistrée, sans document |
| Q135 | Refacturation d'une amende : clause du contrat (conseil juridique) et traitement fiscal (cabinet), frais de gestion éventuels | Conseil juridique, cabinet | **Bloquante** : refacturation désactivée |
| Q136 | Marge horaire autour du départ et du retour pour retrouver le contrat d'une amende | Direction | 2 h, réglable |
| Q137 | Seuils de renouvellement (âge, kilométrage, marge sur 12 mois) ; qui saisit le prix de revente estimé | Direction | 5 ans, 100 000 km, 1 000 DT ; super admin |
| Q138 | Transferts : qui demande, qui accorde, qui convoie, tolérance de kilométrage (complète Q3) | Direction, agences | Agence demandeuse, super admin, 30 km |
| Q139 | Délai de relance de l'assureur | Direction | 15 jours |
| Q140 | Alerte d'échéance d'une amende : combien de jours avant | Direction | 7 jours |
| Q141 | Période de la carte « Rentabilité » de la fiche : 12 mois glissants ou année civile | Direction | 12 mois glissants, comme le tableau de bord |
| Q142 | Règles de la recommandation « Quand céder » (E8, §6) | Direction | « Céder » à 2 seuils atteints ou proches dont un atteint ; « proche » à 5 % ; option si remboursée en 12 mois |

## 5. Risques

- **Q3 reste « non »** : le lot E7 est retiré (−4 j).
- **Réponses juridiques et fiscales tardives** : le module des amendes est livré sans refacturation ni document de désignation. Il reste utile : recherche du contrat, registre, échéances.
- **Photos existantes sans angle** : la comparaison ne vaut que pour les états des lieux faits après la mise en service.
- **Agrégat statistique non à jour** : les cartes E1, E2 et E8 lisent `kpi_monthly_vehicle`. Elles affichent la date du dernier calcul, comme les statistiques.

## 6. Détail du lot E8 (Quand céder)

Arrêté le 23/12/2026 à partir de la vidéo du scénario 6 et des décisions D145, D146 ; Q137 répondue (valeurs par défaut).

**Seuils (un seul jeu pour l'indicateur I-16 des statistiques et pour la liste).** Réglages « Statistiques » du super admin : âge (`stats.renewal_age_months`) et kilométrage (`stats.renewal_mileage`) existent déjà, vides par défaut (Q62) ; ils prennent les valeurs de Q137 (60 mois, 100 000 km) **seulement s'ils sont encore vides**. Nouveaux : marge sur 12 mois (`stats.renewal_margin_12_months`, 1 000 DT) et marge d'approche (`stats.renewal_near_percent`, 5 % : un véhicule à moins de 5 % du seuil d'âge ou de kilométrage est « proche »). Un seuil vide n'est pas évalué.

**Recommandation (affichée, la décision reste celle de la direction, D145)**, dans cet ordre :

| Recommandation | Règle |
| --- | --- |
| ◷ Option à décider | Leasing sans issue enregistrée dont la date d'option (sinon la fin) tombe dans le délai « fin de financement » des réglages « Parc » (90 j) |
| ! Céder | Au moins 2 seuils atteints ou proches, dont au moins un atteint (véhicule acheté) |
| ▲ À examiner | Un seul seuil atteint ou proche, ou 2 seuils proches sans aucun atteint |
| ● Garder | Aucun seuil atteint ni proche |

Un véhicule en leasing n'est jamais « Céder » (il n'appartient pas à Aviator) : au plus « À examiner ». Liste triée : Céder, À examiner, Option à décider, Garder ; puis nombre de seuils, puis marge croissante. Véhicules sortis du parc exclus.

**Marge sur 12 mois** : la même que la carte « Rentabilité » de la fiche (E1) et que les statistiques (CA HT − charges réelles − charges estimées, agrégat `kpi_monthly_vehicle`).

**Fiche de décision** : les trois seuils et leur écart ; marge mois par mois sur 24 mois (graphique de E1) ; coût au kilomètre et jours d'immobilisation par année civile, sur les 4 dernières années (même définition que l'indicateur I-05 : charges ÷ km) ; la marge des 12 derniers mois comparée aux 12 précédents (« la marge baisse »).

**Garder un an ou céder maintenant** (véhicule acheté seulement) : projection sur la **moyenne mensuelle des 12 derniers mois** (D145 ; mois présents dans l'agrégat seulement, ramenée à 12 mois). Garder = CA HT attendu − charges réelles attendues + revente estimée dans 12 mois ; céder = revente estimée aujourd'hui. Les charges estimées (prix d'achat réparti) sont exclues : elles sont déjà payées, garder ou céder ne les change pas. Les deux prix de revente sont saisis par le super admin (Q137), datés, historisés (table `vehicle_resale_estimates`) ; sans prix, pas de verdict. Réservations à venir du véhicule comptées (« à réaffecter »). La sortie du parc reste l'action existante de la fiche du véhicule. Mention : « Prévisions calculées sur les 12 derniers mois ; prix de revente saisis par la direction. Fiscalité de la cession hors de ces calculs (cabinet). »

**Fin de leasing** (leasing sans issue) : date d'option (sinon fin) et jours restants ; lever l'option = valeur résiduelle ; marge attendue sur 12 mois sans loyer (moyenne des 12 derniers mois, loyers de leasing rajoutés) ; mois pour rembourser l'option. Restituer = véhicules de la même catégorie à l'agence (n → n − 1) et occupation de cette catégorie à l'agence sur 12 mois. Recommandation : lever l'option si la marge sans loyer la rembourse en 12 mois au plus ; restituer si cette marge est nulle ou négative ; sinon à examiner. Coût de restitution non connu de l'application : non affiché. L'issue s'enregistre sur le financement, comme aujourd'hui. Mention : « Calcul de gestion, hors fiscalité de la levée d'option (cabinet). La décision reste celle de la direction. »

**Droits** : liste et fiche réservées aux profils qui voient la rentabilité des statistiques (super admin, admin) ; prix de revente saisis par le super admin seulement ; pages hors menu normatif (bouton « Renouvellement du parc » de la liste des véhicules, comme « Santé du parc »).

Règles de recommandation, de proximité et de remboursement de l'option : Q142 (valeurs par défaut ci-dessus).

## 7. Lot E9 (droits et sécurité) : revue du 23/12/2026

Revue de tout ce que la phase ajoute au back-office, contre RG-13 (portée par agence) et RG-14 (carnet d'adresses).

| Point | Constat |
| --- | --- |
| Écrans sans paramètre | Tous classés par profil dans `RouteSweepTest` (amendes, transferts, santé, renouvellement, réglages « Parc ») |
| Fiches | Policy à l'ouverture : sinistre, amende, transfert (deux agences concernées), photos départ / retour, fiche de décision (profils qui voient la rentabilité), onglets « Santé » et « Rentabilité » du véhicule ; une fiche hors de portée répond 404 ou 403, prouvé par les tests des lots E3 à E8 |
| Fichiers privés | Pièce d'étape de sinistre, avis d'amende, photo de transfert : servis après la policy, désignés par l'enregistrement, jamais par un chemin, double authentification des profils privilégiés ; hors de portée : 404 |
| Recherche globale et exports | Amendes et transferts hors recherche globale ; aucun export ajouté ; filtre « Véhicule » des dépenses limité aux véhicules de la portée |
| Sélecteurs | Agences limitées à celles de l'utilisateur ; véhicule d'une autre agence proposé seulement pour une demande de transfert (plaque, agence, statut) ; aucun sélecteur de clients ajouté |
| **Corrigé** | Fiche du sinistre, « Sinistralité du véhicule » : l'agent voyait le numéro, la date et l'état des sinistres du même véhicule enregistrés par une autre agence ; ne restent que ceux qu'il peut ouvrir (IncidentPolicy) |
| **Corrigé** | Fiche de l'amende, « Contrats à vérifier » : l'agent voyait le numéro et la période de contrats d'une autre agence ; ne restent que ceux qu'il peut ouvrir (ContractPolicy). Le siège, qui décide, les voit tous |
| Reporté à E10 | Captures des écrans de la phase comparées aux vidéos (décision de Hafedh, 23/12/2026) |

Tests : `IncidentJourneyTest` et `FineTest`, un test chacun, qui échouent sans la correction et passent avec.

