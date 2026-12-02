FROM composer:2 AS composer
FROM php:8.3-cli
RUN apt-get update && apt-get install -y --no-install-recommends unzip libxml2-dev libonig-dev \
    && docker-php-ext-install pdo_mysql mbstring dom xml xmlwriter \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
