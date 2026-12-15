FROM php:8.4-apache
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers proxy proxy_http proxy_wstunnel
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /receso
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize \
    && mkdir -p banco/datos \
    && chown -R www-data:www-data banco/datos
COPY servidor/docker.conf /etc/apache2/sites-available/000-default.conf
RUN printf 'Listen 8080\nListen 127.0.0.1:8090\n' > /etc/apache2/ports.conf
EXPOSE 8080
