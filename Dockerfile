FROM php:8.4-apache AS php-base

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        curl \
        libicu-dev \
        libonig-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-install -j"$(nproc)" intl mbstring opcache pdo_mysql zip \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/container-entrypoint.sh /usr/local/bin/container-entrypoint
COPY docker/test-runner.sh /usr/local/bin/test-runner
RUN chmod +x /usr/local/bin/container-entrypoint /usr/local/bin/test-runner

WORKDIR /var/www/html
COPY . .
RUN cp .env.example .env

RUN mkdir -p var/cache var/log var/share \
    && chown -R www-data:www-data var

FROM php-base AS app

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    APP_SECRET=build-time-placeholder \
    DATABASE_URL="mysql://build:build@127.0.0.1:3306/build?serverVersion=8.4.0&charset=utf8mb4"

RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && php bin/console asset-map:compile --env=prod \
    && rm -f var/app.secret

ENTRYPOINT ["/usr/local/bin/container-entrypoint"]
CMD ["apache2-foreground"]

FROM app AS test

ENV APP_ENV=test \
    APP_DEBUG=0

RUN composer install --no-interaction --prefer-dist --optimize-autoloader

ENTRYPOINT ["/usr/local/bin/test-runner"]
CMD []
