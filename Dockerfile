# syntax=docker/dockerfile:1

# --- PHP runtime shared by the dependency and final stages ---
FROM dunglas/frankenphp:1-php8.5 AS php
RUN install-php-extensions bcmath gd intl pcntl pdo_pgsql redis zip
WORKDIR /app

# --- Composer dependencies ---
FROM php AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts \
    && php artisan package:discover --ansi

# --- Frontend assets ---
FROM node:24-slim AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
# npm silently skips platform packages that fail to download, so confirm the build tools load.
RUN npm ci --fetch-retries=5 \
    && node -e "Promise.all([import('vite'), import('@tailwindcss/vite')]).catch((e) => { console.error(e); process.exit(1); })"
COPY vite.config.js tsconfig.json ./
COPY resources resources
COPY public public
RUN npm run build

# --- Final image: web server, queue worker and scheduler all use it ---
FROM php AS app
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
COPY docker/entrypoint.sh /usr/local/bin/app-entrypoint
COPY --from=vendor --chown=www-data:www-data /app /app
COPY --from=assets --chown=www-data:www-data /app/public/build /app/public/build
RUN chmod +x /usr/local/bin/app-entrypoint \
    && mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data storage bootstrap/cache /data /config
USER www-data
ENV SERVER_NAME=:8000 SERVER_ROOT=/app/public
EXPOSE 8000
ENTRYPOINT ["app-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
