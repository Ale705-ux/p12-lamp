#!/bin/bash
# Ejercicio 10 - LAMP completo (alex157879/p12-lamp + MariaDB) en moria, publicado en https://lamp.tungtungsaur.es
# DNS (Nominalia, tungtungsaur.es): registro A "lamp" -> IP del VPS
mkdir -p ~/stacks/p12-lamp && cd ~/stacks/p12-lamp
# (copiar aquí docker-compose.yml)
printf 'DB_PASS=%s\nDB_ROOT_PASS=%s\n' "$(openssl rand -hex 16)" "$(openssl rand -hex 16)" > .env && chmod 600 .env
docker compose config --quiet && echo "compose OK" && docker compose up -d
docker compose ps
for c in $(docker compose ps -q); do docker inspect -f 'Contenedor: {{.Name}} | Servicio: {{index .Config.Labels "com.docker.compose.service"}}{{range $red, $n := .NetworkSettings.Networks}} | Red: {{$red}} -> {{$n.IPAddress}}{{end}}' $c; done
docker network inspect p12-lamp_backend -f 'Red: {{.Name}} | interna: {{.Internal}} | subred: {{range .IPAM.Config}}{{.Subnet}}{{end}}'
# NPM: proxy host lamp.tungtungsaur.es -> http://p12-lamp:80 con Let's Encrypt, Force SSL y HTTP/2
