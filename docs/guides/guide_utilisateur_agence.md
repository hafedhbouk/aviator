# Guide de l'utilisateur d'agence

Pour : les agents des agences d'Aviator (comptoir).
Version de l'application : v1.0.0. Captures prises sur des données fictives.

Le [§18](#18-les-demandes-de-lespace-client) décrit l'espace client en ligne (lot 2). Il ne s'applique qu'après son ouverture au public.

Vous travaillez pour **votre agence**. Vous voyez ses réservations, ses contrats, sa caisse et ses véhicules. Les autres agences n'apparaissent qu'en lecture : les véhicules disponibles chez elles et le planning.

## Sommaire

1. [Se connecter](#1-se-connecter)
2. [Votre journée : la page « Aujourd'hui »](#2-votre-journée--la-page--aujourdhui-)
3. [Trouver ou créer un client](#3-trouver-ou-créer-un-client)
4. [Faire une réservation](#4-faire-une-réservation)
5. [Faire un départ](#5-faire-un-départ)
6. [Prolonger, ajouter un conducteur, déclarer un sinistre](#6-prolonger-ajouter-un-conducteur-déclarer-un-sinistre)
7. [Faire un retour et clôturer le contrat](#7-faire-un-retour-et-clôturer-le-contrat)
8. [Facturer](#8-facturer)
9. [Encaisser](#9-encaisser)
10. [Restituer une caution](#10-restituer-une-caution)
11. [Ouvrir et clôturer la caisse](#11-ouvrir-et-clôturer-la-caisse)
12. [Véhicules et maintenance](#12-véhicules-et-maintenance)
13. [Recommandations et suivi des clients](#13-recommandations-et-suivi-des-clients)
14. [Vos notifications](#14-vos-notifications)
15. [Votre menu](#15-votre-menu)
16. [Vos droits](#16-vos-droits)
17. [En cas de problème](#17-en-cas-de-problème)
18. [Les demandes de l'espace client](#18-les-demandes-de-lespace-client)

---

## 1. Se connecter

1. Ouvrez l'adresse de l'application que vous a donnée le responsable technique.
2. Saisissez votre adresse e-mail et votre mot de passe, puis cliquez sur **Connexion**.
3. Vous arrivez sur **Aujourd'hui**.

Mot de passe oublié : cliquez sur **Mot de passe oublié ?** sur la page de connexion. Vous recevez un lien par e-mail.

Pour changer votre mot de passe : cliquez sur votre avatar, en haut à droite, puis sur **Profil**. Le nouveau mot de passe ne doit contenir ni votre nom ni votre adresse e-mail.

Sur une tablette ou un smartphone, l'application peut s'installer comme une application, avec la commande **Installer** du navigateur.

## 2. Votre journée : la page « Aujourd'hui »

![Page « Aujourd'hui » d'une agence](captures/agence-aujourdhui.png)

La page résume la journée de votre agence :

- **en haut**, trois boutons : **Encaisser**, **Nouveau contrat** et **+ Nouvelle réservation** ;
- **un bandeau rouge** s'il y a un retour en retard, avec un lien vers le contrat ;
- **quatre tuiles** : les départs du jour, les retours du jour, les retards, et les véhicules disponibles dans votre agence ;
- **Départs du jour** et **Retours du jour** : une ligne par client, avec l'action à faire :
  - **Démarrer le contrat** pour un départ ;
  - **Enregistrer le retour** pour un retour ;
- **Mes demandes au super admin** : vos demandes d'approbation (remise, dérogation, retenue) et leur réponse ;
- **Cautions à restituer** ;
- **Activité de l'agence** sur le mois ;
- **Disponible ailleurs aujourd'hui** : les véhicules libres dans les autres agences, par catégorie, en lecture seule.

## 3. Trouver ou créer un client

Menu **Clients → Recherche de clients**.

1. Choisissez le critère : **Pièce d'identité**, **Permis**, **Téléphone** ou **Nom exact**.
2. Saisissez la valeur **complète**, puis cliquez sur **Rechercher**.

La recherche est **exacte**. « Ben Sal » ne trouve pas « Ben Salah ». Il n'y a pas de liste de tous les clients pour les agences : le carnet d'adresses est réservé au super admin. Chaque recherche est journalisée.

Client absent : cliquez sur **+ Nouveau client**. Si un client semble déjà exister (même pièce, même permis ou même téléphone), l'application vous le signale avant de créer un doublon.

Un client sous **vigilance** ou sur **liste noire** apparaît avec un bandeau d'alerte. Vous pouvez quand même le servir pour une vigilance. Pour une liste noire, le contrat demande l'approbation du super admin.

## 4. Faire une réservation

![Nouvelle réservation](captures/agence-nouvelle-reservation.png)

Bouton **+ Nouvelle réservation**, sur « Aujourd'hui », sur le planning ou sur la liste des réservations.

1. **Période et agences** : l'agence de départ et de retour, la catégorie, les dates de départ et de retour.
2. **Véhicule** : choisissez un véhicule libre sur la période, ou laissez **Sans véhicule précis**. Dans ce cas, le véhicule sera affecté au plus tard au départ.
3. **Client** : recherchez-le comme au §3, ou créez-le avec **Nouveau client**.
4. **Options facturables** et **Remise HT** si besoin. Au-delà du seuil fixé par le super admin, la remise lui est soumise : la réservation est enregistrée, mais le départ attend son approbation.
5. Vérifiez l'**Estimation**. Elle est calculée par l'application, avec les taxes.
6. Choisissez **Réservation confirmée** (le véhicule est bloqué) ou **Brouillon** (un devis, sans véhicule retenu), puis cliquez sur **Enregistrer la réservation**.

Sur la fiche de la réservation, vous pouvez ensuite :

- **Confirmer** un brouillon ;
- modifier les dates ;
- **Affecter un véhicule** ;
- enregistrer un **Acompte** ;
- **Annuler** la réservation, ou la marquer **Non présenté**.

Le **Planning** (menu **Opérations**) montre l'occupation de chaque véhicule. Les réservations sans véhicule y attendent une affectation, en haut de la page.

Le bandeau **Manque de véhicules** signale les réservations confirmées des 7 prochains jours pour lesquelles aucun véhicule de la catégorie n'est libre dans votre agence. Il liste les véhicules libres des autres agences sur la période, avec un lien **Demander un transfert** déjà rempli (véhicule, agence, date). Il n'envoie aucune notification.

## 5. Faire un départ

1. Sur « Aujourd'hui », cliquez sur **Démarrer le contrat** à la ligne du client. La réservation s'ouvre.
2. Cliquez sur **Créer le contrat** et choisissez le véhicule. Le devis, les options et la remise sont repris tels quels.
3. Sur le contrat :
   - vérifiez le conducteur principal ;
   - ajoutez les autres conducteurs avec **Ajouter un conducteur** (permis, date de naissance, date d'obtention du permis).
4. **Recevez la caution** : bouton **Recevoir la caution**, avec le mode de paiement et le montant.
5. Cliquez sur **État des lieux de départ** :
   - kilométrage et carburant ;
   - dommages sur le schéma du véhicule, ou **Dommage hors schéma** ;
   - photos ;
   - signature du client ;
   - puis **Valider le départ**.

Le départ est refusé, avec un message qui dit pourquoi, tant que l'un de ces points manque :

- l'état des lieux de départ n'est pas complet ;
- une remise ou une dérogation n'est pas encore approuvée par le super admin (voir « Mes demandes au super admin ») ;
- un conducteur ne remplit pas les conditions (âge, ancienneté du permis) ;
- la caution prévue n'est pas reçue.

Une fois le départ validé, le contrat passe **En cours**. Les documents à imprimer sont dans **Imprimer** : le contrat, l'état des lieux de départ et les conditions générales, en PDF.

## 6. Prolonger, ajouter un conducteur, déclarer un sinistre

Sur un contrat **En cours** :

- **Prolonger** : la nouvelle date de retour. L'application vérifie que le véhicule est libre et recalcule le prix ;
- **Ajouter un conducteur** ou **Retirer un conducteur** ;
- **Déclarer un sinistre** : le sinistre est enregistré pour votre agence. Le siège décide de la mise à l'écart du véhicule et du règlement ;
- **Téléphone du client** : le numéro s'affiche pendant la location. L'affichage est journalisé.

Un contrat clôturé ne se modifie plus. Une correction passe par un **Avenant** (menu **Plus d'actions**) ou par une facture complémentaire.

## 7. Faire un retour et clôturer le contrat

1. Sur « Aujourd'hui », cliquez sur **Enregistrer le retour**. Vous pouvez aussi ouvrir le contrat et cliquer sur **Restitution →**.
2. Faites l'**état des lieux de retour** :
   - kilométrage et carburant ;
   - dommages nouveaux, comparés au départ ;
   - photos ;
   - signature ;
   - puis **Valider le retour**.
3. L'application calcule les frais : kilomètres en plus, carburant manquant, retard, dommages. Vérifiez-les sur la page de restitution.
4. Cliquez sur **Clôturer le contrat**. Le contrat clôturé n'est plus modifiable.

Un dommage nouveau ouvre un **Dossier de dommage**. Joignez-y le constat et le devis ou la facture, puis marquez-le complet.

Sur le contrat, **Photos départ / retour** montre les photos des deux états des lieux, angle par angle :

- un bandeau compare le kilométrage, le carburant et le nombre de dommages, au départ et au retour ;
- pour chaque angle, **Côte à côte** ou **Superposées** : en mode superposé, le curseur fait glisser la photo du retour sur celle du départ ;
- **Dossier photo (PDF)** imprime toutes les photos, avec le contrat, les dates et les signatures des états des lieux. Le même dossier s'ouvre depuis le dossier de dommage.

## 8. Facturer

Menu **Finances → Factures**.

1. La facture du contrat est un **brouillon** préparé depuis le contrat.
2. Vérifiez les lignes. Une ligne libre s'ajoute avec **Ligne libre**.
3. Une ligne exonérée ou hors champ demande un **Justificatif**.
4. Cliquez sur **Valider**. Le numéro est attribué à ce moment, la TVA et le timbre sont calculés, et le client est figé. **Une facture validée ne se modifie plus.**
5. Cliquez sur **Émettre** quand vous remettez la facture au client. Le PDF est alors figé, avec son empreinte.
6. Le **PDF** se télécharge depuis la facture.

Corriger une facture :

- **validée mais jamais émise** : **Annuler sans avoir**. Le numéro est conservé, et la période peut être facturée de nouveau ;
- **émise** : par un **avoir**, que seul le siège établit. Signalez l'erreur à l'admin du siège.

Un brouillon dont vous n'avez plus besoin se supprime avec **Abandonner le brouillon**.

Menu **Finances → Impayés** : les factures de votre agence qui restent à régler, avec les relances.

## 9. Encaisser

Un encaissement se fait **depuis la facture**. Les boutons **Encaisser** sur « Aujourd'hui » et **+ Encaissement** sur la caisse du jour ouvrent la liste des factures à régler.

1. Ouvrez la facture, puis cliquez sur **Encaisser**.
2. Choisissez le mode de paiement. Pour un chèque ou un virement, saisissez la référence et la banque.
3. Saisissez le montant, puis enregistrez.

Un **acompte** avant le départ s'enregistre sur la réservation, avec le bouton **Acompte**. Il sera imputé sur la facture du contrat.

Les espèces exigent une caisse ouverte (§11). Les cautions ne sont pas des encaissements : elles sont suivies à part, hors chiffre d'affaires.

## 10. Restituer une caution

Menu **Opérations → Cautions**, ou **Cautions à restituer** sur « Aujourd'hui ».

- **Restituer la caution** : laissez le montant vide pour tout rendre. Pour rendre moins, saisissez le montant et le motif.
- **Demander une retenue** : pour des frais (dommage, carburant…). La retenue est **approuvée par le super admin**. Une fois approuvée, cliquez sur **Appliquer la retenue approuvée**.
- **Restitution dans une autre agence** : possible, en le précisant au moment de la restitution.

## 11. Ouvrir et clôturer la caisse

![Caisse du jour](captures/agence-caisse.png)

Menu **Finances → Encaissements et caisse**.

1. **Le matin** : **Ouvrir la caisse du jour**, avec le **Fond de caisse**. Il n'y a qu'une caisse par agence et par jour, après la clôture de la précédente.
2. **Pendant la journée** : les encaissements s'affichent dans **Encaissements du jour**. Les mouvements de cautions sont à part.
3. **Le soir** : **Clôturer la caisse du jour**.
   - Comptez les espèces et saisissez-les dans **Espèces comptées**.
   - S'il y a un écart avec le montant attendu, le **motif** est obligatoire.

Le **Journal de caisse** retrace toutes les opérations du jour. La flèche **‹** affiche le jour précédent.

## 12. Véhicules et maintenance

- Menu **Parc → Véhicules** : les véhicules de votre agence, **en lecture**, avec leurs documents (assurance, visite technique) et leurs échéances. Depuis la fiche, vous pouvez **Déclarer un sinistre**. Le kilométrage se relève à chaque état des lieux ; les autres modifications sont faites par le siège.
- Menu **Parc → Maintenance et sinistres** : les interventions et les sinistres de votre agence. Le siège fixe les montants, termine et annule les interventions. La fiche d'un sinistre montre ses étapes (déclaré, expertisé, indemnisé, clos) et la liste des **Pièces du dossier**, cochée au fil des étapes ; les photos du départ et du retour du contrat y sont jointes d'office.
- Menu **Parc → Santé du parc** : les véhicules de votre agence, classés par urgence (documents échus, entretien dépassé, immobilisations).
- Menu **Parc → Amendes** : les amendes des véhicules de votre agence, en lecture. Le siège les saisit et les traite. En haut de la liste, le tableau de l'année donne les chiffres de vos agences (à traiter, échéances proches, montant à la charge d'Aviator). Sur la fiche, la frise montre le véhicule autour de l'infraction : contrats, réparations et transferts des jours qui l'entourent ; ce qui appartient à une autre agence reste un bloc « occupé », sans numéro.

### Demander ou recevoir un véhicule d'une autre agence

![Fiche d'un transfert reçu](captures/agence-transfert.png)

1. Menu **Parc → Transferts entre agences**, puis **+ Demander un transfert** : votre agence, la date souhaitée, le véhicule d'une autre agence, la distance du trajet et le motif. La demande part au super admin.
2. Accordé : l'agence qui détient le véhicule clique sur **Remettre au convoyeur** : kilométrage, carburant, convoyeur (salarié d'Aviator ou prestataire), arrivée prévue, photos. Une réservation déjà posée sur le trajet empêche le départ : elle se réaffecte d'abord. Sans assurance valide, le véhicule ne part pas ; avec une visite technique échue, il part (pour aller la passer, par exemple), et la fiche du transfert le signale.
3. Pendant le trajet, le véhicule est « ⇄ Transfert » au planning. Sur la fiche du transfert, pendant le trajet :
   - **Signatures** : l'agent et le convoyeur signent au départ (agence de départ) et à l'arrivée (agence d'arrivée), au doigt sur la tablette. Un convoyeur prestataire signe sous son nom. Si quelqu'un ne peut pas ou ne veut pas signer, notez le **motif** à la place ;
   - **Dommages** : l'état du départ reprend les dommages du dernier retour du véhicule (« Déjà présent »). L'agence de départ le complète si besoin (**Noter le dommage** : zone, description, gravité). La signature de l'agent au départ, ou le motif de son absence, fige cet état. L'agence d'arrivée note ensuite les **nouveaux** dommages constatés.
4. À l'arrivée, votre agence clique sur **Réceptionner le véhicule** : kilométrage, carburant, photos. La réception est refusée tant qu'une signature n'est ni faite ni motivée. Le véhicule passe dans votre agence. Un écart de kilométrage trop grand avec la distance prévue est signalé ; un nouveau dommage est signalé au siège, qui peut déclarer un sinistre.

La fiche montre aussi les étapes du transfert (demandé, accordé, parti, réceptionné) et un schéma du trajet entre les agences, avec la distance prévue. La liste des transferts commence par le tableau du mois : nombre de transferts, en route, kilomètres, par agence (départs et arrivées).

**Dommage noté à l'arrivée d'un transfert** : il n'est pas repris par l'état des lieux de départ du contrat suivant. Reportez-le sur le schéma au prochain départ, tant qu'il n'est pas réparé.

Tant que le véhicule n'est pas parti, l'agence qui l'a demandé peut **Annuler le transfert**, avec un motif.

## 13. Recommandations et suivi des clients

- Menu **Clients → Recommandations**, ou la fiche du client : **+ Recommandation**, avec un motif de la liste.
  - « Recommandé », « Standard » ou « Vigilance » : la recommandation s'applique tout de suite, dans les 4 agences.
  - « Liste noire » : c'est une **proposition** au super admin. Pendant l'attente, le client est en vigilance ; s'il l'approuve, la liste noire s'applique.
- Menu **Clients → Suivi clients** : interactions, réclamations et rappels de suivi de vos clients.

## 14. Vos notifications

La cloche, en haut à droite, affiche vos notifications : approbations décidées, retards, échéances, entre autres. Le texte ne contient jamais de donnée personnelle : ouvrez le document pour le détail.

Dans **Profil → Mes notifications**, vous choisissez les notifications reçues et vous autorisez ce navigateur à recevoir les notifications push.

## 15. Votre menu

<!-- menu:debut -->
- Pilotage : Aujourd’hui, Statistiques
- Opérations : Planning, Réservations, Contrats et états des lieux, Cautions
- Finances : Factures, Encaissements et caisse, Impayés
- Parc : Véhicules, Santé du parc, Transferts entre agences, Maintenance et sinistres, Amendes
- Clients : Recherche de clients, Recommandations, Suivi clients
<!-- menu:fin -->

**Statistiques** : l'activité de votre agence seulement.

## 16. Vos droits

Les droits ci-dessous sont ceux du profil « Utilisateur d'agence », tels qu'ils sont réglés dans l'application. Ils sont vérifiés par un test automatique à chaque version. En dehors de ces droits, vous agissez sur **votre agence** seulement.

<!-- droits:debut -->
| Droit | Vous |
| --- | --- |
| Gérer les utilisateurs et leurs droits | Non |
| Consulter le journal d'audit | Non |
| Agir sur toutes les agences | Non |
| Consulter le carnet d'adresses (coordonnées en liste) | Non |
| Exporter un fichier clients complet | Non |
| Exporter des listes métier avec les noms des clients | Non |
| Voir les noms des clients dans les listes métier | Oui |
| Envoyer des notifications groupées aux clients | Non |
| Produire les exports pour l'expert-comptable | Non |
| Modifier le paramétrage (société, agences, catégories, tarifs, options, fournisseurs) | Non |
| Modifier les paramètres fiscaux et les mentions des factures | Non |
| Modifier les réglages (réservation, tarification, facturation, approbations, notifications, sécurité) | Non |
| Gérer le parc : véhicules, documents, kilométrage, financements | Non |
| Approuver ou refuser les demandes (remises, dérogations) | Non |
| Gérer la maintenance de toutes les agences : montants, fin et annulation des interventions, sinistres | Non |
| Saisir et annuler les dépenses des véhicules | Non |
| Rouvrir une période d’export clôturée (motif obligatoire) | Non |
| Consulter toutes les statistiques (rentabilité, charges, clients, 4 agences) | Non |
| Consulter l’activité de son agence (statistiques) | Oui |
| Exporter les statistiques en agrégats, sans colonne client | Non |
| Exporter le classement nominatif des meilleurs clients (journalisé) | Non |
| Reprendre les données de l’ancien système (véhicules, financements, contrats en cours, cautions, impayés) | Non |
<!-- droits:fin -->

## 17. En cas de problème

- **Un bouton manque** : votre profil n'a pas ce droit (§16), ou le document n'est pas dans le bon état (par exemple, une facture validée ne se modifie plus).
- **« Page introuvable » sur une fiche** : elle appartient à une autre agence, ou vous n'y avez pas accès. L'essai est journalisé.
- **Un départ refusé** : lisez le message. Il dit ce qui manque (§5).
- **Autre problème** : notez l'heure, l'écran et le message affiché, puis prévenez l'admin du siège. N'envoyez jamais de copie d'écran contenant des données de clients hors de l'entreprise.

## 18. Les demandes de l'espace client

Vos clients peuvent réserver et vous écrire en ligne. Leurs demandes arrivent sur **Aujourd'hui**, dans des cartes qui n'apparaissent que s'il y a quelque chose à traiter, et dans vos notifications.

| Carte d'« Aujourd'hui » | Ce que vous faites |
| --- | --- |
| **Demandes de réservation en ligne** | Ouvrez la réservation, puis **Confirmer la demande** ou **Refuser la demande**. L'échéance est affichée : sans réponse, la demande expire et le véhicule est libéré |
| **Modifications et annulations demandées en ligne** | Ouvrez la réservation, puis **Accepter la modification demandée** ou **Accepter l'annulation demandée**, ou **Refuser la demande** |
| **Prolongations demandées en ligne** | Ouvrez le contrat, puis **Accepter la prolongation demandée** ou **Refuser la prolongation demandée** |
| **Rattachements de comptes en ligne** | Vérifiez l'identité du client, au comptoir ou par téléphone, puis **Valider** ou **Refuser** |
| **Pièces envoyées en ligne** | Comparez la photo à l'original, puis **Vérifiée** ou **Refuser** |

À savoir :

- **Première réservation en ligne** : la fiche du client est créée « à compléter ». Complétez-la (pièce d'identité ou permis) avant de confirmer : la confirmation est refusée tant qu'elle ne l'est pas.
- **Prix** : le client paie le prix du devis qu'il a accepté, même si les tarifs ont changé depuis. Une modification ou une prolongation est recalculée au moment où vous l'acceptez.
- **Motif d'un refus** : il est obligatoire. Le client ne le lit pas, **sauf pour une pièce refusée** : écrivez alors un motif utile, par exemple « photo floue ».
- **Retenue sur caution** : le client lit en ligne le montant, le motif et le justificatif. Rédigez le motif en conséquence.
- **Rattachement** : validez seulement si vous êtes sûr de l'identité. Le client verra ensuite ses locations, ses factures et ses cautions.
- **Départ bloqué** : tant qu'une pièce envoyée en ligne attend la vérification, le départ est refusé.
- **Messages et réclamations** : menu **Clients → Suivi clients**, carte **Messages en ligne**. **Répondre** envoie votre réponse au client ; **Clore la demande** la termine. Votre nom n'est pas affiché au client : il lit « Agence de » suivi de votre ville.
- **Messages du site public** : menu **Clients → Suivi clients**, carte **Messages du site public**, si le formulaire est ouvert. Répondez au visiteur par téléphone ou depuis votre messagerie, car l'application n'envoie pas d'e-mail, puis cliquez sur **Marquer traité**. Aucune fiche client n'est créée.
- **Client sous vigilance ou sur liste noire** : il ne peut pas réserver en ligne. Son écran lui dit seulement d'appeler l'agence. Ne lui donnez pas la raison ; suivez le §3.
- **Retrouver ces réservations** : dans la liste des réservations, filtre **Canal**, valeur **En ligne**.
