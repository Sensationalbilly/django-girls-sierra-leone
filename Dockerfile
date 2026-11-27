# Django Girls Sierra Leone: PHP 8.4 on FrankenPHP (Caddy + PHP), deployed as a Vercel container.
FROM dunglas/frankenphp:1-php8.4-alpine

# pdo_mysql talks to the MySQL database; opcache keeps compiled PHP in memory.
RUN apk add --no-cache ca-certificates \
 && install-php-extensions pdo_mysql opcache \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-app.ini
COPY docker/Caddyfile /etc/caddy/Caddyfile

WORKDIR /app
COPY . /app

ENV PORT=80
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
