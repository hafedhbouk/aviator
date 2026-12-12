# Procédure de bascule — reprise des données de l'ancien système

> Phase 10, lot L5 (D95 à D100, D104). Mode d'emploi général : `README.md` ; colonnes des fichiers : `modeles_fichiers.md`.
> Les commandes sur la recette et la production sont **exécutées par le responsable technique** (terminal de cPanel), jamais depuis le poste.
> Points encore ouverts : date et gel (Q112), cautions en espèces et fond de caisse (Q111), modèle de contrat (Q113). Les valeurs par défaut sont indiquées ci-dessous.

## 1. Vue d'ensemble

| Étape | Où | Qui | Durée mesurée¹ |
| --- | --- | --- | --- |
| 0. Répétition générale avec les fichiers réels | Recette | Super admin, responsable technique | ~2 min d'import, plus le contrôle |
| 1. Gel de l'ancien système | Ancien système | Direction | — |
| 2. Extraction des six fichiers et des totaux de contrôle | Ancien système | Direction | — |
| 3. Sauvegarde de la production avant import | Production | Responsable technique | (lot L6) |
| 4. Imports dans l'ordre (§4) | Production | Super admin | ~1 min 30 au volume d'Aviator |
| 5. Contrôles après import (§5) | Production | Responsable technique | ~15 s |
| 6. Rapprochement signé par la direction (§6) | Production, papier | Direction | — |
| 7. Ouverture aux agences | — | Direction | — |

¹ Répétition sur le poste (§8), jeu fictif de 1 000 clients, 50 véhicules, 15 financements, 30 contrats en cours, 30 cautions, 100 créances.

**Par défaut (Q112)** : bascule un lundi matin ; ancien système en lecture seule dès le dimanche soir ; réservations à venir saisies à la main par les agences avant la bascule.

## 2. Avant le jour J

1. **Répétition générale en recette avec les fichiers réels complets** (étapes 4 à 6 de ce document, sur la recette). Corriger les fichiers jusqu'à : aucune ligne rejetée sans explication, rapprochement égal aux totaux de l'ancien système. La recette est purgée des données réelles ensuite (§7).
2. **Paramétrage de la production terminé**, car la simulation le vérifie et refuse un fichier qui en dépend :
   - agences ;
   - catégories actives (codes de la colonne `categorie`) ;
   - fournisseurs nommés dans les fichiers (concessionnaires, assureurs, sociétés de leasing, banques) ;
   - options tarifées (colonne `options`) ;
   - modes de paiement actifs (espèces, chèque, carte, virement) ;
   - un super admin avec la double authentification.
3. **Réservations à venir** saisies à la main par les agences (Q112) : elles ne font pas partie de la reprise.
4. **Totaux de contrôle de l'ancien système** préparés par la direction, dans le même découpage que l'état de rapprochement (§6) :
   - véhicules par agence et par statut ;
   - contrats en cours par agence ;
   - cautions détenues par mode (nombre et montant) ;
   - impayés par agence (nombre et reste dû).
5. **Règle sur les cautions en espèces (Q111)** : par défaut, elles sont suivies comme cautions détenues, hors fond de caisse (`migration.cash_deposits_in_float = false`). À changer avant l'import des cautions si l'expert-comptable en décide autrement.

## 3. Gel et extraction (jour J − 1)

1. **Gel** : l'ancien système passe en lecture seule. À partir de cette heure, plus aucun départ, retour, encaissement ni caution n'y est saisi. Un départ urgent se fait sur papier et sera saisi dans Aviator après l'ouverture.
2. **Extraction** des six fichiers aux modèles de `modeles_fichiers.md`, au moment du gel. Les fichiers contiennent des données personnelles : support chiffré, jamais par messagerie ni service hébergé hors de Tunisie (`README.md`).
3. **Totaux de contrôle** relevés au même moment (§2, point 4).

## 4. Ordre des imports (jour J)

