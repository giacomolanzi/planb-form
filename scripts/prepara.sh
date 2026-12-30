#!/usr/bin/env bash
# Sorgente di OpnForm al tag fissato, in .lavoro/upstream, con le nostre modifiche.
#   scripts/prepara.sh [--pulito]    (--pulito: sorgente intatto)
set -euo pipefail

TAG=v2.10.0
COMMIT=5fa60349fe44513d3529c7a6084fbbb1eb6d0d21
RADICE="$(cd "$(dirname "$0")/.." && pwd)"
SORGENTE="$RADICE/.lavoro/upstream"

if [ ! -d "$SORGENTE/.git" ]; then
  git -c advice.detachedHead=false clone --depth 1 --branch "$TAG" https://github.com/OpnForm/OpnForm.git "$SORGENTE"
fi
trovato="$(git -C "$SORGENTE" rev-parse HEAD)"
if [ "$trovato" != "$COMMIT" ]; then
  echo "prepara.sh: ERRORE il sorgente è al commit $trovato, atteso $COMMIT" >&2
  exit 1
fi

git -C "$SORGENTE" reset -q
git -C "$SORGENTE" checkout -q -f .
git -C "$SORGENTE" clean -qfd

if [ "${1:-}" != "--pulito" ]; then
  if [ -x "$RADICE/api/ritocchi.sh" ]; then "$RADICE/api/ritocchi.sh" "$SORGENTE/api"; fi
  if [ -x "$RADICE/ui/ritocchi.sh" ]; then "$RADICE/ui/ritocchi.sh" "$SORGENTE/client"; fi
fi

# Le prove ufficiali girano con i nostri cancelli di accesso aperti (vedi prove/testcase.patch).
if [ "${1:-}" != "--pulito" ] && [ -f "$RADICE/prove/testcase.patch" ]; then
  patch -d "$SORGENTE/api" -p1 -F0 -N -s -r - < "$RADICE/prove/testcase.patch"
fi

if compgen -G "$RADICE/prove/api/*.php" >/dev/null; then
  mkdir -p "$SORGENTE/api/tests/Feature/PlanB"
  cp "$RADICE"/prove/api/*.php "$SORGENTE/api/tests/Feature/PlanB/"
  if [ -f "$RADICE/prove/rotte.php" ]; then cp "$RADICE/prove/rotte.php" "$SORGENTE/api/tests/Feature/PlanB/"; fi
fi
