FROM php:8.3-apache

# pdo_mysql: driver do MariaDB. mod_rewrite: o .htaccess encaminha todas as
# rotas para public/index.php.
RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite

COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini
COPY docker/entrypoint.sh /usr/local/bin/app-entrypoint.sh
RUN chmod +x /usr/local/bin/app-entrypoint.sh

WORKDIR /var/www/html
COPY . /var/www/html

# O entrypoint espera o MariaDB, aplica as migrações e depois entrega o
# processo ao Apache.
ENTRYPOINT ["/usr/local/bin/app-entrypoint.sh"]
CMD ["apache2-foreground"]
