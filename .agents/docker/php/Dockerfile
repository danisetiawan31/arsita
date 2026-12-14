# Server runs PHP 7.4; the bundled PHPExcel does not parse on PHP 8.
FROM php:7.4-fpm-alpine

RUN apk add --no-cache freetype libjpeg-turbo libpng libzip \
 && apk add --no-cache --virtual .build $PHPIZE_DEPS freetype-dev libjpeg-turbo-dev libpng-dev libzip-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" mysqli gd zip calendar \
 && apk del .build

COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini
WORKDIR /var/www/html

# Inline command: no shell script file, so Windows line endings cannot break startup.
# application/config = links to the real config files, plus the Docker overrides.
CMD ["sh", "-c", "set -e; mkdir -p application/config uploads/foto_profile uploads/slipgaji; for f in /srv/config/*; do ln -sfn \"$f\" application/config/; done; ln -sfn /srv/overrides/database.php application/config/database.php; ln -sfn /srv/overrides/ci application/config/development; chown -R www-data:www-data uploads; exec php-fpm"]
