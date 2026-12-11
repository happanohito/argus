FROM node:24-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY resources ./resources
COPY vite.config.ts tsconfig.json ./
RUN npm run build

FROM php:8.5-fpm-bookworm AS php-base
WORKDIR /app
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev unzip \
    && docker-php-ext-install pdo_pgsql pcntl \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

FROM php-base AS development
RUN apt-get update \
    && apt-get install -y --no-install-recommends git openssh-client \
    && rm -rf /var/lib/apt/lists/* \
    && useradd --create-home --shell /bin/bash dev \
    && install -d -m 0700 -o dev -g dev /home/dev/.codex
COPY --from=assets /usr/local/bin/node /usr/local/bin/node
COPY --from=assets /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
USER dev

FROM php-base AS app
COPY composer.json composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY app ./app
COPY artisan ./
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY phpunit.xml ./
COPY public ./public
COPY resources ./resources
COPY routes ./routes
COPY tests ./tests
COPY --from=assets /app/public/build ./public/build
RUN mkdir -p storage/app/private storage/app/public \
        storage/framework/cache/data storage/framework/cache/locks \
        storage/framework/sessions storage/framework/testing storage/framework/views storage/logs \
    && COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --optimize \
    && chown -R www-data:www-data storage bootstrap/cache

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

FROM app AS production
CMD ["php-fpm"]

FROM nginx:stable-alpine AS web
COPY --from=app /app/public /usr/share/nginx/html
COPY deploy/nginx-common.conf /etc/nginx/conf.d/00-argus.conf
COPY deploy/nginx.conf /etc/nginx/nginx-http.conf
COPY deploy/nginx-https.conf /etc/nginx/nginx-https.conf
COPY deploy/select-nginx-config.sh /docker-entrypoint.d/40-select-nginx-config.sh
RUN chmod +x /docker-entrypoint.d/40-select-nginx-config.sh

FROM app AS default
