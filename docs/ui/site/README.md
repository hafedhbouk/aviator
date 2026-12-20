# Site public en pleine largeur : maquettes (lot R0)

Plan : `docs/plans/site_public_refonte.md` (décisions D132 à D138). Statut : **validées** le 20/12/2026 (Hafedh), y compris les cinq choix ci-dessous (D137).

## Contenu du dossier

| Élément | Rôle |
| --- | --- |
| `maquettes/accueil.html` | Accueil : bandeau et recherche, engagements, chiffres clés, véhicules, offres, étapes, services, agences, avis, questions fréquentes, bandeau final, pied de page |
| `maquettes/vehicules.html` | « Nos véhicules » : prix selon l'agence, filtres (type, boîte, places, carburant), tri, six catégories |
| `maquettes/categorie.html` | Catégorie : galerie des modèles, caractéristiques, inclus, conditions, prix par agence et par durée, carte de réservation, catégories proches |
| `maquettes/src.css`, `maquettes/build.mjs` | Source et compilation de `maquettes.css` avec le Tailwind du projet et `resources/css/aviator-theme.css` |
| `captures/` | Captures à 1 440 px (`-pc`) et 390 px (`-tel`, page entière ; `-tel-ecran`, premier écran avec la barre de contact) |
| `photos/` | 70 photos de modèles fournies le 20/12/2026 (WebP 800 × 424, fond transparent) |

Ouvrir un fichier `.html` dans un navigateur suffit. Après une modification : `node docs/ui/site/maquettes/build.mjs`.

## Règles suivies

- Uniquement les tokens de `aviator-theme.css` : aucune couleur, taille, rayon ni ombre en dur (vérifié : ni code hexadécimal, ni `style=`, ni valeur arbitraire).
- Logo sur `marine-900` (D1), filet `cuivre` sous l'en-tête ; texte jamais en `cuivre` sur blanc.
- Aucune ressource étrangère : polices et images locales, icônes en SVG dans la page.
- Contenu largeur maximale : 1 200 px (D132).

## Données d'exemple (D138)

Prix, chiffres clés, adresses des lieux de remise, horaires, conditions et avis sont **des exemples**. Un bandeau le rappelle en haut de chaque maquette, et les blocs fictifs portent la mention « exemple ». Sur le site réel :

- prix, disponibilités et conditions viennent des services existants (catalogue public, grilles tarifaires, règles de catégorie) ;
- chiffres clés et garanties sont saisis par le super admin ; une valeur vide n'est pas affichée (D135) ;
- un avis ne s'affiche que s'il est publié, avec l'accord du client (D134) ; les exemples restent dans la base de démonstration.

## Ce que les maquettes supposent dans les données

| Élément affiché | Source | État |
| --- | --- | --- |
| Places, bagages, portes, boîte, carburant, climatisation | Nouveaux champs de catégorie (D133) | Lot R3 |
| Galerie « ou similaire » | Nouvelles photos de catégorie (D133) | Lot R3 |
| Prix « dès » par agence et par durée (1 à 6 jours, 7 jours et plus) | Tranches des grilles tarifaires (`rate_plan_lines`) | Existant ; colonnes selon les tranches réellement saisies |
| « Ouverte · aujourd'hui 08:00 – 20:00 » | Horaires des lieux de remise (`agency_locations.opening_hours`) | Existant |
| Pastille « Aéroport » ou « Centre-ville » | Type du lieu de remise | Nouveau champ, lot R5 |
| Bouton WhatsApp | Numéro du site (+216 26 781 781, Q127) | Lot R1 |
| Services | Pages du site, une carte par service (Q128) | Lot R5 |

## Choix validés avec les maquettes

1. **Bandeau d'accueil** : photo d'un modèle sur fond marine, faute de photo d'ambiance (Q125).
2. **Bouton WhatsApp** en vert `success` du design system, et non le vert de la marque WhatsApp (aucune couleur hors tokens).
3. **Prix par agence** sur la page catégorie, en deux durées ; la page « Tarifs » (lot R4) reprend le même tableau pour toutes les catégories.
4. **Filtres** de « Nos véhicules » appliqués par le serveur (la page fonctionne sans JavaScript) ; sur téléphone, un bouton « Filtres » et des pastilles rapides.
5. **Barre fixe sur téléphone** : « Appeler » et « WhatsApp » ; sur la page catégorie, prix « dès » et « Voir le prix exact ».
