FROM node:24-bookworm-slim@sha256:91acba91b842bec0bf7ea6f5e09c644c7ccad72c4996ed9616d861d1c7cd60d4 AS assets
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts
COPY resources/ resources/
COPY vite.config.js ./
RUN npm run build

# Only the nginx program and its two standard files are taken from here. Debian's own nginx gets security fixes later.
FROM nginx:1.30.9-trixie@sha256:3365b0811db5367912f2591c660ec6b4ec3795f3a9e02f675104d1bd25bbb652 AS nginx

# Same Debian release as the nginx image, so that its program finds the libraries it was built with.
FROM php:8.3.38-fpm-trixie@sha256:87e2c4f16c3e4d4a3a12221098a129aae5fee2f4ce703728818ead0e8926a3dc AS platform
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq5 libonig5 libxml2 libcurl4t64 libsodium23 libpng16-16t64 libjpeg62-turbo libwebp7 libzip5 \
    libssl3t64 openssl libpcre2-8-0 zlib1g libcrypt1 \
    libpq-dev libonig-dev libxml2-dev libcurl4-openssl-dev libsodium-dev \
    libpng-dev libjpeg62-turbo-dev libwebp-dev libzip-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j2 pdo_pgsql mbstring dom simplexml xml curl sodium gd pcntl opcache zip \
    && apt-get purge -y --auto-remove libpq-dev libonig-dev libxml2-dev libcurl4-openssl-dev libsodium-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libzip-dev \
    && apt-get clean \
    # Fail closed if the configured repositories cannot supply reviewed security fixes.
    && dpkg --compare-versions "$(dpkg-query -W -f='${Version}' libssl3t64)" ge '3.5.7-1~deb13u3' \
    && mkdir -p /var/run/aether \
    && chown www-data:www-data /var/run/aether
WORKDIR /var/www/html

# Composer is copied from an official pinned builder; never installed on the host.
FROM composer:2.10.3@sha256:af98f42dfff7c68ba8d53c2164fd9fde1087b7d449514baa38c418b1f6bc4bac AS composer-binary
FROM platform AS dependencies
RUN apt-get update && apt-get install -y --no-install-recommends unzip
COPY --from=composer-binary /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --optimize-autoloader

# Unit and feature tests only: this stage has no browser. The browser test package still needs sockets.
FROM dependencies AS test
RUN docker-php-ext-install sockets
RUN composer install --prefer-dist --no-interaction --no-progress --no-scripts --optimize-autoloader
COPY app/ app/
COPY bootstrap/app.php bootstrap/providers.php bootstrap/
COPY config/ config/
COPY database/ database/
COPY routes/ routes/
COPY resources/ resources/
COPY public/ public/
COPY tests/ tests/
COPY artisan phpunit.xml ./
COPY .env.example ./
COPY docker/database-probe.php docker/nginx.conf docker/
COPY --from=assets /build/public/build/ public/build/
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private

FROM scratch AS context-audit
COPY . /context/

FROM platform AS runtime
COPY --from=dependencies /var/www/html/vendor/ vendor/
COPY --from=assets /build/public/build/ public/build/
COPY app/ app/
COPY bootstrap/app.php bootstrap/providers.php bootstrap/
COPY config/ config/
COPY database/ database/
COPY routes/ routes/
COPY resources/views/ resources/views/
# The guide for Browser apps reads these files when the page is shown.
COPY resources/examples/ resources/examples/
COPY public/ public/
COPY artisan composer.json composer.lock ./
COPY --from=nginx /usr/sbin/nginx /usr/local/bin/nginx
COPY --from=nginx /etc/nginx/mime.types /etc/nginx/fastcgi_params /etc/nginx/
COPY docker/nginx.conf /etc/nginx/aether.conf
COPY docker/php-fpm.conf /usr/local/etc/aether-php-fpm.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/aether.ini
COPY docker/entrypoint.sh docker/run-role.sh /usr/local/bin/
COPY docker/database-probe.php docker/database-probe.php
RUN apt-get purge -y --auto-remove $PHPIZE_DEPS \
    && apt-get clean \
    && mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private \
    && chown -R www-data:www-data bootstrap/cache storage \
    && chmod 700 bootstrap/cache storage \
    && chmod 755 /usr/local/bin/entrypoint.sh /usr/local/bin/run-role.sh \
    && php -r 'exit(in_array("argon2id", password_algos(), true) && extension_loaded("pcntl") ? 0 : 1);'
ENV PORT=10000
USER www-data
# A mistake in either configuration, or a library that nginx misses, stops the build.
RUN sed 's/__PORT__/10000/' /etc/nginx/aether.conf > /tmp/nginx-check.conf \
    && { result=$(nginx -t -e stderr -c /tmp/nginx-check.conf 2>&1 && php-fpm --test --fpm-config /usr/local/etc/aether-php-fpm.conf 2>&1) || { echo "$result"; exit 1; }; } \
    && rm -rf /tmp/nginx-* /var/run/aether/*
STOPSIGNAL SIGTERM
EXPOSE 10000
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["web"]
