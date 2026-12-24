# Guides utilisateurs (D105)

Un guide par profil, organisé par tâche, et un guide d'une page pour les clients :

| Guide | Pour |
| --- | --- |
| [Guide du super admin](guide_super_admin.md) | La direction : approbations, utilisateurs, audit, carnet d'adresses, paramètres fiscaux, reprise et sauvegardes |
| [Guide de l'admin du siège](guide_admin_siege.md) | Le siège : parc, leasing, maintenance, dépenses, avoirs, exports pour l'expert-comptable, paramétrage courant |
| [Guide de l'utilisateur d'agence](guide_utilisateur_agence.md) | Le comptoir : réservation, départ, retour, facture, encaissement, caution, caisse |
| [Réserver en ligne avec Aviator](guide_client.md) | Les clients, une page à remettre ou à afficher en agence, après l'ouverture de l'espace client (lot 2) |

La formation des utilisateurs s'appuie sur ces guides : [plan de formation](../formation/plan_de_formation.md) et [cahier d'exercices](../formation/exercices.md).
Les supports remis en formation (guides détaillés par profil et guide du formateur en Word, présentation PowerPoint) se génèrent à partir de [docs/formation/supports](../formation/supports/README.md).

## Règles de rédaction

- Les captures (`captures/`) sont prises sur la **base de développement**, avec des données fictives. Jamais de capture de la recette ou de la production.
- Les sections « Votre menu » et « Vos droits » sont comparées à l'application par `tests/Feature/Docs/UserGuidesTest.php` : la matrice des droits réglée par `aviator:sync-permissions` et le menu affiché pour chaque profil. Un droit ou une entrée de menu modifié fait échouer `composer check` tant que le guide n'est pas mis à jour.
- Le même test vérifie que chaque capture, chaque document et chaque titre cité existe.
- Les libellés en gras du guide du client sont comparés à ceux de l'espace client par `tests/Feature/Docs/ClientDocsTest.php`.
- Pas d'aide intégrée à l'application dans le lot 1 (D105).

## Export en PDF (formation)

Sur le poste, dans Git Bash :

```bash
scripts/guides-pdf.sh                      # PDF dans /d/aviator-builds/guides
scripts/guides-pdf.sh /d/formation/guides  # ou dans un autre dossier, hors du dépôt
```

Le script convertit chaque guide en HTML, puis l'imprime en PDF avec Edge ou Chrome, sans interface et sans accès au réseau. Les PDF ne sont pas versionnés : ils se régénèrent à chaque version.
