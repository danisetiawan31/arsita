FROM php:7.4-apache

RUN set -e \
    && sed -i "s|http://deb.debian.org/debian-security|http://archive.debian.org/debian-security|g" /etc/apt/sources.list \
    && apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" mysqli gd zip calendar \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers \
    && (a2dismod cgi cgid || true) \
    && rm -f /etc/apache2/conf-enabled/docker-php.conf

COPY arsita-absen_qr.conf /etc/apache2/conf-enabled/arsita-absen_qr.conf

# Extract HEAD cleanly from git inside the container, link Docker local
# DB/config overrides, optionally create test fixtures, and start Apache.
CMD ["sh", "-c", "set -e; git config --global --add safe.directory /srv/repo; rm -rf /var/www/html/absen_qr; mkdir -p /var/www/html/absen_qr; git -C /srv/repo archive --format=tar HEAD | tar -x -C /var/www/html/absen_qr; mkdir -p /var/www/html/absen_qr/uploads/foto_profile /var/www/html/absen_qr/uploads/slipgaji /var/www/html/absen_qr/application/cache /var/www/html/absen_qr/application/logs; ln -sfn /srv/overrides/database.php /var/www/html/absen_qr/application/config/database.php; sed 's/CHANGE_ME_[A-Z0-9_]*/local_development_only_secret/g' /srv/repo/application/config/qr_config.php.example > /var/www/html/absen_qr/application/config/qr_config.php; cp /srv/repo/application/config/simrs_access.php.example /var/www/html/absen_qr/application/config/simrs_access.php; ln -sfn /srv/overrides/ci /var/www/html/absen_qr/application/config/development; if [ \"${INJECT_TEST_FIXTURES:-0}\" = \"1\" ]; then printf '<?php echo \"FIXTURE\";' > /var/www/html/absen_qr/client_web/x.php; cp /var/www/html/absen_qr/client_web/x.php /var/www/html/absen_qr/client_web/index.php; cp /var/www/html/absen_qr/client_web/x.php /var/www/html/absen_qr/client_web/x.PHP; cp /var/www/html/absen_qr/client_web/x.php /var/www/html/absen_qr/client_web/x.phtml; cp /var/www/html/absen_qr/client_web/x.php /var/www/html/absen_qr/client_web/x.phar; mkdir -p /var/www/html/absen_qr/client_web/sounds; cp /var/www/html/absen_qr/client_web/x.php /var/www/html/absen_qr/client_web/sounds/x.php; printf '#!/bin/sh\\necho FIXTURE\\n' > /var/www/html/absen_qr/client_web/sounds/x.cgi; cp /var/www/html/absen_qr/client_web/x.php /var/www/html/absen_qr/uploads/foto_profile/x.php; cp /var/www/html/absen_qr/client_web/x.php /var/www/html/absen_qr/application/x.php; printf 'AddHandler application/x-httpd-php .txt\\nSetHandler application/x-httpd-php\\nOptions +ExecCGI\\n' > /var/www/html/absen_qr/client_web/.htaccess; cp /var/www/html/absen_qr/client_web/.htaccess /var/www/html/absen_qr/uploads/foto_profile/.htaccess; printf '<?php echo \"FIXTURE_EXECUTED\";' > /var/www/html/absen_qr/client_web/htaccess-probe.txt; cp /var/www/html/absen_qr/assets/image/favicon.ico /var/www/html/absen_qr/uploads/foto_profile/photo.jpg; fi; chown -R www-data:www-data /var/www/html/absen_qr/uploads /var/www/html/absen_qr/application/cache /var/www/html/absen_qr/application/logs; exec apache2-foreground"]
