# p12-lamp · Imagen LAMP propia en Docker

> **Dominios actualizados (noviembre de 2026).** Este despliegue se hizo con los dominios de la práctica, que son los que aparecen en los ficheros y en el manual. Ahora está publicado en el dominio de mi empresa, **ereborsystems.com** (Erebor Systems):
>
> - `lamp.tungtungsaur.es` → https://lamp.ereborsystems.com


Imagen Docker **LAMP** hecha desde cero: **L**inux (Debian 13), **A**pache 2.4 y **P**HP 8.4 en la misma imagen. La base de datos, la **M** (MariaDB 11), va en su propio contenedor. Es el proyecto de los ejercicios 8, 9 y 10 de la Práctica 12 de 2º ASIR (*SRI & SAD, qué bonita unión*).

- **Web en funcionamiento:** https://lamp.ereborsystems.com
- **Imagen en Docker Hub:** https://hub.docker.com/r/alex157879/p12-lamp (etiquetas `1.0`, `1.1` y `latest`)
- **Manual de despliegue paso a paso:** [MANUAL.md](MANUAL.md)

## Qué hace la página

La página muestra en directo el estado de toda la pila:
- las versiones de Debian, Apache, PHP y MariaDB;
- la carga de CPU, la memoria y el tiempo encendido;
- las visitas guardadas en la base de datos, con gráfica por navegador;
- cómo viaja una petición y cómo está construida la imagen.

Al final hay un código QR que lleva a este perfil de GitHub.

## Estructura del repositorio

```
p12-lamp/
├── Dockerfile            Receta de la imagen (Debian + Apache + PHP)
├── .dockerignore         Ficheros que no entran en la imagen
├── docker-compose.yml    Despliegue completo: web + MariaDB (ejercicio 10)
├── .env.example          Plantilla de las contraseñas de la base de datos
├── src/                  La aplicación web (se copia dentro de la imagen)
│   ├── index.php         Página principal
│   ├── lib.php           Funciones comunes (base de datos y métricas)
│   ├── api.php           Datos en JSON para actualizar la página en directo
│   ├── health.php        Comprobación de salud para el HEALTHCHECK
│   ├── info.php          phpinfo()
│   └── img/              Código QR de GitHub (SVG y PNG)
├── qr/
│   └── generar_qr.py     Script de Python que genera el código QR
└── scripts/
    ├── ejercicio8.ps1    Construcción y subida a Docker Hub (Windows)
    └── ejercicio10.sh    Despliegue en el VPS con Compose (Linux)
```

## Puesta en marcha rápida

```bash
cp .env.example .env            # y pon contraseñas de verdad en .env
docker network create proxy     # solo si no existe (red compartida con el proxy inverso)
docker compose up -d
docker compose ps
```

Sin proxy inverso, para probar en local:

```bash
docker run -d --name p12-lamp-test -p 8080:80 alex157879/p12-lamp:latest
# http://localhost:8080
```

Autor: **Alejandro Padilla Acedo** · 2º ASIR · IES Politécnico Jesús Marín · 2026/2027
