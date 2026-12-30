#!/usr/bin/env bash
# Scrive o rifà una patch.
#   scripts/ritocco.sh inizia api|ui NN      sorgente con le patch precedenti a NN
#   (modificare i file in .lavoro/upstream)
#   scripts/ritocco.sh salva api|ui NN-nome  scrive la patch e aggiorna le impronte
set -euo pipefail

RADICE="$(cd "$(dirname "$0")/.." && pwd)"
SORGENTE="$RADICE/.lavoro/upstream"
azione="${1:?}"; parte="${2:?}"; nome="${3:?}"
case "$parte" in api) sotto=api ;; ui) sotto=client ;; *) echo "parte: api o ui" >&2; exit 1 ;; esac

case "$azione" in
  inizia)
    "$RADICE/scripts/prepara.sh" --pulito
    for p in "$RADICE/$parte"/ritocchi/*.patch; do
      [ -e "$p" ] || continue
      if [[ "$(basename "$p")" < "${nome:0:2}" ]]; then patch -d "$SORGENTE/$sotto" -p1 -F0 -N -s -r - < "$p"; fi
    done
    git -C "$SORGENTE" add -u
    ;;
  salva)
    git -C "$SORGENTE/$sotto" diff --relative > "$RADICE/$parte/ritocchi/$nome.patch"
    git -C "$SORGENTE" reset -q
    cat "$RADICE/$parte"/ritocchi/*.patch | sed -n 's|^--- a/||p' | sort -u | while read -r f; do
      echo "$(git -C "$SORGENTE" show "HEAD:$sotto/$f" | sha256sum | cut -d' ' -f1)  $f"
    done > "$RADICE/$parte/originali.sha256"
    ;;
  *) echo "azione: inizia o salva" >&2; exit 1 ;;
esac
