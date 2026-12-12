# Espace client et site web d'Aviator — ce dont nous avons besoin

> À l'attention de la direction d'Aviator, et du conseil juridique pour la partie 3.
> Envoyé par le responsable technique, le 12/12/2026.

Le développement du lot 2 a commencé : l'**espace client**, où vos clients créent leur compte, réservent sans payer en ligne et suivent leurs locations, leurs factures et leurs cautions. Il ne sera ouvert au public qu'après la mise en service de l'application de gestion (lot 1).

Nous vous proposons aussi d'y ajouter un **site public de présentation** d'Aviator (partie 4) : c'est une demande en plus du cahier des charges, qui demande votre accord.

## 1. Vos décisions sur le fonctionnement

| N° | Question | Ce qui sera appliqué sans réponse |
| --- | --- | --- |
| Q115 | À quelle adresse les clients trouveront-ils l'espace client ? Avez-vous déjà un site web, et doit-il être remplacé ou renvoyer vers l'espace client ? | `reservation.aviator.tn`, distincte de l'application de gestion (`gestion.aviator.tn`) |
| Q22 | Une réservation faite en ligne est-elle confirmée tout de suite, ou après accord de l'agence ? Jusqu'à quand le client peut-il la modifier ou l'annuler lui-même ? | Accord de l'agence, sans réponse la demande expire au bout de 24 h ; modification et annulation en ligne jusqu'à 48 h avant le départ, ensuite par l'agence |
| Q117 | Un client inscrit avec son seul numéro de téléphone (nous n'envoyons pas de SMS, le numéro ne peut pas être vérifié) : sa réservation attend-elle son premier passage à l'agence ? | Oui ; l'inscription par e-mail est recommandée à l'écran |
| Q118 | Qui traite les demandes de suppression de compte, et dans quel délai ? | Le super admin, sous 30 jours ; les factures, contrats et cautions restent conservés pendant la durée légale |
| Q5 | L'espace client doit-il exister aussi en anglais ou en arabe (clientèle touristique à Djerba) ? | Français seul ; une langue ajoutée sera chiffrée à part |
| Q7 | Quand souhaitez-vous ouvrir l'espace client ? | Après la mise en service du lot 1 et la recette de l'espace client |

## 2. Les contenus à fournir

| N° | Contenu | Ce qui sera affiché sans réponse |
| --- | --- | --- |
| Q6 | Logo d'Aviator et charte graphique (couleurs, police si vous en avez une) | Le nom « Aviator » en texte, aux couleurs actuelles de l'application |
| Q116 | Pour chaque catégorie de véhicules : une ou deux photos, les équipements (climatisation, boîte automatique, nombre de places…) et des exemples de modèles | Visuels neutres et textes provisoires, marqués « à remplacer » |
| — | Pour chaque agence : une photo de la façade ou du comptoir, l'adresse exacte, le téléphone affiché au public | Adresse et horaires saisis dans le paramétrage, sans photo |

Envoyez les photos dans leur taille d'origine : l'application les redimensionne. Vérifiez que vous avez le droit de les publier (photos prises par vous, ou achetées avec une licence). Aucune photo de client ni de plaque d'immatriculation lisible.

## 3. Les textes juridiques (bloquants pour l'ouverture)

| N° | Élément | Pourquoi |
| --- | --- | --- |
| Q23 | Conditions de réservation en ligne et politique de confidentialité, validées par le conseil juridique | Le client les accepte en créant son compte ; sans elles, l'espace client n'ouvre pas |
| Q67 | Déclaration à l'INPDP, couvrant aussi l'espace client (comptes, pièces d'identité envoyées, avis) | Obligation de la loi 2004-63 |

Nous pouvons vous fournir un premier jet de ces textes, décrivant exactement ce que fait l'application. Il doit être relu et validé par le conseil juridique : nous ne le publierons pas sans cette validation.

## 4. Proposition : un site public de présentation

L'espace client prévu au cahier contient déjà une page d'accueil avec la recherche de véhicules, la liste des catégories par agence, les conditions, les agences et horaires, et une page de contact.

Le site de présentation y ajouterait :

- une page d'accueil plus complète : vos atouts, les catégories mises en avant, vos 4 agences, les offres du moment ;
- une page par catégorie de véhicules et une page par agence ;
- des pages « Nos services », « À propos », « Questions fréquentes » et « Mentions légales » ;
- un formulaire de contact pour les visiteurs non inscrits, dont les messages arrivent à l'agence choisie ;
- la possibilité, pour le super admin, de modifier ces textes, ces images et les offres du moment sans développeur ;
- un référencement soigné dans les moteurs de recherche.

| N° | Question | Ce qui sera appliqué sans réponse |
| --- | --- | --- |
| Q121 | Acceptez-vous ce complément : **9 jours, environ 4 478 DT HT**, en plus du lot 2 ? | Pas de site de présentation : seulement les pages prévues au cahier |
| Q119 | Si oui : quels services présenter (location longue durée, entreprises, autres ?), le texte « À propos », les questions fréquentes, les offres prévues ? | Textes provisoires à partir du cahier des charges, marqués « à remplacer » |
| Q120 | Voulez-vous connaître la fréquentation du site ? | Aucune mesure |

**Deux règles s'appliqueront dans tous les cas** :

- **Aucun outil étranger de suivi ou de publicité** : pas de Google Analytics, pas de pixel Facebook ou Google Ads, pas de carte Google Maps intégrée. Ces outils transmettent les données de vos visiteurs hors de Tunisie. Si vous voulez la fréquentation, elle sera comptée par le site lui-même, sans cookie. Vos campagnes publicitaires restent possibles : elles renvoient simplement vers les pages du site.
- **Une offre du moment est un message, pas un prix** : elle ne modifie aucun tarif. Une vraie remise passe par vos grilles tarifaires.
