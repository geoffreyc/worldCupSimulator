FROM php:8.3-fpm

# System deps for PHP extensions and composer
RUN apt-get update && apt-get install -y \
        git unzip libzip-dev libonig-dev \
    && docker-php-ext-install pdo_mysql zip bcmath \
    && rm -rf /var/lib/apt/lists/*

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Run as a non-root user matching the host (overridable at build time)
ARG UID=1000
ARG GID=1000
RUN groupmod -g ${GID} www-data 2>/dev/null || true \
    && usermod -u ${UID} -g ${GID} www-data 2>/dev/null || true

CMD ["php-fpm"]
