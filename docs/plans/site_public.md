# Plan — Site public d'Aviator (avenant au lot 2)

| Élément | Valeur |
| --- | --- |
| Périmètre | Site de présentation (marketing), en plus du module L ; D122 à D124, `docs/plans/phase_11.md` §9 |
| Accord de la direction (Q121) | **Obtenu**, accord écrit daté du 14/12/2026 (date transmise par le responsable technique le 16/12/2026). Document à verser dans `docs/espace_client/` |
| Prix | **4 000 DT HT** convenus (4 478 DT HT proposés, soit −10,7 %) |
| Budget | **9 j**, séparé de la phase 11. Seuil d'alerte : 10,8 j (+20 %) |
| Branche | `phase/11b-site-public`, depuis `main` après la fusion de la phase 11 |
| Statut | **Plan validé le 16/12/2026** par le responsable technique, avec les décisions D126 à D130 |
| Critère d'acceptation | Le super admin publie une page et une offre sans développeur ; un visiteur trouve une catégorie, une agence et écrit à l'agence ; aucune ressource étrangère chargée ; revue de sécurité et d'accessibilité des pages nouvelles |

## 1. Ce que le visiteur verra

| Page | Adresse | Contenu |
| --- | --- | --- |
| Accueil | `/` | Recherche actuelle, puis atouts, catégories en avant, offres du moment, 4 agences, création de compte |
| Catégorie | `/categories/{code}` | Photo, équipements, modèles, conditions, prix « à partir de » par agence, « Réserver » |
| Agence | `/agences/{code}` | Adresse, horaires, téléphone, catégories proposées |
| Nos services, À propos, Questions fréquentes, Mentions légales | `/services`, `/a-propos`, `/questions-frequentes`, `/mentions-legales` | Textes saisis par le super admin |
| Contact | `/contact` | Coordonnées actuelles, plus un formulaire |

Prix et disponibilités viennent des services existants (RG-18). Les conditions et la confidentialité restent soumises à Q23.

## 2. Décisions validées le 16/12/2026

| N° | Décision | Raison |
| --- | --- | --- |
| D126 | **Site et espace client s'ouvrent séparément** : réglage propre au site, fermé par défaut. Site ouvert et espace client fermé : ni compte ni réservation en ligne ; le visiteur voit le téléphone de l'agence | Le site peut faire connaître Aviator avant la réservation en ligne |
| D127 | **Pages à structure fixe** : le super admin modifie textes, images et ordre des blocs, avec aperçu et publication ; pas de création libre de pages. Texte simple, sans HTML, comme les conditions actuelles | Aucun risque d'injection ; mise en page toujours correcte |
| D128 | **Message d'un visiteur** : enregistré à part, sans créer de fiche client, pour l'agence choisie, dans « Suivi clients ». L'agence répond par téléphone ou depuis sa messagerie : l'application n'envoie pas d'e-mail commercial | Un visiteur n'est pas un client ; e-mail réservé à la sécurité des comptes |
| D129 | **Offre du moment** : titre, texte, image, début et fin ; retirée d'elle-même à la fin. Rappel à l'écran de saisie : elle ne change aucun tarif | D124 |
| D130 | **Moteurs de recherche** : aucune indexation tant que le site est fermé, ni en recette ; jamais les pages de compte, de devis et de résultats | Éviter de publier la recette ou des pages privées |

## 3. Lots

| Lot | Contenu | Tests principaux | Charge |
| --- | --- | --- | ---: |
| S1. Gestion des contenus | Tables des pages (blocs et questions compris) et des offres ; écran du super admin, aperçu, publication, journal ; images contrôlées ; réglage d'ouverture (D126) | Super admin seul ; brouillon invisible du public ; offre hors dates invisible ; image contrôlée sur son contenu réel | 3 j |
| S2. Accueil | Sections sous la recherche | Section vide absente ; prix identiques au catalogue | 1 j |
| S3. Catégories et agences | Une page par catégorie et par agence | Catégorie ou agence inactive : 404 ; nombre de requêtes fixe | 1 j |
| S4. Pages de présentation | Services, À propos, questions, mentions légales | Page non publiée absente des menus | 1 j |
| S5. Contact | Formulaire, anti-robots (D111), message à l'agence, avis push sans donnée personnelle | Agence du message seule ; robots refusés ; aucune fiche créée | 0,5 j |
| S6. Référencement | Titres, descriptions, `sitemap.xml`, `robots.txt`, aperçus de partage, données structurées | Aucune page privée au plan du site ; site fermé non indexé | 1 j |
| S7. Performance | Cache court, images réduites en WebP | Contenu publié visible sans attendre la fin du cache | 0,5 j |
| S8. Revue et rapport | Sécurité, accessibilité, 320 à 1 280 px, guide du super admin, `docs/rapports/site_public.md` | `composer check` ; aucune ressource étrangère | 1 j |
| **Total** | | | **9 j** |

Aucune marge pour aléas : un dépassement est signalé avant 10,8 j.

## 4. Hors périmètre

Blog, versions anglaise et arabe (Q5), codes promotionnels, envoi d'e-mails ou de SMS, traceurs publicitaires (D123), création de photos ou de logo, campagnes publicitaires.

## 5. Questions

