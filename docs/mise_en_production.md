# Mise en production du lot 1 — liste de contrôle

> Phase 10 (D103). §1 : inventaire des préalables (lot L0, état au 11/12/2026). §2 et §3 : contrôle de mise en production et commandes préparées (lot L8). Le numéro de version et l'archive sont précisés au lot L12.
> Règle (§6.5 du cahier) : **aucun déploiement en production sans sauvegarde vérifiée, tests réussis et autorisation explicite.** Claude Code ne déploie pas : Hafedh exécute les commandes.

> Espace client (lot 2) : liste propre, `docs/mise_en_ligne_espace_client.md`. Le lot 1 se met en production avec l'espace client fermé (ligne « Espace client » de `check-environment` : OK, « Fermé »).

## 1. Préalables hors développement

**Bloquant** : la mise en production est refusée tant que la case n'est pas cochée, preuve à l'appui.

| # | Préalable | Porteur | Bloquant | Preuve attendue | État au 11/12/2026 | ☐ |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | Recette installée, `aviator:check-environment` joint | Hafedh | Oui | Sortie de la commande sur la recette | **Non installée** (réserve de la phase 2) ; échéance : fin du lot L5 | ☐ |
| 2 | Paramétrage complet saisi en recette, puis en production | Admin du siège | Oui | `docs/guide_saisie_parametrage.md` suivi ; relecture par Hafedh | Non commencé (dépend de 1) | ☐ |
| 3 | Mentions obligatoires des factures saisies sur la base de production | Super admin | Oui | Ligne « Règles fiscales » sans ERREUR | Non saisies (réserve de la phase 6) | ☐ |
| 4 | Rapport de configuration fiscale produit sur la base de production, **signé par la direction**, copie versée dans `docs/reference/regles_fiscales_validees/` (fichier nouveau) | Direction | Oui | PDF signé | Non produit (dépend de 3) | ☐ |
| 5 | Aucune règle fiscale non `CONFIRMED` sans justificatif ; chaque règle `CONFIRMED` renvoie à un document validé | Hafedh | Oui | `check-environment` ; rapport n° 4 | Contrôle en place depuis la phase 3 | ☐ |
| 6 | Numérotation au format validé `AVI-{SEQUENCE}` / `AV-{SEQUENCE}`, sauf confirmation du cabinet versée (Q87) | Hafedh | Oui | Écran de numérotation | Format validé en place ; Q87 sans réponse | ☐ |
| 7 | Courriel de la direction sur la série des avoirs (Q30) confirmé nominativement (Faouzi Bannour) | Direction | Oui | Confirmation versée dans `regles_fiscales_validees/` | À vérifier | ☐ |
| 8 | Déclaration du traitement à l'INPDP (Q67) | Direction | **Oui** | Récépissé | Ouverte | ☐ |
| 9 | Cadre juridique de la liste noire : motifs et durée de conservation (Q17) | Conseil juridique | Oui | Avis écrit | Ouverte (réserve de la phase 7) | ☐ |
| 10 | Modèle de contrat et conditions générales validés (Q15) ; à défaut, décision Q113 | Conseil juridique, direction | Oui (Q113 par défaut) | Avis écrit ; `contracts.template_validated` | Ouverte | ☐ |
| 11 | Titulaire du compte super admin et signataire du procès-verbal de recette (Q2) | Direction | Oui | Nom, fonction | Ouverte | ☐ |
| 12 | Sous-domaine de production (Q114) et certificat | Direction, Hafedh | Oui | DNS, HTTPS | Ouverte (défaut `gestion.aviator.tn`) | ☐ |
| 13 | Fichiers réels de reprise (Q18, Q21) | Direction | Oui pour la reprise | Simulation sans anomalie bloquante | Modèles publiés (`docs/reprise/`) ; fichiers non reçus | ☐ |
| 14 | Traitement des sommes reprises par le cabinet (Q109 à Q111) | Cabinet | Non (valeurs par défaut réglables) | Réponse écrite | Ouvertes | ☐ |
| 15 | Date de bascule, gel de l'ancien système, garde de la copie mensuelle (Q112) | Direction | Oui | Réponse écrite | Ouverte | ☐ |
| 16 | Rapprochement de la reprise signé par la direction (D104) | Direction | Oui | État signé dans `docs/reprise/` | Après la répétition (L5) | ☐ |
| 17 | Recette signée : procès-verbal sans anomalie bloquante ouverte (D106) | Super admin | Oui | `docs/recette/pv_recette_lot1.md` signé | Après L13 | ☐ |
| 18 | Restauration testée sur la recette (D102) | Hafedh | Oui | Compte rendu de l'essai | Après L7 et 1 | ☐ |
| 19 | Exports acceptés par le cabinet (Q1, Q82, Q100, Q101, Q103, Q104) | Cabinet | Avant la 1ʳᵉ clôture mensuelle | Accord écrit | En attente (réserve de la phase 8) | ☐ |
| 20 | Preuve du dépôt de la demande d'adhésion TTN conservée (Q84) | Direction | Non | Copie datée | Pièce à fournir | ☐ |
| 21 | Push et installation sur de vrais téléphones Android et iPhone | Hafedh | Non | Compte rendu `docs/essai_push_appareils.md` | Réserve de la phase 9 | ☐ |
| 22 | Essai sur une vraie tablette, atelier avec les agences, remesure du planning (300 ms) | Hafedh, agences | Non | Comptes rendus | Réserves des phases 4 et 5 | ☐ |
| 23 | Quota d'espace de l'hébergement saisi (Q108) | Super admin | Oui (contrôle `--go-live`) | Réglage `storage.quota_mb` | Ouverte | ☐ |
| 24 | Logo et charte graphique (icônes de la PWA) | Direction | Non | Fichiers reçus | Attendus | ☐ |

