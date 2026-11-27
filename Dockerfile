FROM php:8.3-apache

# Install PDO MySQL + Zip/GD utilities & enable Apache security/caching/rewrite modules
RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers expires deflate setenvif \
    && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

WORKDIR /var/www/html
COPY . /var/www/html

RUN mkdir -p /var/www/html/uploads/files /var/www/html/uploads/photos /var/www/html/uploads/quiz_images \
    && chown -R www-data:www-data /var/www/html/uploads /var/www/html/config

EXPOSE 80
