# Despliegue a producción beta

El workflow `.github/workflows/deploy.yml` se dispara al pushear un tag `vX.Y.Z` y corre en el runner self-hosted del contenedor 119, bajo el environment `produccion-beta`, que exige aprobación manual (ver [`rulesets.md`](rulesets.md)). Solo corre un despliegue a la vez (`concurrency`).

## Secuencia

1. Aprobación del dueño en el environment.
2. Checkout del tag, sin persistir credenciales.
3. Copia de `~/agrocom-api.env` a `.env`. El job se detiene si falta alguna de `DB_CONNECTION` (`mariadb`), `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` o `DB_PASSWORD`.
4. Construcción de las imágenes `app`, `cliente` y `respaldo`.
5. **Conexión**: el servicio `cliente` (cliente `mariadb`, perfil `herramientas`) consulta `VERSION()` y `CURRENT_USER()` con el usuario de la app. Si no llega a la base, el job se detiene sin tocar nada.
6. **Respaldo**: el servicio `respaldo` corre `mariadb-dump --single-transaction --routines --triggers` por la red hacia `~/agrocom-backups/pre-<tag>-<fecha>.sql`, fuera del checkout, con permisos `600` en un directorio `700`. La clave entra al contenedor por `MYSQL_PWD` desde el `.env`: no aparece en la línea de comandos ni en el log. Se verifica que el archivo no esté vacío y que termine en `-- Dump completed`. Si falla, el job se detiene antes de migrar. Se conservan los 14 respaldos más recientes y ninguno de más de 30 días (`respaldos.retencion_dias`; ver «Respaldos y cuentas eliminadas»).
7. Se detiene `app`.
8. `php artisan migrate --force` en un contenedor de un solo uso, seguido de una verificación de que no quedan migraciones pendientes. MariaDB no envuelve el DDL en transacciones: una migración que falla a mitad deja aplicado lo anterior, por eso la app está detenida mientras se migra y el respaldo del paso 6 es la vuelta atrás. Si la migración falla, la app queda detenida hasta decidir el rollback.
9. Se levanta `app` y se espera el endpoint `/up`.

Nunca se usa `docker compose down -v`: el volumen `agrocom-storage-prod` guarda los archivos subidos.

## Base de datos

La base es la MariaDB 10.11 del contenedor Proxmox dedicado (ADR 0055), compartida con otros sistemas; no está en `docker-compose.prod.yml`. La app llega a ella por la red privada con las variables del `.env` (plantilla en [`produccion-variables.ejemplo`](produccion-variables.ejemplo)). Checklist, una sola vez, en el servidor de la base y como administrador:

- **Base propia** con el charset y la collation del servidor:

  ```sql
  CREATE DATABASE agrocom CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
  ```

- **Usuario dedicado**, solo desde la IP del contenedor 119, con permisos solo sobre su base (nunca root ni `%`):

  ```sql
  CREATE USER 'agrocom'@'<IP_DEL_CT_119>' IDENTIFIED BY '<CLAVE_GENERADA>';
  GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES,
        CREATE VIEW, SHOW VIEW, TRIGGER, LOCK TABLES, CREATE TEMPORARY TABLES
     ON agrocom.* TO 'agrocom'@'<IP_DEL_CT_119>';
  ```

  `CREATE VIEW`/`SHOW VIEW` los piden las vistas de métricas y `TRIGGER` los triggers de integridad; `SHOW VIEW`, `TRIGGER` y `LOCK TABLES` también los usa `mariadb-dump`. La clave se genera en el servidor (`openssl rand -hex 24`) y se escribe solo en `~/agrocom-api.env` del contenedor 119.
- **Binlog**: si el servidor tiene el binlog activo, crear triggers sin `SUPER` exige `log_bin_trust_function_creators = 1` en su configuración.
- **Red**: `bind-address` en la IP privada del servidor de base (no `0.0.0.0` ni una pública), y el firewall del contenedor de la base solo deja entrar al 3306 desde las IP de los sistemas que lo usan, entre ellas la del contenedor 119.
- **Servidor**: `character_set_server = utf8mb4`, `collation_server = utf8mb4_general_ci`, `lower_case_table_names = 0`, motor InnoDB y `innodb_default_row_format = dynamic`. Desarrollo y CI levantan la misma versión con la misma configuración (`docker/mariadb/`).
- **TLS**: el tráfico va por la red privada de Proxmox. Para cifrarlo, el servidor publica un certificado, el usuario se crea con `REQUIRE SSL`, `MYSQL_ATTR_SSL_CA` apunta a la CA en el `.env` y los servicios `cliente` y `respaldo` agregan `--ssl`.
- **Comprobación** desde el contenedor 119:

  ```bash
  docker compose -f docker-compose.prod.yml --profile herramientas run --rm -T cliente -e "SELECT VERSION(), CURRENT_USER()"
  ```

## Rollback

