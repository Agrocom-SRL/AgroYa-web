# Imagen de MariaDB para desarrollo local, CI y las herramientas de producción (ADR 0055).
# ÚNICO lugar con la versión: es la del servidor de producción (MariaDB 10.11.13 en Ubuntu 24.04).
# Producción NO corre esta imagen como base: la base es la MariaDB del contenedor Proxmox dedicado;
# en producción esta imagen solo aporta el cliente `mariadb` / `mariadb-dump` (servicios `cliente`
# y `respaldo` de docker-compose.prod.yml).
FROM mariadb:10.11.13

# Misma configuración de servidor que producción: utf8mb4 / utf8mb4_general_ci, nombres sensibles a mayúsculas.
COPY agrocom.cnf /etc/mysql/conf.d/agrocom.cnf
