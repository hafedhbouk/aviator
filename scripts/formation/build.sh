#!/usr/bin/env bash
# Génère les supports de formation à partir de docs/formation/supports/ :
# trois guides utilisateurs et le guide du formateur (Word, avec leur PDF), la présentation
# du formateur (PowerPoint). Les fichiers produits ne sont pas versionnés.
#
# Usage (Git Bash, depuis /d/aviator) :
#   scripts/formation/build.sh                          # dans /d/aviator-builds/formation
#   scripts/formation/build.sh /d/formation/supports    # ou dans un autre dossier, hors du dépôt
#   scripts/formation/build.sh --sans-word              # sans Word : sommaires non calculés, pas de PDF
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
SRC="$ROOT/docs/formation/supports"

WORD=1
OUT=/d/aviator-builds/formation
for arg in "$@"; do
  case "$arg" in
    --sans-word) WORD=0 ;;
    *) OUT="$arg" ;;
  esac
done

mkdir -p "$OUT"
OUT="$(cd "$OUT" && pwd)"
case "$OUT/" in
  "$ROOT"/*) echo "Le dossier de sortie doit être hors du dépôt : $OUT" >&2; exit 1 ;;
esac

# Node et Word reçoivent des chemins Windows (C:/…), et non ceux de Git Bash (/c/…, /tmp/…).
SRC="$(cygpath -m "$SRC")"
OUT_WIN="$(cygpath -m "$OUT")"

cd "$HERE"
[ -d node_modules ] || npm ci --no-audit --no-fund

node md2docx.js "$SRC/guide_utilisateur_agence.md" "$OUT_WIN/Aviator - Guide de l'utilisateur d'agence.docx" \
  "Guide de l'utilisateur d'agence" "Le comptoir, pas à pas" "Pour : les agents des agences de Djerba, Sfax, Sousse et Tunis"
node md2docx.js "$SRC/guide_admin_siege.md" "$OUT_WIN/Aviator - Guide de l'admin du siège.docx" \
  "Guide de l'admin du siège" "Parc, maintenance, finances et paramétrage" "Pour : l'admin du siège"
node md2docx.js "$SRC/guide_super_admin.md" "$OUT_WIN/Aviator - Guide du super admin.docx" \
  "Guide du super admin" "Approbations, utilisateurs, audit et réglages" "Pour : la direction d'Aviator"
NO_NUM=1 node md2docx.js "$SRC/guide_formateur.md" "$OUT_WIN/Aviator - Guide du formateur.docx" \
  "Guide du formateur" "Préparer, animer et évaluer la formation des utilisateurs" "Pour : le formateur (responsable technique)"
node deck.js "$OUT_WIN"

# Word calcule le sommaire et la pagination, enregistre le document et l'exporte en PDF.
if [ "$WORD" = 1 ]; then
  for docx in "$OUT"/*.docx; do
    pdf="${docx%.docx}.pdf"
    powershell.exe -NoProfile -ExecutionPolicy Bypass -File "$(cygpath -w "$HERE/word-update.ps1")" \
      -Docx "$(cygpath -w "$docx")" -Pdf "$(cygpath -w "$pdf")" -SaveDocx
  done
fi

echo "Supports écrits dans $OUT"
