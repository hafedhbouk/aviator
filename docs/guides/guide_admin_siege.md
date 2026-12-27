# Guide de l'admin du siège

Pour : l'admin du siège d'Aviator.
Version de l'application : v1.0.0. Captures prises sur des données fictives.

Le [§16](#16-lespace-client-en-ligne) décrit l'espace client en ligne (lot 2). Il ne s'applique qu'après son ouverture au public.

Vous agissez sur **les 4 agences** :

- vous gérez le parc, la maintenance, les dépenses ;
- vous établissez les avoirs ;
- vous produisez les exports pour l'expert-comptable ;
- vous tenez le paramétrage courant (agences, catégories, tarifs, options, fournisseurs).

Les approbations, les utilisateurs, les paramètres fiscaux, les réglages et le carnet d'adresses relèvent du **super admin**.

Les tâches du comptoir (réservation, départ, retour, facture, encaissement, caisse) se font comme en agence : voir le [guide de l'utilisateur d'agence](guide_utilisateur_agence.md).

## Sommaire

1. [Se connecter avec la double authentification](#1-se-connecter-avec-la-double-authentification)
2. [Choisir l'agence de travail](#2-choisir-lagence-de-travail)
3. [Le tableau de bord](#3-le-tableau-de-bord)
4. [Gérer le parc](#4-gérer-le-parc)
5. [Leasing et financements](#5-leasing-et-financements)
6. [Maintenance et sinistres](#6-maintenance-et-sinistres)
7. [Dépenses et fournisseurs](#7-dépenses-et-fournisseurs)
8. [Établir un avoir](#8-établir-un-avoir)
9. [Produire les exports et clôturer le mois](#9-produire-les-exports-et-clôturer-le-mois)
10. [Statistiques](#10-statistiques)
11. [Paramétrage](#11-paramétrage)
12. [Clients](#12-clients)
13. [Votre menu](#13-votre-menu)
14. [Vos droits](#14-vos-droits)
15. [En cas de problème](#15-en-cas-de-problème)
16. [L'espace client en ligne](#16-lespace-client-en-ligne)

---

## 1. Se connecter avec la double authentification

La double authentification est **obligatoire** pour votre profil.

1. À la première connexion, l'application affiche un QR code. Scannez-le avec une application d'authentification de votre smartphone, par exemple Google Authenticator ou Microsoft Authenticator.
2. Saisissez le code à 6 chiffres affiché par cette application.
3. **Notez les codes de récupération** et rangez-les en lieu sûr, hors du smartphone. Ils servent si vous perdez votre téléphone.
4. Aux connexions suivantes, l'application demande votre mot de passe, puis le code du moment.

Téléphone perdu : connectez-vous avec un code de récupération, puis, dans **Profil**, cliquez sur **Régénérer les codes de récupération**. Sans code de récupération, demandez au responsable technique de réinitialiser votre double authentification : il le fait sur le serveur, après avoir vérifié votre identité.

## 2. Choisir l'agence de travail

En haut de l'écran, le sélecteur d'agence affiche **Toutes agences** ou le nom d'une agence.

- **Toutes agences** : les listes, le tableau de bord et les statistiques couvrent les 4 agences.
- **Une agence** : les écrans se limitent à elle. C'est utile pour travailler au comptoir d'une agence, ou pour sa caisse.

## 3. Le tableau de bord

![Indicateurs du tableau de bord](captures/siege-tableau-de-bord.png)

Le **Tableau de bord** présente, pour le mois choisi et comparé au même mois de l'année précédente :

- le chiffre d'affaires HT, la marge estimée et le taux d'utilisation ;
- les impayés et les cautions en cours ;
- la comparaison des agences ;
- l'état du parc ;
- les véhicules à revoir ;
- les retards et les échéances.

La marge est une **estimation de gestion**, pas un résultat comptable.

## 4. Gérer le parc

Menu **Parc → Véhicules**.

- **Ajouter un véhicule** : modèle, immatriculation, catégorie, agence, kilométrage, documents (assurance, visite technique, vignette) et leurs dates d'échéance.
- Sur la fiche :
  - **Relever le kilométrage** ; une baisse passe par **Corriger le kilométrage**, avec un motif ;
  - documents et échéances : une alerte est envoyée avant l'échéance ;
  - **Déclarer un sinistre** ;
  - historique des statuts et des contrats.

Le statut du véhicule (disponible, réservé, loué, en maintenance, indisponible) change **automatiquement** avec les réservations, les contrats et les interventions. Un véhicule dont un document obligatoire n'est plus valide devient indisponible.

### Rentabilité, valeur nette et santé d'un véhicule

Sur la fiche, l'onglet **Synthèse** montre la carte **Rentabilité · 12 mois** (chiffre d'affaires HT, charges, marge, rentabilité) et la **Valeur nette de gestion** (prix d'achat réparti sur la durée de détention prévue). Ce sont des **estimations de gestion**, pas un résultat ni un amortissement comptables. Le détail mois par mois est dans l'onglet **Charges et rentabilité**.

L'onglet **Santé** regroupe les échéances, l'entretien préventif, le kilométrage, les immobilisations et les alertes du véhicule. Le menu **Parc → Santé du parc** les classe tous par urgence : « Action requise », « À surveiller », « Bon état ».

### Quand céder un véhicule

![Fiche de décision « Garder ou céder »](captures/siege-renouvellement.png)

Le menu **Parc → Renouvellement du parc** liste tous les véhicules du parc, sauf ceux qui en sont sortis, avec une recommandation d'après les seuils fixés par la direction (âge, kilométrage, marge sur 12 mois) : « Céder », « À examiner », « Option à décider » (fin de leasing proche) ou « Garder », les plus urgents en tête. La fiche de décision de chaque véhicule montre la tendance sur 24 mois et compare « garder un an de plus » et « céder maintenant », avec le prix de revente saisi par le super admin (**Saisir les prix de revente**). La fiscalité de la cession n'entre pas dans ces calculs.

### Transferts entre agences

Le menu **Parc → Transferts entre agences** ouvre le suivi des transferts. Une agence demande un véhicule d'une autre agence ; le super admin accorde ou refuse la demande. Une fois accordé, l'agence de départ clique sur **Remettre au convoyeur** et l'agence d'arrivée sur **Réceptionner le véhicule** (voir le guide de l'utilisateur d'agence). Le siège peut faire chacune de ces étapes pour une agence. Pendant le trajet, le véhicule apparaît « ⇄ Transfert » au planning et ne peut pas être loué. Un écart de kilométrage au-delà de la tolérance (réglages « Parc », 50 km par défaut) est signalé sur la fiche du transfert.

- **Tableau du mois**, en haut de la liste : nombre de transferts, en route, kilomètres (relevés à l'arrivée, prévus pour un transfert encore en route) et frais, par agence. Choisissez le mois dans la liste.
- **Frais du trajet** : sur la fiche d'un transfert parti ou reçu, **Ajouter un frais** (carburant, péage, convoyage, autre) enregistre une dépense rattachée au transfert, avec sa TVA et son justificatif comme une dépense ordinaire. Elle est au nom de l'agence qui a demandé le véhicule. La carte **Frais du trajet** les additionne ; elle n'est visible que du siège.
- **Signatures et dommages** : voir le guide de l'utilisateur d'agence. Le siège peut signer, noter un motif ou un dommage pour l'une ou l'autre agence.
- **Nouveau dommage à l'arrivée** : une notification vous arrive à la réception (groupe « Dommages à l'arrivée des transferts » dans **Mes notifications**). Sur la fiche du transfert, **Déclarer un sinistre** ouvre la déclaration déjà remplie (véhicule, date, agence d'arrivée, liste des dommages) ; le sinistre garde le lien vers le transfert. Rien n'est refacturé au convoyeur.

### Amendes

![Fiche d'une amende à vérifier](captures/siege-amende.png)

Le menu **Parc → Amendes** ouvre le registre.

1. **+ Nouvelle amende** : n° de l'avis, autorité, immatriculation, date et heure de l'infraction, nature, lieu, montant, date limite de paiement, avis scanné.
2. L'application cherche le contrat en cours à ce moment-là : « Contrat trouvé » (client et conducteurs autorisés), « À vérifier » (infraction proche d'un départ ou d'un retour, ou deux contrats possibles : cliquez sur **Rattacher le contrat**), ou « Hors location ».
3. **Décider de la suite** : conducteur désigné, à la charge d'Aviator, contestée ou annulée ; puis **Noter le paiement**.

Une notification part avant l'échéance de paiement (7 jours par défaut). La refacturation au client n'est pas disponible : la clause du contrat et son traitement fiscal ne sont pas encore validés.

- **Tableau de l'année**, en haut du registre : nombre d'amendes à traiter, échéances proches et montant à la charge d'Aviator, toutes agences. La colonne des clients récidivistes reste absente tant que sa base légale n'est pas confirmée par écrit (Q149).
- **Fiche de l'amende** : les étapes (reçue, contrat retrouvé, décision, payée) et la frise du véhicule autour de l'infraction (contrats, réparations, transferts, l'heure de l'infraction marquée), pour vérifier qui avait le véhicule.

## 5. Leasing et financements

Menu **Parc → Leasing et financements**.

- Un financement par véhicule : leasing ou crédit, organisme, apport, échéancier.
- Les échéances alimentent les dépenses (loyers, intérêts) et les statistiques de rentabilité.
- En fin de contrat, cliquez sur **Clôturer**, en indiquant l'issue (rachat, restitution…).

## 6. Maintenance et sinistres

![Maintenance et sinistres](captures/siege-maintenance.png)

Menu **Parc → Maintenance et sinistres**.

La page montre les véhicules immobilisés, les entretiens en retard ou proches, et les sinistres ouverts.

Pour une intervention :

1. **+ Nouvelle intervention** : véhicule, type, plan d'entretien, fournisseur, début et fin prévue. Le véhicule n'est plus réservable sur la période. Les réservations touchées sont signalées, avec une réaffectation proposée.
2. À la fin : **Montant et justificatif**, avec la facture du fournisseur, sa TVA et le mode de paiement. Une intervention sans coût (garantie, contrôle gratuit) se coche comme telle. Le montant devient la dépense de l'intervention.
3. **Annuler** une intervention qui n'a pas eu lieu.

Les **sinistres** se déclarent depuis cette page, depuis le véhicule ou depuis le contrat. Vous suivez l'expertise, la mise à l'écart du véhicule et le règlement. Sur la fiche du sinistre :

- **Noter une étape** : déclaration à l'assureur, expertise, devis du garage, relance, indemnité…, avec sa date et sa pièce ;
- **Ouvrir une réparation** : l'ordre de réparation est rattaché au sinistre et retire le véhicule du planning sur la période prévue ;
- la carte **Bilan du sinistre** additionne réparations, franchise facturée, indemnité de l'assureur et reste à charge, avec les jours d'immobilisation ;
- la frise des étapes (déclaré, expertisé, indemnisé, clos ; une étape sautée est marquée « sans objet ») ;
- **Pièces du dossier** : constat, devis, facture de réparation, photos, cochées au fil des étapes. Les photos du départ et du retour du contrat sont jointes d'office, avec le lien vers le dossier photo (PDF). Un sinistre déclaré depuis un transfert n'a pas de contrat : la ligne des photos est « sans objet », les photos du transfert restent sur sa fiche.

Sans nouvelle de l'assureur après le délai réglé (15 jours par défaut, réglages « Parc »), une relance vous est notifiée.

Les **entretiens préventifs** se règlent par véhicule, en kilomètres ou en date. L'alerte « en retard » apparaît au dépassement.

## 7. Dépenses et fournisseurs

Menu **Parc → Dépenses et fournisseurs**.

- **+ Dépense** : véhicule, nature, fournisseur, montant et justificatif. Chaque dépense est imputée à un seul mois.
- **+ Fournisseur** et **Fiche fournisseur** pour tenir la liste.
- La page montre les dépenses par nature et le **coût total par véhicule**.
- **Exporter le rapport** : en Excel.

## 8. Établir un avoir

Une facture **émise** ne se modifie plus. On la corrige par un avoir.

1. Ouvrez la facture (menu **Finances → Factures et avoirs**).
2. Cliquez sur **Créer un avoir**, choisissez les lignes et les montants, puis indiquez le motif.
3. L'avoir est plafonné : il ne peut pas dépasser ce qui reste de la facture.
4. Cliquez sur **Valider l'avoir**. Il reçoit son numéro définitif dans la série des avoirs, sans trou. La facture d'origine n'est pas modifiée.
5. Cliquez sur **Émettre** quand vous le remettez au client, comme pour une facture.
6. Ensuite, remboursez le client ou imputez l'avoir sur une autre facture. L'agence de l'avoir peut le faire.

## 9. Produire les exports et clôturer le mois

![Exports pour l'expert-comptable](captures/siege-exports.png)

Menu **Finances → Exports comptables**.

L'application ne tient pas de comptabilité. Ces journaux alimentent le logiciel de l'expert-comptable.

1. **Choisissez le mois**.
2. **1. Contrôles de clôture** : les 12 contrôles du cabinet.
   - Un contrôle **Bloquant** interdit la clôture. Corrigez la cause : le lien vous mène au document.
   - Un contrôle **À vérifier** demande de cocher **Vérifié**. Votre nom est inscrit au journal.
3. **2. Journaux de la période** : choisissez le journal (ventes, avoirs, encaissements, cautions, dépenses), l'agence ou **Consolidé (4 agences)**, puis **Excel (.xlsx)** ou **CSV**. Chaque fichier généré est conservé avec son empreinte, dans l'historique.
4. **3. Clôture de la période** : **Clôturer** le mois. Les factures, avoirs, encaissements et dépenses du mois ne peuvent plus être créés ni modifiés.

Rouvrir un mois clôturé est réservé au **super admin**, avec un motif obligatoire.

## 10. Statistiques

Menu **Pilotage → Statistiques** : rentabilité, activité et agences, charges et leasing, clients et risques, pour les 4 agences.

Les exports des statistiques sont des **agrégats, sans colonne client**. Le classement nominatif des meilleurs clients est réservé au super admin.

## 11. Paramétrage

Menu **Administration → Paramétrage**.

Vous modifiez :

- les agences et leurs horaires ;
- les catégories ;
- les grilles tarifaires et les saisons ;
- les options facturables ;
- les moyens de paiement ;
- les fournisseurs.

Vous consultez **en lecture seule** :

- les mentions des factures ;
- les taxes et le timbre ;
- la numérotation ;
- les réglages (réservation, tarification, contrats, états des lieux, facturation, notifications, relation client, approbations, sécurité, statistiques, journaux, espace de stockage).

Ces éléments sont modifiés par le super admin. Les règles fiscales ne se saisissent qu'à partir d'une règle validée par l'expert-comptable.

## 12. Clients

- **Recherche de clients** : comme en agence, une recherche **exacte**, journalisée.
- Vous voyez les noms des clients dans les listes métier : réservations, contrats, factures.
- Le **carnet d'adresses** et les **exports de fichiers clients** sont réservés au super admin.
- **Recommandations** : une proposition de liste noire de votre part est soumise au super admin.

## 13. Votre menu

<!-- menu:debut -->
- Pilotage : Tableau de bord, Statistiques
- Opérations : Planning, Réservations, Contrats et états des lieux, Cautions
- Finances : Factures et avoirs, Encaissements et caisse, Impayés et relances, Exports comptables
- Parc : Véhicules, Santé du parc, Transferts entre agences, Leasing et financements, Maintenance et sinistres, Amendes, Dépenses et fournisseurs, Renouvellement du parc
- Clients : Recherche de clients, Recommandations, Suivi clients
- Administration : Paramétrage
<!-- menu:fin -->

## 14. Vos droits

Les droits ci-dessous sont ceux du profil « Admin du siège », tels qu'ils sont réglés dans l'application. Ils sont vérifiés par un test automatique à chaque version. Un seul droit peut être assoupli pour votre profil : l'export de listes métier avec les noms des clients. L'assouplissement est une décision de la direction ; le responsable technique l'applique, et il est journalisé.

<!-- droits:debut -->
| Droit | Vous |
| --- | --- |
| Gérer les utilisateurs et leurs droits | Non |
| Consulter le journal d'audit | Non |
| Agir sur toutes les agences | Oui |
| Consulter le carnet d'adresses (coordonnées en liste) | Non |
| Exporter un fichier clients complet | Non |
| Exporter des listes métier avec les noms des clients | Non |
| Voir les noms des clients dans les listes métier | Oui |
| Envoyer des notifications groupées aux clients | Non |
| Produire les exports pour l'expert-comptable | Oui |
| Modifier le paramétrage (société, agences, catégories, tarifs, options, fournisseurs) | Oui |
| Modifier les paramètres fiscaux et les mentions des factures | Non |
| Modifier les réglages (réservation, tarification, facturation, approbations, notifications, sécurité) | Non |
| Gérer le parc : véhicules, documents, kilométrage, financements | Oui |
| Approuver ou refuser les demandes (remises, dérogations) | Non |
| Gérer la maintenance de toutes les agences : montants, fin et annulation des interventions, sinistres | Oui |
| Saisir et annuler les dépenses des véhicules | Oui |
| Rouvrir une période d’export clôturée (motif obligatoire) | Non |
| Consulter toutes les statistiques (rentabilité, charges, clients, 4 agences) | Oui |
| Consulter l’activité de son agence (statistiques) | Oui |
| Exporter les statistiques en agrégats, sans colonne client | Oui |
| Exporter le classement nominatif des meilleurs clients (journalisé) | Non |
| Reprendre les données de l’ancien système (véhicules, financements, contrats en cours, cautions, impayés) | Non |
<!-- droits:fin -->

## 15. En cas de problème

- **Clôture impossible** : un contrôle est **Bloquant**. Ouvrez le document signalé et corrigez-le, par exemple une caisse non clôturée.
- **Un véhicule n'apparaît pas dans une réservation** : il est occupé (contrat, réservation, intervention, délai de préparation compris) ou indisponible (document échu). Consultez le **Planning**.
- **Autre problème** : notez l'heure, l'écran et le message, puis prévenez le responsable technique.

## 16. L'espace client en ligne

**Traiter les demandes.** Elles se traitent comme en agence : voir le [guide de l'utilisateur d'agence, §18](guide_utilisateur_agence.md#18-les-demandes-de-lespace-client). Votre menu n'a pas la page « Aujourd'hui » : ouvrez une demande depuis votre notification, ou depuis la liste des réservations avec le filtre **Canal**, valeur **En ligne**.

**Remplir le catalogue.** Menu **Administration → Paramétrage**, fiche d'une catégorie, section **Catalogue en ligne** :

- **Photo** : PNG, JPEG ou WebP, 2 Mo au plus, en format paysage. Sans photo, une illustration neutre s'affiche ;
- **Exemples de modèles**, affichés suivis de « ou similaire » ;
- **Équipements** : 8 au plus ;
- **Présentation** : un texte court.

Une catégorie apparaît en ligne pour une agence si elle est active, si un véhicule de cette catégorie s'y trouve et si un tarif existe. Une catégorie manquante ? Vérifiez ces trois points.

**Horaires et téléphones.** Les clients lisent ceux du paramétrage des agences. Tenez-les à jour.

**Lire les avis.** Menu **Clients → Suivi clients**, bouton **Avis clients** : note moyenne, répartition et commentaires. Les avis ne sont pas publiés et ne comptent pas dans les recommandations.
