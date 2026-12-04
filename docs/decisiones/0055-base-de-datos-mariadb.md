# ADR 0055 — Base de datos: MariaDB 10.11

**Fecha:** 2026-12-03 · **Estado:** aceptada · **Reemplaza:** [ADR 0001](0001-base-de-datos-postgresql.md) · **Decide:** el dueño.

## Contexto

Producción corre en Proxmox. La base vive en un contenedor dedicado con MariaDB, compartido con otros
sistemas del dueño, y no en Docker junto a la app. Mantener un PostgreSQL aparte solo para esta API
duplica respaldos, monitoreo y actualizaciones. Las razones del ADR 0001 se debilitaron: el protocolo de
sincronización con `ON CONFLICT` ya no existe (las apps son en línea) y la geometría de los lotes es un
punto, sin consultas espaciales. Beta tiene solo datos de prueba (invariante 15, ADR 0045 y 0046): no hay
nada que migrar de un motor a otro.

## Decisión

1. **Un solo motor en todos los entornos: MariaDB 10.11.13**, la versión del servidor de producción
   (`10.11.13-MariaDB-0ubuntu0.24.04.1`). Desarrollo, CI, la demo y los ejemplos del contrato usan la
   imagen oficial `mariadb:10.11.13`, declarada con su digest en `docker/mariadb/Dockerfile`, junto con
   la configuración de servidor (`docker/mariadb/agrocom.cnf`). Para cambiar de versión se cambia esa
   línea y la misma referencia en `docker-compose.prod.yml` y `deploy/servidor/`; el job
   `coherencia-adr` falla si no coinciden (ADR 0056). Las pruebas de Pest siguen en SQLite en memoria (`tests/bootstrap.php`); el job de CI
   `esquema-mariadb` migra, siembra, revierte y prueba las garantías contra la MariaDB real.
2. **Producción no corre la base en Docker.** `docker-compose.prod.yml` no tiene servicio de base: la
   app llega a la MariaDB por la red privada con `DB_HOST`/`DB_PORT` del `.env` del servidor. La imagen
   oficial de MariaDB aporta en producción solo el cliente (`cliente`) y el volcado (`respaldo`), con el
   usuario de la app y nunca root (docs/seguridad/despliegue.md).
3. **Charset y collation explícitos en la conexión** (`config/database.php`, conexión `mariadb`):
   `utf8mb4` y `utf8mb4_general_ci`, los mismos del servidor de producción, para que una tabla creada por
   migración y una columna comparada contra un literal no mezclen collations (error 1267). Local y CI
   arrancan el servidor con la misma configuración. `general_ci` no distingue mayúsculas ni acentos: la
   búsqueda de texto usa `LIKE` directo (reemplaza `unaccent` + `ILIKE`) y los índices únicos de texto
   tratan «Maíz» y «maiz» como el mismo valor, que es lo que el producto espera de catálogos y teléfonos.
   La alternativa `utf8mb4_unicode_520_ci` ordena mejor algunas letras, pero obligaría a fijar la
   collation en cada tabla para no chocar con el servidor; no compensa.
4. **`strict => true`** (`STRICT_TRANS_TABLES` y el resto del `sql_mode` que fija Laravel): un valor
   que no cabe o un `NOT NULL` vacío es un error, nunca un truncado silencioso. Motor InnoDB, formato de
   fila `dynamic` y `lower_case_table_names = 0` (los nombres de tabla distinguen mayúsculas; todas las
   tablas van en minúsculas). Zona horaria de la conexión `+00:00`, igual que la de la app (UTC).
5. **Fechas en `DATETIME`**, no `TIMESTAMP` (`datetimes()`, `softDeletesDatetime()`): sin el límite de
   2038 ni la conversión de zona horaria de `TIMESTAMP`.
6. **El esquema se consolida de nuevo** (como en el ADR 0024): una migración `create_<tabla>_table` por
   tabla con su estado final, numeradas `2026_01_01_0000NN` en orden de claves foráneas; la autoría, las
   vistas de métricas y los triggers en tres migraciones finales. La historia de PostgreSQL se retira:
   una base nueva de MariaDB no la necesita y beta se reconstruye.

