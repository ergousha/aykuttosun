# Uygulama imajı: PHP 8.5 + Apache (üretimdeki Hostinger PHP sürümüyle aynı yama sürümü).
# Hem `docker compose` içindeki app servisi hem de bin/* yardımcı betikleri bu imajı kullanır.
FROM php:8.6-apache

ENV DEBIAN_FRONTEND=noninteractive \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/composer \
    COMPOSER_CACHE_DIR=/composer/cache

# TG-ENV-05 eklentileri. mbstring, openssl, curl, fileinfo, dom, xml ve opcache resmi imajda hazır gelir.
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        git unzip \
        libicu-dev libzip-dev \
        libpng-dev libjpeg62-turbo-dev libfreetype-dev libwebp-dev libavif-dev \
        libmagickwand-dev \
        mariadb-client; \
    docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp --with-avif; \
    docker-php-ext-install -j"$(nproc)" pdo_mysql intl gd exif zip bcmath; \
    pecl install imagick pcov; \
    docker-php-ext-enable imagick pcov; \
    rm -rf /var/lib/apt/lists/* /tmp/pear

# Apache: mod_rewrite ve mod_headers (kök .htaccess ve public/.htaccess bunlara dayanır).
# Debian'ın /icons/ takma adı (mod_autoindex simgeleri) public/icons ile çakışır; üretimde yoktur.
RUN a2enmod rewrite headers \
    && sed -i 's|^\s*Alias /icons/|# &|' /etc/apache2/mods-available/alias.conf
COPY docker/apache/app.conf /etc/apache2/conf-available/zz-app.conf
RUN a2enconf zz-app

# Çalışma zamanı PHP ayarları (disable_functions dahil). conf.d varsayılan tarama dizinidir;
# web (Apache), artisan ve test koşucusu bu ayarlarla çalışır.
COPY docker/php/app.ini /usr/local/etc/php/conf.d/zz-app.ini

# Araç (composer, phpstan, pint, rector) tarama dizini: eklentiler aynı, ama disable_functions YOK.
# Yalnızca PHP_INI_SCAN_DIR=/usr/local/etc/php/conf.d-tools ile seçilir (bkz. bin/composer, bin/tool).
COPY docker/php/tools.ini /usr/local/etc/php/tools.ini
RUN set -eux; \
    mkdir -p /usr/local/etc/php/conf.d-tools; \
    for f in /usr/local/etc/php/conf.d/docker-php-ext-*.ini; do cp "$f" /usr/local/etc/php/conf.d-tools/; done; \
    cp /usr/local/etc/php/tools.ini /usr/local/etc/php/conf.d-tools/zz-tools.ini

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN mkdir -p /composer/cache && chmod -R 0777 /composer

# DocumentRoot = depo kökü (/var/www/html). Kök .htaccess istekleri public/ altına iletir;
# böylece üretimdeki public_html düzeni yerelde birebir denenir (TG-ENV-07).
WORKDIR /var/www/html
