---
name: modelo-datos
description: Convenciones de esquema MariaDB de agroya-web — nombres y prefijos de tabla, columnas obligatorias de auditoría y soft delete, DECIMAL para dinero y hectáreas, únicos condicionales con columna generada, y qué hacer con la diferencia MariaDB/SQLite. Usar antes de escribir o modificar cualquier migración.
---

# Modelo de datos — agroya-web

MariaDB 10.11 (ADR 0055). Las migraciones son la única forma de cambiar el
esquema: no hay DDL suelto, y el guardarraíl de Bash bloquea `DROP`/`TRUNCATE`
fuera de una migración.

## Convención de nombres

**Antes de escribir una migración se lee `docs/base-de-datos/convencion.md`**: tablas
`<prefijo>_<entidad_en_plural>` (`sec_usuarios`, pivotes `sec_usuario_roles`), claves
foráneas `<entidad>_id`, fechas `<participio>_en`, columnas generadas
`<columna>_<condición>`, y `<tabla>_<columnas>_unique|_index|_foreign|_check` con la regla
de abreviación para no pasar de 56 caracteres. La tabla de prefijos de módulo vigente
está en ese documento. Una migración de un módulo que toca una tabla con prefijo ajeno es
una violación de frontera visible a simple vista en el diff.

La vigilan `tests/Unit/ConvencionEsquemaTest.php` (migraciones) y la sección «Convención
de nombres» de `bin/probar-esquema-mariadb` (`information_schema`), con la regla en
`bin/lib/ConvencionEsquema.php`. Si la app reconoce una violación de unicidad por el nombre
del índice, ese nombre va en `IndiceUnico` (Compartido), nunca como literal en el caso de uso.

## Columnas que lleva toda tabla de dominio

```php
$table->unsignedBigInteger('created_by')->nullable();
$table->unsignedBigInteger('updated_by')->nullable();
$table->timestamps();
$table->softDeletes();
```

Sin excepción (ADR 0007, invariante 8 de CLAUDE.md). Hoy `created_by`/`updated_by`
son enteros planos **sin FK** a `sec_usuarios.id`: el retrofit está pendiente y se
resolverá en un solo pase para todas las tablas, no módulo por módulo.

## Tipos que no se negocian

- **Dinero y hectáreas en `DECIMAL`, jamás `float`** (invariante 6). Vigente:
  `$table->decimal('hectareas', 10, 2)`. Todo monto derivado debe poder
  recalcularse desde el origen y cuadrar exacto.
- **`uuid_cliente`** en todo registro que nace en la app de campo, con
  `UNIQUE (uuid_cliente)` — es lo que hace la sincronización idempotente
  (invariante 1). Todavía no hay tablas de sync, pero la convención ya está fijada.
- **Geometría en `json` como GeoJSON**, sin consultas espaciales en v1: se guarda y se muestra,
  no se consulta espacialmente. La propiedad (`sol_terrenos.geometria`) es un `Point`: no se dibujan
  lotes ni polígonos (ADR 0095).

## Unicidad con soft delete: índice parcial

Un `unique()` normal choca con el borrado lógico (una fila borrada sigue ocupando
el valor). MariaDB no tiene índices parciales: el patrón es la columna generada de la
sección siguiente (`<columna>_activo` y un `UNIQUE` sobre ella).

`DB::getTablePrefix()` se interpola siempre en SQL crudo: el prefijo global de
Laravel se aplica solo en Eloquent y el schema builder, no dentro de un
`DB::statement` (ADR 0011).

## MariaDB en producción, SQLite en las pruebas

Las pruebas de Pest levantan el esquema real en SQLite en memoria con
`tests/Soporte/Esquema::migrar([...])`, a partir de los archivos de migración. Por
eso una migración tiene que correr en los dos motores:

