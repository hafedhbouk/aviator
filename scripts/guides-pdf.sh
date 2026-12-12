#!/usr/bin/env bash
# Exporte les guides utilisateurs (docs/guides, D105) en PDF, sur le poste, dans Git Bash.
#
# Usage : scripts/guides-pdf.sh [dossier de sortie]
#   (par défaut /d/aviator-builds/guides, hors du dépôt : les PDF ne sont pas versionnés)
#
# Étapes : chaque guide est converti en HTML (scripts/lib/guide-html.php, CommonMark), puis
# imprimé en PDF par Edge ou Chrome sans interface (--headless --print-to-pdf). Rien n'est
# envoyé sur le réseau : le navigateur ne lit que les fichiers locaux.
# Variable facultative : AVIATOR_BROWSER, chemin du navigateur à utiliser.

set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-/d/aviator-builds/guides}"

die() {
  printf '\nERREUR : %s\n' "$1" >&2
  exit 1
}

BROWSER="${AVIATOR_BROWSER:-}"
if [ -z "$BROWSER" ]; then
  for candidate in \
    "/c/Program Files (x86)/Microsoft/Edge/Application/msedge.exe" \
    "/c/Program Files/Microsoft/Edge/Application/msedge.exe" \
    "/c/Program Files/Google/Chrome/Application/chrome.exe" \
    "$(command -v chromium 2> /dev/null || true)" \
    "$(command -v google-chrome 2> /dev/null || true)"; do
    if [ -n "$candidate" ] && [ -x "$candidate" ]; then
      BROWSER="$candidate"
      break
    fi
  done
fi
[ -n "$BROWSER" ] || die "Aucun navigateur trouvé (Edge ou Chrome) : indiquez-le dans AVIATOR_BROWSER."

mkdir -p "$OUT" || die "Impossible de créer $OUT."
OUT="$(cd "$OUT" && pwd)"
case "$OUT/" in
  "$ROOT"/*) die "Le dossier de sortie ne doit pas être dans le dépôt ($OUT)." ;;
esac

# Chemin Windows pour le navigateur (Git Bash) ; inchangé ailleurs.
native() {
  if command -v cygpath > /dev/null 2>&1; then cygpath -w "$1"; else printf '%s' "$1"; fi
}

PROFILE="$(mktemp -d "$OUT/profil.XXXXXX")"
trap 'rm -rf "$PROFILE"' EXIT

count=0
for guide in "$ROOT"/docs/guides/guide_*.md; do
  name="$(basename "$guide" .md)"
  html="$OUT/$name.html"
  pdf="$OUT/$name.pdf"

  php "$ROOT/scripts/lib/guide-html.php" "$guide" "$html" || die "Conversion impossible : $guide"
  rm -f "$pdf"
  "$BROWSER" --headless --disable-gpu --no-first-run --no-pdf-header-footer \
    --user-data-dir="$(native "$PROFILE")" \
    --print-to-pdf="$(native "$pdf")" "file:///$(native "$html" | tr '\\' '/')" > /dev/null 2>&1
  [ -s "$pdf" ] || die "PDF non produit : $pdf"
  rm -f "$html"

  printf '%s  (%s Ko)\n' "$pdf" "$(($(wc -c < "$pdf") / 1024))"
  count=$((count + 1))
done

[ "$count" -gt 0 ] || die "Aucun guide trouvé dans docs/guides."
printf '\n%d guide(s) exporté(s) dans %s\n' "$count" "$OUT"
