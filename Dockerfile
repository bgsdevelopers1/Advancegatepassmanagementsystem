FROM php:8.2-apache

# Enable Apache mod_rewrite and headers
RUN a2enmod rewrite headers

# Install mysqli as fallback and clean up
RUN docker-php-ext-install mysqli

# Silence legacy PHP notices/warnings/deprecations in HTTP output so JSON/AJAX responses stay clean
RUN { \
    echo "display_errors = On"; \
    echo "log_errors = On"; \
    echo "error_reporting = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR"; \
    echo "session.cookie_httponly = 1"; \
    echo "session.use_strict_mode = 1"; \
} > /usr/local/etc/php/conf.d/gpms.ini

WORKDIR /var/www/html

# Copy application files
COPY gpmsproject/gpmsproject/ /var/www/html/

# Verify PHP 8.2 syntax across all PHP files at build time
RUN find /var/www/html -name '*.php' -print0 | xargs -0 -n1 -P4 php -l > /dev/null

# Ensure Apache can write to upload/cache folders if needed
RUN chown -R www-data:www-data /var/www/html

# Render injects $PORT (default 10000); update Apache ports at container startup
EXPOSE 10000
CMD ["sh", "-c", "PORT=${PORT:-10000}; sed -i \"s/Listen 80/Listen ${PORT}/g\" /etc/apache2/ports.conf && sed -i \"s/:80/:${PORT}/g\" /etc/apache2/sites-available/000-default.conf && apache2-foreground"]
