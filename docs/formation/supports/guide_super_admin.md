# Avant de commencer

## À qui s'adresse ce guide

Ce guide est destiné au **super admin** d'Aviator : la direction.

Vous avez tous les droits de l'admin du siège : parc, maintenance, dépenses, avoirs, exports, statistiques, paramétrage courant. Ils sont décrits dans le **Guide de l'admin du siège**. Les tâches du comptoir sont décrites dans le **Guide de l'utilisateur d'agence**.

Ce guide décrit ce qui vous est **réservé** :

- les approbations : remises, dérogations, retenues sur caution, listes noires, transferts entre agences ;
- les utilisateurs et leurs accès ;
- le journal d'audit ;
- le carnet d'adresses et les exports de clients ;
- les paramètres fiscaux et les réglages ;
- la réouverture d'une période exportée ;
- les statistiques nominatives ;
- l'import, la reprise des données et le suivi des sauvegardes ;
- l'ouverture de l'espace client et du site public (lot 2).

:::info
- Les captures de ce guide sont prises sur des **données fictives**. Les noms et adresses des utilisateurs sont floutés.
- Les libellés en **gras** sont ceux que vous lisez à l'écran.
:::

## Vos responsabilités particulières

:::warn
- **Une décision ne se délègue pas.** Seuls les super admins approuvent ou refusent une demande.
- **Les règles fiscales** (taxes, timbre, mentions, numérotation) ne se saisissent qu'à partir d'une règle validée **par écrit** par l'expert-comptable.
- **Le fichier clients** ne sort pas de l'entreprise, et jamais de Tunisie.
:::

# Se connecter

La double authentification est **obligatoire** pour votre profil.

1. À la première connexion, l'application affiche un QR code. Scannez-le avec une application d'authentification de votre smartphone (Google Authenticator, Microsoft Authenticator…).
2. Saisissez le code à 6 chiffres affiché par cette application.
3. **Notez les codes de récupération** et rangez-les en lieu sûr, hors du smartphone.
4. Aux connexions suivantes : mot de passe, puis code du moment.

Téléphone perdu : connectez-vous avec un code de récupération, puis, dans **Profil**, cliquez sur **Régénérer les codes de récupération**. Sans code, le responsable technique réinitialise votre double authentification, après avoir vérifié votre identité.

## Sur votre smartphone

1. Ouvrez l'application dans le navigateur du smartphone, puis utilisez la commande **Installer** du navigateur.
2. Dans **Profil → Mes notifications**, autorisez les notifications.
3. Cliquez sur **Envoyer une notification d'essai** : elle doit arriver sur le téléphone.

Vous recevrez ainsi les demandes d'approbation où que vous soyez. Le texte d'une notification ne contient jamais de donnée personnelle.

## Votre menu

| Groupe | Entrées |
| --- | --- |
| Pilotage | Tableau de bord, Approbations, Statistiques |
| Opérations | Planning, Réservations, Contrats et états des lieux, Cautions |
| Finances | Factures et avoirs, Encaissements et caisse, Impayés et relances, Exports comptables |
| Parc | Véhicules, Santé du parc, Transferts entre agences, Leasing et financements, Maintenance et sinistres, Amendes, Dépenses et fournisseurs, Renouvellement du parc |
| Clients | Recherche de clients, Carnet d'adresses, Recommandations, Suivi clients |
| Administration | Paramétrage, Utilisateurs et droits, Journal d'audit, Import et sauvegarde |

# Décider les approbations

![Tableau de bord du super admin, avec les demandes en attente en haut](captures/sa-01-tableau-de-bord.png)

Les demandes arrivent :

- en haut du **Tableau de bord**, avec les boutons **Refuser** et **Approuver** ;
- dans le menu **Pilotage → Approbations**, avec un compteur ;
- en notification push sur votre smartphone.

