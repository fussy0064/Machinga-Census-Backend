# PHP + Apache image for the Machinga backend (build context = the backend folder)
FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
 && a2enmod headers \
 && sed -ri 's#AllowOverride None#AllowOverride All#g' /etc/apache2/apache2.conf \
 && printf "upload_max_filesize=3M\npost_max_size=4M\nexpose_php=Off\n" > /usr/local/etc/php/conf.d/machinga.ini \
 && printf "ServerTokens Prod\nServerSignature Off\n" > /etc/apache2/conf-enabled/hide-version.conf

# App lives at /machinga/ (same URL as on XAMPP)
COPY . /var/www/html/machinga/
RUN rm -rf /var/www/html/machinga/deploy \
 && echo '<meta http-equiv="refresh" content="0; url=/machinga/docs/">' > /var/www/html/index.html \
 && mkdir -p /var/www/html/machinga/uploads \
 && chown -R www-data:www-data /var/www/html/machinga/uploads
