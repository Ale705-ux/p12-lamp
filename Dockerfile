# Practica 12 - Ejercicio 8: imagen LAMP propia (Debian + Apache + PHP)
# La base de datos (MariaDB) va en su propio contenedor (docker-compose.yml del ejercicio 10)

# Imagen base oficial de Debian 13 (Trixie) reducida
FROM debian:trixie-slim

# Versión de la imagen (se cambia con --build-arg VERSION=1.1)
ARG VERSION=1.0

# Metadatos de la imagen
LABEL maintainer="Alejandro Padilla Acedo" \
      org.opencontainers.image.title="p12-lamp" \
      org.opencontainers.image.description="Debian 13 + Apache 2.4 + PHP 8.4" \
      org.opencontainers.image.version="${VERSION}"

# Evita preguntas interactivas durante la instalación de paquetes
ENV DEBIAN_FRONTEND=noninteractive \
    TZ=Europe/Madrid \
    APP_VERSION=${VERSION}

# Actualizar repositorios e instalar Apache, PHP y extensiones comunes
RUN apt-get update && apt-get install -y --no-install-recommends \
    apache2 \
    php \
    libapache2-mod-php \
    php-mysql \
    php-curl \
    php-mbstring \
    php-xml \
    curl ca-certificates tzdata \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Preparar Apache para el contenedor: módulos, ServerName y logs a la salida del contenedor
RUN a2enmod rewrite headers \
 && echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
 && a2enconf servername \
 && ln -sf /dev/stdout /var/log/apache2/access.log \
 && ln -sf /dev/stderr /var/log/apache2/error.log

# Eliminar el index.html por defecto de Apache y copiar nuestro proyecto .php de info
RUN rm -f /var/www/html/index.html
COPY src/ /var/www/html/

# Ajustar permisos para el usuario de Apache
RUN chown -R www-data:www-data /var/www/html

# Exponer el puerto web estándar
EXPOSE 80

# Comprobar cada 30 segundos que Apache y PHP responden
HEALTHCHECK --interval=30s --timeout=3s --retries=3 \
  CMD curl -fs http://localhost/health.php || exit 1

# Iniciar Apache en primer plano (obligatorio para que el contenedor no se detenga)
CMD ["apachectl", "-D", "FOREGROUND"]