Écran **Administration › Import et sauvegarde**, super admin. Pour chaque fichier :
1. le déposer ;
2. lire la simulation et télécharger le rapport d'anomalies ;
3. ne lancer l'import qu'après avoir compris chaque ligne rejetée.

Un fichier corrigé se dépose à nouveau. Les lignes déjà importées sont reconnues et ignorées, jamais en double.

| # | Fichier | Type | Dépend de |
| --- | --- | --- | --- |
| 1 | `clients.xlsx` | Clients (import de la phase 7) | — |
| 2 | `vehicules.xlsx` | Véhicules | Agences, catégories, fournisseurs |
| 3 | `financements.xlsx` | Financements (leasing, crédit) | Véhicules |
| 4 | `contrats_en_cours.xlsx` | Contrats en cours | Clients, véhicules, options |
| 5 | `cautions.xlsx` | Cautions détenues | Contrats en cours |
| 6 | `impayes.xlsx` | Impayés (créances reprises) | Clients |

L'ordre est obligatoire : un contrat dont le client ou le véhicule n'est pas encore importé est rejeté, comme une caution dont le contrat est absent.

**En secours**, dans le terminal de cPanel (même service, même journal) :

```bash
php artisan aviator:import-customers clients.xlsx --user=<super admin>            # simulation
php artisan aviator:import-customers clients.xlsx --user=<super admin> --import   # import
php artisan aviator:migrate vehicles vehicules.xlsx --user=<super admin> --import
php artisan aviator:migrate financings financements.xlsx --user=<super admin> --import
php artisan aviator:migrate active_contracts contrats_en_cours.xlsx --user=<super admin> --import
php artisan aviator:migrate deposits cautions.xlsx --user=<super admin> --import
php artisan aviator:migrate receivables impayes.xlsx --user=<super admin> --import
```

**Limite du mutualisé.** Sur l'écran, l'import avance par paquets, un paquet par rafraîchissement de la page, donc une requête web par paquet. Un paquet s'arrête à 200 lignes ou après 20 secondes, au premier des deux (`aviator.migration.batch_seconds`). Il reste ainsi loin de la limite d'exécution de 120 s (`docs/installation_recette.md`). Un import interrompu (page fermée, coupure) reprend où il s'était arrêté : rouvrir l'écran ou lancer `--resume=<numéro>`.

## 5. Contrôles après import

À lancer dans le terminal de cPanel, dans cet ordre :

```bash
php artisan aviator:stats:rebuild        # statistiques reconstruites avec les données reprises
php artisan fleet:check-status           # cohérence des statuts du parc et des documents
php artisan fleet:alerts                 # alertes d'échéance des documents repris
php artisan aviator:migrate:reconcile    # état de rapprochement dans le terminal
```

Vérifications :
- `fleet:check-status` affiche « 0 rendu(s) indisponible(s) ». Sinon, un document repris (assurance, visite) est échu ou manquant : le corriger sur la fiche du véhicule.
- L'écran « Import et sauvegarde » n'affiche aucune reprise restée « en cours ».
- Pour quelques contrats repris, comparer la fiche au contrat papier :
  - numéro d'origine (« Contrat d'origine (ancien système) ») ;
  - véhicule au statut « Loué » ;
  - caution ;
  - encaissement repris.

## 6. Rapprochement signé (D104)

1. Écran **Import et sauvegarde**, section « Rapprochement (D104) », bouton **« Télécharger l'état à signer »**. Le classeur est aussi écrit par `php artisan aviator:migrate:reconcile --export --user=<super admin>`, et le téléchargement est inscrit au journal d'audit.
2. La direction reporte, ligne par ligne, les totaux de l'ancien système (colonne « Ancien système ») et explique chaque écart (colonne « Écart expliqué »).
3. **Un écart non expliqué suspend la bascule** (§7).
4. L'état signé (des totaux, sans aucune donnée personnelle) est versé dans `docs/reprise/` : `rapprochement_bascule_signe.pdf`.

## 7. Critères d'abandon et retour arrière