- **Fechas** con `datetimes()` y `softDeletesDatetime()` (no `timestamps()`).
- **Único condicional** (MariaDB no tiene índices parciales): columna
  generada virtual e invisible con `CASE WHEN <condición> THEN <columna> END` y un
  `UNIQUE` sobre ella. `NULL` no choca, así que solo compiten las filas que
  cumplen la condición. `CASE` funciona en los dos motores; `IF()` no.

```php
$table->unsignedBigInteger('solicitud_id_vigente')->nullable()
    ->virtualAs('CASE WHEN `estado` = \'vigente\' AND `deleted_at` IS NULL THEN `solicitud_id` END')
    ->invisible();
$table->unique(['solicitud_id_vigente', 'proveedor_id_vigente'], 'neg_ofertas_solicitud_id_proveedor_id_vigente_unique');
```

  Virtual, no `storedAs`: MariaDB rechaza una columna almacenada que depende de una
  clave foránea con `ON DELETE SET NULL`.
- **CHECK** dentro de una guarda, porque SQLite no admite `ADD CONSTRAINT`:

```php
if (DB::getDriverName() === 'mariadb') {
    DB::statement("ALTER TABLE `{$p}neg_ofertas` ADD CONSTRAINT `{$p}neg_ofertas_estado_check` CHECK (estado IN ('vigente', 'aceptada'))");
}
```

  La collation (`utf8mb4_general_ci`) no distingue mayúsculas: un `REGEXP` que deba
  distinguirlas empieza con `(?-i)`.
- **Triggers** solo en MariaDB, nombrando cada columna (MariaDB no recorre `NEW`
  como registro). Agregar una columna a una tabla con trigger de bitácora obliga a
  recrear su trigger.

Ningún test de Pest cubre un CHECK ni un trigger. Si la regla importa, además va
validada en el caso de uso o en una regla de dominio pura, y se agrega un caso a
`bin/probar-esquema-mariadb`, que el job de CI `esquema-mariadb` corre contra la
MariaDB real.

## Cada migración se verifica contra MariaDB

MariaDB **no envuelve el DDL en transacciones**: un `ALTER` se confirma solo, así
que una migración no se puede probar dentro de un `rollBack()`. Se prueba en una
base desechable, nunca en la del compose (que tiene el seed demo):

```
bin/generar-ejemplos            # levanta y destruye su propia MariaDB
```

o un contenedor propio de `docker/mariadb` en otro puerto, con `DB_PORT` apuntado a
él, donde se corre `migrate`, `db:seed`, `php bin/probar-esquema-mariadb` y
`migrate:rollback`. Como el DDL no se revierte solo, cada migración hace una sola
cosa y su `down()` se prueba de verdad.

## Migraciones consolidadas (ADR 0024 y 0055)

`database/migrations` tiene **una migración `create_<tabla>_table` por tabla con su
estado final** (78 tablas = 78 archivos `2026_01_01_0000NN`, en orden de claves
foráneas), más `agrega_claves_foraneas_de_autoria` (todas las FK
`created_by`/`updated_by` → `sec_usuarios`, al final por el ciclo con `per_personas`),
`crea_vistas_de_metricas` y `crea_triggers_de_integridad`. Contar tablas = contar
`create`.

- Tabla nueva → `create_<tabla>_table` nuevo, con las columnas obligatorias de arriba.
- Cambio a una tabla existente → migración `add_*`/`drop_*` normal. **No se edita el
  `create`** de una tabla que ya vive en alguna base.
- Cuando las alteraciones vuelvan a superar a los `create`, se reconsolida con un
  generador que lea `information_schema` de MariaDB y se
  verifica migrando una base vacía y comparando el esquema con la anterior: la
  diferencia tiene que ser cero.

## Lecturas complejas

No se arman con SQL crudo disperso: van por vistas `vw_*` (ADR 0012).

## Lo que no se hace

`migrate:fresh`, `migrate:refresh`, `migrate:reset` y `db:wipe` están bloqueados
por el guardarraíl: vacían la base del compose, que tiene el seed demo del panel.
Para probar una migración se usa una base desechable (ver «Cada migración se
verifica contra MariaDB», arriba).
