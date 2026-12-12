#!/usr/bin/env bash
# Restaure un jeu de sauvegarde d'Aviator (phase 10, lot L7, D102), dans le terminal de cPanel.
#
# Usage : bash restore-backup.sh <recette|prod> <dossier du jeu> [--confirm-production]
#   <dossier du jeu> : ~/backups/<env>/daily/AAAAMMJJ_HHMMSS ou ~/backups/<env>/monthly/AAAA-MM
#   (ou une copie mensuelle renvoyée sur le serveur), produit par scripts/backup.sh.
#
# Déroulé :
#   1. empreintes du jeu contrôlées (SHA256SUMS) : un jeu altéré est refusé, rien n'est touché ;
#   2. garde-fous : en production, --confirm-production ET saisie du nom de la base ; sur la
#      recette, avertissement si le jeu vient de la production (données réelles) ;
#   3. sauvegarde de sécurité de l'état actuel (backup.sh) : un retour reste possible ;
#   4. mise en maintenance ;
#   5. base : tables actuelles supprimées, vidage importé ;
#   6. fichiers privés : dossier actuel mis de côté (private.avant-restauration-…), archive extraite ;
#   7. caches vidés, aviator:check-environment, sortie de maintenance.
#
# Identifiants de la base : ~/.my.<env>.cnf (comme install-release.sh et backup.sh).
# Variables facultatives : AVIATOR_PHP, AVIATOR_MYSQL (client : mariadb, sinon mysql).
# Pour les essais seulement : AVIATOR_APPS_DIR, AVIATOR_BACKUP_DIR, AVIATOR_MY_CNF,
# AVIATOR_SKIP_SAFETY_BACKUP=1 (pas de sauvegarde de sécurité), AVIATOR_ARTISAN (commande
# artisan à la place de « php current/artisan »).
#
# Pas de « set -e » global : chaque étape est vérifiée, avec un arrêt propre.

ENV_NAME="${1:-}"
SET_DIR="${2:-}"
FLAG="${3:-}"
PHP_BIN="${AVIATOR_PHP:-php}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
MAINTENANCE_ON=0

step() { printf '\n== %s\n' "$1"; }
info() { printf '   %s\n' "$1"; }

fail() {
  printf '\nERREUR : %s\n' "$1" >&2
  [ -n "${2:-}" ] && printf 'Action conseillée : %s\n' "$2" >&2
  if [ "$MAINTENANCE_ON" -eq 1 ]; then
    printf 'L'"'"'application reste en MAINTENANCE. Après correction, relancer la restauration ; pour la remettre en ligne telle quelle : %s %s/current/artisan up\n' "$PHP_BIN" "$APP_DIR" >&2
  else
    printf 'Restauration arrêtée : rien n'"'"'a été modifié.\n' >&2
  fi
  exit 1
}

artisan() {
  if [ -n "${AVIATOR_ARTISAN:-}" ]; then
    local command
    read -r -a command <<< "$AVIATOR_ARTISAN"
    "${command[@]}" "$@"
  else
    "$PHP_BIN" "$APP_DIR/current/artisan" "$@"
  fi
}

sha256_of() {
  if command -v sha256sum > /dev/null 2>&1; then
    local out
    out="$(sha256sum "$1")" || return 1
    printf '%s' "${out%% *}"
  else
    "$PHP_BIN" -r 'echo hash_file("sha256", $argv[1]);' "$1"
  fi
}

case "$ENV_NAME" in
  recette | prod) ;;
  *) fail "Environnement inconnu : « $ENV_NAME »." "bash restore-backup.sh <recette|prod> <dossier du jeu> [--confirm-production]" ;;
esac
case "$FLAG" in
  '' | --confirm-production) ;;
  *) fail "Option inconnue : « $FLAG »." "Seule option : --confirm-production (production)." ;;
esac

APP_DIR="${AVIATOR_APPS_DIR:-$HOME/apps}/$ENV_NAME"
CNF="${AVIATOR_MY_CNF:-$HOME/.my.$ENV_NAME.cnf}"
PRIVATE_PARENT="$APP_DIR/shared/storage/app"
STAMP="$(date +%Y%m%d_%H%M%S)"

MYSQL_BIN="${AVIATOR_MYSQL:-}"
if [ -z "$MYSQL_BIN" ]; then
  if command -v mariadb > /dev/null 2>&1; then MYSQL_BIN=mariadb; else MYSQL_BIN=mysql; fi
