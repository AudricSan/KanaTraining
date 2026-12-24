# Image de production pour le Container Runtime de Vercel (PLAN.md D41, procédure : docs/DEPLOIEMENT.md §6).
# Aucun secret ni configuration mise en cache ici : tout vient des variables d'environnement au démarrage.

FROM node:22-alpine AS front
WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
RUN npm ci
COPY resources resources
COPY public public
RUN npm run build

FROM composer:2 AS vendor
WORKDIR /app
COPY . .
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress --no-scripts --ignore-platform-req=ext-*

# Même version de PHP que l'hébergement actuel et que le job `tests-mariadb`.
FROM dunglas/frankenphp:1-php8.5
RUN install-php-extensions pdo_mysql intl \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-kanatraining.ini"
COPY docker/Caddyfile /etc/frankenphp/Caddyfile

WORKDIR /app
COPY . .
COPY --from=vendor /app/vendor vendor
COPY --from=front /app/public/build public/build

# Vues compilées dans l'image puis copiées dans /tmp au démarrage : seul /tmp est supposé inscriptible, et Laravel
# compile encore à la demande quelques vues internes (page /up). Surtout pas de `config:cache` :
# il figerait des variables d'environnement encore vides.
RUN php artisan package:discover && php artisan view:cache

ENV APP_ENV=production \
    APP_DEBUG=false \
    LARAVEL_STORAGE_PATH=/tmp/storage \
    VIEW_COMPILED_PATH=/tmp/storage/framework/views \
    LOG_CHANNEL=stderr \
    XDG_CONFIG_HOME=/tmp/caddy \
    XDG_DATA_HOME=/tmp/caddy

# La sonde de l'image de base vise l'API d'administration de Caddy, coupée ici ; Vercel n'en utilise pas.
HEALTHCHECK NONE
EXPOSE 80
CMD ["sh", "-c", "mkdir -p /tmp/storage/app /tmp/storage/framework/cache/data /tmp/storage/framework/sessions /tmp/storage/framework/views /tmp/storage/logs && cp storage/framework/views/*.php /tmp/storage/framework/views/ && exec frankenphp run --config /etc/frankenphp/Caddyfile"]
