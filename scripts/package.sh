#!/usr/bin/env bash
# Builds the frontend, then validates (p:extension:doctor) and packs (p:extension:pack) the extension inside the
# panel's own image on a Docker host reached over SSH, and brings the .pteroext back to ./build/.
#
# The panel commands boot Laravel with a throwaway environment (in-memory sqlite, array cache/session, a dummy
# APP_KEY, an empty extensions directory, no network). No production database or container is touched.
#
#   PACKAGE_HOST        ssh destination of a Docker host        (required)
#   PACKAGE_WORK_DIR    scratch directory on that host          (default: /var/tmp/empire-mcp-package)
#   PANEL_IMAGE         panel image, must already be present    (default: ghcr.io/pterodactyl/panel:v2.0.0-beta.4)
#   PACKAGE_SSH_OPTS    extra ssh options                       (default: -o BatchMode=yes)
#   SKIP_BUILD=1        skip `npm run build`
#   KEEP_REMOTE=1       keep the scratch directory on the host
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

HOST="${PACKAGE_HOST:?Set PACKAGE_HOST to the ssh destination of a Docker host}"
WORK="${PACKAGE_WORK_DIR:-/var/tmp/empire-mcp-package}"
IMAGE="${PANEL_IMAGE:-ghcr.io/pterodactyl/panel:v2.0.0-beta.4}"
# shellcheck disable=SC2206
SSH=(ssh ${PACKAGE_SSH_OPTS:--o BatchMode=yes} "$HOST")

case "$WORK" in /var/tmp/*|/home/*|/srv/*|/opt/*) ;; *) echo "Refusing odd PACKAGE_WORK_DIR: $WORK" >&2; exit 2 ;; esac

VERSION="$(node -p "require('./extension.json').version")"
ID="$(node -p "require('./extension.json').id")"
OUT="${ID}-${VERSION}.pteroext"

if [ "${SKIP_BUILD:-0}" != 1 ]; then
    npm run build
fi
[ -f dist/client.js ] || { echo "dist/client.js is missing: run the build first." >&2; exit 1; }

# Runtime files only (what p:extension:pack would include, plus the manifest).
FILES=(extension.json)
for item in composer.json routes database resources src dist vendor; do
    [ -e "$item" ] && FILES+=("$item")
done

echo "==> Uploading ${#FILES[@]} entries to $HOST:$WORK/ext"
"${SSH[@]}" "rm -rf '$WORK' && mkdir -p '$WORK/ext' '$WORK/out'"
tar --exclude='node_modules' --exclude='*.map' --exclude='.git' -cf - "${FILES[@]}" | "${SSH[@]}" "tar -xf - -C '$WORK/ext'"

echo "==> doctor + pack in $IMAGE"
"${SSH[@]}" bash -s -- "$WORK" "$IMAGE" "$OUT" <<'REMOTE'
set -euo pipefail
WORK="$1"; IMAGE="$2"; OUT="$3"
# Never pull: the image must already exist on the host.
docker image inspect "$IMAGE" >/dev/null
run() {
    docker run --rm --network none --entrypoint php \
        -v "$WORK/ext:/ext:ro" -v "$WORK/out:/out" --tmpfs /empty-extensions \
        -e APP_ENV=local -e APP_DEBUG=false -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
        -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: \
        -e CACHE_DRIVER=array -e CACHE_STORE=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync \
        -e LOG_CHANNEL=stderr -e PTERODACTYL_EXTENSIONS_DIRECTORY=/empty-extensions \
        "$IMAGE" /app/artisan "$@"
}
run p:extension:doctor /ext
run p:extension:pack /ext --output="/out/$OUT" --force
REMOTE

echo "==> Fetching $OUT"
mkdir -p build
"${SSH[@]}" "cat '$WORK/out/$OUT'" > "build/$OUT"
[ -s "build/$OUT" ] || { echo "Empty archive." >&2; rm -f "build/$OUT"; exit 1; }

if [ "${KEEP_REMOTE:-0}" != 1 ]; then
    "${SSH[@]}" "rm -rf '$WORK'"
fi
echo "==> build/$OUT ($(wc -c < "build/$OUT") bytes)"
