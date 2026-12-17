# Rapport de fin de l'avenant « site public »

| Élément | Valeur |
| --- | --- |
| Objet | Site public de présentation, en plus de l'espace client (D122) |
| Plan | `docs/plans/site_public.md`, validé le 16/12/2026 ; accord écrit du 14/12/2026, 4 000 DT HT |
| Branche | `phase/11b-site-public`, créée depuis `main` (`6c804e0`) |
| Statut | **Validé avec réserves** par le responsable technique le 17/12/2026 (réserves du §6) ; pull request n° 18 |
| Critère d'acceptation | **Page et offre publiées sans développeur** : oui, depuis le back-office (tests). **Un visiteur trouve une catégorie, une agence et lui écrit** : oui (tests et navigateur). **Aucune ressource étrangère** : oui. **Revue de sécurité et d'accessibilité** : faite, 3 défauts corrigés |

**En bref** :

- **Livré** : les 8 lots du plan, avec un écart (§4).
- **Rien n'est ouvert au public.** Site, formulaire de contact et indexation sont fermés par défaut.
- **Aucun vrai contenu n'est en place** : textes et photos sont attendus de la direction (Q119). Une page contenant encore « [À remplacer] » ne se publie pas.
- **Tests** : 2 272 tests, 2 270 réussis, 2 ignorés (les mêmes depuis la phase 2).
- **Charge** : 7 j estimés pour 9 j prévus.
- **Ce que la validation n'établit pas** : l'affichage sur de vrais téléphones et la vitesse sur le mutualisé. La recette n'est toujours pas installée.

---

## 1. Ce qui est livré

| Lot | Pour le visiteur | Pour Aviator |
| --- | --- | --- |
| S1 | — | Écrans « Site public : pages » et « Site public : offres », brouillon, aperçu, publication ; super admin seul |
| S2 | Accueil : atouts, catégories, offres, agences | Une section sans contenu n'apparaît pas |
| S3 | Une page par catégorie et par agence, avec les prix « à partir de » | Pages créées seules à partir du paramétrage |
| S4 | Services, à propos, questions fréquentes, mentions légales | Le lien apparaît quand la page est publiée |
| S5 | Formulaire pour écrire à une agence | Message dans « Suivi clients » de l'agence, alerte, suppression après 12 mois |
| S6 | Pages trouvables par les moteurs de recherche | Réglage propre à la production |
| S7 | Photos légères | Photos réduites et redressées, lieu de prise de vue retiré |
| S8 | Bandeau pleine largeur sur ordinateur | Revue, corrections et ce rapport |

Le site s'ouvre séparément de l'espace client (D126). Une offre ne change jamais un prix (D129).

## 2. Tests

**Commande** : `composer check`, le 16/12/2026. Pint OK, Larastan 0 erreur, **2 272 tests, 2 270 réussis, 2 ignorés, 13 533 assertions**, audits sans vulnérabilité, build OK. CI GitHub verte jusqu'au lot S7 ; celle du lot S8 est à vérifier après l'envoi.

| Fichier de `tests/Feature/Site/` | Ce qu'il prouve |
| --- | --- |
| `SiteContentTest` | Droits, brouillon jamais public, publication, dates des offres, fermeture du site |
| `SiteHomeTest`, `SiteCatalogueTest` | Prix identiques au catalogue, 404 attendus, nombre de requêtes fixe |
| `SitePagesTest` | Page mise en ligne depuis l'écran du super admin, puis retirée |
| `SiteContactTest` | Message à la bonne agence, sans fiche client ; robots, limite, suppression à la date |
| `SiteIndexingTest` | Rien d'indexable sans réglage ; pages privées exclues |
| `SitePhotosTest` | Réduction, redressement, métadonnées retirées |
| `SiteReviewTest` | Aucune ressource étrangère, aucun cookie de suivi |

**Hors tests** : contrôle au navigateur des 9 pages, de 320 à 1 280 px, sans erreur (`docs/securite/revue_site_public.md` §4). **Non regardée à l'écran** : la carte « Messages du site public » du back-office, couverte par les tests seulement.

## 3. Défauts corrigés

Les trois de la revue : limite du formulaire trop large, formulaire ouvert sans politique de confidentialité, mémoire des photos (`docs/securite/revue_site_public.md` §1).

Aussi corrigés : deux failles publiées pendant l'avenant dans des bibliothèques (`nette/php-generator`, puis `guzzlehttp/guzzle` le 17/12/2026, mises à jour), et un test de l'espace client qui échouait selon l'ordre d'exécution.

## 4. Écarts au plan

| Écart | Raison |
| --- | --- |
| **Pas de cache des contenus ni des prix** (S7) | 4 à 9 ms de base de données par page sur le poste : gain négligeable, et risque d'afficher un prix ou une offre périmés |
| **« Catégories en avant »** : toutes les catégories de l'agence, sans choix manuel | Une sélection serait un ajout au plan |

## 5. Charge

| Lot | Prévu (j) | Réel estimé (j) | Cumul (j) |
| --- | ---: | ---: | ---: |
| S1 | 3 | 2,5 | 2,5 |
| S2 | 1 | 0,5 | 3 |
| S3 | 1 | 1 | 4 |
| S4 | 1 | 0,5 | 4,5 |
| S5 | 0,5 | 0,5 | 5 |
| S6 | 1 | 0,5 | 5,5 |
| S7 | 0,5 | 0,5 | 6 |
| S8 | 1 | 1 | **7** |

## 6. Réserves et questions ouvertes

| Point | Qui | Bloque |
| --- | --- | --- |
| Textes et photos du site (Q119) | Direction | La publication des pages et des offres |
| Caution, kilométrage, franchise (Q14, Q43, Q45) : ces montants deviennent publics | Direction | L'ouverture du site |
| Mentions légales, conditions et confidentialité (Q23) | Conseil juridique | L'ouverture du site et du formulaire |
| Déclaration INPDP couvrant les messages (Q67, Q124) | Direction, conseil juridique | L'ouverture du formulaire |
| Téléphones et adresses des agences à vérifier en production | Direction | L'ouverture du site |
| Vrais téléphones, lecteur d'écran, vitesse, compression | Hafedh, agences, en recette | L'ouverture du site |
| Accord écrit du 14/12/2026 à verser au dossier `docs/espace_client/` | Hafedh | Non |

Ces réserves bloquent l'ouverture du site, pas la fusion dans `main` : tout y reste fermé.

## 7. Commandes pour le responsable technique

```bash
git push origin phase/11b-site-public
```

Après la validation : pull request vers `main`, CI verte, fusion. Essais en recette : `docs/recette/cahier_de_recette_lot2.md` §2 bis. Ouverture : `docs/mise_en_ligne_espace_client.md` §4 bis.

## 8. Validé le 17/12/2026

1. L'avenant **avec les réserves** du §6.
2. L'absence de cache (§4).
3. « Catégories en avant » sans sélection manuelle (§4).
