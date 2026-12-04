FROM php:8.3-apache

ENV PORT=3000

RUN apt-get update \
 && apt-get install -y libpq-dev libzip-dev \
 && docker-php-ext-install pdo_pgsql pgsql zip \
 && rm -rf /var/lib/apt/lists/*

RUN sed -i 's/Listen 80/Listen ${PORT}/' /etc/apache2/ports.conf \
 && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf

COPY . /var/www/html/

RUN mkdir -p /var/www/html/Admin/assets/img/upload \
 && chown -R www-data:www-data /var/www/html/Admin/assets/img/upload