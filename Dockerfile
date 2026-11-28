FROM php:8.3-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_mysql opcache

# El código vive en un volumen montado desde Windows: sin opcache cada petición vuelve a leer y compilar todo.
RUN { \
      echo 'opcache.enable_cli=1'; \
      echo 'opcache.revalidate_freq=2'; \
      echo 'opcache.memory_consumption=128'; \
    } > /usr/local/etc/php/conf.d/zz-opcache.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
