# Plan — Refonte du site public d'Aviator

| Élément | Valeur |
| --- | --- |
| Périmètre | Présentation, rubriques et contenus du site public livré par l'avenant du 14/12/2026 (`docs/rapports/site_public.md`) |
| Origine | Demande du responsable technique (20/12/2026) : le site est jugé peu convivial, peu ergonomique et pauvre, par comparaison avec quatre sites de loueurs tunisiens |
| Charge estimée | **10 j**, seuil d'alerte 12 j (+20 %) |
| Prix | **8 000 DT HT**, accord de la direction transmis par le responsable technique le 20/12/2026. Travail nouveau, en plus des 4 000 DT HT de l'avenant du site public |
| Accord | **Reçu** (20/12/2026, transmis par le responsable technique) ; document écrit à verser dans `docs/espace_client/` |
| Branche | `phase/11c-refonte-site`, depuis `main` (`3ecc394`) |
| Statut | **Validé** (20/12/2026, Hafedh), décisions D132 à D138. Maquettes R0 validées le 20/12/2026 (`docs/ui/site/`). Lots R0 à R7 terminés le 21/12/2026 ; rapport validé le 21/12/2026 (Hafedh), pull request n° 20 fusionnée dans `main` |
| Critère d'acceptation | Sur ordinateur, le site occupe la largeur de l'écran, avec un menu et un pied de page complets. Le visiteur trouve en deux clics un véhicule, un prix, une agence, une réponse et un moyen de contact. Tout contenu se modifie sans développeur. Aucune affirmation affichée sans source fournie par la direction. Aucune ressource étrangère |

## 1. Constat

Sites consultés le 20/12/2026, sur ordinateur (1 440 px) et sur téléphone (390 px) : tunisia-rent-car.com, citygo.tn, drivotunisie.com, momtaza-rentcar.com. Captures de travail, non versées au dépôt.

### Ce qui manque à notre site

| Point | Aujourd'hui | Ce que font les autres sites |
| --- | --- | --- |
| **Largeur sur ordinateur** | Colonne de téléphone d'environ 650 px, centrée ; le reste de l'écran est vide | Mise en page sur toute la largeur, en deux à quatre colonnes |
| **Menu** | Logo et « Se connecter » seulement ; les rubriques sont cachées dans le pied de page | Menu visible : Véhicules, Tarifs, Agences, Offres, Services, Contact, plus le téléphone toujours affiché |
| **Bandeau d'accueil** | Fond uni, titre, recherche | Photo, titre fort, recherche à côté, garanties juste en dessous (« paiement à l'agence », « pas de frais cachés ») |
| **Véhicules** | Six catégories avec la même illustration grise, sans caractéristiques | Vraie photo, places, bagages, boîte, climatisation, prix « dès », bouton « Réserver », filtres par type |
| **Tarifs** | Aucun tableau | Tableau des prix « à partir de » par catégorie |
| **Confiance** | Trois atouts en texte | Chiffres (années, véhicules, agences), avis clients, garanties, « comment ça marche » illustré |
| **Agences** | Cartes sans hiérarchie | Aéroport ou centre-ville signalé, distance, horaires, lien vers chaque page |
| **Services** | Page de texte | Une carte par service (longue durée, automatique, 7 à 9 places, avec chauffeur…), avec une icône ou une photo |
| **Questions fréquentes** | Page à part | Quelques questions dès l'accueil, puis la page complète |
| **Contact rapide** | Téléphone dans les cartes d'agence | Bouton d'appel ou WhatsApp toujours visible, surtout sur téléphone |
| **Pied de page** | Une ligne de liens | Quatre colonnes : agences, véhicules, services, informations, plus les coordonnées |

### Ce que notre site fait déjà mieux

À garder : prix et disponibilités calculés par les services du comptoir (le prix du site est celui du devis), aucun paiement en ligne, aucun traceur ni script étranger, pages lisibles au clavier et au lecteur d'écran.

### Ce que nous ne reprenons pas

- **Les textes et les chiffres des autres sites** (« modèle garanti à 99 % », « depuis 2006 », « 4,9 sur 5 ») : c'est une source d'inspiration, pas un modèle à copier. Nos chiffres viendront de la direction, avec leur source.
- **Les avis Google intégrés** ou l'outil anti-robots de Google : ce sont des ressources étrangères (D123).
- **Le paiement en ligne, les devises étrangères, la lettre d'information par e-mail** et le SMS : hors périmètre (CLAUDE.md, D128).
- **Les carrousels qui défilent seuls** : peu lisibles et gênants pour l'accessibilité.

