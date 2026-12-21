# Rapport de fin de la refonte du site public

| Élément | Valeur |
| --- | --- |
| Objet | Refonte de la présentation, des rubriques et des contenus du site public (avenant du 14/12/2026) |
| Plan | `docs/plans/site_public_refonte.md`, validé le 20/12/2026, décisions D132 à D138 ; accord de la direction du 20/12/2026, 8 000 DT HT |
| Branche | `phase/11c-refonte-site`, créée depuis `main` (`3ecc394`) |
| Statut | **Validé** le 21/12/2026 par le responsable technique (Hafedh) ; pull request n° 20 fusionnée dans `main` |
| Critère d'acceptation | **Pleine largeur, menu et pied de page complets** : oui (lot R1). **En deux clics, un véhicule, un prix, une agence, une réponse et un moyen de contact** : oui, chacun à un clic du menu (Véhicules, Tarifs, Agences, Questions fréquentes, Contact), plus le bouton WhatsApp. **Tout contenu se modifie sans développeur** : oui, depuis le back-office (tests). **Aucune affirmation sans source** : engagements et chiffres exigent une source interne, un avis exige l'accord du client. **Aucune ressource étrangère** : oui (test et navigateur) |

**En bref** :

- **Livré** : les 8 lots du plan (R0 à R7), avec les écarts du §4.
- **Rien n'est ouvert au public.** Site, formulaire de contact et indexation restent fermés par défaut.
- **Contenus réels encore attendus de la direction** : chiffres et engagements (Q126), avis avec accord écrit (Q129), droit d'usage des photos de modèles (Q125). Les exemples fictifs ne vivent que dans la base de développement et dans celle des vidéos (D138).
- **Tests** : voir §2.
- **Charge** : 10 j estimés pour 10 j prévus (seuil d'alerte 12 j).
- **Ce que la validation n'établit pas** : l'affichage sur de vrais téléphones, la lecture au lecteur d'écran et la vitesse sur le mutualisé. La recette n'est toujours pas installée.

---

## 1. Ce qui est livré

| Lot | Pour le visiteur | Pour Aviator |
| --- | --- | --- |
| R0 | — | Maquettes de l'accueil, des véhicules et d'une catégorie, validées le 20/12/2026 (`docs/ui/site/`) |
| R1 | Site en pleine largeur, menu complet, téléphone visible, pied de page en quatre colonnes, bouton WhatsApp et barre de contact sur téléphone | Numéro WhatsApp réglable ; vide, pas de bouton |
| R2 | Accueil : recherche, engagements, chiffres clés, véhicules, offres, atouts, quatre étapes, services, agences, questions fréquentes, bandeau final | Deux nouvelles pages du back-office (engagements, chiffres), chacune avec une source interne obligatoire |
| R3 | « Nos véhicules » avec filtres (type, boîte, places, carburant) et tri par prix ; page d'une catégorie avec galerie et caractéristiques | Places, bagages, portes, boîte, carburant, climatisation, mention et galerie saisies dans Paramétrage › Catégories |
| R4 | « Tarifs » : prix « dès » de chaque catégorie dans chaque agence | Lus dans les grilles, égaux au prix du devis |
| R5 | « Nos services » en cartes avec « Demander un devis » ; agences, agence et contact en pleine largeur ; sujet du message | Icône et sujet de devis choisis par service ; sujet affiché dans « Suivi clients » |
| R6 | Section « Avis de nos clients » | Écran « Site public : avis » ; publication refusée sans accord du client ; aperçu des avis non publiés |
| R7 | — | Revue de sécurité et d'accessibilité (3 défauts corrigés), guide du super admin, vidéo 4 refaite, ce rapport |

L'espace client garde sa mise en page actuelle (D132). Si le site est fermé, les pages agences et contact de l'espace client restent sur une colonne.

## 2. Tests

**Commande** : `composer check`, le 21/12/2026 (résultat au §2.1). CI GitHub verte pour les lots R1 à R6.

| Fichier de `tests/Feature/Site/` | Ce qu'il prouve |
| --- | --- |
| `SiteShellTest` | Gabarit à menu sur les pages du site, pied de page, WhatsApp seulement avec un numéro saisi par le super admin (le clavier est vérifié au navigateur, §6.3 de la revue) |
| `SiteHomeTest` | Section vide absente ; prix identiques au catalogue ; source des engagements et chiffres jamais affichée |
| `SiteVehiclesTest` | Caractéristiques et galerie ; filtres et tri côté serveur ; catégorie inactive : 404 ; nombre de requêtes fixe |
| `SitePricesTest` | Prix « dès » égal au prix journalier d'un devis de 7 jours, agence par agence |
| `SiteServicesTest` | Cartes de services, lien de devis au bon sujet ; agences et contact en pleine largeur |
| `SiteContactTest` | Sujet obligatoire ; message à la bonne agence ; aucune fiche client |
| `SiteTestimonialsTest` | Avis sans accord du client refusé ; section absente sans avis ; aperçu réservé au super admin |
| `SiteReviewTest` | Aucune ressource étrangère ni cookie de suivi, sur 12 pages dont les nouvelles |
| `SiteContentTest` | Site ouvert seul : Nos véhicules et Tarifs servis, ni compte ni réservation |

**Hors tests** : contrôle au navigateur de 15 adresses, de 320 à 1 440 px, avec axe (`docs/securite/revue_site_public.md` §6).

### 2.1 Résultat du contrôle final

`composer check` du 21/12/2026, sur la branche `phase/11c-refonte-site` :

| Outil | Résultat |
| --- | --- |
| Pint | conforme |
| Larastan | 0 erreur |
| Pest (MariaDB) | 2 348 tests : 2 346 réussis, 2 ignorés, 14 285 assertions |
| composer audit | aucune alerte |
| npm audit | 0 vulnérabilité |
| npm run build | réussi |

## 3. Défauts corrigés pendant la revue

| Défaut | Gravité |
| --- | --- |
| « Nos véhicules » et « Tarifs » répondaient 404 quand seul le site est ouvert, configuration probable de l'ouverture : le menu menait à une page introuvable | Bloquant pour l'ouverture |
| Barre de contact du téléphone hors de tout repère pour un lecteur d'écran | Accessibilité |
| Case d'ouverture des filtres atteinte au clavier sur ordinateur, sans nom | Accessibilité |

Détail et preuves : `docs/securite/revue_site_public.md` §6.1.

## 4. Écarts au plan

| Écart | Raison |
| --- | --- |
| Filtre des places : « 5 places ou moins » et « 6 places et plus » | La maquette laissait les 6 places hors filtre |
| Page d'une catégorie : un seul prix par agence ; sur téléphone, un raccourci vers le prix au lieu d'une barre fixe | Le prix par durée est sur la page des tarifs ; barre fixe déjà prise par le contact |
| Page d'une agence sans questions propres | Le paramétrage n'en prévoit pas |
| Pour un visiteur, le bouton du compte s'intitule « Se connecter » | Plus explicite que « Mon espace » de la maquette |

## 5. Charge

| Lot | Prévu | Consommé |
| --- | ---: | ---: |
| R0. Maquettes | 1 j | 1 j |
| R1. Gabarit | 1,5 j | 1,5 j |
| R2. Accueil | 1,5 j | 1,5 j |
| R3. Véhicules | 2 j | 2 j |
| R4. Tarifs | 0,5 j | 0,5 j |
| R5. Agences, services, contact | 1 j | 1 j |
| R6. Avis | 1 j | 1 j |
| R7. Revue et rapport | 1,5 j | 1,5 j |
| **Total** | **10 j** | **10 j** |

Estimations du développement, à confirmer par le responsable technique ; aucun dépassement du seuil de 12 j.

## 6. Avant l'ouverture au public

1. **Direction** : chiffres et engagements réels avec leur source (Q126), avis réels avec l'accord écrit de chaque client (Q129), droit d'usage des photos de modèles (Q125), textes définitifs des pages (Q119).
2. **Super admin** : saisir les caractéristiques et galeries des catégories, les services (icône, sujet), le numéro WhatsApp ; publier les pages ; suivre l'ordre d'ouverture du guide du super admin (§14).
3. **Recette** : vrais téléphones, lecteur d'écran, vitesse de l'accueil à la première visite sur le mutualisé (`docs/securite/revue_site_public.md` §6.4).

## 7. Vidéo

La vidéo 4 « Le site public » est refaite sur le nouveau site, avec des données fictives : accueil, véhicules et filtres, catégorie, tarifs, mise à jour des services par la direction, demande de devis d'un visiteur sur téléphone, réception par l'agence. Fichier hors dépôt, sur le poste (`video/out/4-le-site-public.mp4` du dossier de travail), comme les trois autres.