| N° | Question | Destinataire | Valeur par défaut |
| --- | --- | --- | --- |
| Q115 (existante) | Adresse du site et de l'espace client | Direction | **Répondue (16/12/2026)** : `www.aviator.tn` ; aucun site n'existe à cette adresse |
| Q119 (existante) | Services, « À propos », questions fréquentes, photos, offres | Direction | Textes marqués « à remplacer » dans le back-office ; aucune page non validée n'est publiée |
| Q120 (existante) | Mesure de fréquentation | Direction | Aucune. Un compteur n'est pas compris dans les 9 j |
| Q124 | Durée de conservation des messages de visiteurs ; la déclaration INPDP (Q67) les couvre-t-elle ? | Conseil juridique | 12 mois, réglable ; formulaire fermé tant que Q67 est ouverte |

## 6. Validation

Lots S1 à S8 (9 j, 4 000 DT HT) et décisions D126 à D130 validés par le responsable technique le 16/12/2026.

## 7. Suivi de la charge

| Lot | Prévu (j) | Réel estimé (j) | Cumul (j) | Remarque |
| --- | ---: | ---: | ---: | --- |
| S1. Gestion des contenus | 3 | 2,5 | 2,5 | Tables `site_pages` (brouillon et version publiée, deux copies complètes ; blocs et questions dans la page, pour publier en une seule écriture) et `site_offers`. `app/Domain/Site` : enregistrement, publication, retrait, lecture publique ; écrans « Site public : pages » et « Site public : offres » (super admin seul, journal d'audit), aperçu du brouillon. Textes de départ marqués « [À remplacer] », impossibles à publier (Q119). Images contrôlées sur leur contenu réel, servies au public seulement si leur contenu est en ligne, effacées quand plus rien ne les utilise. Ouverture séparée (D126) : site ouvert seul, les autres routes de l'espace client répondent 404 ; accueil avec le téléphone de l'agence. Reste : photos redessinées sans leurs métadonnées (lot S7) ; les pages publiées n'ont leur adresse publique qu'aux lots S2 et S4 |
| S2. Accueil | 1 | 0,5 | 3 | Sous la recherche, site ouvert : atouts publiés, catégories de l'agence choisie (la bande du catalogue sert de « catégories en avant », sans sélection à part), offres en ligne, étapes, agences, invitation à créer un compte (seulement si l'inscription est possible). Section vide absente ; site fermé, accueil de l'espace client inchangé. Prix comparés au catalogue, avec et sans offre ; nombre de requêtes fixe |
| S3. Catégories et agences | 1 | 1 | 4 | `/categories/{code}` et `/agences/{code}`, liées de l'accueil et de « Agences et horaires » quand le site est ouvert ; site fermé, code inconnu, catégorie ou agence inactive, catégorie sans véhicule au parc ou sans prix : 404. Prix de chaque agence lu dans les grilles, avec la même règle que l'accueil (`StartingPrice`). Espace client fermé : téléphone de l'agence au lieu de « Réserver » (D126). Kilométrage inclus et franchise affichés seulement s'ils sont saisis : aucun « illimité » annoncé au public tant que Q43 et Q45 sont ouvertes. Nombre de requêtes fixe |
| S4. Pages de présentation | 1 | 0,5 | 4,5 | `/services`, `/a-propos`, `/questions-frequentes`, `/mentions-legales` : version publiée seulement ; page non publiée, retirée ou site fermé : 404 et absente du menu. Liens au-dessus du pied de page existant, dont l'ordre et les libellés ne changent pas. Questions repliées sans script. Textes réels attendus (Q119) |
| S5. Contact | 0,5 | 0,5 | 5 | Formulaire sur `/contact`, fermé par défaut (`online.site_contact_enabled`, Q67) : agence, nom, téléphone ou e-mail, message ; anti-robots et limite par IP (D111). Table `site_messages`, sans fiche client (D128) ; alerte de la seule agence choisie, sans donnée personnelle ; carte « Messages du site public » dans « Suivi clients », « Marquer traité ». Suppression après 12 mois, réglable (Q124). Un client connecté garde « Messages » |
| S6. Référencement | 1 | 0,5 | 5,5 | Rien d'indexable par défaut : `AVIATOR_SITE_INDEXABLE` (production seulement) et site ouvert ; en-tête `noindex` sur tout le reste, back-office compris. `robots.txt` et `sitemap.xml` produits par l'application ; titre, description, adresse de référence et aperçu de partage par page ; agences et horaires en données structurées, sans prix (grilles hors taxes et indicatives) |
| S7. Performance | 0,5 | 0,5 | 6 | **Photos** redessinées à l'enregistrement : WebP, 1 280 px, redressées, sans métadonnées ni position GPS (reste de S1 soldé) ; catégories comprises. **Écart : pas de cache des contenus ni des prix.** Mesure du 16/12/2026 sur le poste : 11 à 20 requêtes et 4 à 9 ms de SQL par page ; un cache gagnerait moins de 10 ms et pourrait montrer un prix ou une offre périmés. Une publication se voit donc à la visite suivante. À mesurer de nouveau en recette. Fichiers compilés gardés un an par le navigateur ; compression à vérifier en recette (absente du serveur local) |
| S8. Revue et rapport | 1 | 1 | 7 | Revue (`docs/securite/revue_site_public.md`) : 3 défauts corrigés (limite du formulaire de contact, formulaire ouvert sans politique de confidentialité, mémoire des photos) ; contrôle axe sans erreur et aucun débordement de 320 à 1 280 px ; aucune ressource étrangère. Bandeau de l'accueil en pleine largeur. Guide, cahier de recette (§2 bis), mise en ligne du site seul (§4 bis), rapport `docs/rapports/site_public.md` |
