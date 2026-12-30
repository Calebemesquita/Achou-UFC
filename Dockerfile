FROM php:8.5-apache

# PHP 8.5 bundles OPcache; configure it below instead of compiling a shared module.
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev \
        libcurl4-openssl-dev \
        libonig-dev \
        curl \
        unzip \
    && docker-php-ext-install \
        pdo_pgsql \
        mbstring \
        curl \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN a2enmod rewrite headers
RUN sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf

RUN echo "expose_php = Off" > /usr/local/etc/php/conf.d/hide-php.ini
RUN printf '%s\n' 'ServerTokens Prod' 'ServerSignature Off' >> /etc/apache2/apache2.conf

RUN printf '%s\n' \
        'display_errors=Off' \
        'html_errors=Off' \
        'log_errors=On' \
        'error_reporting=E_ALL' \
        'memory_limit=128M' \
        'post_max_size=8M' \
        'upload_max_filesize=5M' \
        'max_execution_time=30' \
        'max_input_time=30' \
        'opcache.enable=1' \
        'opcache.enable_cli=0' \
        'opcache.memory_consumption=64' \
        'opcache.interned_strings_buffer=16' \
        'opcache.max_accelerated_files=10000' \
        'opcache.validate_timestamps=1' \
        'opcache.revalidate_freq=2' \
        > /usr/local/etc/php/conf.d/achou-ufc.ini

RUN printf '%s\n' \
        '<Directory /var/www/html/public>' \
        '    Options -Indexes +FollowSymLinks' \
        '    AllowOverride All' \
        '    LimitRequestBody 8388608' \
        '    Require all granted' \
        '</Directory>' \
        > /etc/apache2/conf-available/achou-ufc.conf \
    && a2enconf achou-ufc

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader

COPY . .

RUN install -d -o www-data -g www-data -m 0750 /var/www/html/public/uploads/items \
    && composer dump-autoload --optimize --no-dev

EXPOSE 80
