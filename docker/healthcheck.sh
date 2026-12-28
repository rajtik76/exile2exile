#!/bin/sh
# Healthy means the web app answers, or that the extraction service has its worker.
if [ "$CONTAINER_ROLE" = extraction ]; then
    pgrep -f 'extraction-worker.sh|artisan queue:work' >/dev/null
else
    wget -qO- http://127.0.0.1:8080/up >/dev/null 2>&1
fi
