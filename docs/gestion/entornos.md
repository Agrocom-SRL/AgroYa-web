# Entornos y gestión de configuración

**Agrocom SRL · Documento oficial vigente**

## Entornos

| Entorno | Dónde vive | Propósito |
|---|---|---|
| **local** | Máquina del desarrollador | Desarrollo día a día, `.env` propio con credenciales de prueba |
| **CI** | GitHub Actions (`.github/workflows/ci.yml`) | Tests y análisis estático en SQLite en memoria, y el esquema contra una MariaDB efímera (job `esquema-mariadb`); sin secretos reales |
| **producción beta** | Contenedor LXC 119 en Proxmox (`docs/decisiones/0017-despliegue-proxmox-lxc-self-hosted-runner.md`) | Primer ambiente productivo; acceso por IP pública + puerto expuesto, sin dominio ni HTTPS todavía. Sin runner propio: el contenedor consulta cada 5 minutos el último release publicado y despliega solo lo firmado; el tag `v*.*.*` crea el release en borrador y publicarlo es la aprobación (ADR 0056, `docs/seguridad/despliegue.md`) |

## Regla única

**Ningún `.env` real se versiona.** `.env.example` (raíz del repo) es la plantilla — variables agrupadas por bloque, sin valores. Cada entorno tiene su propio `.env` fuera del repo:

- **local**: copia de `.env.example` con credenciales de desarrollo, en el filesystem del desarrollador.
- **producción beta**: `.env` vive en el servidor (contenedor 119, fuera del repo), en `~/agrocom-api.env` del usuario del despliegue, gestionado manualmente; `deploy/servidor/desplegar` lo copia a cada versión — nunca se transmite por PR ni se imprime en logs de CI.
- **CI**: no usa `.env` — las variables necesarias para correr Pest se pasan como `env:` inline del job (ver `.github/workflows/ci.yml`), con SQLite en memoria para Pest; el job `esquema-mariadb` levanta una MariaDB efímera desde `docker/mariadb` que se destruye al terminar.

## Qué cambia entre entornos

- `APP_ENV` / `APP_DEBUG`: `local`/`true` en desarrollo, `false` en producción beta (no hay staging hoy — ver "Nota" abajo).
- `DB_*`: MariaDB 10.11 en todos los entornos (ADR 0055), cada uno con su propia base. Local y CI levantan la imagen de `docker/mariadb` (única fuente de la versión y de la configuración del servidor); producción beta usa la MariaDB del contenedor Proxmox dedicado, por la red privada, con un usuario dedicado (`docs/seguridad/despliegue.md`, «Base de datos»).
- `FILESYSTEM_DISK` (R2): buckets separados por entorno (`agrocom-evidencias-local`, `agrocom-evidencias-beta`), para evitar que pruebas locales mezclen evidencias reales.
- `SENTRY_LARAVEL_DSN`: proyecto Sentry específico para beta, si existe monitoreo; vacío en local.
- `APP_URL` / `SANCTUM_STATEFUL_DOMAINS`: IP pública del contenedor 119 + puerto en producción beta (ej. `http://<IP>:80`), `localhost:8000` en desarrollo.

**Antes de publicar en las tiendas** hace falta dominio y HTTPS: `APP_URL` pasa a una dirección `https://` y las páginas públicas `/terminos`, `/privacidad` y `/eliminar-cuenta` deben abrirse sin sesión (lista de verificación en `docs/politicas/tiendas-y-privacidad.md`; ADR 0017, revisión del 27/11/2026).

**Nota:** Hoy existe un único ambiente productivo (contenedor 119 en Proxmox, "producción beta"). Un ambiente de staging separado es una decisión futura — ver ADR 0017, sección "Decisión" §3.

## Secretos

Ninguna credencial (DB, R2, Sentry) se pega en un PR, un commit, o un comentario. Los secretos de CI (si el workflow de Laravel llegara a necesitar alguno real, hoy no lo necesita) van en **GitHub Actions secrets** del repositorio, nunca en el YAML del workflow.
