# Avant de commencer

## À qui s'adresse ce guide

Ce guide est destiné à **l'admin du siège** d'Aviator. Vous agissez sur **les 4 agences** :

- vous gérez le parc, le leasing, la maintenance, les sinistres, les amendes et les dépenses ;
- vous suivez la santé du parc et préparez le renouvellement des véhicules ;
- vous établissez les avoirs ;
- vous produisez les exports pour l'expert-comptable et clôturez le mois ;
- vous tenez le paramétrage courant : agences, catégories, tarifs, options, moyens de paiement, fournisseurs.

Les approbations, les utilisateurs, les paramètres fiscaux, les réglages et le carnet d'adresses relèvent du **super admin**.

Les tâches du comptoir (réservation, départ, retour, facture, encaissement, caution, caisse) se font comme en agence : elles sont décrites dans le **Guide de l'utilisateur d'agence**.

:::info
- Les captures de ce guide sont prises sur des **données fictives**, dans une base d'essai.
- Les libellés en **gras** sont ceux que vous lisez à l'écran.
:::

## Ce que l'application fait pour vous

- **Le statut des véhicules** change tout seul, avec les réservations, les contrats, les interventions et les documents. Un véhicule dont un document obligatoire n'est plus valide devient **Indisponible**.
- **Les montants** (prix, TVA, timbre, frais) sont calculés par l'application, au millime, à partir du paramétrage.
- **Les numéros** de factures et d'avoirs sont attribués à la validation, dans des séries continues, sans trou.
- **Les estimations de gestion** (marge, rentabilité, valeur nette) ne sont pas des résultats comptables : la comptabilité reste tenue par l'expert-comptable, à partir des exports.

# Se connecter

## La double authentification

La double authentification est **obligatoire** pour votre profil.

1. À la première connexion, l'application affiche un QR code. Scannez-le avec une application d'authentification de votre smartphone, par exemple Google Authenticator ou Microsoft Authenticator.
2. Saisissez le code à 6 chiffres affiché par cette application.
3. **Notez les codes de récupération** et rangez-les en lieu sûr, hors du smartphone. Ils servent si vous perdez votre téléphone.
4. Aux connexions suivantes, l'application demande votre mot de passe, puis le code du moment.

:::warn
**Téléphone perdu** : connectez-vous avec un code de récupération, puis, dans **Profil**, cliquez sur **Régénérer les codes de récupération**. Sans code de récupération, demandez au responsable technique de réinitialiser votre double authentification : il le fait sur le serveur, après avoir vérifié votre identité.
:::

## Choisir l'agence de travail

En haut de l'écran, le sélecteur d'agence affiche **Toutes agences** ou le nom d'une agence.

- **Toutes agences** : les listes, le tableau de bord et les statistiques couvrent les 4 agences.
- **Une agence** : les écrans se limitent à elle. C'est utile pour travailler au comptoir d'une agence, ou pour sa caisse.

## Votre menu

| Groupe | Entrées |
| --- | --- |
| Pilotage | Tableau de bord, Statistiques |
| Opérations | Planning, Réservations, Contrats et états des lieux, Cautions |
| Finances | Factures et avoirs, Encaissements et caisse, Impayés et relances, Exports comptables |
| Parc | Véhicules, Santé du parc, Transferts entre agences, Leasing et financements, Maintenance et sinistres, Amendes, Dépenses et fournisseurs, Renouvellement du parc |
| Clients | Recherche de clients, Recommandations, Suivi clients |
| Administration | Paramétrage |

# Le tableau de bord

![Tableau de bord du siège](captures/si-01-tableau-de-bord.png)

Le **Tableau de bord** présente, pour le mois choisi et comparé au même mois de l'année précédente :

- **À traiter au siège** : les exports du mois pour l'expert-comptable, les loyers de leasing du mois, les impayés à relancer ;
- le chiffre d'affaires HT, la marge estimée et le taux d'utilisation ;
- les impayés et les cautions en cours ;
- la comparaison des agences ;
- l'état du parc ;
- les véhicules à revoir ;
- les retards et les échéances.

Les listes **Mois**, **Année** et **Catégorie** changent la période et le périmètre ; la case **Comparer à N-1** affiche ou masque la comparaison.

:::info
La marge est une **estimation de gestion**, pas un résultat comptable.
:::

# Gérer le parc

![Liste des véhicules, avec les pastilles de statut](captures/si-02-vehicules.png)

Menu **Parc → Véhicules**. Les pastilles, en haut, filtrent par statut (Disponible, Réservé, Loué, En maintenance, Indisponible, Sorti du parc).

## Ajouter un véhicule

