FROM php:8.4-fpm-alpine

RUN apk add --no-cache icu-libs libzip libpq oniguruma libxml2 libcurl \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev postgresql-dev oniguruma-dev libxml2-dev curl-dev \
 && docker-php-ext-install -j1 pdo_pgsql mbstring intl zip bcmath opcache \
 && (php -m | grep -iq '^SimpleXML$' || docker-php-ext-install -j1 simplexml) \
 && (php -m | grep -iq '^dom$' || docker-php-ext-install -j1 dom) \
 && (php -m | grep -iq '^curl$' || docker-php-ext-install -j1 curl) \
 && apk del .build-deps

RUN printf 'upload_max_filesize=6M\npost_max_size=20M\nmax_file_uploads=10\n' > /usr/local/etc/php/conf.d/mail-attachments.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /var/www/html
# Host checkouts can have private (0600/0700) file modes; COPY keeps them,
# so normalise below or PHP-FPM (www-data) cannot read public/index.php.
COPY backend/ ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader \
 && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chmod -R u+rwX,go+rX,go-w . \
 && chown -R www-data:www-data storage bootstrap/cache

COPY docker/api/start.sh /usr/local/bin/cdec-start
RUN chmod 0755 /usr/local/bin/cdec-start

EXPOSE 9000
ENTRYPOINT ["cdec-start", "docker-php-entrypoint"]
CMD ["php-fpm"]
