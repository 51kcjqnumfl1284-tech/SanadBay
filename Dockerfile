FROM php:8.3-apache
RUN docker-php-ext-install mysqli
COPY . /app
RUN cp /app/docker/apache.conf /etc/apache2/sites-available/000-default.conf \
 && sed -i 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf \
 && (a2dismod -f mpm_event mpm_worker || true) && a2enmod mpm_prefork
ENV DB_DRIVER=sqlite PORT=8080
CMD ["sh", "/app/docker/start.sh", "apache2-foreground"]
