# ============================================================
# Dockerfile — StockMaster POS Enterprise (Hardened Image)
# Imagen: PHP 8.3 con Apache + extensiones de seguridad
# ============================================================

FROM php:8.3-apache

# ─── 1. Instalar dependencias del sistema, certificados CA y extensiones PHP ───
RUN apt-get update && apt-get install -y --no-install-recommends \
        ca-certificates \
        libssl-dev \
        curl \
        libzip-dev \
        libonig-dev \
        libxml2-dev \
    && update-ca-certificates \
    && docker-php-ext-install \
        mysqli \
        pdo \
        pdo_mysql \
        zip \
        mbstring \
        opcache \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# ─── 2. Activar módulos necesarios de Apache ─────────────────
RUN a2enmod rewrite ssl headers deflate expires

# ─── 3. Configurar Apache con AllowOverride All y Seguridad ───
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && echo "ServerTokens Prod" >> /etc/apache2/apache2.conf \
    && echo "ServerSignature Off" >> /etc/apache2/apache2.conf

# ─── 4. Endurecimiento de configuración PHP en Producción ─────
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && { \
        echo 'display_errors = Off'; \
        echo 'display_startup_errors = Off'; \
        echo 'log_errors = On'; \
        echo 'error_reporting = E_ALL & ~E_DEPRECATED & ~E_STRICT'; \
        echo 'expose_php = Off'; \
        echo 'allow_url_include = Off'; \
        echo 'session.use_strict_mode = 1'; \
        echo 'session.cookie_httponly = 1'; \
        echo 'session.cookie_samesite = "Lax"'; \
        echo 'opcache.enable = 1'; \
        echo 'opcache.memory_consumption = 128'; \
        echo 'opcache.interned_strings_buffer = 8'; \
        echo 'opcache.max_accelerated_files = 10000'; \
        echo 'opcache.revalidate_freq = 60'; \
        echo 'opcache.fast_shutdown = 1'; \
        echo 'upload_max_filesize = 32M'; \
        echo 'post_max_size = 32M'; \
        echo 'memory_limit = 256M'; \
        echo 'max_execution_time = 300'; \
    } > "$PHP_INI_DIR/conf.d/security-production.ini"

# ─── 5. Copiar aplicación al servidor web ─────────────────────
COPY . /var/www/html/

# ─── 6. Principio de Menor Privilegio (Least Privilege) ───────
# El código fuente pertenece a root (solo lectura para www-data).
# Únicamente logs/, respaldos/historial/ y los cachés JSON específicos tienen escritura para www-data.
RUN mkdir -p /var/www/html/logs/logAdmin /var/www/html/logs/logUser /var/www/html/respaldos/historial \
    && printf 'Require all denied\n' > /var/www/html/respaldos/historial/.htaccess \
    && printf 'Require all denied\n' > /var/www/html/logs/.htaccess \
    && touch /var/www/html/procesos/cache_dashboard.json /var/www/html/procesos/orden_grids.json \
    && chown -R root:root /var/www/html/ \
    && find /var/www/html/ -type d -exec chmod 755 {} \; \
    && find /var/www/html/ -type f -exec chmod 644 {} \; \
    && chown -R www-data:www-data /var/www/html/logs /var/www/html/respaldos/historial \
    && find /var/www/html/logs /var/www/html/respaldos/historial -type d -exec chmod 750 {} \; \
    && find /var/www/html/logs /var/www/html/respaldos/historial -type f -exec chmod 640 {} \; \
    && chown root:root /var/www/html/logs/.htaccess /var/www/html/respaldos/historial/.htaccess \
    && chmod 644 /var/www/html/logs/.htaccess /var/www/html/respaldos/historial/.htaccess \
    && chown www-data:www-data /var/www/html/procesos/cache_dashboard.json /var/www/html/procesos/orden_grids.json \
    && chmod 664 /var/www/html/procesos/cache_dashboard.json /var/www/html/procesos/orden_grids.json

# ─── 7. Purgar archivos sensibles y el instalador web en contenedor ─
RUN rm -f /var/www/html/.env /var/www/html/install.php \
    && rm -rf /var/www/html/.git*

# ─── 8. Configuración de Puerto para Contenedor en la Nube ────
ENV PORT=8080
RUN sed -i 's/Listen 80/Listen 8080/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:8080>/' /etc/apache2/sites-enabled/000-default.conf

EXPOSE 8080

CMD ["apache2-foreground"]
