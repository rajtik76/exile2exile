#!/bin/sh
set -e

# One image, two services: the web app, and the extraction service that builds its data.
CONTAINER_ROLE="${CONTAINER_ROLE:-web}"
DATA_ROOT="${POE_DATA_RELEASES_ROOT:-storage/game-data}"

case "$CONTAINER_ROLE" in
    web | extraction) ;;
    *)
        echo "Unknown CONTAINER_ROLE: $CONTAINER_ROLE" >&2
        exit 1
        ;;
esac

# Both services write here, whichever of them started first.
install -d -o www-data -g www-data "$DATA_ROOT/validations" "$DATA_ROOT/deployments"

if [ "$CONTAINER_ROLE" = web ]; then
    # Attaches the game data validated with this commit, which the container then serves for
    # its whole life. Without any the boot stops here, and the previous container keeps serving.
    php artisan poe2:attach-game-data --force

    # While a deploy replaces the container, both answer requests. Files asked for under the
    # version of the other one's tree must not be cached for a year.
    TREE_VERSION=$(sed -n 's/.*"v": *"\([0-9a-f]*\)".*/\1/p' public/tree/current/version.json 2>/dev/null || true)
    printf 'map $arg_v $tree_expires {\n    default epoch;\n    "" 365d;\n    "%s" 365d;\n}\n' "${TREE_VERSION:-none}" \
        > /etc/nginx/http.d/tree-version.conf
fi

# The environment only exists at run time, so the caches are built here rather
# than during the image build.
php artisan config:cache

if [ "$CONTAINER_ROLE" = web ]; then
    php artisan route:cache
    php artisan view:cache

    # Before the container can become healthy and take over the traffic: a failed backup or
    # migration stops the boot here, and the previous container keeps serving. The backup is
    # made as www-data, so that the previous container can restore it and the scheduler delete it.
    install -d -o www-data -g www-data -m 700 "$DATA_ROOT/database"
    su -s /bin/sh www-data -c 'php artisan poe2:back-up-database --pending'
    php artisan migrate --force

    # The derived game-data indices, so that no web request has to build them. The extraction
    # service warmed them before the validation: this fills in what is gone since, and code
    # that cannot read its data never goes live.
    if [ -e public/tree/current/version.json ]; then
        php artisan poe2:warm-game-data
    fi

    # Backfills the passive trees of the archived eras.
    php artisan poe2:snapshot-trees || true

    # nginx looks there for the frontend files this build no longer has.
    install -d -o www-data -g www-data "$DATA_ROOT/previous-builds"
    ln -sfn "$(realpath "$DATA_ROOT")/previous-builds" public/previous
    su -s /bin/sh www-data -c docker/keep-build-assets.sh \
        || echo "The frontend files of this build were not kept" >&2
fi

# Everything above runs as root, while php-fpm, the scheduler and the queue
# worker run as www-data. The volume also still holds files written as root
# from before the switch to this image. An extraction may be writing there right now,
# and a file it removes meanwhile must not stop the boot.
chown -R www-data:www-data storage bootstrap/cache || true

if [ "$CONTAINER_ROLE" = extraction ]; then
    set -- supervisord -c /etc/supervisord.extraction.conf
fi

exec "$@"
