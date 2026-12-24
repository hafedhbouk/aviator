#!/usr/bin/env bash
# Sauvegarde quotidienne d'Aviator (phase 10, lot L6, D101, exigence J-08).
#
# Usage : bash backup.sh <recette|prod>
#   Lancé chaque nuit par la tâche cron de cPanel (un script shell n'est pas concerné par
#   la désactivation d'exec et de proc_open dans PHP, D14) :
#     30 1 * * * bash $HOME/apps/prod/current/scripts/backup.sh prod >> $HOME/backups/prod/backup.log 2>&1
#   À la main, dans le terminal de cPanel, pour une sauvegarde immédiate (même commande).
#
# Contenu d'un jeu de sauvegarde (~/backups/<env>/daily/AAAAMMJJ_HHMMSS/) :
#   database.sql.gz       mysqldump --single-transaction de la base (cohérent sans verrou)
#   private-files.tar.gz  fichiers privés (shared/storage/app/private : pièces, photos, PDF)
#   SHA256SUMS            empreintes des deux fichiers (format de sha256sum -c)
#   INFO                  origine du jeu (environnement, base, horodatage), lue par restore-backup.sh
# Le premier jeu de chaque mois est aussi gardé dans ~/backups/<env>/monthly/AAAA-MM/
# (liens physiques : aucun espace en plus). Rotation : KEEP_DAILY jeux quotidiens,
# KEEP_MONTHLY jeux mensuels.
#
# État lu par l'application (bloc « Sauvegardes » de « Import et sauvegarde », alerte
# « Sauvegarde manquante », aviator:check-environment) :
#   ~/apps/<env>/shared/storage/app/backup-status.json
# Il ne contient ni identifiant ni message d'erreur brut : le détail d'un échec est dans
# ~/backups/<env>/last-error.log, lisible dans le terminal seulement.
#
# Identifiants de la base : ~/.my.<env>.cnf (le même fichier que install-release.sh,
# docs/installation_recette.md, étape 6) ; jamais en argument ni dans ce script.
#
# Variables facultatives : AVIATOR_PHP (PHP 8.3 si « php » ne l'est pas), AVIATOR_MYSQLDUMP
# (outil de vidage ; par défaut mariadb-dump, sinon mysqldump), AVIATOR_KEEP_DAILY,
# AVIATOR_KEEP_MONTHLY. Pour les essais seulement : AVIATOR_APPS_DIR, AVIATOR_BACKUP_DIR,
# AVIATOR_MY_CNF, AVIATOR_BACKUP_STAMP (horodatage AAAAMMJJ_HHMMSS imposé).
#
# Code de sortie : 0 si la sauvegarde est complète et vérifiée, 1 sinon.

ENV_NAME="${1:-}"
PHP_BIN="${AVIATOR_PHP:-php}"
KEEP_DAILY="${AVIATOR_KEEP_DAILY:-14}"
KEEP_MONTHLY="${AVIATOR_KEEP_MONTHLY:-6}"

say() { printf '[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$1"; }

case "$ENV_NAME" in
  recette|prod) ;;
  *) printf 'Usage : bash backup.sh <recette|prod>\n' >&2; exit 1 ;;
esac

case "$KEEP_DAILY$KEEP_MONTHLY" in
  *[!0-9]*|'') printf 'AVIATOR_KEEP_DAILY et AVIATOR_KEEP_MONTHLY : nombres entiers.\n' >&2; exit 1 ;;
esac
[ "$KEEP_DAILY" -ge 1 ] && [ "$KEEP_MONTHLY" -ge 1 ] || { printf 'Conserver au moins un jeu quotidien et un jeu mensuel.\n' >&2; exit 1; }

APP_DIR="${AVIATOR_APPS_DIR:-$HOME/apps}/$ENV_NAME"
BACKUP_ROOT="${AVIATOR_BACKUP_DIR:-$HOME/backups/$ENV_NAME}"
CNF="${AVIATOR_MY_CNF:-$HOME/.my.$ENV_NAME.cnf}"
STATUS_FILE="$APP_DIR/shared/storage/app/backup-status.json"
PRIVATE_PARENT="$APP_DIR/shared/storage/app"
ERROR_LOG="$BACKUP_ROOT/last-error.log"
STAMP="${AVIATOR_BACKUP_STAMP:-$(date +%Y%m%d_%H%M%S)}"
STARTED_AT="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
WORK=""
LOCKED=0

