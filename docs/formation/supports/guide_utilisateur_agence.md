# Avant de commencer

## À qui s'adresse ce guide

Ce guide est destiné aux **agents des agences** d'Aviator : Djerba, Sfax, Sousse et Tunis. Il décrit, pas à pas, toutes les tâches du comptoir : accueillir un client, réserver, remettre un véhicule, le récupérer, facturer, encaisser, rendre la caution et tenir la caisse.

Vous travaillez pour **votre agence**. Vous voyez ses réservations, ses contrats, sa caisse et ses véhicules. Les autres agences n'apparaissent qu'en lecture : leurs véhicules disponibles et le planning, sans le nom de leurs clients.

:::info
- Les captures de ce guide sont prises sur des **données fictives**, dans une base d'essai. Les noms, plaques et montants ne correspondent à aucune personne ni à aucun véhicule réels.
- Les libellés en **gras** sont ceux que vous lisez à l'écran : boutons, menus, champs.
:::

## Les règles qui valent pour tous

1. **Votre compte est personnel.** Ne le prêtez pas et ne travaillez pas sur le compte d'un collègue : chaque action est enregistrée à votre nom.
2. **L'application calcule, vous vérifiez.** Prix, taxes, frais de retour, disponibilité : tout est calculé par l'application. Vous ne saisissez jamais un statut de véhicule à la main.
3. **Un refus n'est pas une panne.** Quand l'application refuse une action, elle affiche un message qui dit pourquoi. Lisez-le : il indique ce qui manque.
4. **Les données des clients restent dans l'entreprise.** N'envoyez jamais de copie d'écran contenant un nom, un numéro de pièce ou un téléphone hors d'Aviator.

## Les mots à connaître

| Mot | Ce qu'il veut dire |
| --- | --- |
| Réservation | L'engagement de louer un véhicule (ou une catégorie) sur une période. Elle devient un contrat au départ |
| Contrat | La location en cours : il naît au départ du véhicule et se clôture après le retour |
| État des lieux | Le relevé du véhicule au départ et au retour : kilométrage, carburant, dommages, photos, signature |
| Caution | La somme reçue en garantie. Elle n'est pas un encaissement : elle est suivie à part, hors chiffre d'affaires |
| Facture validée | Une facture numérotée, avec sa TVA et son timbre. Elle ne se modifie plus |
| Facture émise | Une facture remise au client. Son PDF est figé |
| Avoir | Le document qui corrige une facture émise. Il est établi par le siège |
| Approbation | Une demande soumise au super admin : remise, dérogation, retenue sur caution, transfert |

## Les statuts que vous rencontrerez

Chaque statut s'affiche avec un symbole et un libellé, toujours ensemble.

| Document | Statuts |
| --- | --- |
| Véhicule | Disponible · Réservé · Loué · En maintenance · Indisponible · Sorti du parc |
| Réservation | Brouillon · En attente · Confirmée · Convertie en contrat · Annulée · Expirée · Non présenté |
| Contrat | Brouillon · En cours · Restitué · Clôturé · Annulé |
| Facture | Brouillon · Validée · Émise · Avoir total · Annulée |
| Transfert | Demandé · Accordé · En transfert · Reçu · Refusé · Annulé |
| Amende | À traiter · Conducteur désigné · À la charge d'Aviator · Contestée · Payée par Aviator · Annulée |

Le statut d'un véhicule change **tout seul** : il suit les réservations, les contrats, les interventions et les documents (assurance, visite technique).

# Se connecter et se repérer

## Se connecter

1. Ouvrez l'adresse de l'application que vous a donnée le responsable technique.
2. Saisissez votre adresse e-mail et votre mot de passe, puis cliquez sur **Connexion**.
3. Vous arrivez sur la page **Aujourd'hui**.

**Mot de passe oublié** : cliquez sur **Mot de passe oublié ?** sur la page de connexion. Vous recevez un lien par e-mail.

**Changer de mot de passe** : cliquez sur votre avatar, en haut à droite, puis sur **Profil**. Le nouveau mot de passe ne doit contenir ni votre nom ni votre adresse e-mail.

