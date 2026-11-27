# Ambiente local que imita a Hostinger Premium (PHP 8.3 + pdo_mysql). Não é usado em produção.
FROM php:8.3-cli
RUN docker-php-ext-install pdo_mysql \
 && apt-get update && apt-get install -y --no-install-recommends unzip git && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