1. **Código**: volver al tag anterior, ya sea re-ejecutando el workflow sobre ese tag o con `git checkout <tag-anterior>` y `docker compose -f docker-compose.prod.yml up -d --build app` en el runner.
2. **Datos**, solo si la migración dejó el esquema o los datos incompatibles con el tag anterior. Se detiene la app y se carga el respaldo con el cliente `mariadb`:

   ```bash
   docker compose -f docker-compose.prod.yml stop app
   docker compose -f docker-compose.prod.yml --profile herramientas run --rm -T cliente \
     < ~/agrocom-backups/<archivo>.sql
   ```

   El volcado borra y recrea cada tabla, vista y trigger que contiene, pero no borra las tablas que una migración posterior haya creado. Si la migración fallida creó tablas, el administrador de la base vacía la base (`DROP DATABASE agrocom; CREATE DATABASE agrocom CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;`) antes de cargar el respaldo. Restaurar el respaldo descarta lo escrito en la base después de ese momento.
3. Levantar `app` y confirmar `/up` y una consulta autenticada de `GET /api/auth/sesion`.

## Prueba periódica

Restaurar un respaldo en una base descartable una vez por mes y comprobar que `migrate:status` y una consulta de conteo coinciden con producción.

## Respaldos y cuentas eliminadas

Un respaldo contiene los datos de las cuentas que existían cuando se hizo, también los de una cuenta que la persona eliminó después. Para que la eliminación sea real (ADR 0047):

- **Rotación.** Ningún respaldo de la base ni de los archivos privados vive más de **30 días** (`respaldos.retencion_dias`); la política de privacidad dice esa cifra. El respaldo previo al despliegue se borra con el mismo plazo aunque no se llegue a 14.
- **Registro de eliminaciones fuera de la base.** Cada día que `EjecutarEliminacionesDeCuenta` ejecuta una eliminación, agrega una línea (id de cuenta y fecha, sin datos personales) a un archivo del servidor que no forma parte del respaldo ni se restaura con él (`~/agrocom-backups/eliminaciones-ejecutadas.log`, permisos `600`).
- **Restaurar reaplica las eliminaciones.** Después de cargar el respaldo, y antes de abrir el servicio, se corre `bin/reaplicar-eliminaciones`, que vuelve a ejecutar la anonimización de cada cuenta del registro que reaparezca con datos. Sin ese paso, una restauración revive a una cuenta eliminada.
- **Archivos.** El almacenamiento de objetos de las evidencias no conserva versiones de lo borrado más allá de los 30 días (sin versionado, o con una regla de ciclo de vida que elimine las versiones antiguas).
- **Prueba periódica.** La restauración mensual de esta página comprueba también que una cuenta eliminada después del respaldo queda anonimizada tras `bin/reaplicar-eliminaciones`.

## Cuentas demo para la revisión de las tiendas

Las tiendas piden credenciales de una cuenta ya aprobada de cada app (`docs/politicas/tiendas-y-privacidad.md` §1.10). Se crean una vez, en el contenedor 119 y contra producción:

```bash
docker compose -f docker-compose.prod.yml exec app php artisan agroya:cuentas-demo \
  --telefono-cliente=<TELEFONO_CLIENTE> --telefono-operador=<TELEFONO_OPERADOR> \
  --correo-cliente=<CORREO_CLIENTE> --correo-operador=<CORREO_OPERADOR>
```

- Crea una cuenta de cliente (persona) y una de proveedor independiente (app operador), con los mismos casos de uso que el alta del panel, y las aprueba con la verificación marcada como «verificada por la oficina»: archivos marcador en lugar de selfie y documento (ADR 0046, punto 19) y ese motivo en el historial de aprobación. El proveedor queda disponible, con un dron aprobado (fotos marcador) y su equipo; el cliente, con un terreno en Santa Cruz (Warnes) y una solicitud abierta para que el operador tenga qué ofertar. El autor de todo es el primer administrador activo del panel (`--admin=<usuario>` elige otro); sin administrador, el comando no crea nada.
- Las cuentas son visibles como cualquier otra: entran a los avisos y a las métricas.
- El usuario es `demo.cliente.<teléfono>` y `demo.operador.<teléfono>`; el login acepta también el teléfono. Las contraseñas se generan al azar y se muestran **una sola vez** en la tabla final: no quedan en logs, bitácora ni archivos.
- Si falta un dato, lo pregunta; con `--no-interaction` falla y nombra lo que falta. Todo corre en una transacción: si algo falla, no queda nada.
- Correrlo otra vez no duplica nada (las cuentas se reconocen por teléfono y tipo, y no se crea otra solicitud si ya hay una abierta). `--restablecer-clave` genera contraseñas nuevas para las cuentas existentes y cierra sus sesiones; nunca toca una cuenta cuyo usuario no empiece con `demo.`.

**Al terminar la revisión de las tiendas**, rota las contraseñas con `--restablecer-clave` o da de baja las dos cuentas desde el panel. Una cuenta demo con contraseña conocida y aprobada es una puerta abierta al mercado real.