:::tip
Sur la tablette de l'agence, installez l'application avec la commande **Installer** du navigateur : elle s'ouvre alors comme une application, en plein écran. C'est sur la tablette que se font les états des lieux et la signature du client.
:::

![Profil : mot de passe, double authentification et choix des notifications](captures/ag-25-profil.png)

## L'écran

- **À gauche**, le menu, rangé en cinq groupes : Pilotage, Opérations, Finances, Parc, Clients.
- **En haut**, le nom de votre agence, le bouton **+ Nouvelle réservation**, la cloche des notifications et votre avatar.
- **Au centre**, la page ouverte. Le fil d'Ariane, au-dessus du titre, indique où vous êtes et permet de remonter.

Votre menu :

| Groupe | Entrées |
| --- | --- |
| Pilotage | Aujourd'hui, Statistiques |
| Opérations | Planning, Réservations, Contrats et états des lieux, Cautions |
| Finances | Factures, Encaissements et caisse, Impayés |
| Parc | Véhicules, Santé du parc, Transferts entre agences, Maintenance et sinistres, Amendes |
| Clients | Recherche de clients, Recommandations, Suivi clients |

Une entrée absente de votre menu n'est pas autorisée pour votre profil. L'adresse d'une telle page, tapée à la main, répond « Page introuvable » ou « Accès non autorisé », et l'essai est journalisé.

# Votre journée : la page « Aujourd'hui »

![La page « Aujourd'hui » d'une agence](captures/ag-01-aujourdhui.png)

La page résume la journée de votre agence. Commencez votre journée ici, et revenez-y entre deux clients.

- **En haut**, trois boutons : **Encaisser**, **Nouveau contrat** et **+ Nouvelle réservation**.
- **Un bandeau rouge** s'il y a un retour en retard, avec un lien vers le contrat.
- **Quatre tuiles** : les départs du jour, les retours du jour, les retards, et les véhicules disponibles dans votre agence.
- **Départs du jour** et **Retours du jour** : une ligne par client, avec l'action à faire :
  - **Démarrer le contrat** pour un départ ;
  - **Enregistrer le retour** pour un retour.
- **Mes demandes au super admin** : vos demandes d'approbation (remise, dérogation, retenue, transfert) et leur réponse : « En attente », « Approuvée » ou « Refusée ».
- **Cautions à restituer** : les cautions des véhicules rentrés.
- **Activité de l'agence** sur le mois : chiffre d'affaires HT, nombre de contrats, taux d'utilisation, impayés.
- **Disponible ailleurs aujourd'hui** : les véhicules libres dans les autres agences, par catégorie, en lecture seule.

:::info
Quand l'espace client en ligne sera ouvert (lot 2), des cartes supplémentaires apparaîtront ici pour les demandes des clients (chapitre 16). Elles ne s'affichent que s'il y a quelque chose à traiter.
:::

## Une journée type

| Moment | À faire | Chapitre |
| --- | --- | --- |
| À l'ouverture | Ouvrir la caisse du jour, avec le fond de caisse | 12 |
| | Lire le bandeau des retards et « Mes demandes au super admin » | 3 |
| Pendant la journée | Préparer les départs du jour : véhicule affecté, caution, état des lieux | 6 |
| | Enregistrer les retours, facturer, encaisser, restituer les cautions | 8 à 11 |
| | Prendre les nouvelles réservations | 5 |
| À la fermeture | Compter les espèces et clôturer la caisse | 12 |

# Trouver ou créer un client

![Recherche de clients](captures/ag-02-recherche.png)

Menu **Clients → Recherche de clients**.

1. Choisissez le critère : **Pièce d'identité**, **Permis**, **Téléphone** ou **Nom exact**.
2. Saisissez la valeur **complète**, puis cliquez sur **Rechercher**.
3. Cliquez sur le client trouvé pour ouvrir sa fiche.

:::warn
La recherche est **exacte**. « Ben Sal » ne trouve pas « Ben Salah ». Il n'y a pas de liste de tous les clients pour les agences : le carnet d'adresses est réservé au super admin. Chaque recherche est journalisée.
:::

## Créer un client