[[ "$STAMP" =~ ^[0-9]{8}_[0-9]{6}$ ]] || { printf 'Horodatage invalide : %s\n' "$STAMP" >&2; exit 1; }
MONTH="${STAMP:0:4}-${STAMP:4:2}"

# Écrit backup-status.json par PHP (JSON toujours valide, écriture atomique) : résultat,
# message, jeux présents et leur taille, empreintes du dernier jeu.
write_status() {
  local result="$1" message="$2" set_name="${3:-}"
  [ -d "$PRIVATE_PARENT" ] || return 0
  "$PHP_BIN" -- "$STATUS_FILE" "$BACKUP_ROOT" "$ENV_NAME" "$result" "$message" "$set_name" "$STARTED_AT" "$KEEP_DAILY" "$KEEP_MONTHLY" <<'PHP'
<?php
[, $statusFile, $root, $env, $result, $message, $setName, $startedAt, $keepDaily, $keepMonthly] = $argv;

$previous = is_file($statusFile) ? json_decode((string) file_get_contents($statusFile), true) : null;
$previous = is_array($previous) ? $previous : [];

$sets = static function (string $dir, string $pattern): array {
    $list = [];
    foreach (is_dir($dir) ? scandir($dir, SCANDIR_SORT_DESCENDING) : [] as $name) {
        if (preg_match($pattern, $name) !== 1 || ! is_dir("$dir/$name")) {
            continue;
        }
        $bytes = 0;
        foreach (['database.sql.gz', 'private-files.tar.gz'] as $file) {
            $bytes += is_file("$dir/$name/$file") ? (int) filesize("$dir/$name/$file") : 0;
        }
        $list[] = ['name' => $name, 'bytes' => $bytes];
    }

    return $list;
};

$files = [];
if ($setName !== '' && is_file("$root/daily/$setName/SHA256SUMS")) {
    foreach (file("$root/daily/$setName/SHA256SUMS", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        [$hash, $file] = preg_split('/\s+\*?/', trim($line), 2);
        $files[] = ['name' => $file, 'bytes' => (int) @filesize("$root/daily/$setName/$file"), 'sha256' => $hash];
    }
}

$run = [
    'result' => $result,
    'message' => $message,
    'set' => $setName === '' ? null : $setName,
    'started_at' => $startedAt,
    'finished_at' => gmdate('Y-m-d\TH:i:s\Z'),
    'files' => $files,
];

$status = [
    'version' => 1,
    'environment' => $env,
    'last_run' => $run,
    'last_success' => $result === 'success' ? $run : ($previous['last_success'] ?? null),
    'retention' => ['daily' => (int) $keepDaily, 'monthly' => (int) $keepMonthly],
    'daily' => $sets("$root/daily", '/^\d{8}_\d{6}$/'),
    'monthly' => $sets("$root/monthly", '/^\d{4}-\d{2}$/'),
];

$tmp = $statusFile.'.tmp';
if (file_put_contents($tmp, json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n") === false || ! rename($tmp, $statusFile)) {
    fwrite(STDERR, "Fichier d'état impossible à écrire : $statusFile\n");
    exit(1);
}
PHP
}

cleanup() {
  [ -n "$WORK" ] && [ -d "$WORK" ] && rm -rf "$WORK"
  [ "$LOCKED" -eq 1 ] && rm -rf "$BACKUP_ROOT/.lock"
}

# Échec : message court et sans donnée sensible dans le fichier d'état, détail dans last-error.log.
fail() {
  say "ÉCHEC : $1"
  [ -n "${2:-}" ] && say "Action conseillée : $2"
  write_status failed "$1" "" || say "Fichier d'état non mis à jour."
  cleanup
  exit 1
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

# Renomme le dossier de travail complet en jeu définitif. Sous Windows (poste, tests), un
# dossier ne peut pas être renommé tant qu'un autre processus tient ouvert un fichier
# qu'il contient. Le plus probable : l'analyse en temps réel de Microsoft Defender, qui
# lit chaque fichier tout juste écrit (database.sql.gz, private-files.tar.gz…) ; « mv »
# échoue alors (Permission denied) quelques instants. On réessaie donc brièvement ; sous Linux
# (serveur), le premier essai réussit. Un échec qui persiste reste un échec, et le jeu
# n'est jamais placé à moitié : le renommage est atomique.
place_set() {
  local try
  for try in 1 2 3 4 5 6 7 8 9 10; do
    mv "$WORK" "$BACKUP_ROOT/daily/$STAMP" 2>> "$ERROR_LOG" && return 0
    [ -d "$WORK" ] && [ ! -e "$BACKUP_ROOT/daily/$STAMP" ] || return 1
    [ "$try" -eq 1 ] && say "Dossier de travail encore occupé (antivirus ?) : nouvel essai."
    [ "$try" -lt 10 ] && sleep 0.5
  done
  return 1
}

say "Sauvegarde $ENV_NAME ($STAMP)"

# --- 1. Préalables ----------------------------------------------------------------

[ -d "$APP_DIR/shared" ] || { say "ÉCHEC : $APP_DIR/shared introuvable (application non installée)."; exit 1; }
mkdir -p "$BACKUP_ROOT/daily" "$BACKUP_ROOT/monthly" || { say "ÉCHEC : impossible de créer $BACKUP_ROOT."; exit 1; }
chmod 700 "$BACKUP_ROOT" 2> /dev/null

if ! mkdir "$BACKUP_ROOT/.lock" 2> /dev/null; then
  OTHER="$(cat "$BACKUP_ROOT/.lock/pid" 2> /dev/null)"
  if [ -n "$OTHER" ] && kill -0 "$OTHER" 2> /dev/null; then
    say "Une sauvegarde est déjà en cours (processus $OTHER) : rien à faire."
    exit 1
  fi
  rm -rf "$BACKUP_ROOT/.lock" && mkdir "$BACKUP_ROOT/.lock" || { say "ÉCHEC : verrou $BACKUP_ROOT/.lock impossible à prendre."; exit 1; }
  say "Verrou d'une sauvegarde interrompue retiré."
fi
LOCKED=1
printf '%s' "$$" > "$BACKUP_ROOT/.lock/pid"
: > "$ERROR_LOG"

[ -f "$CNF" ] || fail "Identifiants de la base introuvables ($(basename "$CNF"))." "Créer ce fichier (docs/installation_recette.md, étape 6)."
[ -d "$PRIVATE_PARENT/private" ] || fail "Dossier des fichiers privés introuvable." "Vérifier $PRIVATE_PARENT/private."

DB_NAME=""
while IFS= read -r line || [ -n "$line" ]; do
  if [ "${line%%=*}" = "DB_DATABASE" ]; then
    DB_NAME="${line#*=}"; DB_NAME="${DB_NAME%\"}"; DB_NAME="${DB_NAME#\"}"
  fi
done < "$APP_DIR/shared/.env"
[ -n "$DB_NAME" ] || fail "DB_DATABASE absent de shared/.env." "Compléter $APP_DIR/shared/.env."

DUMP_BIN="${AVIATOR_MYSQLDUMP:-}"
if [ -z "$DUMP_BIN" ]; then
  if command -v mariadb-dump > /dev/null 2>&1; then DUMP_BIN=mariadb-dump; else DUMP_BIN=mysqldump; fi
fi
command -v "$DUMP_BIN" > /dev/null 2>&1 || fail "Outil de vidage de la base introuvable ($DUMP_BIN)." "Vérifier « command -v mysqldump » dans le terminal de cPanel."

WORK="$BACKUP_ROOT/daily/.en-cours-$STAMP"
[ -e "$BACKUP_ROOT/daily/$STAMP" ] && fail "Un jeu $STAMP existe déjà." "Relancer dans une seconde."
rm -rf "$WORK" && mkdir -p "$WORK" || fail "Impossible de créer le dossier de travail."
chmod 700 "$WORK" 2> /dev/null

# --- 2. Base de données -------------------------------------------------------------

say "Base $DB_NAME"
set -o pipefail
"$DUMP_BIN" --defaults-extra-file="$CNF" --single-transaction --quick --no-tablespaces --hex-blob \
  --default-character-set=utf8mb4 "$DB_NAME" 2>> "$ERROR_LOG" | gzip -c > "$WORK/database.sql.gz" \
  || fail "Vidage de la base impossible." "Lire $ERROR_LOG ; vérifier $(basename "$CNF") et les droits sur la base."
set +o pipefail
gzip -t "$WORK/database.sql.gz" 2>> "$ERROR_LOG" || fail "Vidage de la base illisible après compression." "Lire $ERROR_LOG ; vérifier l'espace disque."
gzip -dc "$WORK/database.sql.gz" | tail -n 1 | grep -q -- '-- Dump completed' \
  || fail "Vidage de la base incomplet (fin du fichier absente)." "Lire $ERROR_LOG ; relancer la sauvegarde."

# --- 3. Fichiers privés ---------------------------------------------------------------

say "Fichiers privés"
tar -czf "$WORK/private-files.tar.gz" -C "$PRIVATE_PARENT" private 2>> "$ERROR_LOG" \
  || fail "Archive des fichiers privés impossible." "Lire $ERROR_LOG ; vérifier l'espace disque."
tar -tzf "$WORK/private-files.tar.gz" > /dev/null 2>> "$ERROR_LOG" || fail "Archive des fichiers privés illisible." "Lire $ERROR_LOG."

# --- 4. Empreintes, puis mise en place du jeu -----------------------------------------

for file in database.sql.gz private-files.tar.gz; do
  hash="$(sha256_of "$WORK/$file")" && [ ${#hash} -eq 64 ] || fail "Empreinte impossible à calculer ($file)."
  printf '%s  %s\n' "$hash" "$file" >> "$WORK/SHA256SUMS"
done
printf 'environment=%s\ndatabase=%s\ncreated=%s\n' "$ENV_NAME" "$DB_NAME" "$STAMP" > "$WORK/INFO" || fail "Fichier INFO impossible à écrire."
place_set || fail "Impossible de placer le jeu $STAMP." "Lire $ERROR_LOG ; relancer la sauvegarde."
WORK=""
say "Jeu complet : $BACKUP_ROOT/daily/$STAMP"

# --- 5. Copie mensuelle et rotation ---------------------------------------------------

if [ ! -d "$BACKUP_ROOT/monthly/$MONTH" ]; then
  mkdir "$BACKUP_ROOT/monthly/$MONTH" || fail "Impossible de créer la copie mensuelle $MONTH."
  for file in database.sql.gz private-files.tar.gz SHA256SUMS INFO; do
    ln "$BACKUP_ROOT/daily/$STAMP/$file" "$BACKUP_ROOT/monthly/$MONTH/$file" 2> /dev/null \
      || cp -p "$BACKUP_ROOT/daily/$STAMP/$file" "$BACKUP_ROOT/monthly/$MONTH/$file" \
      || fail "Copie mensuelle $MONTH impossible."
  done
  say "Copie mensuelle : $BACKUP_ROOT/monthly/$MONTH"
fi

rotate() {
  local dir="$1" keep="$2" pattern="$3" names=() name i
  for name in "$dir"/*; do
    name="${name##*/}"
    [[ "$name" =~ $pattern ]] && names+=("$name")
  done
  # Les noms sont triés par date (ordre lexicographique de l'horodatage) : les plus anciens d'abord.
  for (( i = 0; i < ${#names[@]} - keep; i++ )); do
    rm -rf -- "${dir:?}/${names[$i]}" && say "Retiré (rotation) : ${names[$i]}"
  done
}
rotate "$BACKUP_ROOT/daily" "$KEEP_DAILY" '^[0-9]{8}_[0-9]{6}$'
rotate "$BACKUP_ROOT/monthly" "$KEEP_MONTHLY" '^[0-9]{4}-[0-9]{2}$'

# --- 6. État ----------------------------------------------------------------------------

write_status success "Sauvegarde complète et vérifiée." "$STAMP" || { cleanup; say "ÉCHEC : fichier d'état non écrit."; exit 1; }
rm -f "$ERROR_LOG"
cleanup
say "Terminé."
exit 0
