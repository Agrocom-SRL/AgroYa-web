# Imagen de MariaDB para desarrollo local, CI y las herramientas de producción (ADR 0055).
# Lugar de referencia de la versión: es la del servidor de producción (MariaDB 10.11.13 en Ubuntu 24.04).
# Producción no construye esta imagen: los servicios `cliente` y `respaldo` de docker-compose.prod.yml
# usan la misma imagen oficial por digest, y el job `coherencia-adr` de la CI falla si la etiqueta o el
# digest de allá no coinciden con los de esta línea (.github/afirmaciones-adr.tsv).
FROM mariadb:13.0.2@sha256:54f493ea0d60b621a5bff84e5b20100f8b86b6efa6b79158e04756c5194a5e4d

# Misma configuración de servidor que producción: utf8mb4 / utf8mb4_general_ci, nombres sensibles a mayúsculas.
COPY agrocom.cnf /etc/mysql/conf.d/agrocom.cnf