fi

# --- 1. Jeu de sauvegarde et empreintes ------------------------------------------

step "1/7 Jeu de sauvegarde"
[ -n "$SET_DIR" ] && [ -d "$SET_DIR" ] || fail "Dossier du jeu introuvable : « $SET_DIR »." "ls ~/backups/$ENV_NAME/daily ~/backups/$ENV_NAME/monthly"
SET_DIR="$(cd "$SET_DIR" && pwd)"
for file in database.sql.gz private-files.tar.gz SHA256SUMS; do
  [ -f "$SET_DIR/$file" ] || fail "Jeu incomplet : $file absent de $SET_DIR."
done

CHECKED=0
while read -r expected name || [ -n "$expected" ]; do
  [ -z "$expected" ] && continue
  name="${name#\*}"
  case "$name" in
    database.sql.gz | private-files.tar.gz) ;;
    *) fail "SHA256SUMS : ligne inattendue (« $name »)." ;;
  esac
  actual="$(sha256_of "$SET_DIR/$name")" || fail "Empreinte impossible à calculer ($name)."
  [ "$actual" = "$expected" ] || fail "Empreinte différente pour $name : le jeu est altéré ou incomplet." "Prendre un autre jeu (quotidien ou mensuel), ou renvoyer la copie depuis le support chiffré."
  CHECKED=$((CHECKED + 1))
done < "$SET_DIR/SHA256SUMS"
[ "$CHECKED" -eq 2 ] || fail "SHA256SUMS ne couvre pas les deux fichiers du jeu."
info "Empreintes conformes : $SET_DIR"

ORIGIN=""
if [ -f "$SET_DIR/INFO" ]; then
  while IFS= read -r line; do
    case "$line" in environment=*) ORIGIN="${line#environment=}" ;; esac
  done < "$SET_DIR/INFO"
fi
info "Origine : ${ORIGIN:-inconnue}"

# --- 2. Garde-fous -------------------------------------------------------------------

step "2/7 Garde-fous"
[ -f "$APP_DIR/shared/.env" ] || fail "$APP_DIR/shared/.env introuvable (application non installée)."
[ -f "$CNF" ] || fail "Identifiants de la base introuvables : $CNF." "Créer ce fichier (docs/installation_recette.md, étape 6)."
DB_NAME=""
while IFS= read -r line || [ -n "$line" ]; do
  if [ "${line%%=*}" = "DB_DATABASE" ]; then
    DB_NAME="${line#*=}"; DB_NAME="${DB_NAME%\"}"; DB_NAME="${DB_NAME#\"}"
  fi
done < "$APP_DIR/shared/.env"
[[ "$DB_NAME" =~ ^[A-Za-z0-9_]+$ ]] || fail "DB_DATABASE absent ou invalide dans shared/.env."
command -v "$MYSQL_BIN" > /dev/null 2>&1 || fail "Client de la base introuvable ($MYSQL_BIN)." "Vérifier « command -v mysql » dans le terminal de cPanel."

if [ "$ENV_NAME" = "prod" ]; then
  [ "$FLAG" = "--confirm-production" ] || fail "Restauration de la PRODUCTION refusée sans --confirm-production." "Relire docs/sauvegarde.md §6, puis relancer avec --confirm-production."
  printf '\nRESTAURATION DE LA PRODUCTION : la base %s et les fichiers privés seront remplacés par le jeu\n%s\nTapez le nom de la base pour confirmer : ' "$DB_NAME" "$SET_DIR"
  read -r CONFIRM
  [ "$CONFIRM" = "$DB_NAME" ] || fail "Confirmation refusée."
else
  if [ "$ORIGIN" = "prod" ]; then
    printf '\nATTENTION : ce jeu vient de la PRODUCTION (données réelles des clients).\n'
    printf 'La recette doit alors rester protégée (accès restreint) et n'"'"'avoir que des comptes nominatifs.\n'
  fi
  printf '\nLa base %s et les fichiers privés de la recette seront remplacés par le jeu\n%s\nTapez OUI pour confirmer : ' "$DB_NAME" "$SET_DIR"
  read -r CONFIRM
  [ "$CONFIRM" = "OUI" ] || fail "Confirmation refusée."
fi

# --- 3. Sauvegarde de sécurité -------------------------------------------------------

