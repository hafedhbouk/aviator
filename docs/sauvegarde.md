# Sauvegardes — procédure

> Phase 10, lot L6 (D101, exigence J-08, cahier des charges §6.5). Restauration : lot L7 (`scripts/restore-backup.sh`, à venir).
> Les commandes sur la recette et la production sont **exécutées par le responsable technique**, dans le terminal de cPanel.
> Les sauvegardes contiennent toutes les données personnelles des clients (loi 2004-63) : **jamais hors de Tunisie**, jamais sur un service de stockage en ligne, jamais par messagerie.

## 1. Ce qui est sauvegardé

Chaque nuit à 01:30, la tâche cron de cPanel lance `scripts/backup.sh`. Le script n'est pas lancé par l'application : PHP n'a pas le droit de lancer un programme chez Oxahost (D14). Il produit un **jeu** de sauvegarde, dans `~/backups/<env>/daily/AAAAMMJJ_HHMMSS/` :

| Fichier | Contenu |
| --- | --- |
| `database.sql.gz` | La base entière. Le vidage est cohérent (`--single-transaction`) sans arrêter l'application, et il est vérifié : archive lisible, fin du vidage présente. |
| `private-files.tar.gz` | Les fichiers privés : pièces d'identité, permis, photos des états des lieux, PDF, exports. Ils sont lus dans `shared/storage/app/private`. |
| `SHA256SUMS` | Les empreintes des deux fichiers (`sha256sum -c SHA256SUMS` les vérifie). |

- **Conservation** : les 14 derniers jeux quotidiens, plus le premier jeu de chaque mois gardé 6 mois dans `~/backups/<env>/monthly/AAAA-MM/`. La copie mensuelle est un lien physique et ne prend pas de place en plus. Ces durées se règlent en tête du script ou par `AVIATOR_KEEP_DAILY` et `AVIATOR_KEEP_MONTHLY`.
- **Espace** : compter environ 20 fois la taille d'un jeu, dans le quota du compte. L'écran « Espace de stockage » (D94) ne compte pas `~/backups` : surveiller aussi l'espace disque dans cPanel.
- **Hébergeur** : les sauvegardes d'Oxahost (JetBackup) restent en place, à côté. Elles ne remplacent ni celles-ci ni la copie mensuelle hors du serveur.

## 2. Mise en place (une fois par environnement)

1. **Identifiants** : le fichier `~/.my.<env>.cnf` est celui de l'étape 6 de `docs/installation_recette.md`. Il est déjà créé pour `install-release.sh`.
2. **Dossier et première sauvegarde à la main** :

   ```bash
   mkdir -p ~/backups/recette && chmod 700 ~/backups ~/backups/recette
   bash ~/apps/recette/current/scripts/backup.sh recette
   ```

   La dernière ligne doit être « Terminé. ». Pour vérifier les empreintes :

   ```bash
   cd ~/backups/recette/daily/$(ls ~/backups/recette/daily | tail -n 1) && sha256sum -c SHA256SUMS
   ```

   Les deux lignes doivent finir par « OK ».
3. **Tâche cron** (cPanel → Tâches Cron) : réglage personnalisé `30 1 * * *`, avec cette commande :

   ```text
   bash /home/<cpaneluser>/apps/recette/current/scripts/backup.sh recette >> /home/<cpaneluser>/backups/recette/backup.log 2>&1
   ```

   Si `php` n'est pas PHP 8.3 (étape 2 de l'installation), préfixer la commande par `AVIATOR_PHP=/opt/alt/php83/usr/bin/php`. Le script suit le lien `current` : il est mis à jour avec chaque version. Le dossier `~/backups/<env>` doit exister avant le premier passage du cron, car c'est là que le journal est écrit.
4. **Contrôle** : `php artisan aviator:check-environment`, ligne « Sauvegarde quotidienne » en OK. Dans l'application : **Administration › Import et sauvegarde**, bloc « Sauvegardes ».

Pour la production : la même chose, en remplaçant `recette` par `prod`.

## 3. Suivi au quotidien

- **Bloc « Sauvegardes »** (super admin seul), en lecture seule :
  - la dernière sauvegarde réussie (date, taille) ;
  - la dernière tentative, si elle a échoué ;
  - les jeux quotidiens et mensuels présents sur le serveur ;
  - la politique de sauvegarde.
- **Alerte « Sauvegarde manquante »** : notification aux super admins actifs si la dernière réussite a plus de 26 h. Le contrôle a lieu chaque jour à 08:00. L'alerte ne part **qu'une fois** par épisode ; elle repart si une sauvegarde réussit puis manque à nouveau. Le push ne contient aucune donnée.
- **`aviator:check-environment`**, ligne « Sauvegarde quotidienne » :
  - **ERREUR** : plus de 26 h sans réussite, ou fichier d'état illisible ;
  - **AVERTISSEMENT** : dernier passage en échec, ou aucune sauvegarde encore enregistrée.
