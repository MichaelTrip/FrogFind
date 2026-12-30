ARG PHP_VERSION=8.5
FROM php:${PHP_VERSION}-apache AS base
RUN apt-get update && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libwebp-dev libavif-dev libonig-dev unzip \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-avif \
    && docker-php-ext-install -j"$(nproc)" gd \
    && if ! php -r 'exit(extension_loaded("mbstring") ? 0 : 1);'; then docker-php-ext-install -j"$(nproc)" mbstring; fi \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app

FROM base AS dependencies
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY src/ src/
RUN composer dump-autoload --no-dev --classmap-authoritative

FROM base AS runtime
ENV FROGFIND_DATA_DIR=/var/lib/frogfind
COPY --from=dependencies /app/vendor /app/vendor
COPY src/ /app/src/
COPY public/ /app/public/
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/frogfind.ini
RUN sed -i 's/Listen 80/Listen 8080/' /etc/apache2/ports.conf \
    && echo 'ServerName localhost' > /etc/apache2/conf-enabled/servername.conf \
    && mkdir -p /var/lib/frogfind /var/run/apache2 /var/lock/apache2 \
    && chown -R www-data:www-data /var/lib/frogfind /var/run/apache2 /var/lock/apache2 /var/log/apache2
USER www-data
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=10s CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8080/health.php") === "OK" ? 0 : 1);'
