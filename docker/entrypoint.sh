#!/bin/sh
set -e

# One image, two services: the web app, and the extraction service that builds its data.
CONTAINER_ROLE="${CONTAINER_ROLE:-web}"

case "$CONTAINER_ROLE" in
    web | extraction) ;;
    *)
        echo "Unknown CONTAINER_ROLE: $CONTAINER_ROLE" >&2
        exit 1
        ;;
esac

# The container filesystem is fresh on every deploy, so the game-data paths
# have to be pointed at the persistent release store again.
php artisan poe2:link-game-data --force

# The environment only exists at run time, so the caches are built here rather
# than during the image build.
php artisan config:cache

if [ "$CONTAINER_ROLE" = web ]; then
    php artisan route:cache
    php artisan view:cache

    # Before the container can become healthy and take over the traffic: a failed backup or
    # migration stops the boot here, and the previous container keeps serving. The backup is
    # made as www-data, so that the previous container can restore it and the scheduler delete it.
    install -d -o www-data -g www-data -m 700 "${POE_DATA_RELEASES_ROOT:-storage/game-data}/database"
    su -s /bin/sh www-data -c 'php artisan poe2:back-up-database --pending'
    php artisan migrate --force

    # Build the derived game-data indices so no web request has to. A failure here
    # must never block the boot.
    php artisan poe2:warm-game-data || true

    # Backfills the per-patch passive trees that went live before activation captured them.
    php artisan poe2:snapshot-trees || true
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
