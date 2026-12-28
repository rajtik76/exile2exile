#!/bin/sh
# The worker of the extraction service. During a deploy two containers of the service run
# side by side, and the old one may still be extracting. The lock lives on the volume both
# share, so the new one starts only after the old one has finished and exited.
set -e

# A job that timed out leaves its extractor running, and that one still holds the lock. This
# kills every process of the user but this script, so never outside the container.
if [ "$CONTAINER_ROLE" = extraction ]; then
    kill -KILL -1 2>/dev/null || true
fi

exec 9>"${POE_DATA_RELEASES_ROOT:-storage/game-data}/extraction.lock"

waiting=

until flock -n 9; do
    if [ -z "$waiting" ]; then
        echo "Another container still runs an extraction, waiting for it."
        waiting=1
    fi

    sleep 5
done

# A failure is logged, and the worker still serves new patches and backups.
php artisan poe2:prepare-game-data || true

# The worker keeps the lock through exec, and whatever it starts holds it too. It exits after
# every job and at least hourly; supervisor then runs this script again.
exec php artisan queue:work --queue=extraction,raw-backups --sleep=3 --max-jobs=1 --max-time=3600 --tries=5