## 2. Contrôles techniques

Sur la **base de production**, juste avant l'ouverture aux agences, dans le terminal de cPanel :

```bash
cd ~/apps/prod/current && php artisan aviator:check-environment --go-live
```

Résultat attendu : « 0 erreur(s) ». La sortie complète est jointe à ce document, signée. L'option `--go-live` fait deux choses :
- elle passe en **ERREUR** des avertissements tolérés en recette (`EnvironmentChecker::GO_LIVE_STRICT`) ;
- elle ajoute les contrôles de la base de production (`GoLiveChecker`).

Sans l'option, la commande garde son comportement habituel.

| # | Contrôle (ligne de la commande) | Ce qui est exigé | Si ERREUR | Porteur | ☐ |
| --- | --- | --- | --- | --- | --- |
| T1 | APP_ENV, APP_DEBUG, HTTPS (APP_URL) | `production`, `false`, `https://…` | Corriger `shared/.env`, puis `php artisan optimize` | Hafedh | ☐ |
| T2 | Clés APP_KEY, AVIATOR_BLIND_INDEX_KEY, VAPID | Présentes, au bon format, conservées chez Aviator | `docs/gestion_des_cles.md` | Hafedh | ☐ |
| T3 | File, cache, sessions | `database` (mutualisé, D14) | Corriger `shared/.env` | Hafedh | ☐ |
| T4 | Envoi des e-mails, adresse d'expédition | SMTP du compte cPanel, adresse du domaine d'Aviator | Créer le compte e-mail, compléter `shared/.env` | Hafedh | ☐ |
| T5 | Planificateur (cron) | Passage il y a moins de 10 min | Tâche cron de l'étape 9 de `docs/installation_recette.md` | Hafedh | ☐ |
| T6 | Sauvegarde quotidienne | Réussie il y a moins de 26 h | `docs/sauvegarde.md` §2 et §4 | Hafedh | ☐ |
| T7 | Règles fiscales | Référentiel validé, aucune règle en attente de pièce, mentions des factures saisies (préalables 3 à 5) | Compléter les paramètres fiscaux | Super admin, Hafedh | ☐ |
| T8 | Numérotation des factures et des avoirs | `AVI-{SEQUENCE}`, `AV-{SEQUENCE}` ; année ou remise à zéro seulement avec la confirmation du cabinet (Q87) | `aviator:numbering` | Hafedh | ☐ |
| T9 | Comptes de développement | Aucun compte en `.test`, `qa.ui.*` ni `example.*` | Base neuve ; supprimer ces comptes | Hafedh | ☐ |
| T10 | Données d'exemple (DevSampleDataSeeder) | Aucune agence ni aucun fournisseur fictifs | Repartir d'une base vierge | Hafedh | ☐ |
| T11 | Super admin actif avec double authentification | Au moins un (Q2) | `aviator:create-super-admin`, puis double authentification à la première connexion | Hafedh, super admin | ☐ |
| T12 | Quota d'espace de l'hébergement (Q108) | Saisi | Paramétrage › Espace de stockage | Super admin | ☐ |
| T13 | Agrégat des statistiques | Construit dès qu'un véhicule existe | `php artisan aviator:stats:rebuild` (après la reprise) | Hafedh | ☐ |
| T14 | Modèle de contrat validé (Q15, Q113) | Validé par le conseil juridique | Paramétrage › Contrats, après l'avis écrit. Q113 : seule la direction peut décider d'ouvrir sans | Direction | ☐ |
| T15 | Versions de PHP et de MariaDB, extensions, droits d'écriture | Comme en recette | `docs/installation_recette.md` | Hafedh | ☐ |

