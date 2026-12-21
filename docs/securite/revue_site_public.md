# Revue de sécurité et d'accessibilité du site public

Lot S8 de l'avenant (`docs/plans/site_public.md`), branche `phase/11b-site-public`, 16 décembre 2026. Elle complète `revue_phase_11.md`, dont les protections s'appliquent aussi au site : même domaine, même politique de contenu, même filtre des paramètres. Une preuve est un test exécuté par `composer check` ou une mesure dont le résultat est cité.

## Synthèse

| | |
| --- | --- |
| Défauts corrigés | 3, aucun ne donnait accès à des données (§1) |
| Ressources étrangères et traceurs | Aucun (§3) |
| Accessibilité | Contrôle axe sans erreur sur les 9 pages (§4) |
| Reste à faire en recette | Vrais téléphones, lecteur d'écran, compression des fichiers (§5) |

## 1. Défauts corrigés

| Constat | Correction | Preuve |
| --- | --- | --- |
| **Formulaire de contact : 10 envois par minute et par adresse IP**, soit 600 par heure. Chaque message alerte l'agence : un robot pouvait noyer les vrais messages | 10 envois par heure et par adresse IP (`aviator.client.rate_limits.contact_per_hour`) | « limite les envois d'une même adresse IP » (échoue sans la correction) |
| **Formulaire ouvert sans politique de confidentialité publiée** : des données personnelles collectées sans information du visiteur, et aucun contrôle ne le signalait | `aviator:check-environment` affiche un AVERTISSEMENT. Rien n'est bloqué : la décision reste à la direction (Q67) | « signale un formulaire de contact ouvert… » |
| **Mémoire** : une photo de téléphone prise de côté était tournée avant d'être réduite, donc gardée deux fois en taille réelle | Photo réduite, puis tournée | Mesure sur une photo de 4 000 × 3 000 px : 66 Mo au lieu de 99 Mo. Redressement vérifié par « redresse une photo de téléphone prise de côté » |

## 2. Points relus sans défaut

| Point | Constat | Preuve |
| --- | --- | --- |
| Droits | Pages et offres réservées au super admin, côté serveur ; aperçu du brouillon et de ses images compris | « réserve le site public au super admin… » |
| Brouillons et images | Jamais servis au public ; une image n'est servie que si un contenu publié l'utilise | « ne montre jamais un brouillon… », « ne sert au public que l'image… » |
| Textes saisis | Aucun HTML interprété, ni dans les pages, ni dans l'aperçu, ni dans les données structurées | « sans interpréter de HTML », « …ni balise interprétée » |
| Messages des visiteurs | Visibles de l'agence choisie seulement ; notification sans donnée personnelle ; aucune fiche client créée | `SiteContactTest` |
| Paramètres inattendus | Un tableau à la place d'un champ ne provoque pas d'erreur 500 | « supporte un tableau à la place de chaque champ… » |
| Portée d'agence | Une seule lecture hors portée : la suppression des messages anciens, par la tâche planifiée | Relecture des différences avec `main` |
| Fermeture | Site fermé : 404 sur toutes ses pages. Site ouvert seul : ni compte, ni recherche, ni réservation | `SiteContentTest` |
| Moteurs de recherche | Rien d'indexable sans réglage explicite ; pages privées toujours exclues | `SiteIndexingTest` |

## 3. Ressources étrangères et traceurs (D123)

- **Test** : sur 10 pages, chaque script, image, style et formulaire vient du domaine du site ; seuls cookies posés, la session et la protection des formulaires (`SiteReviewTest`). Une adresse étrangère écrite dans le texte d'une page reste du texte.
- **Navigateur** : aucune requête vers un autre domaine pendant le parcours du §4.

## 4. Accessibilité et affichage

Mesures dans Chromium, axe-core 4.14.1 (WCAG 2.2 A et AA, bonnes pratiques), espace client fermé : accueil, agences, une agence, une catégorie, contact avec formulaire, services, à propos, questions fréquentes, mentions légales.

| Contrôle | Résultat |
| --- | --- |
| Contrôle axe à 390 et 1 280 px | Aucune erreur, aucun point à vérifier à la main |
| Largeurs 320, 360, 390, 412, 640, 768 et 1 280 px | Aucun défilement horizontal |
| Cibles tactiles | 44 px au moins. Le lien d'une catégorie mesure 22 px, mais toute sa carte est cliquable |
| Clavier (accueil et contact) | « Aller au contenu » en premier, focus toujours visible |
| Formulaire envoyé vide | Champs obligatoires signalés, sans erreur axe. Envoyé trop vite, un message demande de patienter |
| Bandeau de l'accueil | Corrigé : pleine largeur sur ordinateur, comme le demande la fiche C-Accueil (écart de la phase 11) |

## 5. Limites et points à vérifier en recette

- **Vrais téléphones et lecteur d'écran** : non essayés.
- **Compression** des fichiers CSS et JavaScript : réglée dans `public/.htaccess`, mais inactive sur le serveur du poste.
- **Adresse IP partagée** : plusieurs visiteurs d'un même réseau mobile partagent la limite de 10 messages par heure. Au-delà, le téléphone de l'agence reste affiché. Valeur à relever si des visiteurs sont bloqués.
- **Photos sans texte de remplacement** : les images des pages et des offres sont traitées comme décoratives. Une information écrite dans une image ne serait pas lue par un lecteur d'écran : elle doit figurer aussi dans le texte (guide du super admin, §14).
- **Montants publiés** (caution, franchise, prix « à partir de ») : exacts par rapport au paramétrage, mais à valider par la direction avant l'ouverture (Q14, Q43, Q45).