## 2. Ce que le visiteur verra

### Toutes les pages

- **En-tête** : logo, menu (Véhicules, Tarifs, Agences, Offres, Services, Questions fréquentes, Contact), téléphone principal, bouton « Réserver » et « Mon espace ». Sur téléphone, menu dans un panneau.
- **Pied de page en quatre colonnes** : agences, catégories, services, informations (conditions, confidentialité, mentions légales), plus les coordonnées de la société.
- **Bouton de contact fixe sur téléphone** : appeler l'agence choisie, et WhatsApp si la direction le demande (Q127). C'est un simple lien, sans script.

### Accueil

1. **Bandeau** : photo fournie par la direction, titre, recherche à côté sur ordinateur et en dessous sur téléphone. Juste en dessous, trois à cinq **garanties** saisies par la direction (par exemple « Paiement à l'agence », « Prix du devis = prix payé »).
2. **Chiffres clés**, si la direction les fournit : années d'activité, nombre de véhicules, agences, avis. Une valeur absente n'est pas affichée.
3. **Nos véhicules** : cartes avec photo, caractéristiques et prix « dès », filtres par type, lien « Voir toute la flotte ».
4. **Offres du moment**, avec leur image.
5. **Pourquoi Aviator** : atouts avec une icône.
6. **Comment ça marche** : quatre étapes sur une ligne.
7. **Nos agences** : aéroport ou centre-ville, horaires du jour, lien vers chaque page.
8. **Avis clients**, s'il y en a (D134).
9. **Questions fréquentes** : cinq questions, puis un lien vers la page complète.
10. **Bandeau final** : « Réserver » et téléphone.

### Pages nouvelles ou refaites

| Page | Adresse | Contenu |
| --- | --- | --- |
| **Nos véhicules** (nouvelle) | `/vehicules-de-location` | Toutes les catégories, avec filtres (type, boîte, places) et tri par prix |
| **Tarifs** (nouvelle) | `/tarifs` | Tableau des prix « à partir de » par catégorie et par agence, lu dans les grilles ; mentions de saison et de durée |
| **Catégorie** | `/categories/{code}` | Galerie de photos, caractéristiques en pictogrammes, prix par agence, conditions, catégories proches |
| **Agence** | `/agences/{code}` | Bandeau, lieux de remise (aéroport, centre), horaires, catégories, questions propres à l'agence si elles existent |
| **Nos services** | `/services` | Une carte par service, avec une icône ou une photo ; un lien « Demander un devis » vers le contact |
| Contact | `/contact` | Formulaire sur ordinateur à côté des agences ; choix du sujet (location, longue durée, autre) |

Prix et disponibilités viennent toujours des services existants (RG-18) : la vue n'en calcule aucun.

## 3. Décisions (validées le 20/12/2026)

| N° | Décision | Raison |
| --- | --- | --- |
| D132 | **Site en pleine largeur sur ordinateur** (au plus 1 200 px de contenu), avec un menu complet ; l'espace client garde sa mise en page actuelle | Le site présente l'agence ; l'espace client reste un outil pensé pour le téléphone |
| D133 | **Caractéristiques des catégories** : places, bagages, portes, boîte, carburant et climatisation deviennent des champs saisis dans Paramétrage › Catégories, et non du texte libre ; plus une galerie de photos de modèles (« ou similaire ») | Pictogrammes et filtres fiables, sans ressaisie |
| D134 | **Avis clients saisis par le super admin** : texte, prénom et initiale, date, source (Google, sur place…) et accord du client. Aucun avis inventé n'est publié, et aucun widget étranger. Section masquée tant qu'aucun avis n'est publié (exemples : D138) | Confiance sans risque juridique ni dépendance à un service étranger |
| D135 | **Garanties et chiffres clés** : saisis par le super admin, chacun avec sa source interne ; une valeur vide n'est pas affichée | Aucune affirmation non vérifiée sur le site |
| D136 | **Bouton WhatsApp** : lien `wa.me` vers un numéro saisi (un seul pour le site, Q127), masqué tant qu'aucun numéro n'est saisi, sans script ni suivi | Usage courant en Tunisie ; aucune donnée envoyée tant que le visiteur ne clique pas |
| D137 | **Maquettes avant le code** : accueil, véhicules et catégorie, sur ordinateur et sur téléphone, avec les tokens actuels, validées avant le développement | Aucune maquette n'existe dans `docs/ui/` pour le site en pleine largeur |
| D138 | **Données d'exemple jamais publiées** : chiffres et avis fictifs servent seulement à montrer le rendu à la direction. Ils vivent dans la base de démonstration, jamais dans une migration ni en recette ou en production ; un avis porte un état « publié », et un avis non publié ne s'affiche que dans l'aperçu du super admin | Montrer le rendu sans publier d'affirmation fausse (Q126, Q129) |

## 4. Lots

| Lot | Contenu | Tests principaux | Charge |
| --- | --- | --- | ---: |
| R0. Maquettes | Accueil, véhicules, catégorie : ordinateur et téléphone, avec les tokens ; validation (D137) | Aucune couleur ni taille en dur | 1 j |
| R1. Gabarit | En-tête et menu (panneau sur téléphone), pied de page en quatre colonnes, bouton de contact fixe (D136), largeur (D132) | Navigation au clavier ; menu identique sur toutes les pages ; aucune ressource étrangère | 1,5 j |
| R2. Accueil | Bandeau avec photo, garanties, chiffres (D135), sections du §2, bandeau final | Section vide absente ; prix identiques au catalogue | 1,5 j |
| R3. Véhicules | Champs de catégorie (D133), cartes, page « Nos véhicules » avec filtres et tri, page catégorie refaite | Filtres côté serveur ; catégorie inactive : 404 ; nombre de requêtes fixe | 2 j |
| R4. Tarifs | Tableau par catégorie et par agence | Prix égaux à ceux du devis pour la même période | 0,5 j |
| R5. Agences, services, contact | Pages refaites ; sujet du message de contact | Message à la bonne agence ; aucune fiche client créée | 1 j |
| R6. Avis | Écran du super admin, section de l'accueil (D134) | Avis sans accord du client refusé ; section absente sans avis | 1 j |
| R7. Revue et rapport | Sécurité, accessibilité, de 320 à 1 440 px, vitesse, guide du super admin, rapport, vidéo 4 mise à jour | `composer check` ; aucune ressource étrangère | 1,5 j |
| **Total** | | | **10 j** |

Aucune marge pour aléas : un dépassement est signalé avant 12 j.

## 5. Hors périmètre

Blog et guides de voyage ; versions anglaise et arabe (Q5) ; paiement en ligne ; devises étrangères ; lettre d'information ; réservation de transferts ou de location avec chauffeur (ces services ne se réservent pas dans l'application : une demande passe par le contact) ; retour dans une autre agence (Q3) ; prises de vue, création de photos ou de logo.

