FROM php:8.2-apache AS php-base

# Instalar dependencias del sistema
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libzip-dev \
    libpq-dev \
    libgd-dev \
    libpng-dev \
    libjpeg-dev \
    libwebp-dev \
    libfreetype6-dev \
    libcurl4-openssl-dev \
    libonig-dev \
    curl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install pdo pdo_mysql pdo_pgsql zip gd exif curl mbstring opcache \
    && rm -rf /var/lib/apt/lists/*

# Habilitar mod_rewrite de Apache
RUN a2enmod rewrite headers deflate
COPY docker/opcache.ini /usr/local/etc/php/conf.d/bovisoft-opcache.ini
COPY docker/performance.conf /etc/apache2/conf-available/bovisoft-performance.conf
RUN a2enconf bovisoft-performance

# Cambiar DocumentRoot a /public
RUN sed -i 's!/var/www/html!/var/www/html/public!g' \
    /etc/apache2/sites-available/000-default.conf

# Instalar Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Directorio de trabajo
WORKDIR /var/www/html

# Copiar proyecto
COPY . .

# Instalar dependencias PHP
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private storage/app/public bootstrap/cache \
    && composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader

# Instalar Node y construir assets
FROM node:20-alpine AS assets
WORKDIR /app
COPY --from=php-base /var/www/html /app
RUN npm ci --no-audit --no-fund && npm run build

FROM php-base AS runtime
COPY --from=assets /app/public/build /var/www/html/public/build

# Permisos
RUN chown -R www-data:www-data storage bootstrap/cache

COPY entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

EXPOSE 80
CMD ["/entrypoint.sh"]