Les **AVERTISSEMENTS** restants (extensions recommandées, `mysqldump` hors du PATH de PHP, connexions simultanées) sont examinés et notés ici, avec la décision prise.

## 3. Commandes de déploiement

Préparées par Claude Code, **exécutées par Hafedh**, d'abord sur la recette, puis sur la production. Aucune commande n'est lancée depuis le poste vers un serveur.

### 3.1 Recette (version candidate)

1. **Archive** : workflow GitHub « Release » sur l'étiquette `v1.0.0-rc.N` (lot L12). Télécharger `aviator-<version>.tar.gz` et son `.sha256`, puis les envoyer dans `~/deploiement/` de la recette (`docs/installation_recette.md`, étape 3).
2. **Installation**, dans le terminal de cPanel :
   ```bash
   cd ~/deploiement
   tar -xzf aviator-<version>.tar.gz ./scripts/install-release.sh ./scripts/rollback-release.sh
   bash scripts/install-release.sh recette ~/deploiement/aviator-<version>.tar.gz
   ```
   Elle passe par : empreinte, sauvegarde de la base, migrations, permissions, caches, `check-environment`.
3. **Sauvegarde** : tâche cron et première sauvegarde (`docs/sauvegarde.md` §2).
4. **Reprise** : répétition générale avec les fichiers réels (`docs/reprise/procedure_bascule.md` §2 à §6).
5. **Restauration** : essai réel (`docs/sauvegarde.md` §6), préalable n° 18.
6. **Contrôle** : `php artisan aviator:check-environment --go-live`. Sur la recette, seules ces lignes peuvent rester en ERREUR, en attendant leur pièce :
   - T11, si le compte de la direction n'est pas encore créé ;
   - T12 ;
   - T14.

   Toute autre erreur est corrigée avant la recette par les utilisateurs.

### 3.2 Production (version v1.0.0)

Après la recette signée (préalable n° 17) et l'**autorisation** du §4.

1. **Archive** : étiquette `v1.0.0` posée par Hafedh sur `main` (D107) ; workflow « Release » ; envoi dans `~/deploiement/` du compte de production, puis extraction des scripts comme au §3.1.
2. **Première installation** (`docs/installation_recette.md`, étapes 1 à 9, en remplaçant `recette` par `prod`) :
   ```bash
   cd ~/deploiement
   bash scripts/install-release.sh prod ~/deploiement/aviator-v1.0.0.tar.gz    # 1er lancement : crée shared/.env, puis s'arrête
   # compléter ~/apps/prod/shared/.env (APP_ENV=production, APP_DEBUG=false, APP_URL=https://<sous-domaine Q114>,
   # DB_*, MAIL_*, clés : docs/gestion_des_cles.md) et ~/.my.prod.cnf (étape 6)
   bash scripts/install-release.sh prod ~/deploiement/aviator-v1.0.0.tar.gz    # 2e lancement : installation ; demande « OUI v1.0.0 »
   ```
3. **Tâches cron** :
   - le planificateur chaque minute ;
   - la sauvegarde à 01:30, avec `mkdir -p ~/backups/prod` avant la première sauvegarde à la main (`docs/sauvegarde.md` §2).
4. **Comptes** : `php artisan aviator:create-super-admin` pour le titulaire désigné (Q2), puis double authentification à la première connexion.
5. **Paramétrage** : saisi par l'admin du siège et le super admin, selon `docs/guide_saisie_parametrage.md`. Il couvre la fiche société, les mentions des factures, le quota et le modèle de contrat.
6. **Bascule** (`docs/reprise/procedure_bascule.md`) :
   - gel de l'ancien système ;
   - imports dans l'ordre ;
   - `aviator:stats:rebuild`, `fleet:check-status`, `fleet:alerts` ;
   - rapprochement signé par la direction.
7. **Sauvegarde juste après la bascule** : `bash ~/apps/prod/current/scripts/backup.sh prod`.
8. **Contrôle final** : `php artisan aviator:check-environment --go-live`, « 0 erreur(s) », sortie jointe au §2.
9. **Ouverture aux agences**, sur décision de la direction (§4).

**Retour arrière** :
- l'application : `bash ~/apps/prod/current/scripts/rollback-release.sh prod` (version précédente, lors d'une mise à jour) ;
- les données : `restore-backup.sh prod <jeu> --confirm-production` (`docs/sauvegarde.md` §6) ;
- pendant la bascule : les critères d'abandon de `docs/reprise/procedure_bascule.md` §7.

## 4. Autorisation

| Rôle | Nom | Date | Signature |
| --- | --- | --- | --- |
| Super admin (direction d'Aviator) | [À COMPLÉTER — Q2] | | |
| Responsable technique | Hafedh | | |
