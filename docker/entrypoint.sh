#!/bin/sh
set -e

# The container filesystem is fresh on every deploy, so the game-data paths
# have to be pointed at the persistent release store again.
php artisan poe2:link-game-data --force

# The environment only exists at run time, so the caches are built here rather
# than during the image build.
php artisan config:cache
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

# Tells the footer that the watcher is about to re-extract the data, when this deploy
# ships another extractor.
php artisan poe2:announce-extraction || true

# Backfills the per-patch passive trees that went live before activation captured them.
php artisan poe2:snapshot-trees || true

# Everything above runs as root, while php-fpm, the scheduler and the queue
# worker run as www-data. The volume also still holds files written as root
# from before the switch to this image.
chown -R www-data:www-data storage bootstrap/cache

exec "$@"
