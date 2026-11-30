FROM php:8.5.2-fpm

COPY --from=ghcr.io/mlocati/php-extension-installer:2.12.3 /usr/bin/install-php-extensions /usr/local/bin/

RUN install-php-extensions phalcon-5.23.0 pdo_mysql opcache redis mbstring sockets @composer-2
RUN docker-php-ext-install pcntl

COPY php.ini /usr/local/etc/php/conf.d/app.ini

WORKDIR /var/www/shop
