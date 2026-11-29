ARG PHP_VERSION=8.5
FROM php:${PHP_VERSION}-fpm
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql bcmath gd exif pcntl intl zip redis
RUN apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg fontconfig libxrender1 libxext6 \
    && rm -rf /var/lib/apt/lists/*
RUN printf 'date.timezone=Asia/Dhaka\nmemory_limit=512M\nupload_max_filesize=50M\npost_max_size=50M\n' \
    > /usr/local/etc/php/conf.d/mototrack.ini
WORKDIR /var/www/mototrack
