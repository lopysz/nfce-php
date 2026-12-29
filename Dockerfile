FROM php:8.2-apache
RUN apt-get update && apt-get install -y libxml2-dev libzip-dev libpng-dev libonig-dev libcurl4-openssl-dev unzip \
 && docker-php-ext-install soap zip gd mbstring
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY composer.json index.php fiscal.json ./
RUN composer install --no-dev --no-interaction
