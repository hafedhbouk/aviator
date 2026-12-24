# Présentation de la formation

## Objet de ce guide

Ce guide accompagne le formateur qui anime la formation des utilisateurs de l'application de gestion d'Aviator. Il contient tout ce qu'il faut pour préparer, animer et clôturer la formation :

- les objectifs et le public ;
- les préalables à vérifier avant la première séance ;
- le déroulé minuté de chaque séance, avec les points à souligner ;
- tous les exercices, avec leur **résultat attendu** ;
- les grilles d'auto-évaluation, la feuille de présence et la conduite à tenir face à une anomalie.

Il s'utilise avec trois autres supports :

| Support | Usage |
| --- | --- |
| Présentation PowerPoint « Formation Aviator » | Projetée pendant les séances ; les notes du présentateur reprennent les messages clés |
| Guide de l'utilisateur d'agence | Remis aux 4 agents |
| Guide de l'admin du siège | Remis à l'admin du siège |
| Guide du super admin | Remis à la direction |

## Le public

| Profil | Nombre | Ce qu'il fait dans l'application |
| --- | --- | --- |
| Agent d'agence | 4 (Djerba, Sfax, Sousse, Tunis) | Le comptoir : clients, réservations, départs, retours, factures, encaissements, cautions, caisse ; demandes de transfert |
| Admin du siège | 1 | Parc, leasing, maintenance, sinistres, amendes, dépenses, avoirs, exports comptables, paramétrage courant |
| Super admin | 1 (direction) | Approbations, utilisateurs, audit, carnet d'adresses, paramètres fiscaux, réglages, sauvegardes |

## Les objectifs

À la fin de la formation, chaque utilisateur fait **seul**, sur la recette, les tâches de son profil :

- **agent** : trouver ou créer un client, réserver, faire un départ et un retour, facturer, encaisser, restituer une caution, ouvrir et clôturer la caisse, demander et recevoir un véhicule d'une autre agence ;
- **admin du siège** : tenir le parc et la maintenance, suivre un sinistre et une amende, saisir les dépenses, établir un avoir, produire les exports du mois et le clôturer, lire la santé du parc et la fiche « garder ou céder » ;
- **super admin** : décider les approbations depuis son smartphone, gérer les comptes, lire le journal d'audit, utiliser le carnet d'adresses en connaissant ses limites.

Chacun sait aussi ce que l'application **refuse** et pourquoi : c'est la moitié des exercices. Ensuite, chacun déroule le cahier de recette avec son compte.

:::anim
Le message à faire passer dès la première minute : **l'application calcule, l'utilisateur vérifie**. Statuts, prix, taxes, frais et disponibilités ne se saisissent jamais à la main. Un refus n'est pas une panne : le message dit ce qui manque.
:::

## Le programme

| Séance | Public | Durée | Contenu |
| --- | --- | --- | --- |
| 1. Démonstration et atelier | 4 agents, admin du siège ; super admin pour les approbations | 3 h 45 | Tour de l'application par écran partagé, recueil des décisions des agences |
| 2. Le comptoir | 4 agents ; super admin joignable sur son smartphone | 3 h | Le fil rouge d'une location, de la recherche du client à la clôture de la caisse (A1 à A12) |
| 3. Le siège | Admin du siège | 2 h | Parc, maintenance, dépenses, avoir, exports et clôture du mois (S1 à S8) |
| 4. La direction | Super admin | 1 h 30 | Approbations, utilisateurs, audit, carnet d'adresses, réglages, sauvegardes (D1 à D8) |
| 5. Les évolutions du parc | Tous | 2 h 15 | Santé du parc, photos et check-list, transferts, sinistres, amendes, renouvellement (P1 à P9) |
| En autonomie | Agents | 45 min, le lendemain matin | Le retour en retard, sa facture et la retenue sur caution (A13 à A15) |

Les séances 1 et 2 peuvent se tenir le même jour, la 1 le matin. Les approbations de la séance 2 sont décidées par le super admin, en direct, sur son smartphone. La séance 5 peut se tenir le jour 2, après les exercices en autonomie.

:::info
**Charge.** Le plan de la phase 10 prévoyait 4 séances, environ 10 h d'animation, soit 1,5 j avec la préparation. La séance 5 (avenant « Évolutions du parc ») ajoute 2 h 15 d'animation et environ 1 h de préparation.
:::

# Préparer la formation

## Les préalables

À cocher avant la première séance.

