FROM composer:2 AS dependencies

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --optimize-autoloader

FROM php:8.5-apache

RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libzip-dev libonig-dev \
    python3 python3-venv tesseract-ocr tesseract-ocr-spa tesseract-ocr-eng poppler-utils \
    && python3 -m venv /opt/reader && /opt/reader/bin/pip install --no-cache-dir python-calamine==0.11.0 \
    && docker-php-ext-install pdo_pgsql zip mbstring pcntl \
    && a2enmod rewrite && sed -i 's/Listen 80$/Listen 8000/' /etc/apache2/ports.conf \
    && sed -i 's/:80>/:8000>/;s|/var/www/html|/var/www/html/public|g' /etc/apache2/sites-available/000-default.conf \
    && sed -i 's/MaxRequestWorkers.*/MaxRequestWorkers 4/;s/StartServers.*/StartServers 2/;s/MinSpareServers.*/MinSpareServers 1/;s/MaxSpareServers.*/MaxSpareServers 3/' /etc/apache2/mods-available/mpm_prefork.conf \
    && rm -rf /var/lib/apt/lists/*

ENV PATH="/opt/reader/bin:$PATH"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
COPY --from=dependencies /app/vendor ./vendor
COPY docker/php.ini /usr/local/etc/php/conf.d/arsiden.ini

RUN sed -i 's/\r$//' docker/start.sh && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache && chmod -R ug+rw storage bootstrap/cache \
    && composer dump-autoload --no-dev --optimize --no-scripts \
    && php artisan package:discover --ansi

EXPOSE 8000
STOPSIGNAL SIGTERM

CMD ["bash", "docker/start.sh", "web"]
