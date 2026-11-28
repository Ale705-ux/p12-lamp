# Manual de despliegue · p12-lamp

> **Dominios actualizados (noviembre de 2026).** Este despliegue se hizo con los dominios de la práctica, que son los que aparecen en los ficheros y en el manual. Ahora está publicado en el dominio de mi empresa, **ereborsystems.com** (Erebor Systems):
>
> - `lamp.tungtungsaur.es` → https://lamp.ereborsystems.com


Este manual explica, paso a paso y fichero a fichero, cómo se ha construido y desplegado la imagen **LAMP** de la Práctica 12. Está pensado para poder repetirlo desde cero sin saber Docker de antemano: cada paso dice **qué** se hace y **por qué**.

**Índice**

1. [Qué vamos a montar](#1-qué-vamos-a-montar)
2. [Requisitos](#2-requisitos)
3. [El Dockerfile, parte por parte](#3-el-dockerfile-parte-por-parte)
4. [La aplicación PHP (`src/`)](#4-la-aplicación-php-src)
5. [Construir la imagen y probarla](#5-construir-la-imagen-y-probarla)
6. [Publicarla en Docker Hub](#6-publicarla-en-docker-hub)
7. [Desplegarla en el VPS con Docker Compose](#7-desplegarla-en-el-vps-con-docker-compose)
8. [Publicarla con dominio y HTTPS](#8-publicarla-con-dominio-y-https)
9. [El código QR de GitHub](#9-el-código-qr-de-github)
10. [Actualizar a una versión nueva sin cortar nada](#10-actualizar-a-una-versión-nueva-sin-cortar-nada)
11. [⚠️ Avisos: errores que me encontré](#11-️-avisos-errores-que-me-encontré)

---

## 1. Qué vamos a montar

LAMP son las cuatro piezas clásicas de una web dinámica:

| Letra | Pieza | Qué hace | Dónde va |
|---|---|---|---|
| **L** | Linux (Debian 13) | El sistema base con las librerías | Imagen `p12-lamp` |
| **A** | Apache 2.4 | Recibe las visitas y entrega la página | Imagen `p12-lamp` |
| **P** | PHP 8.4 | Genera la página con datos reales en cada visita | Imagen `p12-lamp` |
| **M** | MariaDB 11 | Guarda las visitas | Contenedor aparte (`mariadb:11`) |

La base de datos va en su propio contenedor porque es la buena práctica en Docker: **un proceso por contenedor**. Además, así se usa la imagen oficial de MariaDB, que ya viene mantenida, y los datos se guardan en un volumen que sobrevive aunque se borre el contenedor.

El recorrido de una visita es este:

```
Navegador ──HTTPS──> Nginx Proxy Manager ──HTTP──> contenedor web (Apache + PHP) ──> contenedor db (MariaDB)
              (puerto 443 del VPS)           (red "proxy")                    (red interna "backend")
```

## 2. Requisitos

- **Para construir la imagen:** cualquier equipo con Docker. Yo la construí en una máquina virtual Windows 11 con Docker Desktop (los problemas de WSL y de virtualización están en la sección de avisos).
- **Para desplegarla:** un servidor Linux con Docker y Docker Compose. En mi caso, un VPS Debian 13.
- **Una cuenta en Docker Hub** para subir la imagen.
- **Opcional:** un dominio y un proxy inverso (Nginx Proxy Manager) para publicarla con HTTPS.

## 3. El Dockerfile, parte por parte

El `Dockerfile` es la **receta** de la imagen: Docker lee sus instrucciones de arriba abajo y cada una añade una **capa** encima de la anterior. Este es el fichero completo:

```dockerfile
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
```

Instrucciones que usa y para qué sirve cada una:

| Instrucción | Para qué sirve |
|---|---|
| `FROM` | Elige la imagen de partida |
| `ARG` | Variable que solo existe mientras se construye (`--build-arg`) |
| `LABEL` | Metadatos: autor, nombre, versión |
| `ENV` | Variables de entorno que la imagen lleva siempre |
| `RUN` | Ejecuta comandos al construir (instalar, configurar) |
| `COPY` | Copia ficheros del proyecto dentro de la imagen |
| `EXPOSE` | Documenta el puerto en el que escucha la aplicación (no lo abre) |
| `HEALTHCHECK` | Comprueba periódicamente que el contenedor funciona |
| `CMD` | El proceso principal que se ejecuta al arrancar el contenedor |

A continuación, cada parte explicada primero en sencillo y después con los ficheros y paquetes que intervienen.

### Imagen base

**En sencillo:** Es el punto de partida. En vez de empezar de cero, la imagen se construye encima de un Debian ya preparado, como quien instala programas en un ordenador que ya tiene el sistema operativo puesto. También se deja preparado el número de versión de la imagen.

**Qué ficheros y piezas intervienen:**
- `debian:trixie-slim`: la imagen oficial de Debian 13 que se descarga de Docker Hub. "slim" es la versión reducida, sin manuales ni extras, para que la imagen final ocupe menos.
- `VERSION`: el número de versión de mi imagen (1.0). Solo se usa mientras se construye y se puede cambiar al hacer el build.

### Metadatos

**En sencillo:** Es la etiqueta de la caja: quién la ha hecho, cómo se llama, qué contiene y qué versión es. No cambia cómo funciona la imagen; solo la describe.

**Qué ficheros y piezas intervienen:**
- `maintainer`: el autor de la imagen.
- `title` y `description`: el nombre (p12-lamp) y qué lleva dentro (Debian, Apache y PHP).
- `version`: la versión, la misma que `VERSION`. Todo esto se puede ver luego con `docker inspect`.

### Entorno

**En sencillo:** Son ajustes que la imagen lleva siempre consigo: que la instalación no se pare a hacer preguntas, que la hora sea la de Madrid y que la página sepa qué versión es.

**Qué ficheros y piezas intervienen:**
- `DEBIAN_FRONTEND=noninteractive`: hace que la instalación de paquetes no se pare a preguntar nada, porque al construir la imagen no hay nadie para contestar.
- `TZ=Europe/Madrid`: la zona horaria, para que la hora del contenedor sea la de España.
- `APP_VERSION`: guarda el número de versión para que la página web pueda mostrarlo.

### Sistema y limpieza

**En sencillo:** Antes de instalar nada se actualiza la lista de programas disponibles, se instalan unas herramientas de apoyo y, al terminar, se borra lo que ya no hace falta para que la imagen ocupe menos.

**Qué ficheros y piezas intervienen:**
- `apt-get update`: descarga la lista actualizada de programas de los repositorios de Debian.
- `curl`: programa para hacer peticiones web; lo usa la comprobación de salud.
- `ca-certificates`: los certificados para poder conectarse a webs con HTTPS.
- `tzdata`: la información de las zonas horarias, necesaria para `TZ`.
- `apt-get clean` y `/var/lib/apt/lists/`: borran los paquetes descargados y las listas, que ya no sirven y solo ocuparían espacio.

### Apache

**En sencillo:** Apache es el servidor web: el programa que recibe las visitas del navegador y les devuelve la página. Aquí se instala y se deja configurado para que funcione bien dentro de un contenedor.

**Qué ficheros y piezas intervienen:**
- `apache2`: el paquete del servidor web Apache.
- `rewrite` y `headers`: dos módulos (añadidos) de Apache: uno para cambiar direcciones y otro para manejar las cabeceras de las respuestas.
- `/etc/apache2/conf-available/servername.conf`: fichero que creo con el nombre del servidor, para que Apache no muestre el aviso de que no tiene nombre.
- `/var/www/html/index.html`: la página de bienvenida de Debian; la borro para que se vea la mía.
- `/var/log/apache2/access.log` y `error.log`: los registros de visitas y de errores; los mando a la salida del contenedor para verlos con `docker logs`.

### PHP

**En sencillo:** PHP es el lenguaje que hace que la página no sea fija. Cada vez que alguien entra, PHP prepara la página en ese momento con datos reales, como las versiones, la hora o las visitas guardadas en la base de datos.

**Qué ficheros y piezas intervienen:**
- `php`: el lenguaje PHP (versión 8.4).
- `libapache2-mod-php`: une PHP con Apache, para que Apache ejecute los ficheros `.php`.
- `php-mysql`: permite a PHP conectarse a MariaDB o MySQL.
- `php-curl`: permite a PHP hacer peticiones a otras webs.
- `php-mbstring`: para trabajar bien con textos con tildes y eñes.
- `php-xml`: para leer y crear ficheros XML.

### Aplicación web

**En sencillo:** Aquí se mete la web dentro de la imagen y se le da permiso a Apache para leerla.

**Qué ficheros y piezas intervienen:**
- `src/`: la carpeta de mi proyecto con la web; se copia a `/var/www/html/`, que es la carpeta que enseña Apache.
- `index.php`: la página principal: muestra los datos de Linux, Apache, PHP y MariaDB y guarda cada visita.
- `api.php`: da los datos que la página va actualizando sola cada 3 segundos.
- `lib.php`: funciones que usan las otras páginas, como conectarse a la base de datos.
- `info.php`: el proyecto .php de info: muestra toda la configuración de PHP.
- `health.php`: página mínima que solo responde "OK"; la usa la comprobación de salud.
- `www-data`: el usuario con el que trabaja Apache; le doy los ficheros para que pueda leerlos.

### Puerto

**En sencillo:** Indica por qué "puerta" atiende la web dentro del contenedor, la 80, que es la normal de las páginas web. Es solo un aviso: para entrar desde fuera hay que abrir esa puerta al arrancar el contenedor.

**Qué ficheros y piezas intervienen:**
- `80`: el puerto de HTTP en el que escucha Apache.
- `-p 8080:80`: lo que lo abre de verdad al arrancar el contenedor: el puerto 8080 del equipo lleva al 80 del contenedor (ejercicio 9).

### Comprobación de salud

**En sencillo:** Es como tomarle el pulso al contenedor. Cada 30 segundos Docker pregunta a la web si está bien; si no contesta tres veces seguidas, lo marca como enfermo.

**Qué ficheros y piezas intervienen:**
- `health.php`: la página que se consulta; si responde "OK", todo va bien.
- Cada 30 s, 3 s de espera y 3 intentos: cada cuánto se comprueba, cuánto se espera la respuesta y cuántos fallos seguidos hacen falta para darlo por caído.
- `healthy` / `unhealthy`: el estado que aparece en `docker ps`: sano o enfermo.

### Arranque

**En sencillo:** Es lo que se ejecuta al encender el contenedor: arrancar Apache. Mientras Apache esté funcionando, el contenedor sigue encendido.

**Qué ficheros y piezas intervienen:**
- `apachectl`: el programa que arranca Apache.
- `-D FOREGROUND`: lo deja en primer plano; si Apache se fuera a segundo plano, Docker pensaría que ha terminado y pararía el contenedor.

### El fichero `.dockerignore`

Cuando se ejecuta `docker build`, Docker envía la carpeta del proyecto al motor de construcción (el *contexto*). `.dockerignore` dice qué ficheros **no** enviar: los `.md`, los `.ps1` y el `docker-compose.yml`, que no pintan nada dentro de la imagen. Así la construcción es más rápida y la imagen no lleva ficheros innecesarios.

## 4. La aplicación PHP (`src/`)

Todo lo que hay en `src/` se copia a `/var/www/html/`, la carpeta que sirve Apache.

| Fichero | Función |
|---|---|
| `index.php` | La página principal. Primero recoge todos los datos con PHP y después los muestra con HTML, CSS y JavaScript. |
| `lib.php` | La "caja de herramientas": conectar con MariaDB (y crear la tabla `visitas` si no existe), guardar y leer visitas, y leer CPU, memoria y tiempo encendido desde `/proc`. |
| `api.php` | Devuelve los datos en JSON. La página lo llama cada 3 segundos para actualizarse sin recargar, y también recibe el botón "Registrar visita". |
| `health.php` | Solo responde `OK` con el código 200. Lo usa el `HEALTHCHECK`: si deja de responder, Docker marca el contenedor como `unhealthy`. |
| `info.php` | Ejecuta `phpinfo()`, la página estándar con toda la configuración de PHP. |
| `img/qr-github.svg` | El código QR del pie de página (ver el apartado 9). |

### La parte PHP de `index.php`, explicada

### Preparación

**En sencillo:** Antes de nada, apunta la hora a la que empieza a hacer la página (para saber luego cuánto ha tardado) y carga un fichero con funciones que se usan en varios sitios.

**Qué ficheros y piezas intervienen:**
- `$t0`: guarda el momento en que empieza a generarse la página.
- `lib.php`: el fichero con las funciones comunes: conectarse a la base de datos, guardar y leer visitas y leer la CPU y la memoria.
- `h()`: limpia cada dato antes de ponerlo en la página, para que ningún texto la estropee.

### L - Linux

**En sencillo:** Mira qué sistema hay dentro del contenedor: qué Debian es, qué núcleo usa, de qué tipo es el procesador y cuánta memoria tiene la máquina.

**Qué ficheros y piezas intervienen:**
- `/etc/debian_version`: fichero con la versión exacta de Debian (por ejemplo 13.2).
- `/etc/os-release`: fichero con el nombre completo del sistema (Debian GNU/Linux 13).
- `/proc/meminfo`: fichero con la memoria del equipo; saco el total y lo paso a GB.
- `php_uname`: da el núcleo (kernel) y el tipo de procesador. El núcleo es el del equipo, porque los contenedores lo comparten.

### A - Apache

**En sencillo:** Pregunta a Apache qué versión es y qué piezas (módulos) tiene activadas, y se queda con las más importantes para enseñarlas.

**Qué ficheros y piezas intervienen:**
- `SERVER_SOFTWARE`: el dato donde Apache dice qué versión es.
- `apache_get_modules()`: la lista de módulos que tiene Apache cargados.
- `$interesan`: los módulos que quiero enseñar en la página (mod_php, mod_rewrite, mod_headers...).

### P - PHP

**En sencillo:** Mira qué versión de PHP hay, comprueba que funciona dentro de Apache y qué extensiones (añadidos) tiene instaladas.

**Qué ficheros y piezas intervienen:**
- `PHP_VERSION`: la versión de PHP.
- `PHP_SAPI`: cómo funciona PHP; si pone `apache2handler`, está dentro de Apache gracias a `libapache2-mod-php`.
- `$lista`: las extensiones que instalé en el Dockerfile; la página comprueba cuáles están cargadas.
- `memory_limit`: la memoria máxima que puede usar PHP en cada visita.

### M - MariaDB

**En sencillo:** Si el contenedor sabe dónde está la base de datos, guarda la visita actual y después lee cuántas visitas hay y cuáles fueron las últimas. Según cómo haya ido, prepara el mensaje: conectada, error o sin base de datos.

**Qué ficheros y piezas intervienen:**
- `DB_HOST`: la dirección de la base de datos; solo existe si el contenedor se arranca con Docker Compose junto a MariaDB (ejercicio 10).
- `registrar_visita()`: guarda la visita (fecha y navegador) en la tabla `visitas`.
- `datos_db()`: lee de la base de datos la versión de MariaDB, el total de visitas, las de hoy y las últimas.
- `ok` / `err` / `off`: el resultado: conectada, error al conectar o sin base de datos. Con él se elige el mensaje que se muestra.

### Métricas en directo

**En sencillo:** Toma una "foto" del momento: cuánto trabaja el procesador, cuánta memoria se usa y cuánto tiempo lleva encendido el contenedor. Luego la página la va renovando sola cada 3 segundos.

**Qué ficheros y piezas intervienen:**
- `metricas()`: la función de `lib.php` que reúne todos estos datos.
- `/proc/loadavg`: la carga del procesador.
- `/proc/meminfo`: la memoria total y la libre.
- `/proc/uptime` y `/proc/1/stat`: cuánto lleva encendido el equipo y cuándo arrancó Apache, para calcular cuánto lleva encendido el contenedor.
- `api.php`: devuelve estos datos a la página cada 3 segundos para que se actualice sin recargar.

### Petición

**En sencillo:** Anota cómo ha llegado el visitante (con qué método y si por conexión segura o no), qué versión de la imagen es y prepara un cronómetro para mostrar cuánto ha tardado en hacerse la página.

**Qué ficheros y piezas intervienen:**
- `REQUEST_METHOD`: cómo se ha pedido la página: `GET` al abrirla o `POST` al pulsar un botón.
- `SERVER_PROTOCOL`: la versión de HTTP que usa el navegador.
- `X-Forwarded-Proto`: aviso que pone un proxy (como NPM) cuando el visitante ha entrado por HTTPS.
- `APP_VERSION`: la versión de la imagen que puso el Dockerfile.
- `$ms`: el cronómetro: el tiempo que ha tardado la página en hacerse.

### Capas de la imagen

**En sencillo:** Es la lista que se dibuja al final de la página con las instrucciones del Dockerfile, cada una con su color, para que la web explique cómo está hecha la propia imagen.

**Qué ficheros y piezas intervienen:**
- `$capas`: la lista de instrucciones; cada una lleva su nombre de color, la instrucción y una frase corta.
- Los colores: son los mismos que los de la leyenda del Dockerfile de este documento.

### Cómo se conecta PHP con MariaDB

`lib.php` lee cuatro variables de entorno que pone Docker Compose: `DB_HOST`, `DB_NAME`, `DB_USER` y `DB_PASS`. Con ellas abre una conexión **PDO** (la forma estándar y segura de hablar con bases de datos en PHP). Las inserciones se hacen con **consultas preparadas**, que separan el texto de la consulta de los datos y evitan la inyección SQL. Si `DB_HOST` no existe (por ejemplo, al probar la imagen sola con `docker run`), la página simplemente muestra "Base de datos sin conectar" y sigue funcionando.

## 5. Construir la imagen y probarla

Desde la carpeta del proyecto (en Windows con PowerShell; en Linux es igual cambiando `$HUB=` por `HUB=`):

```powershell
$HUB = "alex157879"     # tu usuario de Docker Hub, SIEMPRE en minúsculas
docker build --build-arg VERSION=1.0 -t "${HUB}/p12-lamp:1.0" -t "${HUB}/p12-lamp:latest" .
```

- `--build-arg VERSION=1.0` rellena el `ARG VERSION` del Dockerfile.
- `-t` pone una **etiqueta**; aquí dos: la versión concreta y `latest`. Son la misma imagen con dos nombres.
- El punto final (`.`) es el contexto: la carpeta actual.

Comprobar que existe y arrancar un contenedor de prueba:

```powershell
docker images "${HUB}/p12-lamp"
docker run -d --name p12-lamp-test -p 8080:80 "${HUB}/p12-lamp:1.0"
docker ps --filter name=p12-lamp-test       # a los 30 s pasa a (healthy)
```

`-p 8080:80` **publica** el puerto: lo que llegue al 8080 del equipo va al 80 del contenedor. Ya se puede abrir `http://localhost:8080`. Para ver las versiones de dentro:

```powershell
docker exec p12-lamp-test sh -c "cat /etc/debian_version; apache2 -v; php -v"
docker rm -f p12-lamp-test      # al terminar, borrar el contenedor de prueba
```

> **EXPOSE frente a `-p`:** `EXPOSE 80` en el Dockerfile solo *documenta* el puerto; no abre nada. Lo que de verdad lo abre es `-p` (o `ports:` en Compose). En `docker ps` un puerto solo expuesto sale como `80/tcp`, y uno publicado como `0.0.0.0:8080->80/tcp`. `PORT`, en cambio, no es una instrucción de Docker: es una variable de entorno que usan algunas aplicaciones para saber en qué puerto escuchar.

## 6. Publicarla en Docker Hub

```powershell
docker login                                  # pide un código de un solo uso en el navegador
docker push "${HUB}/p12-lamp:1.0"
docker push "${HUB}/p12-lamp:latest"        # instantáneo: las capas ya están subidas
```

La imagen queda en `https://hub.docker.com/r/<usuario>/p12-lamp`. A partir de aquí cualquier servidor puede descargarla con `docker pull`.

## 7. Desplegarla en el VPS con Docker Compose

`docker run` es la primera forma de desplegar; la segunda es **Docker Compose**, que describe en un fichero YAML todos los contenedores, redes y volúmenes, y los crea de una vez.

### 7.1. El `docker-compose.yml`

```yaml
# Ejercicio 10 - LAMP completo en lamp.tungtungsaur.es
# web: mi imagen (Debian + Apache + PHP) publicada a través de Nginx Proxy Manager
# db:  MariaDB en una red interna, sin salida a Internet y sin contacto con el proxy
services:
  web:
    image: alex157879/p12-lamp:1.1
    restart: unless-stopped
    environment:
      DB_HOST: db
      DB_NAME: p12
      DB_USER: p12
      DB_PASS: ${DB_PASS}
    depends_on:
      db:
        condition: service_healthy
    networks:
      proxy:
        aliases:
          - p12-lamp        # nombre por el que lo encuentra NPM
      backend:

  db:
    image: mariadb:11
    restart: unless-stopped
    environment:
      MARIADB_DATABASE: p12
      MARIADB_USER: p12
      MARIADB_PASSWORD: ${DB_PASS}
      MARIADB_ROOT_PASSWORD: ${DB_ROOT_PASS}
    volumes:
      - db-data:/var/lib/mysql
    healthcheck:
      test: ["CMD", "healthcheck.sh", "--connect", "--innodb_initialized"]
      interval: 10s
      timeout: 5s
      retries: 10
    networks:
      - backend

volumes:
  db-data:

networks:
  proxy:
    external: true
  backend:
    internal: true
```

| Elemento | Explicación |
|---|---|
| `web` | Mi imagen desde Docker Hub. Va en dos redes: `proxy` (para que el proxy inverso la encuentre con el alias `p12-lamp`) y `backend` (para hablar con la base de datos). |
| `environment` del web | Los datos de conexión. `DB_HOST: db` funciona porque en una red de Docker cada servicio se encuentra **por su nombre**. |
| `depends_on: service_healthy` | `web` no arranca hasta que MariaDB está lista de verdad, no solo encendida. |
| `db` | La imagen oficial `mariadb:11`, solo en la red `backend`. Al arrancar por primera vez crea la base de datos `p12` y el usuario `p12`. |
| `volumes: db-data` | Los datos de MariaDB se guardan en un volumen: no se pierden aunque se borre o se actualice el contenedor. |
| `healthcheck` de `db` | Comprueba que el motor InnoDB está inicializado. |
| `backend: internal: true` | Red **interna**: sus contenedores no tienen salida a Internet y no se puede llegar a ellos desde fuera. La base de datos queda aislada. |
| `proxy: external: true` | Red ya creada antes (`docker network create proxy`) y compartida con el proxy inverso. |
| Sin `ports:` | No se publica ningún puerto en el VPS: solo se entra a través del proxy inverso. |

### 7.2. Las contraseñas: el fichero `.env`

Las contraseñas **no** van en el compose: Compose las lee de un fichero `.env` en la misma carpeta. En el repositorio solo está `.env.example`; el `.env` real nunca se sube (está en `.gitignore`). Para crearlo con contraseñas aleatorias:

```bash
mkdir -p ~/stacks/p12-lamp && cd ~/stacks/p12-lamp
# copiar aquí docker-compose.yml
printf 'DB_PASS=%s\nDB_ROOT_PASS=%s\n' "$(openssl rand -hex 16)" "$(openssl rand -hex 16)" > .env
chmod 600 .env                # solo root puede leerlo
```

### 7.3. Arrancar

```bash
docker compose config --quiet && echo "compose OK"   # valida el fichero
docker compose up -d                                  # descarga, crea redes y volumen, y arranca
docker compose ps
```

Compose espera a que `db` esté `healthy` y entonces arranca `web`. Los puertos salen como `80/tcp` y `3306/tcp`, sin flecha: no hay ninguno publicado.

### 7.4. Ver la IP, la red y el nombre de cada contenedor

```bash
for c in $(docker compose ps -q); do
  docker inspect -f 'Contenedor: {{.Name}} | Servicio: {{index .Config.Labels "com.docker.compose.service"}}{{range $red, $n := .NetworkSettings.Networks}} | Red: {{$red}} -> {{$n.IPAddress}}{{end}}' $c
done
docker network inspect p12-lamp_backend -f 'interna: {{.Internal}} | subred: {{range .IPAM.Config}}{{.Subnet}}{{end}}'
```

- El **contenedor** se llama `proyecto-servicio-número` (por ejemplo `p12-lamp-web-1`).
- El **servicio** es el nombre del compose (`web`, `db`) y es también su nombre en el DNS interno.
- `web` tiene **dos IP** porque está en dos redes.

## 8. Publicarla con dominio y HTTPS

1. **DNS:** en el proveedor del dominio, un registro **A** `lamp` hacia la IP pública del VPS. Se comprueba con `nslookup lamp.tungtungsaur.es 8.8.8.8`.
2. **Nginx Proxy Manager → Add Proxy Host:**
   - Domain Names: `lamp.tungtungsaur.es`
   - Scheme `http`, Forward Hostname `p12-lamp`, Port `80` (el alias de la red `proxy`).
   - Block Common Exploits activado.
   - SSL: *Request a new Certificate*, Force SSL y HTTP/2.
3. Abrir `https://lamp.tungtungsaur.es`: la base de datos sale **Conectada** y las visitas se van guardando.

## 9. El código QR de GitHub

El pie de la página tiene un QR que lleva a mi perfil de GitHub. Lo genera el script `qr/generar_qr.py`:

```bash
pip install "qrcode[pil]"
python3 qr/generar_qr.py                         # usa https://github.com/Ale705-ux
python3 qr/generar_qr.py https://otra-url.com   # o cualquier otra dirección
```

Qué hace el script:

1. Crea el QR con la librería `qrcode` y **corrección de errores Q**: se puede leer aunque esté dañado o tapado hasta un 25 %.
2. Saca la matriz de módulos (cuadraditos negros y blancos) y escribe un **SVG** con un único trazo: es vectorial, ocupa muy poco y se ve nítido a cualquier tamaño. Es el que usa la página (`src/img/qr-github.svg`).
3. Guarda también un **PNG** con los mismos colores, para documentos o para imprimir.

Los colores son módulos oscuros sobre fondo blanco, porque es lo que mejor leen las cámaras de los móviles; por eso el QR va sobre una tarjeta blanca aunque la web sea oscura. En `index.php` el QR es además un enlace, para quien entra desde el ordenador.

## 10. Actualizar a una versión nueva sin cortar nada

Como la web va **dentro de la imagen**, cambiar `index.php` en el servidor no sirve: hay que construir una imagen nueva. Así se pasó de la 1.0 a la 1.1 (la del QR):

```bash
docker build --build-arg VERSION=1.1 -t alex157879/p12-lamp:1.1 -t alex157879/p12-lamp:latest .
docker push alex157879/p12-lamp:1.1 && docker push alex157879/p12-lamp:latest
cd ~/stacks/p12-lamp
sed -i 's/p12-lamp:1.0/p12-lamp:1.1/' docker-compose.yml
docker compose up -d --no-deps web       # recrea SOLO el contenedor web
```

`--no-deps web` recrea únicamente el servicio `web`: MariaDB sigue funcionando y no se pierde ninguna visita, y el resto de stacks del servidor ni se enteran.

## 11. ⚠️ Avisos: errores que me encontré

Esta sección reúne, aparte del manual, los errores que me encontré durante el despliegue. Cada aviso dice qué se ve, por qué pasa y cómo se soluciona, para reconocerlo rápido si vuelve a salir.

> [!WARNING]
> **WSL no se instala: no resuelve nombres**
>
> **Por qué pasa:** La VM tenía una IP fija de otra red y una puerta de enlace inválida
>
> **Solución:** Volver a DHCP en el adaptador (red NAT de VMware)

> [!WARNING]
> **Docker Desktop: *Virtual Machine Platform is not enabled***
>
> **Por qué pasa:** Características de Windows pendientes de reinicio
>
> **Solución:** Reiniciar tras `wsl --install --no-distribution`

> [!WARNING]
> **Docker Desktop: *Nested virtualization is not available***
>
> **Por qué pasa:** Windows va dentro de VMware y WSL 2 es otra VM dentro
>
> **Solución:** En VMware, con la VM apagada: Procesadores → *Virtualizar Intel VT-x/EPT o AMD-V/RVI*

> [!WARNING]
> **La página cuenta visitas que no son mías**
>
> **Por qué pasa:** El portal de proyectos comprobaba la web principal cada 20 s, y cada carga de `index.php` suma una visita
>
> **Solución:** El portal consulta ahora `health.php`, que no registra nada

> [!WARNING]
> **Visitas "Otro" sin haber entrado nadie**
>
> **Por qué pasa:** Bots que encuentran el dominio en los registros públicos de certificados
>
> **Solución:** Normal en cualquier web pública

---

Autor: **Alejandro Padilla Acedo** · 2º ASIR · IES Politécnico Jesús Marín · 2026/2027
