#!/bin/sh
set -e

# Cache config, routes and views using the environment given to this container.
php artisan optimize --no-interaction >/dev/null

exec "$@"
