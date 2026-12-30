#!/usr/bin/env bash
# Suite Pest di OpnForm (più le nostre prove) in un contenitore, su SQLite.
#   scripts/test_api.sh [--pulito] [filtro]
set -euo pipefail

RADICE="$(cd "$(dirname "$0")/.." && pwd)"
pulito=""
if [ "${1:-}" = "--pulito" ]; then pulito="--pulito"; shift; fi

"$RADICE/scripts/prepara.sh" $pulito
docker build -q -t planb-form-prove -f "$RADICE/scripts/Dockerfile.prove" "$RADICE/scripts" >/dev/null

opzioni=()
if [ -n "${1:-}" ]; then
  opzioni=(--filter "$1")
else
  opzioni=(--log-junit /src/junit.xml)
fi

esito=0
docker run --rm \
  -v "$RADICE/.lavoro/upstream:/src" -w /src/api \
  -v planbform-vendor:/src/api/vendor \
  -v planbform-composer:/root/.composer \
  planb-form-prove bash -c '
    set -e
    [ -f .env ] || cp .env.example .env
    composer install --prefer-dist --no-interaction --no-progress --no-scripts -q
    php artisan package:discover -q
    exec ./vendor/bin/pest --colors=never "$@"
  ' _ "${opzioni[@]}" || esito=$?

# Con un filtro o sul sorgente intatto conta l'esito di Pest; la suite completa si
# confronta con i fallimenti attesi.
if [ -n "${1:-}" ] || [ -n "$pulito" ]; then exit "$esito"; fi
python3 "$RADICE/scripts/confronta.py" "$RADICE/.lavoro/upstream/junit.xml" "$RADICE/prove/fallimenti-attesi.txt"
