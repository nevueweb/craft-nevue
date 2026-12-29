# A server for a real Craft site: Apache, PHP and a database in one container. Only for the tests.
ARG PHP=8.5
FROM php:${PHP}-apache
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions intl gd bcmath zip pdo_mysql opcache exif @composer
RUN apt-get update -qq && apt-get install -yqq git unzip mariadb-server > /dev/null && a2enmod rewrite
RUN sed -ri 's!/var/www/html!/app/web!g' /etc/apache2/sites-available/*.conf \
    && printf '<Directory /app/web>\nAllowOverride All\nRequire all granted\n</Directory>\nServerName localhost\n' > /etc/apache2/conf-enabled/craft.conf \
    && printf 'memory_limit=1G\n' > /usr/local/etc/php/conf.d/craft.ini
# The oldest Craft that the plugin supports has known holes. It never leaves this container.
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_SECURITY_BLOCKING=1
WORKDIR /app