## 6. Refonte du site (lots R1 à R6) : revue du lot R7

Branche `phase/11c-refonte-site`, 21 décembre 2026 (plan `docs/plans/site_public_refonte.md`). Mêmes règles qu'aux §1 à §5 : une preuve est un test exécuté par `composer check` ou une mesure citée.

### 6.1 Défauts corrigés

| Constat | Correction | Preuve |
| --- | --- | --- |
| **« Nos véhicules » et « Tarifs » introuvables quand seul le site est ouvert** (espace client fermé, D126), alors que le menu y mène : ces deux routes manquaient à la liste des pages du site (`EnsureOnlineEnabled::SITE_ROUTES`). Les tests des lots R3 et R4 tournaient espace client ouvert, et le test des routes ouvertes attendait même un 404 | Routes ajoutées à la liste | « sert, espace client fermé, les seules pages du site… » et `SiteReviewTest`, qui échouent sans la correction |
| **Barre de contact fixe du téléphone hors de tout repère** (axe « region ») : un lecteur d'écran qui parcourt les repères ne la trouvait pas | Barre dans un repère complémentaire « Nous joindre » | axe sans erreur sur 15 pages après correction (§6.3) |
| **Case d'ouverture des filtres sans nom sur ordinateur** (axe « label ») : invisible, mais atteinte au clavier, sans effet | Case retirée de l'ordinateur, reliée aux filtres sur téléphone | Idem |

### 6.2 Points relus sans défaut

| Point | Constat | Preuve |
| --- | --- | --- |
| Paramètres de l'adresse | Filtres en tableau admis sur « Nos véhicules » seulement ; valeur inconnue ignorée ; numéro de photo et sujet du contact contrôlés | `SiteVehiclesTest`, `SiteContactTest` |
| Photos des catégories | Servies seulement si une catégorie les utilise (liste blanche), redessinées en WebP, effacées quand on les retire | `SiteVehiclesTest` |
| Avis clients | Super admin seul ; publication refusée sans date d'accord ; prénom et initiale seulement ; texte échappé ; avis non publiés visibles dans l'aperçu du super admin seulement | `SiteTestimonialsTest` |
| Engagements et chiffres | Source interne obligatoire, jamais affichée | `SiteHomeTest` |
| Prix | Lus dans les grilles (aucun calcul dans les vues) ; « dès » égal au prix journalier du devis ; nombre de requêtes fixe | `SitePricesTest`, `SiteVehiclesTest` |
| WhatsApp | Simple lien `wa.me`, aucun script ; absent sans numéro saisi | `SiteShellTest`, `SiteReviewTest` |
| Messages | Sujet dans une liste fixe ; message à la seule agence choisie, sans fiche client | `SiteContactTest` |

### 6.3 Ressources étrangères, accessibilité et affichage

Mesures dans Chromium avec axe-core 4.14.1 (WCAG 2.2 A et AA, bonnes pratiques), sur la base de développement, formulaire de contact ouvert et avis d'exemple affichés le temps de la mesure. Pages : accueil, Nos véhicules (avec et sans filtre), Tarifs, une catégorie (deux photos), agences, une agence, services, contact, questions fréquentes, conditions, confidentialité.

| Contrôle | Résultat |
| --- | --- |
| Ressources étrangères | Aucune requête vers un autre domaine ; `SiteReviewTest` couvre désormais Nos véhicules, Tarifs, le bouton WhatsApp et un avis publié |
| axe à 390 et 1 440 px | 2 défauts (§6.1), puis aucun |
| Largeurs 320, 360, 390, 412, 640, 768, 1 024, 1 280 et 1 440 px | Aucun défilement horizontal |
| Clavier (accueil, Nos véhicules, contact) | « Aller au contenu » en premier, focus visible sur chaque élément |
| Cibles tactiles | 44 px au moins, sauf le nom d'une catégorie (22 px), dont toute la carte est cliquable |
| Un seul titre de niveau 1 par page | Oui |

### 6.4 Vitesse

| Mesure (poste de développement) | Résultat |
| --- | --- |
| Poids d'une page à la première visite | 156 à 373 Ko, photos comprises (WebP d'environ 20 Ko) |
| Photos | Gardées un an par le navigateur (`Cache-Control: immutable, max-age=31536000`) : une seconde visite ne les redemande pas |
| Temps de réponse du serveur | 2 à 8 s par page et 1,6 à 3,8 s par photo **sur le poste** (mode débogage, sans cache de configuration ni opcache, PHP de Laragon) : **non représentatif** |

Chaque photo passe par PHP (liste blanche des fichiers publics). À mesurer en recette, sur le mutualisé, avec la configuration de production : temps de l'accueil à la première visite.

### 6.5 Limites

- Vrais téléphones et lecteur d'écran : toujours pas essayés (§5).
- Vitesse sur le mutualisé : à mesurer en recette (§6.4).
- Contenus réels attendus de la direction avant l'ouverture : chiffres et engagements (Q126), avis avec accord (Q129), droit d'usage des photos de modèles (Q125).
