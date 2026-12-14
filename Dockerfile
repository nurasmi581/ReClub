FROM php:8.3-apache
RUN docker-php-ext-install mysqli && a2enmod rewrite
COPY . /var/www/html/
ENV XDG_STATE_HOME=/var/lib/reclub-state
RUN mkdir -p /var/lib/reclub-state && chown www-data:www-data /var/lib/reclub-state && chmod 700 /var/lib/reclub-state
RUN sed -i 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf
CMD ["sh","-c","php /var/www/html/init_db.php; sed -i -E \"s/^Listen [0-9]+/Listen ${PORT:-8080}/\" /etc/apache2/ports.conf && sed -i -E \"s/<VirtualHost \\*:[0-9]+>/<VirtualHost *:${PORT:-8080}>/\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]
