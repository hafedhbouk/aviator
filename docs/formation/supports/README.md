# Supports de formation (Word et PowerPoint)

Sources des documents remis lors de la formation des utilisateurs (phase 10, formation) :

| Source | Document produit | Pour |
| --- | --- | --- |
| [guide_utilisateur_agence.md](guide_utilisateur_agence.md) | Aviator - Guide de l'utilisateur d'agence.docx | Les agents des agences |
| [guide_admin_siege.md](guide_admin_siege.md) | Aviator - Guide de l'admin du siège.docx | L'admin du siège |
| [guide_super_admin.md](guide_super_admin.md) | Aviator - Guide du super admin.docx | La direction |
| [guide_formateur.md](guide_formateur.md) | Aviator - Guide du formateur.docx | Le formateur : déroulé des séances 1 à 5, exercices, grilles d'évaluation |
| `scripts/formation/deck.js` | Aviator - Présentation de la formation.pptx | Le formateur : diapositives et notes de l'animateur |

Ces guides détaillés, illustrés de captures, complètent les [guides de référence](../../guides/README.md). Les sections « Votre menu » et « Vos droits » des guides de référence sont vérifiées par les tests : en cas d'écart, ce sont elles qui font foi. Les séances 1 à 4 reprennent le [plan de formation](../plan_de_formation.md) et le [cahier d'exercices](../exercices.md). La séance 5 (évolutions du parc, exercices P1 à P9) n'est décrite que dans le guide du formateur.

## Générer les documents

Sur le poste, dans Git Bash, depuis `/d/aviator` (Node.js ; Word pour le sommaire et les PDF) :

```bash
scripts/formation/build.sh                         # dans /d/aviator-builds/formation
scripts/formation/build.sh /d/formation/supports   # ou dans un autre dossier, hors du dépôt
scripts/formation/build.sh --sans-word             # sans Word : sommaires à mettre à jour à l'ouverture, pas de PDF
```

Le premier lancement installe les paquets de `scripts/formation/package.json` (`npm ci`). Les documents produits ne sont pas versionnés : on les régénère après toute modification d'une source ou d'une capture.

Syntaxe des sources, en plus du Markdown habituel (titres, listes, tableaux, images, gras) :

- un titre de niveau 1 commence une page et reçoit son numéro de chapitre (sauf dans le guide du formateur) ;
- encadrés `:::info`, `:::warn`, `:::stop`, `:::tip`, `:::anim` (pour l'animateur) et `:::ok` (résultat attendu), fermés par `:::`.

## Refaire les captures

Les captures (`captures/`, 1 440 × 900) sont prises sur la **base de développement** (`https://aviator.test`), avec les données fictives des seeders, et jamais sur la recette ni la production. La liste des écrans, les comptes utilisés et les zones floutées sont dans `scripts/formation/captures.json`.

```bash
node scripts/formation/shoot.mjs /d/aviator-builds/qa.json            # captures manquantes, trois profils
node scripts/formation/shoot.mjs /d/aviator-builds/qa.json ag --force # refaire toutes celles de l'agence
```

- Le fichier d'identifiants (`{ "password": "…", "secret": "…" }` : mot de passe et secret de double authentification des comptes de captures) reste **hors du dépôt** ; le script refuse un fichier placé dans le dépôt.
- Le compte d'agence de `captures.json` doit être rattaché à l'agence de Sousse, comme sur les captures actuelles.
- Les numéros d'enregistrement des adresses (réservation 402, contrat 5…) sont ceux de la base de développement actuelle : à revoir si elle est recréée.
- Deux captures sont floutées à la prise (`blur` dans `captures.json`) : la liste des utilisateurs et le carnet d'adresses, dont certaines coordonnées ne sont pas fictives. Une nouvelle capture qui montre des noms, des téléphones ou des e-mails réels est floutée de la même façon avant d'être ajoutée.
- Une erreur 500 passagère du poste est rechargée jusqu'à deux fois ; une page qui reste en erreur est signalée et le script échoue.

`tests/Feature/Docs/TrainingSupportsTest.php` vérifie que chaque image citée par une source ou par la présentation existe, et que la liste de `captures.json` correspond exactement au dossier `captures/`.