## Cómo se conserva cada garantía de PostgreSQL

| PostgreSQL | MariaDB |
|---|---|
| Índice único parcial (`UNIQUE ... WHERE deleted_at IS NULL`, `WHERE estado = 'vigente'`) | Columna generada virtual e invisible `CASE WHEN <condición> THEN <columna> END` y un `UNIQUE` sobre ella, nombrado según `docs/base-de-datos/convencion.md`. Las filas fuera de la condición dan `NULL` y no chocan. Virtual, no almacenada: MariaDB rechaza una columna almacenada sobre una clave foránea con `ON DELETE SET NULL`. |
| Índice único sobre `lower(columna)` | La columna generada usa `LOWER(columna)` (la collation ya compara sin mayúsculas; `LOWER` mantiene a SQLite igual). |
| Índice parcial no único | Índice completo sobre las mismas columnas. |
| `CHECK` | `CHECK` nombrado `<tabla>_<columnas>_check` (MariaDB los aplica desde 10.2). `= ANY (ARRAY[...])` pasa a `IN (...)`; `~` a `REGEXP '(?-i)...'`, que distingue mayúsculas pese a la collation. |
| `jsonb` | `json` (en MariaDB, `LONGTEXT` con `CHECK (JSON_VALID(...))`). |
| `unaccent` + `ILIKE` | `LIKE` con `utf8mb4_general_ci`. |
| Triggers de bitácora en PL/pgSQL que recorren `NEW` como registro | Triggers por tabla que nombran sus columnas (`JSON_OBJECT`, `JSON_SET`). |
| Trigger de sesión inmutable (`SQLSTATE 55000`) | `SIGNAL SQLSTATE '55000'` en `BEFORE UPDATE`/`BEFORE DELETE`. |
| Función `neg_vencer_ofertas` | El camino fila a fila que ya existía (`ProcesarNegociacion`). |
| Esquemas `respaldo_*` (invariante 15) | En MariaDB un esquema es una base, y el usuario de la app solo tiene permisos sobre la suya. Lo que el invariante 15 movería a `respaldo_*` va a tablas con el prefijo `respaldo_` en la misma base. |

`bin/probar-esquema-mariadb` prueba contra la MariaDB real que cada índice único emulado rechaza el
duplicado y acepta los casos permitidos, además de un `CHECK` y los triggers. Corre en CI.

## Consecuencias

- **Sin DDL transaccional.** Una migración que falla a mitad deja aplicado lo anterior. Mitigación:
  cada migración hace una sola cosa, el despliegue detiene la app antes de migrar y respalda con
  `mariadb-dump --single-transaction --routines --triggers` antes de tocar el esquema; el rollback es
  restaurar ese respaldo (docs/seguridad/despliegue.md). Los `down()` se verifican contra MariaDB.
- **Collation sin mayúsculas ni acentos en todo.** Un `CHECK estado IN ('vigente', ...)` acepta
  `'VIGENTE'`; la app escribe los estados desde enums de PHP, así que no ocurre en la práctica.
- **Triggers con columnas fijas.** Una migración que agrega una columna a una tabla con bitácora por
  trigger vuelve a crear ese trigger con la lista nueva. Crear triggers exige el permiso `TRIGGER` y, con
  binlog, `log_bin_trust_function_creators = 1` en el servidor.
- **Booleanos de la bitácora por trigger** quedan como `1`/`0` en el JSON (no `true`/`false`).
- **La app reconoce las violaciones de unicidad por el nombre del índice**, centralizado en `IndiceUnico` (Compartido). Los nombres de tablas, índices, claves foráneas y CHECK siguen `docs/base-de-datos/convencion.md`.
- `bin/consolidar-migraciones` leía el catálogo de PostgreSQL y se retira; la próxima consolidación
  (ADR 0024) escribe su generador sobre `information_schema` de MariaDB.
