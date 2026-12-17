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
