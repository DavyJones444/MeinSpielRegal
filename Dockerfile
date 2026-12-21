FROM php:8.2-apache

# Apache mod_rewrite & SQLite PDO aktivieren
RUN a2enmod rewrite \
    && apt-get update \
    && apt-get install -y libsqlite3-dev \
    && docker-php-ext-install pdo pdo_sqlite \
    && rm -rf /var/lib/apt/lists/*

# Upload-Limits für spätere 3D-Modelle/Bilder erhöhen
RUN echo "upload_max_filesize = 32M\npost_max_size = 32M" > /usr/local/etc/php/conf.d/uploads.ini

WORKDIR /var/www/html