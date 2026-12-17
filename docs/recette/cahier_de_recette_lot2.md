# Cahier de recette — lot 2, espace client

Pour : les agents des 4 agences, le super admin et le responsable technique qui anime la recette.

| Élément | Valeur |
| --- | --- |
| Version recettée | Affichée en bas de « Mon profil » |
| Environnement | Recette, deux adresses : back-office et espace client (`docs/mise_en_ligne_espace_client.md` §2) |
| Données | Clients de test seulement. N'envoyez aucune vraie pièce d'identité |
| Anomalies | Registre `docs/recette/anomalies.md` |

Mode d'emploi : celui du cahier du lot 1 (`docs/recette/cahier_de_recette_lot1.md` §1). Il faut au moins deux personnes : une joue le client sur son téléphone, l'autre l'agence.

## 1. Scénarios du cahier des charges

| N° | Scénario | Étapes en recette | Résultat attendu | Test automatisé | Résultat | Date, testeur |
| --- | --- | --- | --- | --- | --- | --- |
| 17 | Réservation en ligne et au comptoir en même temps | Laisser un seul véhicule libre dans une catégorie. Le client réserve en ligne et l'agent au comptoir, à la même seconde | Une seule réservation aboutit ; l'autre reçoit un message clair | `tests/Feature/Concurrency/OnlineReservationConcurrencyTest.php` | ☐ Conforme ☐ Anomalie n° … | |
| 18 | Client ouvrant le document d'un autre | Le client A copie l'adresse de son contrat, de sa facture et de son reçu de caution ; le client B, connecté, les ouvre | « Page introuvable » à chaque fois | `tests/Feature/Client/MyRentalsTest.php`, `tests/Feature/Client/MyBillingTest.php`, `tests/Feature/Client/ClientSecurityTest.php` | ☐ Conforme ☐ Anomalie n° … | |
| 20 | Client sur liste noire réservant en ligne | Inscrire un client de test sur liste noire, rattacher son compte, puis réserver | Écran « Contactez l'agence pour finaliser », sans motif ; aucune réservation créée ; refus visible au journal d'audit | `tests/Feature/Client/OnlineBookingTest.php` | ☐ Conforme ☐ Anomalie n° … | |

## 2. Parcours du client et de l'agence

| N° | Le client | L'agence | Résultat attendu | Résultat | Date, testeur |
| --- | --- | --- | --- | --- | --- |
| P1 | Crée son compte par e-mail | — | Code reçu par e-mail ; compte ouvert | ☐ Conforme ☐ Anomalie n° … | |
| P2 | Déjà client : saisit son numéro de pièce | Vérifie, puis valide le rattachement | Le client voit ses locations **après** la validation seulement | ☐ Conforme ☐ Anomalie n° … | |
| P3 | Réserve une catégorie avec une option | Complète la fiche, puis confirme | Prix identique au devis ; client prévenu | ☐ Conforme ☐ Anomalie n° … | |
| P4 | Réserve | Refuse, avec un motif | Client prévenu, sans le motif ; véhicule de nouveau libre | ☐ Conforme ☐ Anomalie n° … | |
| P5 | Réserve | Ne répond pas jusqu'à l'échéance (réduire le délai dans les réglages) | Demande expirée ; client prévenu | ☐ Conforme ☐ Anomalie n° … | |
| P6 | Modifie, puis annule avant la date limite | Lit la notification | Changement immédiat, prix recalculé | ☐ Conforme ☐ Anomalie n° … | |
| P7 | Demande une annulation après la date limite | Accepte | Réservation annulée seulement après l'accord | ☐ Conforme ☐ Anomalie n° … | |
| P8 | Photographie une pièce **fictive** et l'envoie | Tente le départ, puis vérifie la pièce | Départ refusé avant la vérification, possible après | ☐ Conforme ☐ Anomalie n° … | |
| P9 | Demande une prolongation | Accepte | Nouvelle date de retour et prix recalculé | ☐ Conforme ☐ Anomalie n° … | |
| P10 | Écrit un message, puis une réclamation | Répond, puis clôt | Réponse lue par le client, sans le nom de l'agent | ☐ Conforme ☐ Anomalie n° … | |
| P11 | Télécharge facture et reçu de caution ; donne son avis | L'admin lit l'avis | PDF lisibles sur le téléphone ; avis absent des pages publiques | ☐ Conforme ☐ Anomalie n° … | |
| P12 | Télécharge ses données, puis supprime son compte | Le super admin efface les données | Compte fermé tout de suite ; factures et contrats conservés | ☐ Conforme ☐ Anomalie n° … | |

