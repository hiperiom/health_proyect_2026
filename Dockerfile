FROM php:8.3-fpm

ARG USER_ID=1000
ARG GROUP_ID=1000

# System packages & PostgreSQL 14 client tools
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    curl \
    unzip \
    ca-certificates \
    gnupg \
    libpq-dev \
    libzip-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libwebp-dev \
    libfreetype6-dev \
    libicu-dev \
    libonig-dev \
    libmagickwand-dev \
    tesseract-ocr \
    tesseract-ocr-spa \
    ghostscript \
    postgresql-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_pgsql \
        pgsql \
        gd \
        zip \
        intl \
        bcmath \
        exif \
        pcntl \
        opcache \
    && pecl install redis \
    && printf '\n' | pecl install https://pecl.php.net/get/imagick-3.8.0.tgz \
    && docker-php-ext-enable redis imagick \
    && for policy in /etc/ImageMagick-*/policy.xml; do \
        if [ -f "$policy" ]; then \
            sed -i 's/rights="none" pattern="PDF"/rights="read|write" pattern="PDF"/g' "$policy"; \
        fi; \
    done \
    && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Composer 2
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# PHP configuration
COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-medicalapp.ini

# Entrypoint (normalize CRLF for Windows hosts)
COPY docker/php/entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh

WORKDIR /var/www/html

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["php-fpm"]