## 6. Contenus : réponses du 20/12/2026

| N° | Question | Réponse | Ce que fait le site |
| --- | --- | --- | --- |
| Q119 (existante) | Textes, photos et offres du site | En partie (lignes suivantes) | Textes marqués « à remplacer » ; aucune page non validée publiée |
| Q125 | **Photos** | 70 photos de modèles détourées (WebP 800 × 424, fond transparent), versées dans `docs/ui/site/photos/`. Ce sont des visuels de constructeurs : **droit d'usage à confirmer par la direction** avant l'ouverture au public | Photo principale et galerie de modèles par catégorie (D133), saisies dans Paramétrage › Catégories. Bandeau d'accueil composé de photos de modèles sur fond marine, sans photo d'ambiance |
| Q126 | **Chiffres et garanties** | Données fictives en attendant les chiffres réels | Exemples **seulement dans la base de démonstration** (jeu de démonstration), jamais dans une migration : en recette et en production, les champs sont vides donc masqués (D135) |
| Q127 | **WhatsApp** | Un seul numéro : +216 26 781 781 | Bouton WhatsApp affiché dès qu'un numéro est saisi (D136) |
| Q128 | **Services réellement proposés** | Tous les services vus sur les quatre sites existent | Une carte par service (§2) ; la demande passe par le formulaire de contact, avec le service en sujet (pas de réservation en ligne de ces services) |
| Q129 | **Avis clients** | Exemples fictifs pour montrer le rendu à la direction, **jamais publiés** | Avis d'exemple dans la base de démonstration, non publiés ; visibles seulement dans l'aperçu du super admin (D134) |
| Q130 | **Caractéristiques des catégories** | Les mêmes que sur les sites étudiés | Places, bagages, portes, boîte, carburant, climatisation (D133) |

