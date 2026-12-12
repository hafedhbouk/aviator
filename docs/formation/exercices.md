# Cahier d'exercices — formation du lot 1

Pour : les 6 utilisateurs d'Aviator pendant la formation, sur la recette. Le déroulé des séances est dans le [plan de formation](plan_de_formation.md).

Chaque exercice donne l'objectif, les étapes, le **résultat attendu** et la section du guide qui l'explique. Quand l'application refuse, c'est souvent le résultat attendu : lisez le message, il dit pourquoi.

**Avant de commencer** :

- Travaillez avec **votre** compte.
- Utilisez seulement les données de formation : les véhicules `DEMO-…`, les clients « DEMO » et les clients « FORMATION » que vous créez. Aucune vraie personne, aucun vrai numéro.
- Un résultat différent du résultat attendu : notez l'exercice, l'heure et le message, et prévenez l'animateur.

Dans ce cahier, `<ag>` désigne le code de votre agence, et `<n>` votre numéro de stagiaire.

## Sommaire

1. [Agents : le comptoir](#1-agents--le-comptoir)
2. [Admin du siège](#2-admin-du-siège)
3. [Super admin](#3-super-admin)

---

## 1. Agents : le comptoir

Guide : [Guide de l'utilisateur d'agence](../guides/guide_utilisateur_agence.md).

Deux locations servent de fil rouge :

- **location 1** : rendue en avance, pendant la séance ; elle est facturée et clôturée le jour même ;
- **location 2** : rendue en retard le lendemain matin (exercices en autonomie).

### Auto-évaluation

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
| lire un message de refus et savoir à qui m'adresser | ☐ | ☐ |

### A1. Ouvrir la caisse

Guide : [§11](../guides/guide_utilisateur_agence.md#11-ouvrir-et-clôturer-la-caisse).

1. Menu **Finances → Encaissements et caisse**, puis **Ouvrir la caisse du jour**, avec un fond de caisse de 200,000 DT.
2. Essayez de l'ouvrir une seconde fois.

**Attendu** : la caisse est ouverte, avec son fond ; une seconde ouverture le même jour est impossible.

### A2. Rechercher un client

Guide : [§3](../guides/guide_utilisateur_agence.md#3-trouver-ou-créer-un-client).

1. Menu **Clients → Recherche de clients**, critère **Nom exact** : saisissez une partie seulement du nom d'un client DEMO de votre agence (par exemple « Client 1 »).
2. Recommencez avec le nom complet, tel qu'il est écrit dans la liste des réservations.

**Attendu** : la recherche partielle ne trouve rien ; le nom complet trouve le client. Aucune liste de tous les clients n'existe au comptoir.

### A3. Créer un client, puis un doublon

1. **+ Nouveau client** : « FORMATION `<ag>` `<n>` », pièce CIN `FORM-<ag>-<n>`, permis `FORM-<ag>-<n>-P`, téléphone `00 000 0<n>`.
2. Recommencez avec la même pièce d'identité.
3. Créez un second client, « FORMATION `<ag>` `<n>` bis », avec d'autres numéros.

**Attendu** : le premier client est créé. La seconde saisie vous renvoie au client existant au lieu de créer un doublon.

### A4. Réserver avec une remise (location 1)

Guide : [§4](../guides/guide_utilisateur_agence.md#4-faire-une-réservation).

1. **+ Nouvelle réservation** : votre agence, départ **dans une heure**, retour **demain à 18:00**, un véhicule `DEMO-<ag>-…` libre, le client « FORMATION `<ag>` `<n>` ».
2. Ajoutez une option et une **Remise HT** de 10,000 DT, avec son motif : il est obligatoire, car toute remise est soumise au super admin.
3. Lisez l'**Estimation**, puis enregistrez une **Réservation confirmée**.

**Attendu** : la réservation reçoit son numéro. La remise part en approbation au super admin : elle apparaît dans « Mes demandes au super admin » sur « Aujourd'hui ».

### A5. Réserver sans véhicule précis (location 2)

1. Nouvelle réservation pour « FORMATION `<ag>` `<n>` bis » : départ dans une heure, retour **demain à 09:00**, **Sans véhicule précis**, sans remise. Enregistrez une **Réservation confirmée**.
2. Ouvrez le **Planning** (menu **Opérations**).
3. Créez une troisième réservation, au nom d'un client DEMO, sur **le véhicule de la location 1**, du surlendemain au jour suivant.

**Attendu** : la location 2 attend un véhicule, en haut du planning. Les réservations des autres agences apparaissent en « Occupé », sans nom de client.

### A6. Un départ refusé

Guide : [§5](../guides/guide_utilisateur_agence.md#5-faire-un-départ).

1. Sur « Aujourd'hui », **Démarrer le contrat** pour la location 1, puis **Créer le contrat**.
2. Sans recevoir la caution, essayez de valider le départ.

**Attendu** : le départ est refusé ; le message dit ce qui manque (caution, état des lieux, ou remise pas encore approuvée).

Pendant ce temps, le super admin approuve la remise (exercice D2). Vous recevez la réponse dans la cloche.

### A7. Faire un départ complet (locations 1 et 2)

1. Location 1 : vérifiez le conducteur principal, puis ajoutez un second conducteur (date de naissance, date d'obtention du permis).
2. **Recevoir la caution** : espèces, montant prévu.
3. **État des lieux de départ** sur la tablette : kilométrage, carburant, un dommage sur le schéma, une photo, la signature. Puis **Valider le départ**.
4. **Imprimer** : ouvrez le PDF du contrat et celui de l'état des lieux.
5. Location 2 : **Affecter un véhicule**, puis faites le départ de la même façon.

**Attendu** : les deux contrats passent **En cours**. Les véhicules passent « Loué », sans aucune saisie de statut.

### A8. Prolonger (location 2)

Guide : [§6](../guides/guide_utilisateur_agence.md#6-prolonger-ajouter-un-conducteur-déclarer-un-sinistre).

1. Sur le contrat de la location 2, **Prolonger** jusqu'à demain 10:00. Notez le nouveau prix, puis annulez sans enregistrer.
2. Sur le contrat de la location 1, **Prolonger** jusqu'au jour de la réservation créée en A5, étape 3.

**Attendu** : la première prolongation est possible, avec un prix recalculé. La seconde est refusée, car le véhicule est réservé : le message le dit.

### A9. Un client sur liste noire

Guide : [§3](../guides/guide_utilisateur_agence.md#3-trouver-ou-créer-un-client).

1. Recherchez « Client liste noire DEMO » par son nom exact, puis faites une **Réservation confirmée** à son nom.
2. Enregistrez-la plutôt en **Brouillon**, avec une demande de dérogation motivée.

**Attendu** : la réservation confirmée est refusée (« … sans dérogation du super admin… »), sans que le motif de l'inscription s'affiche. Le brouillon est accepté, et la dérogation part au super admin.

### A10. Retour, facture, encaissement en deux fois (location 1)

Guides : [§7](../guides/guide_utilisateur_agence.md#7-faire-un-retour-et-clôturer-le-contrat), [§8](../guides/guide_utilisateur_agence.md#8-facturer) et [§9](../guides/guide_utilisateur_agence.md#9-encaisser).

1. **Enregistrer le retour** de la location 1 (retour anticipé) : état des lieux de retour, avec un kilométrage supérieur au départ, puis **Valider le retour**. Lisez les frais calculés.
2. Sur le contrat, établissez la facture : un **brouillon**. Ajoutez une **Ligne libre**, puis supprimez-la.
3. **Valider** la facture. Essayez ensuite d'en modifier une ligne.
4. **Encaisser** une partie en **espèces**, puis le reste par **chèque** (référence et banque).
5. Essayez d'encaisser 0,001 DT de plus.
6. **Émettre** la facture, puis ouvrez son PDF.
7. **Clôturer le contrat**.

**Attendu** :

- à la validation, la facture reçoit son numéro, avec la TVA et le timbre ;
- une fois validée, elle ne se modifie plus ;
- elle passe « Partiellement payée », puis « Payée » ;
- le millime de trop est refusé ;
- le contrat clôturé n'est plus modifiable.

### A11. Accès refusés

Guide : [§17](../guides/guide_utilisateur_agence.md#17-en-cas-de-problème).

1. L'animateur vous donne l'adresse d'un contrat d'une **autre agence**. Ouvrez-la.
2. Ouvrez l'adresse `/admin/users` (gestion des utilisateurs).
3. Cherchez dans le menu un carnet d'adresses ou un export de clients.

**Attendu** : « Page introuvable » ou accès interdit, sans aucune donnée affichée ; l'essai est journalisé. Le menu ne propose ni carnet d'adresses ni export de clients.

### A12. Clôturer la caisse avec un écart

1. Sur **Encaissements et caisse**, lisez les **Encaissements du jour**. La caution reçue en espèces n'y figure pas : elle est suivie à part.
2. **Clôturer la caisse du jour** : saisissez des **Espèces comptées** inférieures de 5,000 DT au montant attendu, sans motif, puis avec un motif.

**Attendu** : la clôture sans motif est refusée ; avec un motif, elle est acceptée. Le **Journal de caisse** retrace la journée.

### A13. Retour en retard (location 2, le lendemain, en autonomie)

1. Le lendemain, **après 10:00**, ouvrez la caisse, puis enregistrez le retour de la location 2 (retour prévu à 09:00).
2. Lisez les frais de retard sur la page de restitution.

**Attendu** : un bandeau rouge signalait le retard sur « Aujourd'hui ». Les frais de retard sont calculés selon le réglage de l'agence et affichés **avant** la clôture.

### A14. Facture et encaissement (location 2)

1. Établissez, validez et émettez la facture de la location 2. Encaissez-la par **virement**.
2. Clôturez le contrat.

**Attendu** : la facture comprend les frais de retard ; le contrat est clôturé.

### A15. Retenue et restitution de la caution (location 2)

Guide : [§10](../guides/guide_utilisateur_agence.md#10-restituer-une-caution).

1. **Opérations → Cautions** : **Demander une retenue** de 20,000 DT sur la caution de la location 2, avec un motif.
2. Une fois la retenue approuvée par le super admin : **Appliquer la retenue approuvée**, puis **Restituer la caution** (montant vide : tout le reste).
3. Essayez de la restituer une seconde fois.

**Attendu** : le reste est restitué avec un reçu ; la seconde restitution est refusée.

---

## 2. Admin du siège

Guide : [Guide de l'admin du siège](../guides/guide_admin_siege.md).

### Auto-évaluation

| Je sais… | Je sais faire seul | À revoir |
| --- | --- | --- |
| choisir l'agence de travail | ☐ | ☐ |
| ajouter un véhicule et ses documents, corriger un kilométrage | ☐ | ☐ |
| planifier et terminer une intervention, déclarer un sinistre | ☐ | ☐ |
| saisir une dépense | ☐ | ☐ |
| établir un avoir | ☐ | ☐ |
| produire les journaux et clôturer un mois | ☐ | ☐ |
| lire les statistiques et les exporter | ☐ | ☐ |

### S1. Choisir l'agence de travail

Guide : [§2](../guides/guide_admin_siege.md#2-choisir-lagence-de-travail).

Passez de **Toutes agences** à une agence, puis revenez.

**Attendu** : les listes et le tableau de bord se limitent à l'agence choisie, puis couvrent de nouveau les 4 agences.

### S2. Un véhicule et ses documents

Guide : [§4](../guides/guide_admin_siege.md#4-gérer-le-parc).

1. **Parc → Véhicules** : ajoutez un véhicule `FORM-<n>` à une agence, avec son assurance et sa visite technique valides.
2. **Relever le kilométrage**, puis essayez de saisir un kilométrage plus bas ; passez par **Corriger le kilométrage**, avec un motif.
3. Remplacez l'assurance par une assurance échue hier.

**Attendu** :

- le relevé plus bas est refusé ; la correction est acceptée avec son motif ;
- avec l'assurance échue, le véhicule passe **Indisponible**, sans aucune saisie de statut ;
- il ne peut plus être affecté à une réservation.

### S3. Maintenance et sinistre

Guide : [§6](../guides/guide_admin_siege.md#6-maintenance-et-sinistres).

1. **+ Nouvelle intervention** sur un véhicule DEMO qui a une réservation dans les jours à venir, sur une période qui la chevauche.
2. Terminez une autre intervention avec **Montant et justificatif**.
3. Déclarez un sinistre sur un véhicule DEMO, puis suivez-le.

**Attendu** : la réservation touchée est signalée, avec une réaffectation proposée ; le montant devient la dépense de l'intervention.

### S4. Une dépense

Guide : [§7](../guides/guide_admin_siege.md#7-dépenses-et-fournisseurs).

**+ Dépense** sur un véhicule DEMO : nature, fournisseur, montant, justificatif. Puis **Exporter le rapport**.

**Attendu** : la dépense apparaît dans le coût total du véhicule ; le rapport s'ouvre dans Excel.

### S5. Un avoir partiel

Guide : [§8](../guides/guide_admin_siege.md#8-établir-un-avoir).

1. Ouvrez une facture **émise** par un agent (exercice A10).
2. **Créer un avoir** d'un montant supérieur au reste de la facture.
3. Recommencez avec une partie d'une ligne, puis **Valider l'avoir** et **Émettre**.
4. Établissez un second avoir partiel sur une autre facture émise.

**Attendu** : l'avoir supérieur au reste est refusé. Les deux avoirs ont des numéros consécutifs dans la série des avoirs, et le compteur des factures ne bouge pas.

### S6. Les journaux du mois

Guide : [§9](../guides/guide_admin_siege.md#9-produire-les-exports-et-clôturer-le-mois).

1. **Finances → Exports comptables**, **mois précédent** : essayez de cocher **Vérifié** un contrôle qui le demande.
2. Produisez les cinq journaux, en **Consolidé (4 agences)**, en Excel, puis cochez **Vérifié** les contrôles qui le demandent.
3. Sur le **mois en cours**, produisez le journal des ventes et comparez-le aux factures de la formation.

**Attendu** : un contrôle ne se coche qu'une fois les journaux du mois produits. Chaque fichier est conservé dans l'historique avec son empreinte. Les totaux du mois en cours égalent ceux des factures et avoirs de la formation.

### S7. Clôturer un mois

1. Essayez de clôturer le **mois en cours**.
2. Clôturez le **mois précédent**.
3. Essayez de saisir une dépense datée du mois précédent.

**Attendu** : le mois en cours ne se clôture pas, car il n'est pas terminé. Le mois précédent se clôture ; la dépense datée de ce mois est refusée. Le super admin rouvrira ce mois (exercice D8).

### S8. Statistiques

Guide : [§10](../guides/guide_admin_siege.md#10-statistiques).

Parcourez les onglets de **Statistiques**, puis exportez-en un.

**Attendu** : les quatre agences apparaissent. L'export est un agrégat, sans colonne client.

---

## 3. Super admin

Guide : [Guide du super admin](../guides/guide_super_admin.md).

### Auto-évaluation

| Je sais… | Je sais faire seul | À revoir |
| --- | --- | --- |
| décider une approbation depuis mon smartphone | ☐ | ☐ |
| créer, désactiver un compte, affecter un remplacement | ☐ | ☐ |
| retrouver un événement dans le journal d'audit | ☐ | ☐ |
| utiliser le carnet d'adresses en connaissant ses règles | ☐ | ☐ |
| inscrire un client sur liste noire et l'en sortir | ☐ | ☐ |
| savoir quels réglages fiscaux je ne saisis jamais sans le cabinet | ☐ | ☐ |
| rouvrir une période et lire l'état des sauvegardes | ☐ | ☐ |

### D1. Smartphone et notifications

Guide : [§1](../guides/guide_super_admin.md#1-se-connecter-avec-la-double-authentification).

Installez l'application sur votre smartphone, puis **Profil → Mes notifications** : **Envoyer une notification d'essai**.

**Attendu** : la notification arrive sur le smartphone, sans donnée personnelle dans son texte.

### D2. Décider les approbations

Guide : [§2](../guides/guide_super_admin.md#2-décider-les-approbations).

Pendant la séance des agents :

1. **Approuvez** les remises de l'exercice A4.
2. **Refusez** une dérogation de liste noire (A9), d'abord sans motif, puis avec un motif.
3. **Approuvez** les retenues sur caution (A15), le lendemain.

**Attendu** : le refus sans motif est impossible. L'agent voit chaque réponse dans « Mes demandes au super admin » et reçoit une notification.

### D3. Utilisateurs et remplacement

Guide : [§3](../guides/guide_super_admin.md#3-gérer-les-utilisateurs).

1. **+ Nouvel utilisateur** : un compte de test, « Formation remplaçant », profil utilisateur d'agence.
2. **Affecter en remplacement** un agent dans une autre agence, pour aujourd'hui seulement ; il vérifie l'accès, puis **Mettre fin**.
3. **Désactiver** le compte de test.

**Attendu** : l'agent voit l'autre agence pendant le remplacement, puis plus du tout. Le compte désactivé ne peut plus se connecter, mais son historique reste.

### D4. Journal d'audit

Guide : [§4](../guides/guide_super_admin.md#4-le-journal-daudit).

Retrouvez, pour la journée de formation :

- la validation d'une facture ;
- une recherche de client ;
- l'accès refusé de l'exercice A11.

**Attendu** : chaque événement est présent, avec l'utilisateur, l'heure et le détail avant et après. Le journal est en lecture seule.

### D5. Carnet d'adresses

Guide : [§5](../guides/guide_super_admin.md#5-carnet-dadresses-et-exports-de-clients).

Ouvrez le carnet d'adresses, filtrez sur « FORMATION », puis exportez-le. Retrouvez ensuite l'export dans le journal d'audit.

**Attendu** : la consultation et l'export sont journalisés. Le fichier ne sort pas de l'entreprise, et jamais de Tunisie : supprimez-le après l'exercice.

### D6. Liste noire

Guide : [§6](../guides/guide_super_admin.md#6-liste-noire).

Inscrivez un client « FORMATION » sur liste noire, puis sortez-l'en par une nouvelle recommandation.

**Attendu** : l'inscription s'applique tout de suite dans les 4 agences ; seul le super admin la lève.

### D7. Réglages et paramètres fiscaux

Guide : [§7](../guides/guide_super_admin.md#7-paramètres-fiscaux-et-réglages).

1. Ouvrez les **règles d'approbation** et lisez le seuil de remise. Ne le modifiez pas pendant la formation.
2. Ouvrez le **Rapport de configuration fiscale**.
3. Ouvrez **Numérotation des factures** et lisez l'aperçu du prochain numéro.

**Attendu** : vous savez où se trouve chaque réglage. Les taxes, le timbre, les mentions et la numérotation ne changent **jamais** sans une règle validée par écrit par l'expert-comptable ; le format avec l'année reste grisé.

### D8. Rouvrir une période, lire les sauvegardes

Guides : [§8](../guides/guide_super_admin.md#8-rouvrir-une-période-exportée) et [§10](../guides/guide_super_admin.md#10-import-reprise-des-données-et-sauvegardes).

1. **Exports comptables** : rouvrez le mois clôturé par l'admin du siège (exercice S7), d'abord sans motif, puis avec un motif.
2. **Administration → Import et sauvegarde** : lisez la date de la dernière sauvegarde réussie.

**Attendu** : la réouverture sans motif est impossible ; avec un motif, elle est journalisée. En situation réelle, prévenez l'expert-comptable : les journaux du mois seront produits de nouveau. La dernière sauvegarde date de moins de 26 heures.
