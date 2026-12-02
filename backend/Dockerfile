# syntax=docker/dockerfile:1.7
#
# One More Rep - Laravel API + Blade dashboards, production image.
# FrankenPHP (Caddy + PHP in one process, classic mode, not worker mode) so the same image runs:
#   - on Render (free web service): Render sets $PORT and terminates TLS, the container listens on plain HTTP;
#   - on DigitalOcean (droplet + Cloudflare): set PORT=80 (or put Caddy/Nginx in front); see docs/deployment/.
# No secrets are baked in: every setting comes from runtime environment variables. See docs/deployment/RENDER_NEON_TESTING.md.

ARG PHP_VERSION=8.4

# ---------------------------------------------------------------- composer dependencies (no dev packages)
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts

# ---------------------------------------------------------------- runtime
FROM dunglas/frankenphp:1-php${PHP_VERSION}-bookworm AS runtime

# PHP extensions the app uses: PostgreSQL, intl (text normalization), bcmath, zip, opcache, pcntl (queue worker signals).
RUN install-php-extensions pdo_pgsql pgsql intl bcmath zip opcache pcntl \
    && apt-get update \
    && apt-get install -y --no-install-recommends postgresql-client \
    && rm -rf /var/lib/apt/lists/*

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    PORT=8080 \
    # Plain HTTP inside the container: TLS is terminated by Render / Cloudflare / a reverse proxy.
    SERVER_NAME=":8080" \
    PHP_INI_SCAN_DIR=":/usr/local/etc/php/app.d"

WORKDIR /app

COPY docker/php.ini /usr/local/etc/php/app.d/zz-app.ini
COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY docker/entrypoint.sh /usr/local/bin/omr-entrypoint
COPY --from=vendor /app /app

# Never ship local state: .env files, caches, logs (.dockerignore excludes them too).
RUN rm -f .env .env.*
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache /data/caddy /config/caddy \
    && chmod +x /usr/local/bin/omr-entrypoint
# Rootless FrankenPHP (documented pattern): drop the bind capability; ports above 1024 need none.
RUN setcap -r /usr/local/bin/frankenphp 2>/dev/null || true

USER www-data

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=40s --retries=3 \
    CMD php -r "exit(@file_get_contents('http://127.0.0.1:'.getenv('PORT').'/up') === false ? 1 : 0);"

ENTRYPOINT ["omr-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
