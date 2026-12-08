FROM dunglas/frankenphp:1-php8.4-alpine

# Install required PHP 8.4 extensions for EduSync
RUN install-php-extensions \
    pdo_mysql \
    mysqli \
    mbstring \
    gd \
    intl \
    zip \
    exif \
    opcache

# Production PHP configuration
COPY docker/php/edusync.ini /usr/local/etc/php/conf.d/99-edusync.ini

WORKDIR /app

# Copy application source into /app (preserving root index.php & all 300+ files)
COPY . /app

# Copy Caddyfile for FrankenPHP
COPY Caddyfile /etc/caddy/Caddyfile

# Ensure runtime directories exist
RUN mkdir -p /app/uploads/materials /app/uploads/assignments /app/uploads/submissions /app/uploads/presentations /app/storage/mentor_photos \
    && chmod -R 775 /app/uploads /app/storage

ENV SERVER_NAME=:80
EXPOSE 80
