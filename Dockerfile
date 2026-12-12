FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev unzip git \
    && docker-php-ext-install pdo_pgsql pgsql \
    && rm -rf /var/lib/apt/lists/*

RUN rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.* \
    && a2enmod mpm_prefork rewrite headers

RUN { \
        echo "ServerName localhost"; \
        echo "<VirtualHost *:80>"; \
        echo "    DocumentRoot /var/www/html/public"; \
        echo "    <Directory /var/www/html/public>"; \
        echo "        AllowOverride All"; \
        echo "        Options -Indexes +FollowSymLinks"; \
        echo "        Require all granted"; \
        echo "    </Directory>"; \
        echo "    <Directory /var/www/html/public/assets>"; \
        echo "        Header set Cache-Control \"public, max-age=86400\""; \
        echo "    </Directory>"; \
        echo "    ErrorLog \${APACHE_LOG_DIR}/error.log"; \
        echo "    CustomLog \${APACHE_LOG_DIR}/access.log combined"; \
        echo "</VirtualHost>"; \
    } > /etc/apache2/sites-available/000-default.conf \
    && apache2ctl configtest

RUN { \
        echo "upload_max_filesize = 5M"; \
        echo "post_max_size = 8M"; \
        echo "date.timezone = Asia/Jakarta"; \
        echo "expose_php = Off"; \
    } > /usr/local/etc/php/conf.d/quickbrew.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress

COPY . /var/www/html

# Simpan salinan gambar menu bawaan agar saat Persistent Volume dipasang di public/assets/images/menu,
# gambar seed tetap disalin ke volume tanpa menimpa unggahan baru.
RUN mkdir -p /opt/quickbrew-seed-menu \
    && cp -a /var/www/html/public/assets/images/menu/. /opt/quickbrew-seed-menu/

COPY docker/start.sh /usr/local/bin/start.sh
RUN sed -i 's/\r$//' /usr/local/bin/start.sh \
    && chmod +x /usr/local/bin/start.sh

EXPOSE 80
CMD ["/usr/local/bin/start.sh"]