| N° | Préalable | Qui | Fait |
| --- | --- | --- | --- |
| 1 | Recette installée dans sa version de formation ; `aviator:check-environment` sans ERREUR | Responsable technique | ☐ |
| 2 | Paramétrage réel saisi : agences et horaires, catégories, saisons et grilles couvrant les deux semaines qui suivent la formation, options, moyens de paiement | Admin du siège | ☐ |
| 3 | Fiche société et mentions des factures saisies **sur la recette** : sans elles, **Valider** une facture est refusé, et les exercices de facturation sont impossibles | Super admin | ☐ |
| 4 | Un compte nominatif par personne : 4 agents, chacun rattaché à son agence ; l'admin du siège ; le super admin. Double authentification active pour l'admin et le super admin, avec leur smartphone | Super admin, responsable technique | ☐ |
| 5 | **Aucune donnée réelle dans la recette.** La répétition de la reprise avec les vrais fichiers se fait après la formation, ou la recette en est purgée avant | Responsable technique | ☐ |
| 6 | Données de démonstration chargées : `php artisan db:seed --class=DemoFleetSeeder`, dans le terminal de cPanel | Responsable technique | ☐ |
| 7 | Seuil de remise laissé à 0 % : toute remise part en approbation, ce que les exercices utilisent | Super admin | ☐ |
| 8 | Notifications push autorisées sur le smartphone du super admin (**Profil → Mes notifications**, « Envoyer une notification d'essai ») | Super admin | ☐ |
| 9 | Guides imprimés ou envoyés en PDF ; cahier d'exercices imprimé, un par personne | Formateur | ☐ |
| 10 | Une tablette par agence, chargée, connectée à la recette (états des lieux, photos, signature) | Agences | ☐ |
| 11 | Séance 5 : réglages « Parc » laissés à leur valeur par défaut (tolérance de transfert 50 km, check-list mécanique, angles des photos) | Super admin | ☐ |
| 12 | Vidéoprojecteur, présentation PowerPoint ouverte, un poste formateur connecté avec un compte de chaque profil | Formateur | ☐ |

## Les données de formation

Toutes **fictives**. Deux sources :

- **Les données de démonstration** (`DemoFleetSeeder`, refusé en production). Par agence : 4 véhicules `DEMO-<agence>-NN`, dont un en maintenance, 2 clients « DEMO » et 3 réservations. S'y ajoutent : un véhicule à l'assurance expirée (`DEMO-…-90`), un client sur liste noire (« Client liste noire DEMO ») et un leasing.
- **Ce que les stagiaires créent pendant les exercices** : des clients nommés « FORMATION <agence> <n> », avec des numéros de pièce et de permis fictifs de la forme `FORM-<agence>-<n>` et des téléphones en `00 000 0nn`.

Les réservations, contrats, factures et encaissements créés gardent leur numéro : ils ne se suppriment pas. Les numéros de la recette ne touchent pas ceux de la production, qui démarre sur une base neuve. Si la recette doit retrouver un état propre avant le cahier de recette, elle est réinstallée, ou restaurée depuis la sauvegarde prise avant la formation.

:::warn
**Règles pour tous**, rappelées au début de chaque séance :
- Chacun travaille avec **son** compte, et ne le prête pas.
- Aucune vraie personne dans la recette : ni client, ni numéro, ni photo de pièce.
- Aucune copie d'écran envoyée hors de l'entreprise.
- Un comportement surprenant n'est pas « une erreur de manipulation » par défaut : on le note.
:::

## Le matériel du formateur

- La présentation PowerPoint, avec les notes du présentateur.
- Ce guide, avec les résultats attendus de chaque exercice.
- Une fiche de recueil des décisions de l'atelier (séance 1).
- La feuille de présence (chapitre « Évaluer et clôturer »).
- Le registre des anomalies de la recette, ouvert sur le poste formateur.

# Séance 1 — Démonstration et atelier

**Public** : les 4 agents et l'admin du siège ; le super admin pour les approbations. **Durée** : 3 h 45.

L'objectif est double : montrer l'application de bout en bout, et recueillir les décisions des agences sur les points encore ouverts. Les décisions vont sur la fiche de recueil, et non dans ce guide.

| Horaire | Contenu | Diapositives |
| --- | --- | --- |
| 0:00 | Accueil, règles, objectifs, programme | Ouverture |
| 0:15 | Les trois profils, le menu, la page « Aujourd'hui » | Se repérer |
| 0:40 | Le parcours d'une location, en démonstration : client, réservation, planning, départ, état des lieux sur la tablette | Le comptoir |
| 1:40 | Pause | |
| 1:55 | Retour, facture (brouillon, validation, émission), encaissement, caution, caisse | Le comptoir |
| 2:45 | Le siège et la direction en bref : parc, maintenance, exports, approbations | Le siège, la direction |
| 3:15 | Atelier : questions des agences, décisions à recueillir | Atelier |

Points à souligner, au fil de la démonstration :

- la recherche de client **exacte**, journalisée ; l'absence de liste de clients au comptoir ;
- le statut d'un véhicule, qui n'est jamais saisi : il suit les réservations, les contrats et les interventions ;
- la facture : brouillon, **Valider** (numéro, TVA, timbre, client figé), puis **Émettre** ; la correction par avoir ;
- les cautions, suivies à part, hors chiffre d'affaires.

:::anim
Faites manipuler la tablette par un agent dès la démonstration de l'état des lieux : schéma des dommages, photo avec son angle, signature au doigt. C'est l'écran qui inquiète le plus.
:::

# Séance 2 — Le comptoir

**Public** : les 4 agents, chacun sur son poste et sa tablette ; le super admin joignable sur son smartphone. **Durée** : 3 h.

Deux locations servent de fil rouge :

- **location 1** : rendue en avance, pendant la séance ; elle est facturée et clôturée le jour même ;
- **location 2** : rendue en retard le lendemain matin (exercices en autonomie).

| Horaire | Exercices | Point d'attention |
| --- | --- | --- |
| 0:00 | Règles, connexion, installation sur la tablette | Chacun son compte |
| 0:10 | A1 caisse, A2 et A3 clients | La recherche partielle qui ne trouve rien ; le doublon détecté |
| 0:30 | A4 réservation avec remise, A5 réservation sans véhicule et planning | La remise, motivée, part au super admin : il décide pendant A6 |
| 0:55 | A6 départ refusé, puis A7 départ complet | Lire le message de refus ; état des lieux sur la tablette |
| 1:35 | Pause | |
| 1:45 | A8 prolongation, A9 refus de liste noire | Prolongation sur une période déjà réservée |
| 2:00 | A10 retour anticipé, facture, encaissement en deux fois, clôture du contrat | La dernière période ne se facture qu'après le retour ; facture validée non modifiable |
| 2:30 | A11 accès refusés | « Page introuvable », journalisée |
| 2:40 | A12 clôture de caisse avec écart | Le motif obligatoire |
| 2:50 | Tour de table, auto-évaluation | |

Dans les exercices, `<ag>` désigne le code de l'agence du stagiaire, et `<n>` son numéro de stagiaire.

## A1. Ouvrir la caisse

1. Menu **Finances → Encaissements et caisse**, puis **Ouvrir la caisse du jour**, avec un fond de caisse de 200,000 DT.
2. Essayer de l'ouvrir une seconde fois.

:::ok
la caisse est ouverte, avec son fond ; une seconde ouverture le même jour est impossible.
:::

## A2. Rechercher un client

1. Menu **Clients → Recherche de clients**, critère **Nom exact** : saisir une partie seulement du nom d'un client DEMO de l'agence (par exemple « Client 1 »).
2. Recommencer avec le nom complet, tel qu'il est écrit dans la liste des réservations.

:::ok
la recherche partielle ne trouve rien ; le nom complet trouve le client. Aucune liste de tous les clients n'existe au comptoir.
:::

## A3. Créer un client, puis un doublon

1. **+ Nouveau client** : « FORMATION `<ag>` `<n>` », pièce CIN `FORM-<ag>-<n>`, permis `FORM-<ag>-<n>-P`, téléphone `00 000 0<n>`.
2. Recommencer avec la même pièce d'identité.
3. Créer un second client, « FORMATION `<ag>` `<n>` bis », avec d'autres numéros.

:::ok
le premier client est créé. La seconde saisie renvoie au client existant au lieu de créer un doublon.
:::

## A4. Réserver avec une remise (location 1)

1. **+ Nouvelle réservation** : l'agence du stagiaire, départ **dans une heure**, retour **demain à 18:00**, un véhicule `DEMO-<ag>-…` libre, le client « FORMATION `<ag>` `<n>` ».
2. Ajouter une option et une **Remise HT** de 10,000 DT, avec son motif : il est obligatoire, car toute remise est soumise au super admin.
3. Lire l'**Estimation**, puis enregistrer une **Réservation confirmée**.

:::ok
la réservation reçoit son numéro. La remise part en approbation au super admin : elle apparaît dans « Mes demandes au super admin » sur « Aujourd'hui ».
:::

## A5. Réserver sans véhicule précis (location 2)

1. Nouvelle réservation pour « FORMATION `<ag>` `<n>` bis » : départ dans une heure, retour **demain à 09:00**, **Sans véhicule précis**, sans remise. Enregistrer une **Réservation confirmée**.
2. Ouvrir le **Planning** (menu **Opérations**).
3. Créer une troisième réservation, au nom d'un client DEMO, sur **le véhicule de la location 1**, du surlendemain au jour suivant.

:::ok
la location 2 attend un véhicule, en haut du planning. Les réservations des autres agences apparaissent en « Occupé », sans nom de client.
:::

## A6. Un départ refusé

1. Sur « Aujourd'hui », **Démarrer le contrat** pour la location 1, puis **Créer le contrat**.
2. Sans recevoir la caution, essayer de valider le départ.

:::ok
le départ est refusé ; le message dit ce qui manque (caution, état des lieux, ou remise pas encore approuvée). Pendant ce temps, le super admin approuve la remise (exercice D2) ; l'agent reçoit la réponse dans la cloche.
:::

## A7. Faire un départ complet (locations 1 et 2)

1. Location 1 : vérifier le conducteur principal, puis ajouter un second conducteur (date de naissance, date d'obtention du permis).
2. **Recevoir la caution** : espèces, montant prévu.
3. **État des lieux de départ** sur la tablette : kilométrage, carburant, un dommage sur le schéma, une photo **avec son angle**, la signature. Puis **Valider le départ**.
4. **Imprimer** : ouvrir le PDF du contrat et celui de l'état des lieux.
5. Location 2 : **Affecter un véhicule**, puis faire le départ de la même façon.

:::ok
les deux contrats passent **En cours**. Les véhicules passent « Loué », sans aucune saisie de statut.
:::

## A8. Prolonger (location 2)

1. Sur le contrat de la location 2, **Prolonger** jusqu'à demain 10:00. Noter le nouveau prix, puis annuler sans enregistrer.
2. Sur le contrat de la location 1, **Prolonger** jusqu'au jour de la réservation créée en A5, étape 3.

:::ok
la première prolongation est possible, avec un prix recalculé. La seconde est refusée, car le véhicule est réservé : le message le dit.
:::

## A9. Un client sur liste noire

1. Rechercher « Client liste noire DEMO » par son nom exact, puis faire une **Réservation confirmée** à son nom.
2. L'enregistrer plutôt en **Brouillon**, avec une demande de dérogation motivée.

:::ok
la réservation confirmée est refusée (« … sans dérogation du super admin… »), sans que le motif de l'inscription s'affiche. Le brouillon est accepté, et la dérogation part au super admin.
:::

## A10. Retour, facture, encaissement en deux fois (location 1)

1. **Enregistrer le retour** de la location 1 (retour anticipé) : état des lieux de retour, avec un kilométrage supérieur au départ, puis **Valider le retour**. Lire les frais calculés.
2. Sur le contrat, établir la facture : un **brouillon**. Ajouter une **Ligne libre**, puis la supprimer.
3. **Valider** la facture. Essayer ensuite d'en modifier une ligne.
4. **Encaisser** une partie en **espèces**, puis le reste par **chèque** (référence et banque).
5. Essayer d'encaisser 0,001 DT de plus.
6. **Émettre** la facture, puis ouvrir son PDF.
7. **Clôturer le contrat**.

:::ok
- à la validation, la facture reçoit son numéro, avec la TVA et le timbre ;
- une fois validée, elle ne se modifie plus ;
- elle passe « Partiellement payée », puis « Payée » ;
- le millime de trop est refusé ;
- le contrat clôturé n'est plus modifiable.
:::

## A11. Accès refusés

1. Le formateur donne l'adresse d'un contrat d'une **autre agence**. L'ouvrir.
2. Ouvrir l'adresse `/admin/users` (gestion des utilisateurs).
3. Chercher dans le menu un carnet d'adresses ou un export de clients.

:::ok
« Page introuvable » ou accès interdit, sans aucune donnée affichée ; l'essai est journalisé. Le menu ne propose ni carnet d'adresses ni export de clients.
:::

## A12. Clôturer la caisse avec un écart

1. Sur **Encaissements et caisse**, lire les **Encaissements du jour**. La caution reçue en espèces n'y figure pas : elle est suivie à part.
2. **Clôturer la caisse du jour** : saisir des **Espèces comptées** inférieures de 5,000 DT au montant attendu, sans motif, puis avec un motif.

:::ok
la clôture sans motif est refusée ; avec un motif, elle est acceptée. Le **Journal de caisse** retrace la journée.
:::

## En autonomie, le lendemain : A13 à A15

**A13. Retour en retard (location 2).** Le lendemain, **après 10:00**, ouvrir la caisse, puis enregistrer le retour de la location 2 (retour prévu à 09:00). Lire les frais de retard sur la page de restitution.

:::ok
un bandeau rouge signalait le retard sur « Aujourd'hui ». Les frais de retard sont calculés selon le réglage de l'agence et affichés **avant** la clôture.
:::

**A14. Facture et encaissement (location 2).** Établir, valider et émettre la facture de la location 2. L'encaisser par **virement**. Clôturer le contrat.

:::ok
la facture comprend les frais de retard ; le contrat est clôturé.
:::

**A15. Retenue et restitution de la caution (location 2).**

1. **Opérations → Cautions** : **Demander une retenue** de 20,000 DT sur la caution de la location 2, avec un motif.
2. Une fois la retenue approuvée par le super admin : **Appliquer la retenue approuvée**, puis **Restituer la caution** (montant vide : tout le reste).
3. Essayer de la restituer une seconde fois.

:::ok
le reste est restitué avec un reçu ; la seconde restitution est refusée.
:::

# Séance 3 — Le siège

**Public** : l'admin du siège. **Durée** : 2 h.

| Horaire | Exercices | Point d'attention |
| --- | --- | --- |
| 0:00 | S1 agence de travail, S2 véhicule et documents | Assurance échue : le véhicule devient indisponible |
| 0:25 | S3 maintenance, S4 dépense | Les réservations touchées par une immobilisation |
| 0:55 | S5 avoir partiel | Plafond au reste de la facture ; numéro sans trou |
| 1:15 | S6 contrôles de clôture et journaux, S7 clôture du mois | Clôturer le mois **précédent** fige ses documents : en recette seulement |
| 1:45 | S8 statistiques ; auto-évaluation | Exports en agrégats, sans colonne client |

## S1. Choisir l'agence de travail

Passer de **Toutes agences** à une agence, puis revenir.

:::ok
les listes et le tableau de bord se limitent à l'agence choisie, puis couvrent de nouveau les 4 agences.
:::

## S2. Un véhicule et ses documents

1. **Parc → Véhicules** : ajouter un véhicule `FORM-<n>` à une agence, avec son assurance et sa visite technique valides.
2. **Relever le kilométrage**, puis essayer de saisir un kilométrage plus bas ; passer par **Corriger le kilométrage**, avec un motif.
3. Remplacer l'assurance par une assurance échue hier.

:::ok
- le relevé plus bas est refusé ; la correction est acceptée avec son motif ;
- avec l'assurance échue, le véhicule passe **Indisponible**, sans aucune saisie de statut ;
- il ne peut plus être affecté à une réservation.
:::

## S3. Maintenance et sinistre

1. **+ Nouvelle intervention** sur un véhicule DEMO qui a une réservation dans les jours à venir, sur une période qui la chevauche.
2. Terminer une autre intervention avec **Montant et justificatif**.
3. Déclarer un sinistre sur un véhicule DEMO, puis le suivre.

:::ok
la réservation touchée est signalée, avec une réaffectation proposée ; le montant devient la dépense de l'intervention.
:::

## S4. Une dépense

**+ Dépense** sur un véhicule DEMO : nature, fournisseur, montant, justificatif. Puis **Exporter le rapport**.

:::ok
la dépense apparaît dans le coût total du véhicule ; le rapport s'ouvre dans Excel.
:::

## S5. Un avoir partiel

1. Ouvrir une facture **émise** par un agent (exercice A10).
2. **Créer un avoir** d'un montant supérieur au reste de la facture.
3. Recommencer avec une partie d'une ligne, puis **Valider l'avoir** et **Émettre**.
4. Établir un second avoir partiel sur une autre facture émise.

:::ok
l'avoir supérieur au reste est refusé. Les deux avoirs ont des numéros consécutifs dans la série des avoirs, et le compteur des factures ne bouge pas.
:::

## S6. Les journaux du mois

1. **Finances → Exports comptables**, **mois précédent** : essayer de cocher **Vérifié** un contrôle qui le demande.
2. Produire les cinq journaux, en **Consolidé (4 agences)**, en Excel, puis cocher **Vérifié** les contrôles qui le demandent.
3. Sur le **mois en cours**, produire le journal des ventes et le comparer aux factures de la formation.

:::ok
un contrôle ne se coche qu'une fois les journaux du mois produits. Chaque fichier est conservé dans l'historique avec son empreinte. Les totaux du mois en cours égalent ceux des factures et avoirs de la formation.
:::

## S7. Clôturer un mois

1. Essayer de clôturer le **mois en cours**.
2. Clôturer le **mois précédent**.
3. Essayer de saisir une dépense datée du mois précédent.

:::ok
le mois en cours ne se clôture pas, car il n'est pas terminé. Le mois précédent se clôture ; la dépense datée de ce mois est refusée. Le super admin rouvrira ce mois (exercice D8).
:::

## S8. Statistiques

Parcourir les onglets de **Statistiques**, puis en exporter un.

:::ok
les quatre agences apparaissent. L'export est un agrégat, sans colonne client.
:::

# Séance 4 — La direction

**Public** : le super admin. **Durée** : 1 h 30.

| Horaire | Exercices | Point d'attention |
| --- | --- | --- |
| 0:00 | D1 smartphone et notifications, D2 approbations | Le refus demande un motif |
| 0:20 | D3 utilisateurs et remplacement | Le compte désactivé garde son historique |
| 0:35 | D4 journal d'audit, D5 carnet d'adresses | Chaque consultation est journalisée, l'export aussi |
| 0:55 | D6 liste noire, D7 réglages et paramètres fiscaux | Fiscalité : seulement à partir d'une règle validée par le cabinet |
| 1:15 | D8 réouverture d'une période ; sauvegardes ; auto-évaluation | Le motif de réouverture ; prévenir le cabinet |

## D1. Smartphone et notifications

Installer l'application sur le smartphone, puis **Profil → Mes notifications** : **Envoyer une notification d'essai**.

:::ok
la notification arrive sur le smartphone, sans donnée personnelle dans son texte.
:::

## D2. Décider les approbations

Pendant la séance des agents :

1. **Approuver** les remises de l'exercice A4.
2. **Refuser** une dérogation de liste noire (A9), d'abord sans motif, puis avec un motif.
3. **Approuver** les retenues sur caution (A15), le lendemain.

:::ok
le refus sans motif est impossible. L'agent voit chaque réponse dans « Mes demandes au super admin » et reçoit une notification.
:::

## D3. Utilisateurs et remplacement

1. **+ Nouvel utilisateur** : un compte de test, « Formation remplaçant », profil utilisateur d'agence.
2. **Affecter en remplacement** un agent dans une autre agence, pour aujourd'hui seulement ; il vérifie l'accès, puis **Mettre fin**.
3. **Désactiver** le compte de test.

:::ok
l'agent voit l'autre agence pendant le remplacement, puis plus du tout. Le compte désactivé ne peut plus se connecter, mais son historique reste.
:::

## D4. Journal d'audit

Retrouver, pour la journée de formation : la validation d'une facture ; une recherche de client ; l'accès refusé de l'exercice A11.

:::ok
chaque événement est présent, avec l'utilisateur, l'heure et le détail avant et après. Le journal est en lecture seule.
:::

## D5. Carnet d'adresses

Ouvrir le carnet d'adresses, filtrer sur « FORMATION », puis l'exporter. Retrouver ensuite l'export dans le journal d'audit.

:::ok
la consultation et l'export sont journalisés. Le fichier ne sort pas de l'entreprise, et jamais de Tunisie : le supprimer après l'exercice.
:::

## D6. Liste noire

Inscrire un client « FORMATION » sur liste noire, puis l'en sortir par une nouvelle recommandation.

:::ok
l'inscription s'applique tout de suite dans les 4 agences ; seul le super admin la lève.
:::

## D7. Réglages et paramètres fiscaux

1. Ouvrir les **règles d'approbation** et lire le seuil de remise. Ne pas le modifier pendant la formation.
2. Ouvrir le **Rapport de configuration fiscale**.
3. Ouvrir **Numérotation des factures** et lire l'aperçu du prochain numéro.

:::ok
le super admin sait où se trouve chaque réglage. Les taxes, le timbre, les mentions et la numérotation ne changent **jamais** sans une règle validée par écrit par l'expert-comptable ; le format avec l'année reste grisé.
:::

## D8. Rouvrir une période, lire les sauvegardes

1. **Exports comptables** : rouvrir le mois clôturé par l'admin du siège (exercice S7), d'abord sans motif, puis avec un motif.
2. **Administration → Import et sauvegarde** : lire la date de la dernière sauvegarde réussie.

:::ok
la réouverture sans motif est impossible ; avec un motif, elle est journalisée. En situation réelle, prévenir l'expert-comptable : les journaux du mois seront produits de nouveau. La dernière sauvegarde date de moins de 26 heures.
:::

# Séance 5 — Les évolutions du parc

**Public** : les 4 agents, l'admin du siège et le super admin. **Durée** : 2 h 15.

Cette séance présente les écrans ajoutés par l'avenant « Évolutions du parc » : santé du véhicule et du parc, photos comparées par angle, check-list mécanique au retour, sinistre de bout en bout, amendes, transferts entre agences et renouvellement du parc. Ils sont tous dans le menu **Parc**.

| Horaire | Exercices | Public | Point d'attention |
| --- | --- | --- | --- |
| 0:00 | Présentation des nouveaux écrans | Tous | Tous dans le menu Parc |
| 0:15 | P1 santé du parc, P2 photos et check-list au retour | Agents | Une check-list facultative, mais lue par le siège |
| 0:45 | P3 transfert complet, P4 transfert refusé | Agents, super admin | L'assurance est obligatoire au départ ; la visite technique échue est signalée |
| 1:20 | Pause | | |
| 1:30 | P5 sinistre de bout en bout, P6 amende | Admin du siège | La refacturation des amendes n'est pas disponible |
| 1:55 | P7 rentabilité, P8 renouvellement, P9 prix de revente | Admin du siège, super admin | Des estimations de gestion, pas des résultats comptables |
| 2:10 | Auto-évaluation | Tous | |

:::anim
Pour P3 et P4, mettez deux agences en binôme : l'une demande, l'autre remet le véhicule. Le super admin accorde depuis son smartphone. Le transfert fait ainsi travailler les trois profils en direct.
:::

## P1. Lire la santé du parc

1. Menu **Parc → Santé du parc**.
2. Repérer les véhicules « ! Action requise » et « ▲ À surveiller » de l'agence, et lire leur motif.
3. Ouvrir la fiche de l'un d'eux, onglet **Santé**.

:::ok
dans la première agence des données de démonstration, le véhicule `DEMO-…-90` (assurance échue la veille du chargement) est en « Action requise », et le `DEMO-…-91` (assurance qui expire dans 10 jours) en « À surveiller ». L'onglet Santé détaille les échéances et indique si le départ en location est bloqué. Les autres agences ont au moins leur véhicule en maintenance à lire.
:::

## P2. Photos par angle et check-list au retour

1. Faire le départ d'une nouvelle location courte, avec au moins deux photos, chacune avec son **angle** (Avant, Côté gauche).
2. Enregistrer le retour : photos avec les mêmes angles ; dans **Contrôle mécanique**, mettre « ▲ À surveiller » sur les pneus, avec une précision.
3. **Valider le retour**, puis ouvrir **Photos départ / retour** sur la fiche du contrat.
4. Ouvrir la fiche du véhicule, onglet **Santé**.

:::ok
les photos s'affichent côte à côte, une carte par angle. La carte **État mécanique** de l'onglet Santé reprend le point « À surveiller » du dernier retour.
:::

## P3. Un transfert complet (binôme d'agences)

1. **Agence A** : **Parc → Transferts entre agences**, **+ Demander un transfert** : un véhicule DEMO disponible de l'agence B, la date du jour, une distance (par exemple 130 km), un motif. **Envoyer la demande**.
2. **Super admin** : **Approuver** la demande, depuis le smartphone.
3. **Agence B** : sur la fiche du transfert, **Remettre au convoyeur** : kilométrage, carburant, convoyeur, arrivée prévue, une photo.
4. Tous : ouvrir le **Planning**.
5. **Agence A** : **Réceptionner le véhicule**, avec un kilométrage qui dépasse la distance prévue de plus de 50 km.

:::ok
- la demande apparaît dans « Mes demandes au super admin » de l'agence A, puis « Approuvée » ;
- pendant le trajet, le véhicule est « ⇄ Transfert » au planning et ne peut pas être loué ;
- à la réception, le véhicule passe dans le parc de l'agence A ;
- l'écart de kilométrage est signalé sur la fiche du transfert.
:::

## P4. Des transferts refusés

1. Une agence autre que la première demande le transfert du véhicule `DEMO-…-90` (assurance échue). Une fois accordé, l'agence qui le détient essaie de le **Remettre au convoyeur**.
2. Demander le transfert d'un véhicule qui a une réservation à venir sur la période. Une fois accordé, essayer de le remettre au convoyeur.
3. Le super admin **refuse** une troisième demande, d'abord sans motif, puis avec un motif.

:::ok
- sans assurance valide, le départ est refusé : le véhicule ne peut pas rouler jusqu'à l'autre agence ;
- la réservation posée sur le trajet empêche le départ : elle doit être réaffectée d'abord ;
- le refus sans motif est impossible ; avec un motif, le véhicule reste dans son agence.
:::

:::info
Un véhicule dont seule la visite technique est échue peut partir : la fiche du transfert indique alors « Parti sans visite technique valide ». C'est voulu : le véhicule peut aller passer sa visite.
:::

## P5. Un sinistre de bout en bout (admin du siège)

1. Ouvrir le sinistre déclaré en S3 (ou en déclarer un).
2. **Noter une étape** : déclaration à l'assureur, avec sa date et une pièce.
3. **Ouvrir une réparation** sur une période qui chevauche une réservation.
4. **Noter une étape** : indemnité de l'assureur, avec son montant.
5. Lire la carte **Bilan du sinistre**.

:::ok
la réparation est rattachée au sinistre et retire le véhicule du planning ; la réservation touchée est signalée. Le bilan additionne réparations, franchise, indemnité et reste à charge, avec les jours d'immobilisation.
:::

## P6. Une amende (admin du siège)

1. **Parc → Amendes**, **+ Nouvelle amende** sur le véhicule de la location 1 (A4), avec une date et une heure **au milieu** de la location.
2. Saisir une seconde amende sur le même véhicule, à une heure **proche du départ**.
3. Saisir une troisième amende sur un véhicule qui n'était pas loué ce jour-là.
4. Sur la première : **Décider de la suite** (conducteur désigné), puis **Noter le paiement**.

:::ok
la première est « Contrat trouvé », avec le client et les conducteurs ; la seconde est « À vérifier » (bouton **Rattacher le contrat**) ; la troisième est « Hors location ». Aucun bouton ne permet de refacturer l'amende au client : c'est voulu, la clause et son traitement fiscal ne sont pas validés.
:::

## P7. La rentabilité d'un véhicule

Ouvrir la fiche d'un véhicule DEMO : carte **Rentabilité · 12 mois**, **Valeur nette de gestion**, puis l'onglet **Charges et rentabilité**.

:::ok
chiffre d'affaires HT, charges, marge et rentabilité sur 12 mois ; valeur nette de gestion. Le stagiaire sait dire que ce sont des **estimations de gestion**, pas un résultat comptable.
:::

## P8. Garder ou céder (admin du siège)

Menu **Parc → Renouvellement du parc** : repérer les véhicules « Céder » et « Option à décider », puis ouvrir la fiche de décision de l'un d'eux.

:::ok
la recommandation suit les seuils de la direction (âge, kilométrage, marge sur 12 mois) ; la fiche compare « garder un an de plus » et « céder maintenant ». La fiscalité de la cession n'entre pas dans le calcul.
:::

## P9. Les prix de revente (super admin)

Sur **Renouvellement du parc**, **Saisir les prix de revente** d'un véhicule, puis rouvrir sa fiche de décision.

:::ok
la comparaison « céder maintenant » utilise le prix saisi.
:::

# Évaluer et clôturer

## L'auto-évaluation

En fin de séance, chaque stagiaire coche la liste de son profil : « Je sais faire seul » ou « À revoir ». Un « À revoir » donne lieu à une reprise de l'exercice, en séance ou pendant la recette, avant que la personne déroule le cahier de recette sur ce point.

**Agents**

| Je sais… | Je sais faire seul | À revoir |
| --- | --- | --- |
| ouvrir et clôturer la caisse, expliquer un écart | ☐ | ☐ |
| trouver un client, en créer un sans doublon | ☐ | ☐ |
| faire une réservation, avec ou sans véhicule précis | ☐ | ☐ |
| faire un départ complet sur la tablette | ☐ | ☐ |
| prolonger un contrat | ☐ | ☐ |
| faire un retour, facturer et clôturer le contrat | ☐ | ☐ |
| encaisser en plusieurs fois, par plusieurs modes | ☐ | ☐ |
| demander une retenue et restituer une caution | ☐ | ☐ |
| lire la santé du parc de mon agence | ☐ | ☐ |
| demander, remettre et réceptionner un véhicule transféré | ☐ | ☐ |
| lire un message de refus et savoir à qui m'adresser | ☐ | ☐ |

**Admin du siège**

| Je sais… | Je sais faire seul | À revoir |
| --- | --- | --- |
| choisir l'agence de travail | ☐ | ☐ |
| ajouter un véhicule et ses documents, corriger un kilométrage | ☐ | ☐ |
| planifier et terminer une intervention | ☐ | ☐ |
| suivre un sinistre jusqu'à son bilan | ☐ | ☐ |
| enregistrer et traiter une amende | ☐ | ☐ |
| saisir une dépense | ☐ | ☐ |
| établir un avoir | ☐ | ☐ |
| produire les journaux et clôturer un mois | ☐ | ☐ |
| lire les statistiques, la rentabilité et la fiche « garder ou céder » | ☐ | ☐ |

**Super admin**

| Je sais… | Je sais faire seul | À revoir |
| --- | --- | --- |
| décider une approbation depuis mon smartphone | ☐ | ☐ |
| créer, désactiver un compte, affecter un remplacement | ☐ | ☐ |
| retrouver un événement dans le journal d'audit | ☐ | ☐ |
| utiliser le carnet d'adresses en connaissant ses règles | ☐ | ☐ |
| inscrire un client sur liste noire et l'en sortir | ☐ | ☐ |
| savoir quels réglages fiscaux je ne saisis jamais sans le cabinet | ☐ | ☐ |
| rouvrir une période et lire l'état des sauvegardes | ☐ | ☐ |
| accorder ou refuser un transfert, saisir un prix de revente | ☐ | ☐ |

## La feuille de présence

| Séance | Date | Nom | Profil | Agence | Signature |
| --- | --- | --- | --- | --- | --- |
| | | | | | |
| | | | | | |
| | | | | | |
| | | | | | |
| | | | | | |
| | | | | | |

## Remarques et anomalies

| Ce que le stagiaire constate | Où le noter |
| --- | --- |
| Un comportement contraire au guide ou au résultat attendu d'un exercice | Le registre des anomalies de la recette, avec l'exercice, l'heure, le compte et le message affiché |
| Une demande d'évolution (un champ en plus, un autre ordre des étapes) | La fiche de recueil de l'atelier, pour être chiffrée avant tout développement |
| Une question de paramétrage (un prix, un délai, un seuil) | L'admin du siège ou le super admin, qui la règle dans **Paramétrage** si c'est de leur ressort |

## Après la formation

1. Rédiger le compte rendu de la formation : présents, séances tenues, auto-évaluations, reprises à faire, anomalies inscrites, décisions de l'atelier.
2. Reporter les réponses de l'atelier dans les questions ouvertes du projet, dont la liste de la check-list mécanique (à confirmer avec les agences).
3. Lever la réserve « atelier avec les agences » dans la fiche projet, et cocher le point correspondant de la liste de mise en production.
4. Chacun commence le cahier de recette avec son compte.

## Les questions fréquentes en séance

| Question | Réponse |
| --- | --- |
| « Pourquoi je ne trouve pas le client ? » | La recherche est exacte : saisissez la valeur complète. Il n'y a pas de liste de tous les clients au comptoir |
| « Comment je change le statut du véhicule ? » | On ne le change pas : il suit les réservations, les contrats, les interventions et les documents |
| « J'ai fait une erreur sur une facture validée. » | Validée mais pas émise : **Annuler sans avoir**. Émise : un avoir, établi par le siège |
| « Pourquoi le départ est refusé ? » | Lire le message : caution, état des lieux, approbation ou conducteur |
| « Pourquoi la caution n'est pas dans ma caisse ? » | Les cautions ne sont pas des encaissements : elles sont suivies à part |
| « Je peux refacturer l'amende au client ? » | Pas encore : la clause du contrat et son traitement fiscal doivent d'abord être validés |
| « La marge du véhicule, c'est le résultat ? » | Non : une estimation de gestion. La comptabilité reste tenue par l'expert-comptable |
| « Le transfert ne part pas. » | Une réservation est posée sur le trajet, ou l'assurance n'est pas valide : le message le dit |
