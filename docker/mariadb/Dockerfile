# Imagen de MariaDB para desarrollo local, CI y las herramientas de producción (ADR 0055).
# Lugar de referencia de la versión: es la del servidor de producción (MariaDB 10.11.13 en Ubuntu 24.04).
# Producción no construye esta imagen: los servicios `cliente` y `respaldo` de docker-compose.prod.yml
# usan la misma imagen oficial por digest, y el job `coherencia-adr` de la CI falla si la etiqueta o el
# digest de allá no coinciden con los de esta línea (.github/afirmaciones-adr.tsv).
FROM mariadb:10.11.13@sha256:24bb6e3d8e46f4581ddcc2b2c22fd78c99c77ac4e3fb7c9aba3a5c4c4d934ca2

# Misma configuración de servidor que producción: utf8mb4 / utf8mb4_general_ci, nombres sensibles a mayúsculas.
COPY agrocom.cnf /etc/mysql/conf.d/agrocom.cnf
