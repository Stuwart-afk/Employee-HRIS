
FROM php:8.3-apache

# Install required PHP extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
    libonig-dev \
    unzip \
    && docker-php-ext-install pdo_mysql mbstring \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Set application directory
WORKDIR /app

# Install PHP dependencies
COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader

# Copy HRIS source code
COPY . .

# Configure Apache
COPY deploy/000-default.conf /etc/apache2/sites-available/000-default.conf

# Render uses port 10000
RUN sed -i 's/Listen 80/Listen 10000/' /etc/apache2/ports.conf \
    && mkdir -p /app/uploads \
    && chown -R www-data:www-data /app/uploads

EXPOSE 10000

CMD ["apache2-foreground"]