![Ajouter un véhicule](captures/si-04-vehicule-creer.png)

Bouton **Ajouter un véhicule** :

1. **Identification** : immatriculation, numéro de châssis, identifiant interne, marque, modèle, catégorie, année, couleur, carburant et boîte.
2. **Rattachement et kilométrage** : l'agence de rattachement et le kilométrage d'entrée.
3. **Acquisition et financement** : date et prix d'achat, mode de financement.

Les documents (assurance, visite technique, vignette) et leurs dates d'échéance se tiennent ensuite sur la fiche du véhicule, onglet **Documents**. Un véhicule sans assurance ou sans visite technique valide est **Indisponible**.

## La fiche du véhicule

![Fiche d'un véhicule, onglet Synthèse](captures/si-03-vehicule.png)

Les onglets de la fiche : **Synthèse**, **Santé**, **Documents**, **Entretiens préventifs**, **Charges et rentabilité**, **Historique des statuts**, **Kilométrage**.

- **Relever le kilométrage** ; une baisse passe par **Corriger le kilométrage**, avec un motif.
- Documents et échéances : une alerte est envoyée avant l'échéance.
- **Déclarer un sinistre**.
- Historique des statuts et des contrats.

:::stop
- Un relevé de kilométrage plus bas que le précédent est refusé : passez par **Corriger le kilométrage**, avec un motif.
- Un véhicule dont l'assurance ou la visite technique est échue passe **Indisponible** et ne peut plus être affecté à une réservation.
:::

## Rentabilité et valeur nette

Sur la fiche, l'onglet **Synthèse** montre la carte **Rentabilité · 12 mois** (chiffre d'affaires HT, charges, marge, rentabilité) et la **Valeur nette de gestion** (prix d'achat réparti sur la durée de détention prévue). Ce sont des **estimations de gestion**, pas un résultat ni un amortissement comptables. Le détail mois par mois est dans l'onglet **Charges et rentabilité**.

## La santé d'un véhicule et du parc

L'onglet **Santé** regroupe :

- les **échéances** : assurance, visite, vignette, fin du leasing ou du crédit, et si le départ en location est autorisé ou bloqué ;
- l'**entretien** préventif : plans actifs, écart, date estimée d'après le kilométrage récent ;
- l'**état mécanique** : la check-list du dernier retour validé ;
- le **kilométrage** sur 12 mois ;
- les **immobilisations et sinistres** : jours sur 12 mois, immobilisation en cours, sinistres non clos, dossiers de dommage ouverts ;
- les **alertes**, triées.

![Santé du parc : les véhicules classés par urgence](captures/si-27-sante.png)

Le menu **Parc → Santé du parc** classe tous les véhicules par urgence : « ! Action requise », « ▲ À surveiller », « ● Bon état ». Le filtre **Agence** limite la liste à une agence. Les seuils (30 jours avant une échéance, 90 jours avant la fin d'un financement, par défaut) sont réglés par le super admin, page « Parc ».

# Quand céder un véhicule

![Renouvellement du parc](captures/si-05-renouvellement.png)

Le menu **Parc → Renouvellement du parc** liste tous les véhicules du parc, sauf ceux qui en sont sortis, avec une recommandation d'après les seuils fixés par la direction (âge, kilométrage, marge sur 12 mois) :

| Recommandation | Ce qu'elle veut dire |
| --- | --- |
| Céder | Le véhicule dépasse les seuils de la direction |
| À examiner | Il s'en approche, ou un critère seulement est dépassé |
| Option à décider | La fin de son leasing est proche : rachat ou restitution |
| Garder | Aucun seuil n'est atteint |

Les plus urgents sont en tête.

## La fiche de décision

![Fiche de décision « Garder ou céder »](captures/si-06-decision.png)

La fiche de décision de chaque véhicule montre :

- son âge, son kilométrage, sa marge sur 12 mois, comparés aux seuils ;
- la **tendance** sur 24 mois (marge mois par mois, coûts, immobilisations) ;
- la comparaison « **garder un an de plus** » et « **céder maintenant** », avec le prix de revente saisi par le super admin (**Saisir les prix de revente**).

:::warn
La fiscalité de la cession n'entre pas dans ces calculs. La décision de céder reste celle de la direction.
:::

# Leasing et financements

![Liste des financements](captures/si-07-financements.png)

Menu **Parc → Leasing et financements**.

- Un financement par véhicule : leasing ou crédit, organisme, référence, apport, échéancier, valeur résiduelle.
- Les échéances alimentent les dépenses (loyers, intérêts) et les statistiques de rentabilité.
- En fin de contrat, cliquez sur **Clôturer**, en indiquant l'issue (rachat, restitution…).

![Fiche d'un contrat de leasing : loyers, valeur résiduelle, fin du leasing](captures/si-08-financement.png)

Une alerte annonce la fin d'un leasing : la fiche indique les choix possibles (lever l'option d'achat, restituer le véhicule).

# Maintenance et sinistres

![Maintenance et sinistres](captures/si-09-maintenance.png)

Menu **Parc → Maintenance et sinistres**. La page montre les véhicules immobilisés, les entretiens en retard ou proches, et les sinistres ouverts.

## Une intervention

1. **+ Nouvelle intervention** : véhicule, type, plan d'entretien, fournisseur, début et fin prévue. Le véhicule n'est plus réservable sur la période. Les réservations touchées sont signalées, avec une réaffectation proposée.
2. **Démarrer l'intervention** le jour venu.
3. À la fin : **Montant et justificatif**, avec la facture du fournisseur, sa TVA et le mode de paiement. Une intervention sans coût (garantie, contrôle gratuit) se coche comme telle. Le montant devient la dépense de l'intervention.
4. **Annuler** une intervention qui n'a pas eu lieu.

![Ordre de réparation : effet sur les réservations, suivi, montant et justificatif](captures/si-10-intervention.png)

Les **entretiens préventifs** se règlent par véhicule, en kilomètres ou en date. L'alerte « en retard » apparaît au dépassement.

## Un sinistre, de la déclaration au bilan

Les **sinistres** se déclarent depuis cette page (**Déclarer un sinistre**), depuis le véhicule ou depuis le contrat. Vous suivez l'expertise, la mise à l'écart du véhicule et le règlement.

![Fiche d'un sinistre](captures/si-11-sinistre.png)

Sur la fiche du sinistre :

- **Noter une étape** : déclaration à l'assureur, expertise, devis du garage, relance, indemnité…, avec sa date et sa pièce ; le **Journal des étapes** les garde dans l'ordre ;
- **Ouvrir une réparation** : l'ordre de réparation est rattaché au sinistre et retire le véhicule du planning sur la période prévue ;
- la carte **Bilan du sinistre** additionne réparations, franchise facturée, indemnité de l'assureur et reste à charge, avec les jours d'immobilisation ;
- la carte **Sinistralité du véhicule** rappelle ses sinistres précédents.

:::info
Sans nouvelle de l'assureur après le délai réglé (15 jours par défaut, réglages « Parc »), une relance vous est notifiée.
:::

# Les amendes

![Registre des amendes](captures/si-13-amendes.png)

Le menu **Parc → Amendes** ouvre le registre.

1. **+ Nouvelle amende** : n° de l'avis, autorité, immatriculation, date et heure de l'infraction, nature, lieu, montant, date limite de paiement, avis scanné.
2. L'application cherche le contrat en cours à ce moment-là :
   - « Contrat trouvé » : le client et les conducteurs autorisés s'affichent ;
   - « À vérifier » : l'infraction est proche d'un départ ou d'un retour, ou deux contrats sont possibles ; cliquez sur **Rattacher le contrat** ;
   - « Hors location » : le véhicule n'était pas loué.
3. **Décider de la suite** : conducteur désigné, à la charge d'Aviator, contestée ou annulée ; puis **Noter le paiement**.

![Fiche d'une amende « À vérifier » : l'infraction est proche d'un départ](captures/si-14-amende.png)

Une notification part avant l'échéance de paiement (7 jours par défaut).

:::warn
La refacturation de l'amende au client n'est pas disponible : la clause du contrat et son traitement fiscal ne sont pas encore validés.
:::

# Les transferts entre agences

![Suivi des transferts](captures/si-15-transferts.png)

Le menu **Parc → Transferts entre agences** ouvre le suivi des transferts.

1. Une agence demande un véhicule d'une autre agence ; le super admin accorde ou refuse la demande.
2. Une fois accordé, l'agence de départ clique sur **Remettre au convoyeur** ; l'agence d'arrivée clique sur **Réceptionner le véhicule**.
3. Le siège peut faire chacune de ces étapes pour une agence.

Pendant le trajet, le véhicule apparaît « ⇄ Transfert » au planning et ne peut pas être loué. Un écart de kilométrage au-delà de la tolérance (réglages « Parc », 50 km par défaut) est signalé sur la fiche du transfert.

![Fiche d'un transfert en cours](captures/si-16-transfert.png)

:::stop
- Une réservation déjà posée sur le trajet empêche le départ : réaffectez-la d'abord.
- Sans assurance valide, le véhicule ne part pas. Avec une visite technique échue, il part, et la fiche le signale.
:::

# Dépenses et fournisseurs

![Dépenses par véhicule](captures/si-12-depenses.png)

Menu **Parc → Dépenses et fournisseurs**.

- **+ Dépense** : véhicule, nature, fournisseur, montant et justificatif. Chaque dépense est imputée à un seul mois.
- **+ Fournisseur** et **Fiche fournisseur** pour tenir la liste.
- La page montre les dépenses **par nature** et le **coût total par véhicule**, du plus coûteux au moins coûteux, pour le mois, le trimestre ou l'année.
- **Exporter le rapport** : en Excel.

:::info
Une dépense datée d'un mois clôturé est refusée (chapitre 12).
:::

# Établir un avoir

Une facture **émise** ne se modifie plus. On la corrige par un avoir.

1. Ouvrez la facture (menu **Finances → Factures et avoirs**).
2. Cliquez sur **Créer un avoir**, choisissez les lignes et les montants, puis indiquez le motif.
3. L'avoir est plafonné : il ne peut pas dépasser ce qui reste de la facture.
4. Cliquez sur **Valider l'avoir**. Il reçoit son numéro définitif dans la série des avoirs, sans trou. La facture d'origine n'est pas modifiée.
5. Cliquez sur **Émettre** quand vous le remettez au client, comme pour une facture.
6. Ensuite, remboursez le client ou imputez l'avoir sur une autre facture. L'agence de l'avoir peut le faire.

![Nouvel avoir : lignes à créditer, motif et aperçu](captures/si-19-avoir.png)

:::stop
Un avoir supérieur au reste de la facture est refusé.
:::

# Produire les exports et clôturer le mois

![Exports pour l'expert-comptable : contrôles de clôture](captures/sa-17-exports.png)

Menu **Finances → Exports comptables**. L'application ne tient pas de comptabilité : ces journaux alimentent le logiciel de l'expert-comptable.

1. **Choisissez le mois**.
2. **1. Contrôles de clôture** : les 12 contrôles du cabinet.
   - Un contrôle **Bloquant** interdit la clôture. Corrigez la cause : le lien vous mène au document.
   - Un contrôle **À vérifier** demande de cocher **Vérifié**. Votre nom est inscrit au journal.
3. **2. Journaux de la période** : choisissez le journal (ventes, avoirs, encaissements, cautions, dépenses), l'agence ou **Consolidé (4 agences)**, puis **Excel (.xlsx)** ou **CSV**. Chaque fichier généré est conservé avec son empreinte, dans l'historique.
4. **3. Clôture de la période** : **Clôturer** le mois. Les factures, avoirs, encaissements et dépenses du mois ne peuvent plus être créés ni modifiés.

:::stop
- Le mois en cours ne se clôture pas : il n'est pas terminé.
- Un contrôle « À vérifier » ne se coche qu'une fois les journaux du mois produits.
- Rouvrir un mois clôturé est réservé au **super admin**, avec un motif obligatoire.
:::

## Le calendrier du mois

| Quand | À faire |
| --- | --- |
| Les premiers jours du mois | Vérifier que toutes les caisses du mois précédent sont clôturées |
| | Saisir les dernières dépenses du mois précédent, avec leurs justificatifs |
| | Lancer les contrôles de clôture et corriger les « Bloquant » |
| | Produire les journaux, cocher les contrôles « À vérifier » |
| | Clôturer le mois, puis transmettre les fichiers à l'expert-comptable |

# Statistiques

![Statistiques : rentabilité](captures/si-21-statistiques.png)

Menu **Pilotage → Statistiques**, en quatre onglets : **Rentabilité**, **Activité et agences**, **Charges et leasing**, **Clients et risques**, pour les 4 agences.

- La période, l'agence, la catégorie et le véhicule se choisissent en haut ; **Comparer à N-1** ajoute la comparaison.
- Le **Classement des véhicules** trie par rentabilité, marge ou chiffre d'affaires.

:::info
Les exports des statistiques sont des **agrégats, sans colonne client**. Le classement nominatif des meilleurs clients est réservé au super admin.
:::

# Paramétrage

![Paramétrage : fiche société](captures/si-22-parametrage.png)

Menu **Administration → Paramétrage**. Le sous-menu de gauche donne accès à chaque rubrique.

Vous modifiez :

- les agences et leurs horaires ;
- les catégories ;
- les grilles tarifaires et les saisons ;
- les options facturables ;
- les moyens de paiement ;
- les fournisseurs.

![Catégories de véhicules : caution, franchise, kilométrage inclus](captures/si-23-categories.png)

![Grilles tarifaires, par catégorie, saison et durée](captures/si-24-grilles.png)

Vous consultez **en lecture seule** :

- les mentions des factures ;
- les taxes et le timbre ;
- la numérotation ;
- les réglages (réservation, tarification, contrats, états des lieux, facturation, notifications, relation client, approbations, sécurité, statistiques, parc, journaux, espace de stockage).

Ces éléments sont modifiés par le super admin. Les règles fiscales ne se saisissent qu'à partir d'une règle validée par l'expert-comptable.

:::tip
Avant une nouvelle saison, vérifiez que les grilles tarifaires couvrent toute la période : sans grille, une réservation ne peut pas être chiffrée.
:::

# Clients

- **Recherche de clients** : comme en agence, une recherche **exacte**, journalisée.
- Vous voyez les noms des clients dans les listes métier : réservations, contrats, factures.
- Le **carnet d'adresses** et les **exports de fichiers clients** sont réservés au super admin.
- **Recommandations** : une proposition de liste noire de votre part est soumise au super admin.

# L'espace client en ligne

:::info
Ce chapitre ne s'applique qu'après l'ouverture au public de l'espace client en ligne (lot 2).
:::

**Traiter les demandes.** Elles se traitent comme en agence (Guide de l'utilisateur d'agence, chapitre 16). Votre menu n'a pas la page « Aujourd'hui » : ouvrez une demande depuis votre notification, ou depuis la liste des réservations avec le filtre **Canal**, valeur **En ligne**.

**Remplir le catalogue.** Menu **Administration → Paramétrage**, fiche d'une catégorie, section **Catalogue en ligne** :

- **Photo** : PNG, JPEG ou WebP, 2 Mo au plus, en format paysage. Sans photo, une illustration neutre s'affiche ;
- **Exemples de modèles**, affichés suivis de « ou similaire » ;
- **Équipements** : 8 au plus ;
- **Présentation** : un texte court.

Une catégorie apparaît en ligne pour une agence si elle est active, si un véhicule de cette catégorie s'y trouve et si un tarif existe. Une catégorie manquante ? Vérifiez ces trois points.

**Horaires et téléphones.** Les clients lisent ceux du paramétrage des agences. Tenez-les à jour.

**Lire les avis.** Menu **Clients → Suivi clients**, bouton **Avis clients** : note moyenne, répartition et commentaires. Les avis ne sont pas publiés et ne comptent pas dans les recommandations.

# Vos droits et en cas de problème

## Vos droits

Un seul droit peut être assoupli pour votre profil : l'export de listes métier avec les noms des clients. L'assouplissement est une décision de la direction ; le responsable technique l'applique, et il est journalisé.

| Droit | Vous |
| --- | --- |
| Agir sur toutes les agences | Oui |
| Voir les noms des clients dans les listes métier | Oui |
| Produire les exports pour l'expert-comptable | Oui |
| Modifier le paramétrage (société, agences, catégories, tarifs, options, fournisseurs) | Oui |
| Gérer le parc : véhicules, documents, kilométrage, financements | Oui |
| Gérer la maintenance de toutes les agences : montants, fin et annulation des interventions, sinistres | Oui |
| Saisir et annuler les dépenses des véhicules | Oui |
| Consulter toutes les statistiques, les exporter en agrégats | Oui |
| Gérer les utilisateurs et leurs droits | Non |
| Consulter le journal d'audit | Non |
| Consulter le carnet d'adresses, exporter un fichier clients | Non |
| Exporter des listes métier avec les noms des clients | Non |
| Modifier les paramètres fiscaux, les mentions des factures et les réglages | Non |
| Approuver ou refuser les demandes | Non |
| Rouvrir une période d'export clôturée | Non |
| Exporter le classement nominatif des meilleurs clients | Non |
| Reprendre les données de l'ancien système | Non |

## En cas de problème

| Ce que vous voyez | Ce que vous faites |
| --- | --- |
| Clôture impossible | Un contrôle est **Bloquant**. Ouvrez le document signalé et corrigez-le, par exemple une caisse non clôturée |
| Un véhicule n'apparaît pas dans une réservation | Il est occupé (contrat, réservation, intervention, délai de préparation compris) ou indisponible (document échu). Consultez le **Planning** et la **Santé du parc** |
| Un transfert ne part pas | Une réservation est posée sur le trajet, ou l'assurance n'est pas valide : le message le dit |
| Une dépense est refusée | Son mois est clôturé : demandez au super admin de le rouvrir, avec un motif |
| Autre problème | Notez l'heure, l'écran et le message, puis prévenez le responsable technique |
