# One More Rep API — container image for the hosted STAGING service (Render, free web service).
# Built from backend/ (render.yaml: rootDir backend). Contains no secrets: every value comes from the
# Render environment at runtime. Not a production image (see docs/qa/deployment-release/deployment-architecture.md).
FROM php:8.5-apache

# PHP extensions the app uses (matches the local toolchain: pgsql, bcmath, zip, opcache).
RUN curl -fsSL -o /usr/local/bin/install-php-extensions https://github.com/mlocati/docker-php-extension-installer/releases/download/2.9.17/install-php-extensions \
    && chmod 0755 /usr/local/bin/install-php-extensions \
    && install-php-extensions pdo_pgsql pgsql bcmath zip opcache \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public \
    COMPOSER_ALLOW_SUPERUSER=1 \
    PORT=10000

# Apache: serve public/, listen on $PORT (set at start), no server signature.
# Prefork limits for the free instance (512 MB RAM, 0.1 CPU): the stock MaxRequestWorkers 150 with memory_limit 256M
# could get the container OOM-killed under a burst. 6 PHP children plus the queue worker and the scheduler stay well
# under 512 MB; extra requests wait in the listen queue. conf-enabled loads after mods-enabled, so these values win.
# KeepAliveTimeout 2 (Debian default 5): with only 6 workers, idle keep-alive connections must not hold them, or the
# health probe could queue behind them.
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf \
    && printf 'ServerTokens Prod\nServerSignature Off\n<Directory ${APACHE_DOCUMENT_ROOT}>\n    AllowOverride All\n</Directory>\n<IfModule mpm_prefork_module>\n    StartServers 2\n    MinSpareServers 1\n    MaxSpareServers 3\n    MaxRequestWorkers 6\n    MaxConnectionsPerChild 500\n</IfModule>\nKeepAliveTimeout 2\n' > /etc/apache2/conf-available/omr.conf \
    && a2enconf omr \
    && sed -ri '/CustomLog/d' /etc/apache2/sites-available/000-default.conf \
    && (a2disconf other-vhosts-access-log || true) \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'expose_php=Off\nmemory_limit=256M\nupload_max_filesize=12M\npost_max_size=14M\nopcache.validate_timestamps=0\n' > "$PHP_INI_DIR/conf.d/omr.ini"

WORKDIR /var/www/html

# Dependencies first (layer cache), then the application.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p storage/app/public storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x docker/render-start.sh

EXPOSE 10000
CMD ["docker/render-start.sh"]
