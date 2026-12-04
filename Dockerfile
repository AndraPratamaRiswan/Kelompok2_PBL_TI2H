FROM php:8.3-apache
RUN apt-get update && apt-get install -y libpq-dev libzip-dev && docker-php-ext-install pdo_pgsql pgsql zip && rm -rf /var/lib/apt/lists/*
COPY . /var/www/html/
RUN mkdir -p /var/www/html/Admin/assets/img/upload && chown -R www-data:www-data /var/www/html/Admin/assets/img/upload
