#!/usr/bin/env bash
# Applica le nostre modifiche a una copia di OpnForm (radice Laravel o client Nuxt).
#   ritocchi.sh <radice>
# Parte sempre da sorgenti intatti: se un originale è cambiato o una patch non
# trova il suo punto, si ferma dicendo quale.
set -euo pipefail

QUI="$(cd "$(dirname "$0")" && pwd)"
RADICE="${1:?uso: ritocchi.sh <radice>}"

errore() { echo "ritocchi.sh: ERRORE $1" >&2; exit 1; }

cd "$RADICE"
while read -r impronta file; do
  [ -f "$file" ] || errore "originale mancante: $file"
  [ "$(sha256sum "$file" | cut -d' ' -f1)" = "$impronta" ] || errore "originale cambiato: $file"
done < "$QUI/originali.sha256"

for p in "$QUI"/ritocchi/*.patch; do
  [ -e "$p" ] || continue
  patch -p1 -F0 -N -s -r - < "$p" || errore "$(basename "$p")"
done

if [ -d "$QUI/aggiunte" ]; then cp -R "$QUI/aggiunte/." .; fi
rm -f .gitkeep