![Liste des demandes d'approbation](captures/sa-02-approbations.png)

## Les cinq sortes de demandes

| Demande | D'où elle vient | Ce que votre décision change |
| --- | --- | --- |
| Remise | Une réservation dont la remise dépasse le seuil des règles d'approbation | Approuvée, le départ peut se faire avec la remise |
| Dérogation | Une location pour un client sur liste noire | Approuvée, le contrat peut être conclu |
| Retenue sur caution | Un agent, avec le justificatif | Approuvée, l'agent applique la retenue puis restitue le reste |
| Liste noire | Une proposition d'une agence ou de l'admin | Approuvée, la liste noire s'applique dans les 4 agences |
| Transfert entre agences | Une agence qui demande le véhicule d'une autre | Accordé, le transfert peut partir ; refusé, le véhicule reste où il est |

## Décider

1. **Ouvrez** la demande : le document, le montant, le motif du demandeur, l'historique du client dans le réseau (pour un transfert : le véhicule, l'agence de départ, celle qui le demande, la date souhaitée et la distance).
2. **Approuver**, avec un commentaire facultatif, ou **Refuser**, avec un motif **obligatoire**.

![Une demande de transfert entre agences](captures/sa-03-approbation-transfert.png)

![Une proposition de liste noire, avec l'historique du client](captures/sa-04-approbation-liste-noire.png)

Le demandeur voit la réponse dans « Mes demandes au super admin » et reçoit une notification.

:::stop
Un refus sans motif est impossible.
:::

# Gérer les utilisateurs

![Utilisateurs et droits](captures/sa-05-utilisateurs.png)

Menu **Administration → Utilisateurs et droits**.

- **+ Nouvel utilisateur** : nom complet, adresse e-mail, profil, agence par défaut (pour un utilisateur d'agence). Le titulaire reçoit par e-mail un lien pour choisir son mot de passe.
- **Désactiver** un compte (départ, absence longue) et le **Réactiver**. Un compte désactivé ne peut plus se connecter ; son historique est conservé.
- **Réinitialiser** le mot de passe : le titulaire reçoit un lien par e-mail. Vous ne voyez jamais son mot de passe.
- **Affecter en remplacement** : donnez à un utilisateur d'agence l'accès à une autre agence, du … au … inclus. **Mettre fin** arrête l'accès tout de suite.
- La colonne **2FA** montre qui a activé la double authentification.
- La matrice **Rôles et permissions** affiche les droits réellement réglés pour chaque profil.

![Créer un utilisateur](captures/sa-06-utilisateur-creer.png)

:::info
Un changement de droits d'un profil est une décision de la direction, appliquée par le responsable technique.
:::

## Les trois profils

| Profil | Pour qui | Périmètre |
| --- | --- | --- |
| Utilisateur d'agence | Les agents du comptoir | Son agence ; les autres en lecture (disponibilités, planning) |
| Admin du siège | Le siège | Les 4 agences ; parc, maintenance, dépenses, avoirs, exports, paramétrage courant |
| Super admin | La direction | Tout, dont les approbations, les utilisateurs, l'audit, le carnet d'adresses et les paramètres fiscaux |

# Le journal d'audit

![Journal d'audit](captures/sa-07-journal.png)

Menu **Administration → Journal d'audit**. Il retrace :

- les modifications des documents ;
- les connexions et les événements de sécurité ;
- chaque consultation d'une donnée client sensible : carnet d'adresses, téléphone, recherche ;
- les accès refusés.

Les pastilles filtrent par type (Données clients, Approbations, Accès refusé, Modification, Finance, Droits, Sécurité), par utilisateur et par jour. Cliquez sur une ligne pour voir son détail : avant et après, adresse IP et appareil.

Le journal est en lecture seule. **Exporter** produit un fichier, et l'export est lui-même journalisé. Les valeurs sensibles (mots de passe, numéros complets) n'y sont jamais copiées.

# Carnet d'adresses et exports de clients

![Carnet d'adresses (téléphones et e-mails floutés dans ce guide)](captures/sa-08-carnet.png)

Menu **Clients → Carnet d'adresses**. Il est **réservé au super admin**, et chaque consultation est journalisée.

- La liste des clients et leurs coordonnées, avec filtres (segment, agence, type, recommandation, consentement).
- **Exporter en Excel** : le fichier clients complet. L'export est journalisé.

:::warn
Ne copiez pas le fichier clients hors de l'entreprise, et jamais hors de Tunisie. Supprimez-le dès qu'il n'est plus utile.
:::

# Liste noire

![Recommandations : une proposition de liste noire attend votre décision](captures/sa-16-recommandations.png)

- Vous inscrivez directement un client sur liste noire, par une recommandation **Liste noire** (fiche du client ou menu **Clients → Recommandations**). Elle s'applique tout de suite dans les 4 agences.
- Les propositions des agences et de l'admin vous arrivent en approbation (chapitre 3), et en haut de la page des recommandations (**Valider la liste noire** ou **Refuser**).
- **Vous seul** faites sortir un client de la liste noire, par une nouvelle recommandation.

# Paramètres fiscaux et réglages

Menu **Administration → Paramétrage**.

## Les paramètres fiscaux

![Codes fiscaux et TVA](captures/sa-09-taxes.png)

**Mentions des factures, Taxes, Timbre fiscal** : à saisir **seulement** à partir d'une règle validée par écrit par l'expert-comptable.

![Rapport de configuration fiscale](captures/sa-10-rapport-fiscal.png)

Le **Rapport de configuration fiscale** résume ce qui est en vigueur, pour le cabinet : il s'exporte (**Exporter**) ou s'imprime (**Version imprimable**).

## La numérotation des factures

![Numérotation des factures](captures/sa-11-numerotation.png)

Le préfixe et le modèle des séries de factures et d'avoirs, avec l'aperçu du prochain numéro. Un changement exige le nom de la personne qui l'a décidé, et la numérotation reste continue.

:::stop
Le format avec l'année et la remise à zéro annuelle restent grisés tant qu'une nouvelle version du référentiel fiscal n'est pas confirmée par écrit par le cabinet.
:::

## Les réglages

- règles de réservation, de tarification et des contrats ;
- états des lieux ;
- facturation ;
- notifications ;
- relation client ;
- **règles d'approbation** (seuil de remise) ;
- sécurité ;
- statistiques (dont les seuils du renouvellement du parc) ;
- **parc** (santé, sinistres, amendes, transferts, check-list mécanique, angles des photos) ;
- conservation des journaux ;
- espace de stockage ;
- espace client (lot 2).

![Règles d'approbation : le seuil de remise](captures/sa-12-reglages-approbations.png)

![Réglages du parc](captures/sa-13-reglages-parc.png)

Les réglages « Parc » :

| Réglage | Valeur par défaut |
| --- | --- |
| Échéance d'assurance, de visite ou de vignette signalée | 30 jours avant |
| Fin de leasing ou de crédit signalée | 90 jours avant |
| Relance de l'assureur sans nouvelle d'un sinistre | 15 jours |
| Alerte avant l'échéance de paiement d'une amende | 7 jours |
| Tolérance d'écart de kilométrage d'un transfert | 50 km |
| Check-list mécanique au retour | Pneus, Freins, Niveaux, Voyants du tableau de bord (à confirmer avec les agences) |
| Angles des photos | Avant, Arrière, Côté gauche, Côté droit, Compteur, Intérieur |

Chaque modification est journalisée.

# Rouvrir une période exportée

Menu **Finances → Exports comptables**, sur un mois clôturé : **Rouvrir la période**, avec un motif **obligatoire**.

La réouverture est journalisée. Prévenez l'expert-comptable : les journaux du mois seront produits de nouveau, avec une nouvelle version.

# Statistiques et renouvellement

- Dans **Statistiques**, le classement des meilleurs clients **avec leurs noms** ne s'exporte que par vous. L'export est journalisé. Les autres profils exportent des agrégats, sans colonne client.
- Dans **Parc → Renouvellement du parc**, **Saisir les prix de revente** : le prix de revente estimé de chaque véhicule, utilisé par la fiche de décision « garder ou céder ».

# Import, reprise des données et sauvegardes

![Import et sauvegarde](captures/sa-14-import-sauvegarde.png)

Menu **Administration → Import et sauvegarde**.

**Import des clients depuis Excel**, en quatre étapes :

1. le fichier ;
2. les colonnes ;
3. le contrôle, qui n'écrit rien en base ;
4. l'import.

Le rapport liste les clients importés, les doublons, les fiches à compléter et les lignes rejetées.

**Reprise des données de l'ancien outil**, avant la mise en service : véhicules, financements, contrats en cours, cautions détenues, impayés. Chaque fichier est simulé avant l'import. Le **Rapprochement** compare les totaux repris à ceux de l'ancien outil, et l'**état à signer** se télécharge.

**Sauvegardes** : la date de la dernière sauvegarde réussie, la liste des sauvegardes quotidiennes et mensuelles, et leur taille. Au-delà de 26 heures sans sauvegarde réussie, vous recevez une alerte. La sauvegarde et la restauration sont faites par le responsable technique.

# L'espace client et le site public

:::info
Ce chapitre concerne le lot 2. N'ouvrez rien avant l'accord du responsable technique : la liste des préalables est tenue par lui.
:::

![Réglages de l'espace client et du site public](captures/sa-15-espace-client.png)

**Ouvrir ou fermer.** Menu **Administration → Paramétrage**, page **Espace client** :

- **Espace client ouvert au public** : décochée, toutes les pages répondent « page introuvable ». C'est aussi la façon la plus rapide de fermer en cas de problème ;
- **Confirmer sans l'agence** : décochée, l'agence valide chaque demande ;
- **Demande en attente expirée après**, **Modification et annulation en ligne jusqu'à**, **Heure des rappels de la veille** : délais et heure appliqués aux clients ;
- **Conditions de réservation en ligne** et **Politique de confidentialité** : cochez **Conditions et politique de confidentialité publiées** seulement **après validation écrite du conseil juridique**. Tant que la case est décochée, personne ne peut créer de compte.

**Le site public** s'ouvre séparément, par la case **Site public ouvert**. Pour l'ouvrir la première fois, dans cet ordre :

1. complétez et publiez les pages, dont les mentions légales ;
2. vérifiez dans le paramétrage les téléphones et horaires des agences, les cautions et les franchises, qui deviennent publics ;
3. cochez **Site public ouvert**.

Pour le fermer, décochez la case : l'effet est immédiat.

| Rubrique | L'essentiel |
| --- | --- |
| Site public : pages | **Enregistrer** garde un brouillon ; **Aperçu du brouillon** le montre ; **Enregistrer et publier** le met en ligne. Une page qui contient encore « [À remplacer] » ne se publie pas |
| Engagements et chiffres clés | Quatre au plus, chacun avec une **source interne**. N'écrivez rien que vous ne pouvez pas prouver |
| Nos services | Une carte par service, seize au plus, avec une icône et, sur devis, un sujet |
| Site public : avis | Prénom et initiale du nom seulement. **Publier exige la date de l'accord du client**. Jamais d'avis inventé |
| Site public : offres | Elles **ne changent aucun prix** : modifiez d'abord la grille tarifaire |
| Formulaire de contact | Fermé par défaut. Ne l'ouvrez qu'après la déclaration à l'INPDP et la publication de la politique de confidentialité |
| Bouton WhatsApp | Réglage **Numéro WhatsApp du site** ; vide, le bouton n'apparaît pas |

**Supprimer les données d'un client qui le demande.** Menu **Clients → Suivi clients**, bouton **Suppressions de compte**. Avant l'échéance affichée, cliquez sur **Effacer les données**. L'effacement est **définitif**. Les factures, les contrats et les cautions sont conservés.

# Vos droits et en cas de problème

## Vos droits

Vous avez tous les droits de l'application. « Envoyer des notifications groupées aux clients » est un droit réservé pour plus tard : aucun écran ne permet encore d'envoi groupé.

## En cas de problème

| Situation | Ce que vous faites |
| --- | --- |
| Approbation non reçue sur le smartphone | Vérifiez **Profil → Mes notifications** et envoyez une notification d'essai. La demande reste visible sur le tableau de bord |
| Alerte « Sauvegarde manquante » | Prévenez le responsable technique le jour même |
| Un utilisateur a perdu son téléphone de double authentification | Il se connecte avec un code de récupération. Sinon, le responsable technique réinitialise sa double authentification, après vérification de son identité |
| Un agent quitte l'entreprise | **Désactiver** son compte le jour même ; son historique reste |
| Autre problème | Notez l'heure, l'écran et le message, puis prévenez le responsable technique |