La bascule est **abandonnée**, et l'ancien système reste l'outil de travail, si l'une de ces conditions se présente :
- un écart de rapprochement que la direction ne sait pas expliquer ;
- des lignes rejetées qu'on ne peut pas corriger dans la fenêtre prévue (la matinée du lundi, par défaut) ;
- un contrôle du §5 en échec non corrigé ;
- une erreur de l'application pendant un import, qui ne se résout pas en le reprenant.

**Retour arrière** : restaurer la sauvegarde de l'étape 3 (procédure de restauration, lot L7), lever le gel de l'ancien système et fixer une nouvelle date. Les agences reprennent sur l'ancien système et y saisissent les départs faits sur papier.

**Après une bascule réussie** :
- l'ancien système reste consultable en lecture seule (durée à fixer par la direction) ;
- les fichiers de reprise sont supprimés de la recette ;
- la recette est purgée de toute donnée réelle, avant toute nouvelle utilisation pour la formation ou les tests.

## 8. Répétition sur le poste (jeu fictif)

Le jeu fictif sert à vérifier la procédure sans aucune donnée réelle. Il n'est jamais utilisé en recette ni en production : la commande refuse hors de `APP_ENV=local`.

```bash
# base jetable (les bases test_* sont ouvertes à tous les comptes de MariaDB sur le poste)
php artisan tinker --execute="DB::statement('CREATE DATABASE test_aviator_rehearsal CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');"
R="scripts/clean-env.sh env DB_DATABASE=test_aviator_rehearsal php artisan"
$R migrate --seed --force
$R aviator:migrate:sample storage/app/repetition --setup   # paramétrage minimal, super admin repetition.reprise@aviator.test
# puis les sept commandes du §4 avec --user=repetition.reprise@aviator.test et les fichiers .csv du dossier
$R aviator:migrate:reconcile --compare=storage/app/repetition/attendus.json
```

`attendus.json` contient les totaux calculés par le générateur à partir de ses propres lignes. `--compare` échoue au moindre écart. Le test `tests/Feature/Migration/RehearsalTest.php` rejoue ce parcours à petite échelle à chaque `composer check`.

**Résultat de la répétition du 12/12/2026** (poste, MariaDB 10.11, PHP 8.3) :

| Import | Lignes | Importées | Rejetées | Durée de la commande² | Plus long paquet |
| --- | --- | --- | --- | --- | --- |
| Clients | 1 000 | 1 000 (dont 100 entreprises « à compléter ») | 0 | 30,7 s | 5,0 s (200 lignes) |
| Véhicules | 50 | 50 | 0 | 11,2 s | 6,9 s |
| Financements | 15 | 15 | 0 | 15,3 s | 10,0 s (~0,7 s par financement) |
| Contrats en cours | 30 | 30 | 0 | 6,2 s | 2,6 s |
| Cautions | 30 | 30 | 0 | 5,7 s | 1,4 s |
| Impayés | 100 | 100 | 0 | 5,7 s | 1,5 s |
| Rapprochement | — | — | — | 2,8 s | — |

² Simulation et import, démarrage de PHP compris (~3 s par commande).

- Contrôles du §5 : `aviator:stats:rebuild` 5,6 s, `fleet:check-status` 3,3 s (50 véhicules contrôlés, 0 rendu indisponible), `fleet:alerts` 2,9 s.
- Rapprochement : **égal aux totaux attendus** (véhicules par agence et statut, 30 contrats, 30 cautions pour 15 000,000 DT, 100 créances pour 19 675,000 DT de reste dû).
- **Second dépôt des mêmes fichiers** :
  - le fichier identique est refusé (« déjà importé ») ;
  - une copie modifiée est simulée, mais toutes ses lignes sont « déjà présentes, ignorées » (clients : « doublons non importés ») ;
  - le rapprochement est inchangé.
- La base jetable et les fichiers de la répétition ont été supprimés ensuite.

Mesurée sur le mutualisé, la durée sera plus longue, d'un facteur à relever lors de la répétition en recette. Le budget de 20 s par paquet garde une marge d'un facteur 6 sous la limite de 120 s.
