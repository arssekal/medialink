#!/bin/sh
set -eu

cd /var/www/html
mkdir -p var/cache var/log var/share
chown -R www-data:www-data var

if [ -z "${APP_SECRET:-}" ] || [ "$APP_SECRET" = "replace-with-a-local-secret" ]; then
    if [ ! -s var/app.secret ]; then
        secret="$(php -r 'echo bin2hex(random_bytes(32));')"
        umask 077
        printf '%s\n' "$secret" > var/app.secret
        chown www-data:www-data var/app.secret
        chmod 600 var/app.secret
    fi
    APP_SECRET="$(cat var/app.secret)"
    export APP_SECRET
fi

if [ "${SKIP_DATABASE_INITIALIZATION:-0}" != "1" ]; then
    su -s /bin/sh www-data -c 'php bin/console app:database:initialize --no-interaction'
fi

exec "$@"