Le client n'existe pas ? Cliquez sur **+ Nouveau client** et remplissez sa fiche : identité, pièce d'identité, permis de conduire (numéro, date d'obtention), date de naissance, téléphone.

Si un client semble déjà exister (même pièce, même permis ou même téléphone), l'application vous le signale avant de créer un doublon, et vous renvoie vers la fiche existante.

## Un client à surveiller

Un client sous **vigilance** ou sur **liste noire** apparaît avec un bandeau d'alerte.

- **Vigilance** : vous pouvez le servir, avec prudence.
- **Liste noire** : la réservation confirmée est refusée. Le contrat demande une **dérogation** du super admin : enregistrez la réservation en **Brouillon**, avec une demande de dérogation motivée.

:::stop
Une réservation confirmée au nom d'un client sur liste noire est refusée sans dérogation du super admin. Le motif de l'inscription ne s'affiche pas au comptoir : ne le cherchez pas, et ne donnez jamais de raison au client.
:::

# Faire une réservation

![Nouvelle réservation](captures/ag-03-nouvelle-reservation.png)

Bouton **+ Nouvelle réservation** : en haut de chaque page, sur « Aujourd'hui », sur le planning ou sur la liste des réservations.

1. **Période et agences** : l'agence de départ et de retour, la catégorie, les dates et heures de départ et de retour.
2. **Véhicule** : choisissez un véhicule libre sur la période, ou laissez **Sans véhicule précis**. Dans ce cas, le véhicule sera affecté au plus tard au départ.
3. **Client** : recherchez-le comme au chapitre 4, ou créez-le avec **Nouveau client**.
4. **Options facturables** (siège enfant, GPS, conducteur supplémentaire…) et **Remise HT** si besoin, avec son motif.
5. Vérifiez l'**Estimation**, à droite. Elle est calculée par l'application, avec les taxes.
6. Choisissez **Réservation confirmée** (le véhicule est bloqué) ou **Brouillon** (un devis, sans véhicule retenu), puis cliquez sur **Enregistrer la réservation**.

:::info
**La remise.** Au-delà du seuil fixé par le super admin, la remise lui est soumise. La réservation est enregistrée, mais le départ attend son approbation. Suivez la réponse dans « Mes demandes au super admin », sur « Aujourd'hui ».
:::

## Après l'enregistrement

![Fiche d'une réservation](captures/ag-05-reservation.png)

Sur la fiche de la réservation, vous pouvez :

- **Confirmer** un brouillon ;
- modifier les dates ;
- **Affecter un véhicule** ;
- enregistrer un **Acompte** ;
- **Annuler** la réservation, ou la marquer **Non présenté**.

La liste **Opérations → Réservations** rassemble toutes les réservations de votre agence. Les pastilles, en haut, filtrent par statut.

![Liste des réservations, avec les pastilles de statut](captures/ag-04-reservations.png)

## Le planning

![Planning : réservations à affecter en haut, calendrier des véhicules en dessous](captures/ag-06-planning.png)

Menu **Opérations → Planning**. Il montre l'occupation de chaque véhicule, jour par jour : réservations, contrats, interventions, transferts, délai de préparation compris.

- **En haut**, les réservations **sans véhicule** attendent une affectation : bouton **Affecter un véhicule**.
- Les pastilles filtrent par agence ; la liste **Catégorie** filtre par catégorie.
- Les réservations des autres agences apparaissent en « Occupé », sans nom de client.

# Faire un départ

Le départ transforme la réservation en contrat. Il se fait en quatre temps : le contrat, les conducteurs, la caution, l'état des lieux.

1. Sur « Aujourd'hui », cliquez sur **Démarrer le contrat** à la ligne du client. La réservation s'ouvre.
2. Cliquez sur **Créer le contrat** et choisissez le véhicule. Le devis, les options et la remise sont repris tels quels.
3. Sur le contrat :
   - vérifiez le conducteur principal ;
   - ajoutez les autres conducteurs avec **Ajouter un conducteur** (permis, date de naissance, date d'obtention du permis).
4. **Recevez la caution** : bouton **Recevoir la caution**, avec le mode de paiement et le montant.
5. Cliquez sur **État des lieux de départ** (de préférence sur la tablette).

## L'état des lieux de départ

![État des lieux de départ : relevés, carburant, schéma des dommages](captures/si-25-etat-des-lieux-depart.png)

1. **Relevés** : kilométrage au compteur et niveau de carburant (en huitièmes), observations éventuelles.
2. **Dommages** : touchez la zone sur le schéma du véhicule, ou utilisez **Dommage hors schéma** (jantes, intérieur…).
3. **Photos** : pour chaque photo, choisissez l'**angle** (Avant, Arrière, Côté gauche, Côté droit, Compteur, Intérieur), puis **Prendre une photo**. L'angle permet de comparer la même vue au retour.
4. **Signature** du client, au doigt, sur la tablette.
5. **Valider le départ**.

:::stop
Le départ est refusé, avec un message qui dit pourquoi, tant que l'un de ces points manque :
- l'état des lieux de départ n'est pas complet ;
- une remise ou une dérogation n'est pas encore approuvée par le super admin ;
- un conducteur ne remplit pas les conditions (âge, ancienneté du permis) ;
- la caution prévue n'est pas reçue.
:::

Une fois le départ validé, le contrat passe **En cours** et le véhicule **Loué**, sans aucune saisie de votre part. Les documents à imprimer sont dans **Imprimer** : le contrat, l'état des lieux de départ et les conditions générales, en PDF.

![Fiche d'un contrat en cours](captures/si-26-contrat-en-cours.png)

# Pendant la location

Sur un contrat **En cours** :

- **Prolonger** : saisissez la nouvelle date de retour. L'application vérifie que le véhicule est libre et recalcule le prix. Si le véhicule est déjà réservé après, la prolongation est refusée, et le message le dit.
- **Ajouter un conducteur** ou **Retirer un conducteur**.
- **Déclarer un sinistre** : le sinistre est enregistré pour votre agence. Le siège décide de la mise à l'écart du véhicule et du règlement.
- **Téléphone du client** : le numéro s'affiche pendant la location. L'affichage est journalisé.

:::info
Un contrat clôturé ne se modifie plus. Une correction passe par un **Avenant** (menu **Plus d'actions**) ou par une facture complémentaire.
:::

# Faire un retour et clôturer le contrat

1. Sur « Aujourd'hui », cliquez sur **Enregistrer le retour**. Vous pouvez aussi ouvrir le contrat et cliquer sur **Restitution →**.
2. Faites l'**état des lieux de retour** :
   - kilométrage et carburant ;
   - dommages nouveaux, comparés au départ ;
   - photos, avec leur angle ;
   - **Contrôle mécanique** : pour chaque point (par défaut pneus, freins, niveaux, voyants du tableau de bord), « ● Bon », « ▲ À surveiller » ou « ! À réparer », avec une précision si le point n'est pas bon. Ce contrôle est facultatif : il alimente la santé du véhicule ;
   - signature ;
   - puis **Valider le retour**.
3. L'application calcule les frais : kilomètres en plus, carburant manquant, retard, dommages. Vérifiez-les sur la page de restitution.
4. Cliquez sur **Clôturer le contrat**. Le contrat clôturé n'est plus modifiable.

![Page de restitution : comparaison départ et retour, frais calculés, caution](captures/ag-09-restitution.png)

## Comparer les photos du départ et du retour

Sur la fiche du contrat, le bouton **Photos départ / retour** affiche les photos côte à côte, une carte par angle : Départ à gauche, Retour à droite. « Pas de photo » signale l'angle manquant d'un côté. Cliquez sur une photo pour l'ouvrir en grand.

## Un dommage nouveau

Un dommage nouveau ouvre un **Dossier de dommage**. Joignez-y le constat et le devis ou la facture, puis marquez-le complet. Le lien **Comparer les photos départ / retour** de la section des dossiers aide à le justifier.

![Liste des contrats de l'agence](captures/ag-07-contrats.png)

# Facturer

![Liste des factures, filtrées par statut](captures/ag-11-factures.png)

Menu **Finances → Factures**.

1. La facture du contrat est un **brouillon**, préparé depuis le contrat (bouton **Facturer**).
2. Vérifiez les lignes. Une ligne libre s'ajoute avec **Ligne libre**.
3. Une ligne exonérée ou hors champ demande un **Justificatif**.
4. Cliquez sur **Valider**. Le numéro est attribué à ce moment, la TVA et le timbre sont calculés, et le client est figé.
5. Cliquez sur **Émettre** quand vous remettez la facture au client. Le PDF est alors figé, avec son empreinte.
6. Le **PDF** se télécharge depuis la facture.

![Fiche d'une facture validée, avec son aperçu](captures/ag-12-facture.png)

:::warn
**Une facture validée ne se modifie plus.** Vérifiez les lignes avant de cliquer sur **Valider**.
:::

## Corriger une facture

| La facture est… | Ce que vous faites |
| --- | --- |
| un brouillon | Modifiez-la, ou **Abandonner le brouillon** si vous n'en avez plus besoin |
| validée mais jamais émise | **Annuler sans avoir** : le numéro est conservé, et la période peut être facturée de nouveau |
| émise | Elle se corrige par un **avoir**, que seul le siège établit. Signalez l'erreur à l'admin du siège |

Menu **Finances → Impayés** : les factures de votre agence qui restent à régler, avec les relances.

# Encaisser

Un encaissement se fait **depuis la facture**. Les boutons **Encaisser** sur « Aujourd'hui » et **+ Encaissement** sur la caisse du jour ouvrent la liste des factures à régler.

1. Ouvrez la facture, puis cliquez sur **Encaisser**.
2. Choisissez le mode de paiement. Pour un chèque ou un virement, saisissez la référence et la banque.
3. Saisissez le montant, puis enregistrez.

Un client peut payer en plusieurs fois et par plusieurs modes : la facture passe « Partiellement payée », puis « Payée ». Un montant supérieur au reste à payer est refusé, au millime près.

Un **acompte** avant le départ s'enregistre sur la réservation, avec le bouton **Acompte**. Il sera imputé sur la facture du contrat.

:::info
Les espèces exigent une caisse ouverte (chapitre 12). Les cautions ne sont pas des encaissements : elles sont suivies à part, hors chiffre d'affaires.
:::

![Liste des encaissements](captures/ag-27-encaissements.png)

# Restituer une caution

![Liste des cautions](captures/ag-14-cautions.png)

Menu **Opérations → Cautions**, ou **Cautions à restituer** sur « Aujourd'hui ».

- **Restituer la caution** : laissez le montant vide pour tout rendre. Pour rendre moins, saisissez le montant et le motif. Un reçu est produit.
- **Demander une retenue** : pour des frais (dommage, carburant…). La retenue est **approuvée par le super admin**. Une fois approuvée, cliquez sur **Appliquer la retenue approuvée**, puis restituez le reste.
- **Restitution dans une autre agence** : possible, en le précisant au moment de la restitution.

Une caution déjà restituée ne peut pas l'être une seconde fois.

# Ouvrir et clôturer la caisse

![Caisse du jour](captures/ag-13-caisse.png)

Menu **Finances → Encaissements et caisse**.

1. **Le matin** : **Ouvrir la caisse du jour**, avec le **Fond de caisse**. Il n'y a qu'une caisse par agence et par jour, après la clôture de la précédente.
2. **Pendant la journée** : les encaissements s'affichent dans **Encaissements du jour**. Les mouvements de cautions sont à part, dans **Mouvements de cautions**.
3. **Le soir** : **Clôturer la caisse du jour**.
   - Comptez les espèces et saisissez-les dans **Espèces comptées**.
   - S'il y a un écart avec le montant attendu, le **motif** est obligatoire.

Le **Journal de caisse** retrace toutes les opérations du jour. La flèche **‹** affiche le jour précédent.

:::stop
- Une seconde ouverture de caisse le même jour est impossible.
- Une clôture avec un écart, sans motif, est refusée.
:::

# Le parc de votre agence

## Les véhicules

![Liste des véhicules de l'agence](captures/ag-15-vehicules.png)

Menu **Parc → Véhicules** : les véhicules de votre agence, **en lecture**, avec leurs documents (assurance, visite technique, vignette) et leurs échéances. Le kilométrage se relève à chaque état des lieux ; les autres modifications sont faites par le siège.

Sur la fiche d'un véhicule :

- l'onglet **Synthèse** : identification, assurance et visite technique, acquisition ;
- l'onglet **Santé** : échéances, entretien, état mécanique du dernier retour, kilométrage, immobilisations et alertes ;
- le bouton **Déclarer un sinistre**.

![Fiche d'un véhicule](captures/ag-16-vehicule.png)

## La santé du parc

![Santé du parc : les véhicules classés par urgence](captures/ag-17-sante.png)

Menu **Parc → Santé du parc** : les véhicules de votre agence, classés par urgence :

- **! Action requise** : un document échu, un entretien dépassé, un point « À réparer »…
- **▲ À surveiller** : une échéance proche, un point « À surveiller »…
- **● Bon état**.

Consultez-la chaque matin : un véhicule « Action requise » ne doit pas partir sans que le siège ait été prévenu.

## Maintenance et sinistres

![Maintenance et sinistres](captures/ag-21-maintenance.png)

Menu **Parc → Maintenance et sinistres** : les interventions et les sinistres de votre agence. Le siège fixe les montants, termine et annule les interventions. Un véhicule en intervention n'est pas réservable sur la période.

## Les amendes

![Registre des amendes](captures/ag-20-amendes.png)

Menu **Parc → Amendes** : les amendes des véhicules de votre agence, en lecture. Le siège les saisit et les traite. L'application retrouve le contrat en cours au moment de l'infraction.

# Les transferts entre agences

Une agence qui manque d'un véhicule peut en demander un à une autre agence. Le super admin accorde ou refuse.

![Liste des transferts](captures/ag-18-transferts.png)

## Demander un véhicule

![Demander un transfert](captures/ag-26-nouveau-transfert.png)

1. Menu **Parc → Transferts entre agences**, puis **+ Demander un transfert**.
2. Indiquez votre agence (celle qui recevra le véhicule), la date souhaitée, le véhicule d'une autre agence, la distance du trajet et le motif.
3. Cliquez sur **Envoyer la demande**. Elle part au super admin ; suivez-la dans « Mes demandes au super admin ».

Tant que le véhicule n'est pas parti, l'agence qui l'a demandé peut **Annuler le transfert**, avec un motif.

## Remettre le véhicule au convoyeur (agence de départ)

Quand le transfert est **Accordé**, l'agence qui détient le véhicule clique sur **Remettre au convoyeur** : kilométrage, carburant, convoyeur (salarié d'Aviator ou prestataire), arrivée prévue, photos.

:::stop
- Une réservation déjà posée sur le trajet empêche le départ : elle se réaffecte d'abord.
- Sans assurance valide, le véhicule ne part pas.
:::

:::info
Avec une visite technique échue, le véhicule peut partir (pour aller la passer, par exemple) : la fiche du transfert l'indique, par exemple « Parti sans visite technique valide ».
:::

Pendant le trajet, le véhicule est « ⇄ Transfert » au planning et ne peut pas être loué.

## Réceptionner le véhicule (agence d'arrivée)

À l'arrivée, l'agence qui reçoit clique sur **Réceptionner le véhicule** : kilométrage, carburant, photos. Le véhicule passe dans son parc. Un écart de kilométrage trop grand avec la distance prévue (plus de 50 km par défaut) est signalé sur la fiche.

![Fiche d'un transfert reçu, avec un écart de kilométrage signalé](captures/ag-19-transfert.png)

# Clients : recommandations et suivi

![Recommandations et liste noire](captures/ag-22-recommandations.png)

- Menu **Clients → Recommandations**, ou la fiche du client : **+ Recommandation**, avec un motif de la liste.
  - « Recommandé », « Standard » ou « Vigilance » : la recommandation s'applique tout de suite, dans les 4 agences.
  - « Liste noire » : c'est une **proposition** au super admin. Pendant l'attente, le client est en vigilance ; s'il l'approuve, la liste noire s'applique.
- Menu **Clients → Suivi clients** : interactions, réclamations et rappels de suivi de vos clients.

![Suivi clients](captures/ag-23-suivi.png)

# Les demandes de l'espace client

:::info
Ce chapitre ne s'applique qu'après l'ouverture au public de l'espace client en ligne (lot 2). D'ici là, ces cartes n'apparaissent pas.
:::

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
- **Messages du site public** : menu **Clients → Suivi clients**, carte **Messages du site public**, si le formulaire est ouvert. Répondez au visiteur par téléphone ou depuis votre messagerie, puis cliquez sur **Marquer traité**.
- **Client sous vigilance ou sur liste noire** : il ne peut pas réserver en ligne. Son écran lui dit seulement d'appeler l'agence. Ne lui donnez pas la raison.
- **Retrouver ces réservations** : dans la liste des réservations, filtre **Canal**, valeur **En ligne**.

# Notifications, statistiques et droits

## Vos notifications

La cloche, en haut à droite, affiche vos notifications : approbations décidées, retards, échéances, entre autres. Le texte ne contient jamais de donnée personnelle : ouvrez le document pour le détail.

Dans **Profil → Mes notifications**, vous choisissez les notifications reçues et vous autorisez ce navigateur à recevoir les notifications push.

## Vos statistiques

![Statistiques de l'agence](captures/ag-24-statistiques.png)

Menu **Pilotage → Statistiques** : l'activité de votre agence seulement : taux d'utilisation, revenu par jour disponible, prix moyen par jour, durée moyenne des locations, jours d'immobilisation, comparés à l'année précédente.

## Vos droits

En dehors de ces droits, vous agissez sur **votre agence** seulement.

| Droit | Vous |
| --- | --- |
| Voir les noms des clients dans les listes métier | Oui |
| Consulter l'activité de votre agence (statistiques) | Oui |
| Gérer les utilisateurs et leurs droits | Non |
| Consulter le journal d'audit | Non |
| Agir sur toutes les agences | Non |
| Consulter le carnet d'adresses, exporter un fichier clients | Non |
| Exporter des listes métier avec les noms des clients | Non |
| Produire les exports pour l'expert-comptable | Non |
| Modifier le paramétrage, les paramètres fiscaux ou les réglages | Non |
| Gérer le parc : véhicules, documents, kilométrage, financements | Non |
| Approuver ou refuser les demandes | Non |
| Gérer la maintenance : montants, fin et annulation des interventions | Non |
| Saisir et annuler les dépenses des véhicules | Non |

# En cas de problème

| Ce que vous voyez | Ce que cela veut dire | Ce que vous faites |
| --- | --- | --- |
| Un bouton manque | Votre profil n'a pas ce droit, ou le document n'est pas dans le bon état (une facture validée ne se modifie plus) | Vérifiez le statut du document ; sinon, demandez au siège |
| « Page introuvable » sur une fiche | Elle appartient à une autre agence, ou vous n'y avez pas accès. L'essai est journalisé | Rien : c'est voulu |
| Un départ refusé | Il manque l'état des lieux, la caution, une approbation, ou un conducteur ne remplit pas les conditions | Lisez le message : il dit ce qui manque (chapitre 6) |
| Une prolongation refusée | Le véhicule est réservé après | Proposez une autre date, ou un autre véhicule |
| Une clôture de caisse refusée | Un écart sans motif | Recomptez, puis saisissez le motif |
| Un véhicule absent de la liste d'une réservation | Il est occupé (contrat, réservation, intervention, délai de préparation) ou indisponible (document échu) | Consultez le **Planning** et la **Santé du parc** |
| Autre problème | — | Notez l'heure, l'écran et le message affiché, puis prévenez l'admin du siège |

:::warn
N'envoyez jamais de copie d'écran contenant des données de clients hors de l'entreprise.
:::

## Aide-mémoire du comptoir

| Je veux… | Où |
| --- | --- |
| voir ma journée | Pilotage → Aujourd'hui |
| trouver un client | Clients → Recherche de clients |
| réserver | **+ Nouvelle réservation**, en haut de chaque page |
| faire partir un client | Aujourd'hui → **Démarrer le contrat** |
| récupérer un véhicule | Aujourd'hui → **Enregistrer le retour** |
| facturer | Contrat → **Facturer**, puis **Valider** et **Émettre** |
| encaisser | Facture → **Encaisser** |
| rendre une caution | Opérations → Cautions |
| ouvrir ou fermer la caisse | Finances → Encaissements et caisse |
| demander un véhicule à une autre agence | Parc → Transferts entre agences |
| savoir quels véhicules posent problème | Parc → Santé du parc |
