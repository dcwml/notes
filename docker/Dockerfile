# 笔记应用后端镜像（PHP 8.5 + Apache）
FROM php:8.5-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!$ENV{APACHE_DOCUMENT_ROOT}!g' \
    /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf \
    && printf 'AllowEncodedSlashes NoDecode\n' >> /etc/apache2/conf-available/docker-php.conf \
    && a2enconf docker-php

COPY . /var/www/html/

RUN chown -R www-data:www-data /var/www/html/runtime

EXPOSE 80