Services retenus (Q128) : location longue durée, location avec chauffeur, transferts aéroport et hôtel, livraison du véhicule à l'aéroport, à l'hôtel ou à domicile, boîte automatique, 7 places, 9 places et minibus, utilitaires, 4 × 4, haut de gamme, entreprises (devis), options GPS, siège enfant et conducteur supplémentaire. Le retour dans une autre agence reste exclu tant que Q3 est ouverte.

## 7. Suite

1. Maquettes R0 (accueil, véhicules, catégorie ; ordinateur et téléphone) : `docs/ui/site/`, **validées** le 20/12/2026.
2. Lots R1 à R7 après validation des maquettes.
3. Avant l'ouverture au public : chiffres réels (Q126), avis réels avec accord (Q129), droit d'usage des photos (Q125).

## 8. Suivi des lots

| Lot | État | Charge prévue | Remarques |
| --- | --- | ---: | --- |
| R0. Maquettes | **Terminé**, validé le 20/12/2026 | 1 j | `docs/ui/site/` |
| R1. Gabarit | **Terminé** (20/12/2026) | 1,5 j | `App\Http\Client\SiteShell`, composants `client.site-header`, `client.site-footer`, `client.site-contact-bar` ; réglage `online.site_whatsapp` (+216 26 781 781). Le gabarit ne s'applique qu'aux pages du site, site ouvert ; le contenu des pages garde sa largeur jusqu'à leur refonte (option `wide`, lots R2 à R5). « Véhicules » et « Tarifs » entrent dans le menu avec leurs pages (R3, R4). Pour un visiteur, le bouton du compte s'intitule « Se connecter », plus explicite que « Mon espace » de la maquette. Tests : `tests/Feature/Site/SiteShellTest.php` |
| R2. Accueil | **Terminé** (20/12/2026) | 1,5 j | Vue `client.pages.site-home`, servie site ouvert (l'accueil de l'espace client reste en place site fermé). Ordre : recherche, engagements, chiffres clés, catégories de l'agence, offres, atouts, quatre étapes, services, agences, extrait de la foire aux questions (cinq questions), compte, bandeau final (Réserver, WhatsApp ou téléphone). Engagements et chiffres clés (D135) : deux nouvelles pages du back-office (`guarantees`, `figures`), quatre blocs au plus, chacun avec une source interne obligatoire, jamais affichée ; créées non publiées avec la marque « [À remplacer] ». Les exemples fictifs restent dans la base de développement (D138). La photo du bandeau d'accueil apparaît dès qu'une catégorie a une photo (R3). Tests : `tests/Feature/Site/SiteHomeTest.php` |
| R3. Véhicules | **Terminé** (21/12/2026) | 2 j | Catégorie (D133) : places, grandes valises, portes, boîte, carburant, climatisation (oui, non ou vide), mention courte et galerie d'au plus 6 photos de modèles, chacune avec son nom, redessinées en WebP ; une photo retirée est effacée ; photos de galerie servies par la liste blanche de `PublicFiles`. Page « Nos véhicules » (`/vehicules-de-location`, `client.vehicles`) : catégories de l'agence choisie, filtres type, boîte, places, carburant en cases à cocher, côté serveur et sans JavaScript (`CatalogueFilter`), tri par prix ; seules les valeurs saisies deviennent des filtres. Ces quatre tableaux ne sont admis que sur cette route (`ScalarInput`). Page catégorie : galerie (vignettes en liens `?photo=n`), caractéristiques, « Inclus dans le prix », conditions, prix par agence, carte de réservation, trois catégories proches. Écarts à la maquette : places « 5 ou moins » / « 6 et plus » (la maquette laisse 6 places hors filtre) ; une seule colonne de prix par agence, le prix par durée vient avec la page des tarifs (R4) ; sur téléphone, un raccourci « Voir le prix exact » mène à la carte de réservation au lieu d'une barre fixe. Exemples de caractéristiques et photos dans la base de développement seulement (D138, Q125). Tests : `tests/Feature/Site/SiteVehiclesTest.php` |
| R4. Tarifs | **Terminé** (21/12/2026) | 0,5 j | Page `/tarifs` (`client.prices`) : prix « dès » de chaque catégorie qui a une page, dans chaque agence active où elle a un véhicule au parc et une grille (`PublicCatalogue::priceTable`, mêmes requêtes que le pied de page, en nombre fixe) ; case « Non proposée » sinon. Prix égal au prix journalier du devis pour la même période (test sur un devis de 7 jours, tranche la plus avantageuse). Mentions : prix hors taxes, le plus bas des saisons à venir et des durées ; options et taxes dans le devis, caution à part ; aucun paiement en ligne. Tableau sur tablette et ordinateur, une carte par catégorie sur téléphone. Le lien « Tarifs » du pied de page n'apparaît qu'avec au moins une catégorie présentée. Tests : `tests/Feature/Site/SitePricesTest.php` |
| R5. Agences, services, contact | **Terminé** (21/12/2026) | 1 j | « Nos services » (`client.services`, vue `client.pages.site-services`) : une carte par service publié, avec une icône d'une liste fixe (`App\Enums\ServiceIcon`, sans police ni image extérieure) ou son image, et un lien « Demander un devis » vers `/contact?sujet=…#ecrire` ; icône et sujet choisis par le super admin dans Paramétrage › Site public : pages (facultatifs, refusés hors liste, ignorés sur les autres pages) ; jusqu'à 16 services. Aperçu du brouillon avec les mêmes cartes ; icônes aussi sur l'accueil. Formulaire de contact : sujet obligatoire dans une liste fixe (`App\Enums\ContactSubject` : location, longue durée, avec chauffeur, transfert, livraison, entreprise, autre), proposé d'avance par l'adresse, enregistré avec le message (`site_messages.subject`, vide pour les messages antérieurs) et affiché dans « Suivi clients » ; le message va toujours à la seule agence choisie, sans fiche client. Pages en pleine largeur, site ouvert : agences (deux par ligne), agence (bandeau, « Réserver » et téléphone, lieux et horaires à côté des catégories, lien « Comparer les véhicules »), contact (formulaire à côté des coordonnées ; formulaire fermé, invitation à appeler). Site fermé, les pages de l'espace client gardent leur colonne. Écart : aucune question propre à une agence, car elles n'existent pas dans le paramétrage. Services d'exemple (Q128) dans la base de développement seulement. Tests : `tests/Feature/Site/SiteServicesTest.php`, `tests/Feature/Site/SiteContactTest.php` |
| R6. Avis | **Terminé** (21/12/2026) | 1 j | Table `site_testimonials`, distincte des avis après location (D117, jamais publiés). Écran Paramétrage › Site public : avis (`SiteTestimonialResource`, super admin seul, policy `SiteTestimonialPolicy`, aucune suppression) : prénom, initiale du nom (une lettre), agence, note de 1 à 5 facultative, texte (600 caractères), date, origine (après location, en agence, Google, e-mail, téléphone), date et précision de l'accord du client, jamais affichées. Règles (`SaveSiteTestimonial`) : un nouvel avis n'est pas publié ; publier exige la date de l'accord ; un avis publié ne perd pas cette date ; dates dans le passé ; modifications journalisées. Accueil : section « Avis de nos clients » entre les agences et les questions fréquentes, six avis publiés au plus, les plus récents d'abord, absente sans avis publié ou site fermé ; texte échappé, aucun widget étranger. Aperçu du super admin (`filament.admin.site.preview.testimonials`) : tous les avis, les non publiés marqués « Non publié » (D138). Les trois avis fictifs de la maquette sont dans la base de développement, non publiés et sans accord (Q129). Tests : `tests/Feature/Site/SiteTestimonialsTest.php` |
| R7. Revue et rapport | **Terminé** (21/12/2026), rapport validé le 21/12/2026 | 1,5 j | Revue de sécurité et d'accessibilité (`docs/securite/revue_site_public.md` §6) : 3 défauts corrigés, dont « Nos véhicules » et « Tarifs » introuvables quand seul le site est ouvert ; axe sans erreur sur 15 adresses à 390 et 1 440 px ; aucun débordement de 320 à 1 440 px ; aucune ressource étrangère. Guide du super admin (§14) complété. Vidéo 4 refaite. Rapport : `docs/rapports/site_public_refonte.md` |
