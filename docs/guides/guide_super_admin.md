# Guide du super admin

Pour : le super admin d'Aviator (direction).
Version de l'application : v1.0.0. Captures prises sur des données fictives.

Le [§14](#14-lespace-client-en-ligne) décrit l'espace client en ligne (lot 2). Il ne s'applique qu'après son ouverture au public.

Vous avez tous les droits de l'admin du siège : parc, maintenance, dépenses, avoirs, exports, statistiques, paramétrage courant. Ils sont décrits dans le [guide de l'admin du siège](guide_admin_siege.md). Les tâches du comptoir sont décrites dans le [guide de l'utilisateur d'agence](guide_utilisateur_agence.md).

Ce guide décrit ce qui vous est **réservé** :

- les approbations ;
- les utilisateurs ;
- le journal d'audit ;
- le carnet d'adresses et les exports de clients ;
- les paramètres fiscaux et les réglages ;
- la réouverture d'une période exportée ;
- la reprise des données ;
- le suivi des sauvegardes.

## Sommaire

1. [Se connecter avec la double authentification](#1-se-connecter-avec-la-double-authentification)
2. [Décider les approbations](#2-décider-les-approbations)
3. [Gérer les utilisateurs](#3-gérer-les-utilisateurs)
4. [Le journal d'audit](#4-le-journal-daudit)
5. [Carnet d'adresses et exports de clients](#5-carnet-dadresses-et-exports-de-clients)
6. [Liste noire](#6-liste-noire)
7. [Paramètres fiscaux et réglages](#7-paramètres-fiscaux-et-réglages)
8. [Rouvrir une période exportée](#8-rouvrir-une-période-exportée)
9. [Statistiques nominatives](#9-statistiques-nominatives)
10. [Import, reprise des données et sauvegardes](#10-import-reprise-des-données-et-sauvegardes)
11. [Votre menu](#11-votre-menu)
12. [Vos droits](#12-vos-droits)
13. [En cas de problème](#13-en-cas-de-problème)
14. [L'espace client en ligne](#14-lespace-client-en-ligne)

---

## 1. Se connecter avec la double authentification

La double authentification est **obligatoire** pour votre profil. Mise en place et perte du téléphone : voir le [guide de l'admin du siège, §1](guide_admin_siege.md#1-se-connecter-avec-la-double-authentification).

Sur votre smartphone, installez l'application avec la commande **Installer** du navigateur. Autorisez ensuite les notifications dans **Profil → Mes notifications**. Vous recevrez les demandes d'approbation où que vous soyez.

## 2. Décider les approbations

![Tableau de bord du super admin, avec une demande en attente](captures/sa-tableau-de-bord.png)

Les demandes arrivent :

- en haut du **Tableau de bord** ;
- dans le menu **Pilotage → Approbations**, avec un compteur ;
- en notification push sur votre smartphone.

Il y a cinq sortes de demandes :

- **une remise** au-delà du seuil fixé dans les règles d'approbation ;
- **une dérogation** pour louer à un client sur liste noire ;
- **une retenue sur caution**, avec le justificatif ;
- **une proposition de liste noire**, faite par une agence ou par l'admin ;
- **un transfert entre agences** : le véhicule, l'agence de départ, celle qui le demande, la date souhaitée et la distance. Accordé, le transfert peut partir ; refusé, le véhicule reste où il est.

Pour chaque demande :

1. **Ouvrir** : le document, le montant, le motif du demandeur, l'historique du client dans le réseau.
2. **Approuver**, avec un commentaire facultatif, ou **Refuser**, avec un motif **obligatoire**.

Le demandeur voit la réponse dans « Mes demandes au super admin » et reçoit une notification. Une décision ne se délègue pas. Seuls les super admins décident.

## 3. Gérer les utilisateurs

Menu **Administration → Utilisateurs et droits**.

- **+ Nouvel utilisateur** : nom complet, adresse e-mail, profil, agence par défaut (pour un utilisateur d'agence). Le titulaire reçoit par e-mail un lien pour choisir son mot de passe.
- **Désactiver** un compte (départ, absence longue) et le **Réactiver**. Un compte désactivé ne peut plus se connecter ; son historique est conservé.
- **Réinitialiser** le mot de passe : le titulaire reçoit un lien par e-mail. Vous ne voyez jamais son mot de passe.
- **Affecter en remplacement** : donnez à un utilisateur d'agence l'accès à une autre agence, du … au … inclus. **Mettre fin** arrête l'accès tout de suite.
- La colonne **2FA** montre qui a activé la double authentification.
- La matrice **Rôles et permissions** affiche les droits réellement réglés pour chaque profil.

Un changement de droits d'un profil est une décision de la direction, appliquée par le responsable technique.

## 4. Le journal d'audit

Menu **Administration → Journal d'audit**.

Il retrace :

- les modifications des documents ;
- les connexions et les événements de sécurité ;
- chaque consultation d'une donnée client sensible : carnet d'adresses, téléphone, recherche.

Les pastilles filtrent par type, par utilisateur et par jour. Cliquez sur une ligne pour voir son détail : avant et après, adresse IP et appareil. Le journal est en lecture seule. **Exporter** produit un fichier, et l'export est lui-même journalisé. Les valeurs sensibles (mots de passe, numéros complets) n'y sont jamais copiées.

## 5. Carnet d'adresses et exports de clients

Menu **Clients → Carnet d'adresses**. Il est **réservé au super admin**, et chaque consultation est journalisée.

- La liste des clients et leurs coordonnées, avec filtres.
- **Exporter en Excel** : le fichier clients complet. L'export est journalisé. Ne le copiez pas hors de l'entreprise, et jamais hors de Tunisie.

## 6. Liste noire

- Vous inscrivez directement un client sur liste noire, par une recommandation **Liste noire** (fiche du client ou menu **Clients → Recommandations**).
- Les propositions des agences et de l'admin vous arrivent en approbation (§2).
- **Vous seul** faites sortir un client de la liste noire, par une nouvelle recommandation.

## 7. Paramètres fiscaux et réglages

Menu **Administration → Paramétrage**.

- **Agences**, section « Place sur le schéma des transferts » : la position de l'agence sur le dessin du trajet (deux valeurs de 0 à 100), si sa ville n'est pas reconnue ou si deux agences sont dans la même ville. Sans valeur, l'agence est placée d'après sa ville.
- **Mentions des factures, Taxes, Timbre fiscal** : à saisir **seulement** à partir d'une règle validée par écrit par l'expert-comptable. Le **Rapport de configuration fiscale** résume ce qui est en vigueur, pour le cabinet.
- **Numérotation des factures** : le préfixe et le modèle des séries de factures et d'avoirs, avec l'aperçu du prochain numéro. Un changement exige le nom de la personne qui l'a décidé, et la numérotation reste continue. Le format avec l'année et la remise à zéro annuelle restent grisés tant qu'une nouvelle version du référentiel fiscal n'est pas confirmée par écrit par le cabinet.
- **Réglages** :
  - règles de réservation, de tarification et des contrats ;
  - états des lieux ;
  - facturation ;
  - notifications ;
  - relation client ;
  - **règles d'approbation** (seuils de remise) ;
  - sécurité ;
  - statistiques ;
  - conservation des journaux ;
  - espace de stockage.

Chaque modification est journalisée.

## 8. Rouvrir une période exportée

Menu **Finances → Exports comptables**, sur un mois clôturé : **Rouvrir la période**, avec un motif **obligatoire**.

La réouverture est journalisée. Prévenez l'expert-comptable : les journaux du mois seront produits de nouveau, avec une nouvelle version.

## 9. Statistiques nominatives

Dans **Statistiques**, le classement des meilleurs clients **avec leurs noms** ne s'exporte que par vous. L'export est journalisé. Les autres profils exportent des agrégats, sans colonne client.

## 10. Import, reprise des données et sauvegardes

Menu **Administration → Import et sauvegarde**.

- **Import des clients depuis Excel**, en quatre étapes :
  1. le fichier ;
  2. les colonnes ;
  3. le contrôle, qui n'écrit rien en base ;
  4. l'import.

  Le rapport liste les doublons, les fiches à compléter et les lignes rejetées.
- **Reprise des données de l'ancien outil**, avant la mise en service :
  - véhicules ;
  - financements ;
  - contrats en cours ;
  - cautions détenues ;
  - impayés.

  Chaque fichier est simulé avant l'import. Le **Rapprochement** compare les totaux repris à ceux de l'ancien outil, et l'**état à signer** se télécharge. La procédure complète est dans `docs/reprise/procedure_bascule.md`.
- **Sauvegardes** : la date de la dernière sauvegarde réussie, la liste des sauvegardes quotidiennes et mensuelles, et leur taille. Au-delà de 26 heures sans sauvegarde réussie, vous recevez une alerte. La sauvegarde et la restauration sont faites par le responsable technique.
- **Mes notifications** : **Envoyer une notification d'essai** vérifie que ce navigateur les reçoit.

## 11. Votre menu

<!-- menu:debut -->
- Pilotage : Tableau de bord, Approbations, Statistiques
- Opérations : Planning, Réservations, Contrats et états des lieux, Cautions
- Finances : Factures et avoirs, Encaissements et caisse, Impayés et relances, Exports comptables
- Parc : Véhicules, Santé du parc, Transferts entre agences, Leasing et financements, Maintenance et sinistres, Amendes, Dépenses et fournisseurs, Renouvellement du parc
- Clients : Recherche de clients, Carnet d’adresses, Recommandations, Suivi clients
- Administration : Paramétrage, Utilisateurs et droits, Journal d’audit, Import et sauvegarde
<!-- menu:fin -->

## 12. Vos droits

Les droits ci-dessous sont ceux du profil « Super admin », tels qu'ils sont réglés dans l'application. Ils sont vérifiés par un test automatique à chaque version.

<!-- droits:debut -->
| Droit | Vous |
| --- | --- |
| Gérer les utilisateurs et leurs droits | Oui |
| Consulter le journal d'audit | Oui |
| Agir sur toutes les agences | Oui |
| Consulter le carnet d'adresses (coordonnées en liste) | Oui |
| Exporter un fichier clients complet | Oui |
| Exporter des listes métier avec les noms des clients | Oui |
| Voir les noms des clients dans les listes métier | Oui |
| Envoyer des notifications groupées aux clients | Oui |
| Produire les exports pour l'expert-comptable | Oui |
| Modifier le paramétrage (société, agences, catégories, tarifs, options, fournisseurs) | Oui |
| Modifier les paramètres fiscaux et les mentions des factures | Oui |
| Modifier les réglages (réservation, tarification, facturation, approbations, notifications, sécurité) | Oui |
| Gérer le parc : véhicules, documents, kilométrage, financements | Oui |
| Approuver ou refuser les demandes (remises, dérogations) | Oui |
| Gérer la maintenance de toutes les agences : montants, fin et annulation des interventions, sinistres | Oui |
| Saisir et annuler les dépenses des véhicules | Oui |
| Rouvrir une période d’export clôturée (motif obligatoire) | Oui |
| Consulter toutes les statistiques (rentabilité, charges, clients, 4 agences) | Oui |
| Consulter l’activité de son agence (statistiques) | Oui |
| Exporter les statistiques en agrégats, sans colonne client | Oui |
| Exporter le classement nominatif des meilleurs clients (journalisé) | Oui |
| Reprendre les données de l’ancien système (véhicules, financements, contrats en cours, cautions, impayés) | Oui |
<!-- droits:fin -->

« Envoyer des notifications groupées aux clients » est un droit réservé pour plus tard : aucun écran ne permet encore d'envoi groupé. Les seules notifications reçues par les clients sont celles de leurs propres locations, une fois l'espace client ouvert (§14).

## 13. En cas de problème

- **Approbation non reçue sur le smartphone** : vérifiez **Profil → Mes notifications** et envoyez une notification d'essai. La demande reste visible sur le tableau de bord.
- **Alerte « Sauvegarde manquante »** : prévenez le responsable technique le jour même.
- **Un utilisateur a perdu son téléphone de double authentification** : il se connecte avec un code de récupération. Sinon, le responsable technique réinitialise sa double authentification, après vérification de son identité.
- **Autre problème** : notez l'heure, l'écran et le message, puis prévenez le responsable technique.

## 14. L'espace client en ligne

**Ouvrir ou fermer.** Menu **Administration → Paramétrage**, page **Espace client** :

- **Espace client ouvert au public** : décochée, toutes les pages répondent « page introuvable ». C'est aussi la façon la plus rapide de fermer en cas de problème ;
- **Confirmer sans l'agence** : décochée, l'agence valide chaque demande ;
- **Demande en attente expirée après**, **Modification et annulation en ligne jusqu'à**, **Heure des rappels de la veille** : délais et heure appliqués aux clients ;
- **Conditions de réservation en ligne** et **Politique de confidentialité** : les deux textes. Cochez **Conditions et politique de confidentialité publiées** seulement **après validation écrite du conseil juridique**. Tant que la case est décochée, personne ne peut créer de compte.

N'ouvrez pas l'espace avant l'accord du responsable technique : la liste des préalables est dans `docs/mise_en_ligne_espace_client.md`.

**Le site public.** Il présente Aviator aux visiteurs et s'ouvre séparément, par la case **Site public ouvert** de la même page. Si l'espace client est fermé, le site affiche les agences, leurs téléphones et les catégories, sans compte ni réservation en ligne.

Pour ouvrir le site la première fois, dans cet ordre : complétez et publiez les pages, dont les mentions légales ; vérifiez dans le paramétrage les téléphones et horaires des agences, les cautions et les franchises, qui deviennent publics ; puis cochez **Site public ouvert**. Pour le fermer, décochez la case : l'effet est immédiat.

- **Site public : pages** (même menu) : atouts de l'accueil, engagements, chiffres clés, services, à propos, questions fréquentes et mentions légales. **Enregistrer** garde un brouillon, que les visiteurs ne voient pas ; **Aperçu du brouillon** le montre ; **Enregistrer et publier** le met en ligne. Une page qui contient encore « [À remplacer] » ne se publie pas.
- **Engagements et chiffres clés** (pages « Accueil : nos engagements » et « Accueil : chiffres clés ») : quatre au plus, affichés sous le bandeau de l'accueil. Chacun exige une **source interne** (registre, statistiques du parc, conditions de location…), jamais affichée : n'écrivez aucun chiffre ni engagement que vous ne pouvez pas prouver. Une page non publiée n'apparaît pas.
- **Nos services** : une carte par service, seize au plus. Pour chaque service, choisissez une **icône** dans la liste et, s'il se traite sur devis (longue durée, chauffeur, transfert, livraison, entreprise), un **sujet du devis** : la carte affiche alors « Demander un devis », qui ouvre le formulaire de contact avec ce sujet déjà choisi. Sans sujet, la carte n'a pas de lien. Ces services ne se réservent pas en ligne.
- **Site public : avis** : un avis client par ligne, avec le prénom, l'initiale du nom (jamais le nom complet), l'agence, la note, le texte, la date et l'origine. **Publier exige la date de l'accord du client**, que vous gardez par écrit ; un avis publié ne peut pas perdre cette date sans être d'abord retiré. N'écrivez jamais d'avis inventé : les exemples fictifs restent non publiés. **Aperçu de l'accueil** montre tous les avis, les non publiés marqués « Non publié ». La section « Avis de nos clients » n'apparaît qu'avec au moins un avis publié (six au plus, les plus récents).
- **Site public : offres** : titre, texte, image, dates. Une offre publiée disparaît d'elle-même après sa date de fin. Elle **ne change aucun prix** : pour une vraie remise, modifiez d'abord la grille tarifaire. Modifier une offre déjà publiée change le site aussitôt.
- **Texte dans une image** : une personne qui utilise un lecteur d'écran ne l'entend pas. Écrivez aussi le prix, les dates ou les conditions d'une affiche dans le texte de la page ou de l'offre.
- **Photos** (catégories, pages, offres) : déposez un JPEG, PNG ou WebP de 2 Mo au plus. L'application la réduit, la met dans le bon sens et retire ses informations cachées, dont le lieu de prise de vue. Les photos déposées avant cette version sont converties au prochain enregistrement de leur fiche.
- **Formulaire de contact** : case **Formulaire de contact des visiteurs ouvert**, décochée par défaut. Ne la cochez qu'après la déclaration à l'INPDP et la publication de la politique de confidentialité. Les messages arrivent dans **Clients → Suivi clients** de l'agence choisie et sont supprimés après la durée réglée (12 mois par défaut).
- **Adresses des pages** : Nos services (`/services`), À propos (`/a-propos`), Questions fréquentes (`/questions-frequentes`) et Mentions légales (`/mentions-legales`). Le lien d'une page apparaît en bas du site quand elle est publiée, et disparaît quand vous la retirez.
- **Caractéristiques des catégories** (Paramétrage › Catégories, section « Caractéristiques ») : places, grandes valises, portes, boîte, carburant, climatisation, une mention courte (« La plus demandée ») et une galerie de six photos de modèles au plus, chacune avec son nom. Les filtres de la page « Nos véhicules » ne proposent que les valeurs saisies : une catégorie sans boîte renseignée n'apparaît pas quand le visiteur filtre par boîte. Les photos de constructeurs ne se publient qu'avec le droit d'usage confirmé par la direction (Q125).
- **Nos véhicules et Tarifs** (`/vehicules-de-location`, `/tarifs`) : ces pages se remplissent seules à partir des catégories et des grilles. Le prix affiché est le plus bas prix par jour hors taxes des saisons à venir ; le devis donne le prix exact.
- **Bouton WhatsApp** : réglage **Numéro WhatsApp du site** de la même page. Vide, le bouton n'apparaît pas. Ce n'est qu'un lien : aucune donnée ne part tant que le visiteur ne clique pas.
- **Sujet des messages** : le visiteur choisit un sujet (location, longue durée, avec chauffeur, transfert, livraison, entreprise, autre), affiché avec son message dans **Suivi clients**.
- **Pages des catégories et des agences** : elles se créent seules à partir du paramétrage. Une catégorie a sa page si elle est active, avec un prix en cours et au moins un véhicule au parc dans une agence active. Le kilométrage inclus et la franchise n'y figurent que s'ils sont saisis dans la catégorie.

**Supprimer les données d'un client qui le demande.** Menu **Clients → Suivi clients**, bouton **Suppressions de compte**, avec le nombre de demandes en attente. Le compte est déjà fermé. Avant l'échéance affichée, cliquez sur **Effacer les données**. L'effacement est **définitif**. Les factures, les contrats et les cautions sont conservés, avec l'identité imprimée sur les contrats.

**Demandes et avis.** Le traitement des demandes est décrit dans le [guide de l'utilisateur d'agence, §18](guide_utilisateur_agence.md#18-les-demandes-de-lespace-client) ; le catalogue et les avis, dans le [guide de l'admin du siège, §16](guide_admin_siege.md#16-lespace-client-en-ligne).
