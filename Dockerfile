# Imagen de desarrollo LOCAL (docs/decisiones/0010-entorno-local-docker-compose.md).
# No es la imagen de producción — eso se define cuando el servidor esté definido.

FROM php:8.3-cli

RUN apt-get update && apt-get install -y \
        libzip-dev \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libmagickwand-dev \
        libheif-dev \
        libheif-plugin-libde265 \
        libheif-plugin-aomdec \
        libheif-plugin-dav1d \
        libavif-dev \
        ghostscript \
        unzip \
        git \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install pdo pdo_mysql zip gd exif pcntl \
    && pecl install imagick-3.8.0 \
    && docker-php-ext-enable imagick \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Margen sobre el límite de negocio de subida de archivos (ver docker/uploads.ini).
COPY docker/uploads.ini /usr/local/etc/php/conf.d/uploads.ini

# Imagick (HEIC, HEIF, AVIF y la primera página de un PDF, ADR 0070): solo los formatos que la app acepta, con
# límites de recursos. Sin esto, ImageMagick abre cualquier coder que traiga la distribución.
COPY docker/imagemagick-policy.xml /etc/ImageMagick-7/policy.xml

WORKDIR /var/www/html
