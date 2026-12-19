# 笔记应用后端镜像（PHP 8.5 + Apache）
FROM php:8.5-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers

# DocumentRoot 指向 Slim 入口所在目录（直接写死，避免 shell/sed 变量展开的坑）
RUN sed -ri -e 's!/var/www/html!/var/www/html/public!g' \
    /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf \
    && printf 'AllowEncodedSlashes NoDecode\n' >> /etc/apache2/conf-available/docker-php.conf \
    && a2enconf docker-php

COPY . /var/www/html/

# runtime/ 被 .dockerignore 排除，需在镜像内创建并授权限流文件写入
RUN mkdir -p /var/www/html/runtime && chown -R www-data:www-data /var/www/html/runtime

EXPOSE 80
