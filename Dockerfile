FROM dunglas/frankenphp:1-php8.2-alpine

WORKDIR /app

# Install required PHP extensions for EduSync (MySQL PDO, GD, ZIP, Intl, OPcache, Fileinfo)
RUN install-php-extensions \
    pdo_mysql \
    mysqli \
    gd \
    zip \
    intl \
    opcache \
    exif

# Use production php.ini and apply EduSync security/performance overrides
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php/edusync.ini "$PHP_INI_DIR/conf.d/99-edusync.ini"

# Copy Caddyfile for FrankenPHP
COPY Caddyfile /etc/caddy/Caddyfile

# Copy EduSync application source
COPY . /app

# Ensure runtime upload/storage directories exist and are writable
RUN mkdir -p /app/uploads/materials /app/uploads/assignments /app/uploads/submissions /app/uploads/presentations /app/uploads/classroom_resources /app/storage/mentor_photos \
    && chown -R www-data:www-data /app/uploads /app/storage

# Vercel injects $PORT dynamically at runtime (defaults to 80)
ENV PORT=80
ENV SERVER_NAME=:80

EXPOSE 80

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