step "3/7 Sauvegarde de sécurité de l'état actuel"
if [ "${AVIATOR_SKIP_SAFETY_BACKUP:-0}" = "1" ]; then
  info "Ignorée (AVIATOR_SKIP_SAFETY_BACKUP=1)"
else
  # Aucune rotation pendant cette sauvegarde : le jeu à restaurer ne doit pas disparaître.
  AVIATOR_KEEP_DAILY=9999 AVIATOR_KEEP_MONTHLY=9999 bash "$SCRIPT_DIR/backup.sh" "$ENV_NAME" \
    || fail "Sauvegarde de sécurité impossible." "Lire ~/backups/$ENV_NAME/last-error.log ; sans elle, ne pas restaurer."
fi

# --- 4. Maintenance ------------------------------------------------------------------

step "4/7 Mise en maintenance"
artisan down --retry=60 || fail "Mise en maintenance impossible."
MAINTENANCE_ON=1

# --- 5. Base de données --------------------------------------------------------------

step "5/7 Base $DB_NAME"
TABLES="$("$MYSQL_BIN" --defaults-extra-file="$CNF" -N -B -e "SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'" "$DB_NAME")" \
  || fail "Lecture des tables impossible." "Vérifier $CNF et les droits sur la base."
DROP=""
while read -r table _; do
  [ -z "$table" ] && continue
  [[ "$table" =~ ^[A-Za-z0-9_]+$ ]] || fail "Nom de table inattendu : « $table »."
  DROP="${DROP:+$DROP, }\`$table\`"
done <<< "$TABLES"
if [ -n "$DROP" ]; then
  "$MYSQL_BIN" --defaults-extra-file="$CNF" -e "SET FOREIGN_KEY_CHECKS = 0; DROP TABLE $DROP;" "$DB_NAME" \
    || fail "Suppression des tables actuelles impossible." "Restaurer la sauvegarde de sécurité (étape 3) avec la même commande."
fi
info "Tables actuelles supprimées"
set -o pipefail
gzip -dc "$SET_DIR/database.sql.gz" | "$MYSQL_BIN" --defaults-extra-file="$CNF" --default-character-set=utf8mb4 "$DB_NAME" \
  || fail "Import du vidage impossible : la base est incomplète." "Relancer la restauration ; en dernier recours, restaurer la sauvegarde de sécurité (étape 3)."
set +o pipefail
info "Vidage importé"

# --- 6. Fichiers privés ----------------------------------------------------------------

step "6/7 Fichiers privés"
EXTRACT="$PRIVATE_PARENT/.restauration-$STAMP"
rm -rf "$EXTRACT" && mkdir -p "$EXTRACT" || fail "Dossier temporaire impossible à créer."
tar -xzf "$SET_DIR/private-files.tar.gz" -C "$EXTRACT" && [ -d "$EXTRACT/private" ] \
  || { rm -rf "$EXTRACT"; fail "Archive des fichiers privés illisible." "La base est déjà restaurée : relancer la restauration avec un autre jeu."; }
if [ -d "$PRIVATE_PARENT/private" ]; then
  mv "$PRIVATE_PARENT/private" "$PRIVATE_PARENT/private.avant-restauration-$STAMP" || fail "Impossible de mettre de côté les fichiers actuels."
  info "Fichiers actuels gardés : $PRIVATE_PARENT/private.avant-restauration-$STAMP (à supprimer après vérification)"
fi
mv "$EXTRACT/private" "$PRIVATE_PARENT/private" && rmdir "$EXTRACT" || fail "Mise en place des fichiers restaurés impossible."
info "Fichiers restaurés"

# --- 7. Contrôle et remise en ligne ------------------------------------------------------

step "7/7 Contrôle et remise en ligne"
artisan optimize:clear > /dev/null && artisan optimize > /dev/null || fail "Reconstruction des caches impossible."
artisan aviator:check-environment
CHECK=$?
artisan up || fail "Remise en ligne impossible."
MAINTENANCE_ON=0

printf '\nRestauration terminée depuis %s.\n' "$SET_DIR"
[ "$CHECK" -eq 0 ] || printf 'ATTENTION : aviator:check-environment signale des ERREURS (tableau ci-dessus) : les traiter.\n'
printf 'À vérifier : connexion, une fiche client avec sa pièce, un contrat et son PDF (docs/sauvegarde.md §6).\n'
exit 0
