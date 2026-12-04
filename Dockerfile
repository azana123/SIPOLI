FROM node:20-alpine AS assets

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci

COPY . .
RUN npx tailwindcss -i ./assets/css/input.css -o ./assets/css/style.css --minify

FROM php:8.3-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      libpq-dev \
      libonig-dev \
      curl \
      unzip \
      ca-certificates \
 && docker-php-ext-install pdo_pgsql mbstring calendar \
 && a2enmod rewrite \
 && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer \
 && rm -rf /var/lib/apt/lists/*

RUN echo 'ServerName localhost' >> /etc/apache2/apache2.conf

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install \
      --no-dev \
      --no-interaction \
      --no-progress \
      --prefer-dist \
      --optimize-autoloader \
 && rm -rf /root/.composer /root/.cache

COPY . /var/www/html/
COPY --from=assets /app/assets/css/style.css /var/www/html/assets/css/style.css
COPY --from=assets /app/node_modules/flowbite/dist/flowbite.min.js /var/www/html/node_modules/flowbite/dist/flowbite.min.js

RUN chown -R www-data:www-data /var/www/html

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD curl -fsS http://localhost/health/index.php > /dev/null || exit 1

CMD ["apache2-foreground"]