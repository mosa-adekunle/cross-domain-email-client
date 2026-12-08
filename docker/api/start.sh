#!/bin/sh
# Start the Laravel scheduler (site-health:check every 5 minutes) beside PHP-FPM.
# It runs inside the API container so it gets exactly the API's environment,
# including SMTP and OUTBOUND_* settings from the host-only compose overlays.
# Set RUN_SCHEDULER=false to turn it off.
set -e
if [ "${RUN_SCHEDULER:-true}" != "false" ]; then
  (
    while true; do
      su -s /bin/sh www-data -c 'php /var/www/html/artisan schedule:work' || true
      echo "scheduler exited; restarting in 10s" >&2
      sleep 10
    done
  ) &
fi
exec "$@"