## 2 bis. Site public de présentation

À faire **espace client fermé**, puis à reprendre espace client ouvert. Sur un téléphone et sur un ordinateur.

| N° | Geste | Résultat attendu | Résultat | Date, testeur |
| --- | --- | --- | --- | --- |
| W1 | Le super admin complète « À propos », l'enregistre, puis la publie | Invisible au public avant la publication, visible à la visite suivante | ☐ Conforme ☐ Anomalie n° … | |
| W2 | Le super admin publie une offre avec une photo prise au téléphone, puis la retire | Photo dans le bon sens ; l'offre apparaît, puis disparaît ; aucun prix ne change | ☐ Conforme ☐ Anomalie n° … | |
| W3 | Un visiteur cherche une catégorie, puis une agence | Prix, téléphone, adresse et horaires exacts | ☐ Conforme ☐ Anomalie n° … | |
| W4 | Un visiteur écrit à Sfax | Message et alerte à l'agence de Sfax, pas aux autres agences ; « Marquer traité » le classe | ☐ Conforme ☐ Anomalie n° … | |
| W5 | Le super admin ferme le site | Pages introuvables aussitôt | ☐ Conforme ☐ Anomalie n° … | |
| W6 | Sur un téléphone en 4G, ouvrir l'accueil et une catégorie | Moins de 3 secondes | ☐ Conforme ☐ Anomalie n° … | |

## 3. Téléphones et notifications

Sur l'adresse de l'espace client en HTTPS. Sur iPhone (iOS 16.4 ou plus), ajouter d'abord le site à l'écran d'accueil et l'ouvrir depuis l'icône.

| Contrôle | Android (modèle, version) | iPhone (modèle, version) |
| --- | --- | --- |
| Accueil, résultats, devis : lisibles, sans défilement de côté | ☐ | ☐ |
| Champs de date et d'heure utilisables | ☐ | ☐ |
| Appareil photo proposé pour « Mes documents » | ☐ | ☐ |
| PDF d'une facture ouvert | ☐ | ☐ |
| Ajout à l'écran d'accueil | ☐ | ☐ |
| « Ce téléphone » activé | ☐ | ☐ |
| Notification reçue quand l'agence confirme, téléphone verrouillé | ☐ | ☐ |
| Texte sans nom, montant ni date | ☐ | ☐ |
| Un appui ouvre « Mes locations » | ☐ | ☐ |
| Rappel reçu la veille du départ, à l'heure réglée | ☐ | ☐ |
| Accueil affiché en moins de 3 secondes en 4G (durée mesurée) | … s | … s |

## 4. Lecteur d'écran

Un parcours avec **TalkBack** (Android) ou **VoiceOver** (iPhone) : rechercher, choisir une catégorie, réserver, annuler.

| Contrôle | Résultat |
| --- | --- |
| Chaque champ annonce son nom, et son erreur s'il y en a une | ☐ Conforme ☐ Anomalie n° … |
| Chaque bouton « Choisir » annonce sa catégorie | ☐ Conforme ☐ Anomalie n° … |
| Le résultat de la réservation est lu dès l'arrivée sur la page | ☐ Conforme ☐ Anomalie n° … |

## 5. Conclusion

| Rôle | Nom | Date | Signature |
| --- | --- | --- | --- |
| Super admin (direction d'Aviator) | [À COMPLÉTER — Q2] | | |
| Responsable technique | Hafedh | | |