- **Sauvegarde immédiate**, avant une opération risquée par exemple : la même commande qu'au §2, point 2. Il n'y a pas de bouton dans l'application, faute de pouvoir y lancer un programme. C'est un écart à l'exigence J-08 (« déclenchable par l'administrateur »), à valider (P2).

## 4. En cas d'échec

1. **Lire le détail** dans le terminal de cPanel :
   - `~/backups/<env>/last-error.log` : message de l'outil de vidage ou de `tar` ;
   - `~/backups/<env>/backup.log` : déroulé de chaque nuit.

   L'application n'affiche qu'un message court, sans identifiant ni texte technique.
2. **Causes courantes** :

   | Message | Cause probable |
   | --- | --- |
   | « Identifiants de la base introuvables » | Le fichier `~/.my.<env>.cnf` est absent. |
   | « Vidage de la base impossible » | Mot de passe changé dans cPanel sans mettre à jour `~/.my.<env>.cnf`, ou droits retirés. |
   | « … illisible » ou « incomplet » | Quota ou disque plein. |
   | « Une sauvegarde est déjà en cours » | Deux lancements simultanés ; le second s'arrête sans rien toucher. |

3. **Après correction**, relancer à la main (§2, point 2) et vérifier le bloc « Sauvegardes ».

Un échec ne laisse jamais de jeu partiel : le jeu est préparé dans un dossier temporaire et mis en place seulement une fois complet et vérifié. Les jeux précédents restent intacts.

## 5. Copie mensuelle hors du serveur (en Tunisie)

**Par défaut (Q112)** : le super admin s'en charge, sur un disque chiffré gardé en Tunisie, hors des locaux de l'agence qui héberge le poste. Le faire la première semaine de chaque mois.

1. cPanel → **Gestionnaire de fichiers** → `backups/prod/monthly/AAAA-MM/` : télécharger les trois fichiers (`database.sql.gz`, `private-files.tar.gz`, `SHA256SUMS`).
2. **Vérifier les empreintes** sur l'ordinateur :
   - Windows : `certutil -hashfile database.sql.gz SHA256`, puis la même commande pour `private-files.tar.gz` ;
   - comparer chaque résultat à la ligne correspondante de `SHA256SUMS`.

   Une empreinte différente veut dire que le fichier est abîmé : le télécharger à nouveau.
3. **Copier les trois fichiers sur le disque chiffré** (BitLocker To Go ou VeraCrypt ; le mot de passe n'est jamais noté avec le disque), dans un dossier `aviator-prod-AAAA-MM`.
4. **Effacer les fichiers de l'ordinateur** (dossier Téléchargements et corbeille).
5. **Tenir le registre des copies** :
   - date ;
   - mois copié ;
   - les deux empreintes ;
   - personne ;
   - lieu de garde.

   Le registre ne contient aucune donnée de client.
6. **Durée de garde des copies** : à fixer par la direction (Q112). Une copie retirée est effacée de façon sûre (formatage du volume chiffré).

**Interdits** :
- envoyer une sauvegarde par e-mail, par WhatsApp ou par un service en ligne (Google Drive, Dropbox, OneDrive…) ;
- la garder hors de Tunisie ;
- la copier sur un poste d'agence.

## 6. Restauration

La procédure et le script (`scripts/restore-backup.sh`) arrivent avec le lot L7 (D102) : empreintes contrôlées, mise en maintenance, base et fichiers restaurés, `aviator:check-environment`. Un essai réel a lieu sur la recette chaque trimestre (§6.5).

## 7. Essai sur le poste (lot L6)

- **Tests automatisés** : `tests/Feature/Release/BackupScriptTest.php` exécute `scripts/backup.sh` dans un faux dossier personnel. Ils couvrent :
  - le jeu complet, les empreintes, la copie mensuelle et le fichier d'état ;
  - la rotation ;
  - l'échec sans jeu partiel ni détail sensible dans l'état ;
  - le vidage tronqué ;
  - le verrou abandonné ;
  - un vidage réel de la base de test par `mariadb-dump` quand l'outil est présent (poste Laragon ; la CI n'a que le client MySQL).

  Côté application : `tests/Feature/Admin/BackupStatusTest.php`.
- **Essai réel du 12/12/2026** : base de développement (96 tables) et fichiers d'essai. Résultats :
  - jeu complet en 8 s ;
  - `sha256sum -c` OK ;
  - avec un mot de passe faux, échec propre : aucun jeu partiel, la dernière réussite est gardée, et le message de l'outil reste dans `last-error.log`.
