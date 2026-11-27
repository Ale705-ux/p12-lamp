# Ejercicio 8 - Imagen LAMP propia (Debian + Apache + PHP) en una VM Windows 11 con Docker Desktop
# Requisitos de la VM (VMware): "Virtualizar Intel VT-x/EPT o AMD-V/RVI" activado y red NAT por DHCP
wsl --install --no-distribution
wsl --status
winget install -e --id Docker.DockerDesktop
docker --version; docker compose version

# Proyecto: Dockerfile, .dockerignore y src\ (index.php, lib.php, api.php, health.php, info.php)
cd $HOME\p12-lamp
$HUB = "alex157879"
docker build --build-arg VERSION=1.0 -t "${HUB}/p12-lamp:1.0" -t "${HUB}/p12-lamp:latest" .
docker images "${HUB}/p12-lamp"
docker run -d --name p12-lamp-test -p 8080:80 "${HUB}/p12-lamp:1.0"
docker ps --filter name=p12-lamp-test          # (healthy) tras unos 30 s
# Navegador: http://localhost:8080
docker exec p12-lamp-test sh -c "cat /etc/debian_version; apache2 -v; php -v"
docker login
docker push "${HUB}/p12-lamp:1.0"
docker push "${HUB}/p12-lamp:latest"
docker rm -f p12-lamp-test
# Repositorio: https://hub.docker.com/r/alex157879/p12-lamp
