# Convención de nombres del esquema

Rige para toda tabla, columna, índice, clave foránea y CHECK de `database/migrations`. La vigilan dos
pruebas que comparten la regla escrita en `bin/lib/ConvencionEsquema.php`:

- `tests/Unit/ConvencionEsquemaTest.php` lee las migraciones (corre en `bin/verify`, sin base);
- `bin/probar-esquema-mariadb`, sección «Convención de nombres», lee `information_schema` de la MariaDB
  real (job de CI `esquema-mariadb`), incluidos los nombres que Laravel genera solo y las columnas de cada
  CHECK.

`bin/probar-esquema-mariadb` también tiene la sección «CHECK contra los valores del código»: para cada par
`tabla.columna` del mapa `$checksDelCodigo` comprueba que la restricción real admita todos los valores del
enum de PHP (o de la lista de `config`) que el código escribe allí; Pest corre en SQLite, que no ve esos
CHECK. Al agregar un `case` a un enum que se guarda en una columna con CHECK, va en el mismo PR la migración
que amplía la restricción; y si el par no está en el mapa, se agrega.

Si la convención cambia, cambian este documento, `ConvencionEsquema.php` y las migraciones en el mismo
commit.

## Reglas generales

- Todo en minúsculas y `snake_case`, sin comillas ni mayúsculas (`lower_case_table_names = 0`, ADR 0055).
- **Dominio en español, infraestructura en inglés** (CLAUDE.md): `sec_usuarios`, `precio_ha`, `vence_en`.
  Las palabras que fija un framework o paquete se quedan como él las espera (ver «Excepciones»).
- **Largo máximo: 56 caracteres** por nombre lógico. MariaDB admite 64 por identificador; se reservan 8
  para un `DB_TABLE_PREFIX` como `agrocom_` (ADR 0011). Con el prefijo puesto, el esquema completo migra y
  pasa `bin/probar-esquema-mariadb`.

## Tablas

`<prefijo>_<entidad_en_plural>`, con el prefijo del módulo que la escribe (un módulo solo escribe sus
tablas):

| Prefijo | Módulo | Tablas |
|---|---|---|
| `cal_` | Calificaciones | calificaciones, moderaciones, penalizaciones |
| `dis_` | Distribución del APK | versiones del APK |
| `flo_` | Flota | drones, fotos, equipos, cambios de estado |
| `leg_` | Legal | documentos legales versionados (ADR 0099 punto 7) |
| `neg_` | Negociacion | ofertas, mensajes, cancelaciones, preferencias |
| `ind_` | Indicadores | posiciones, acciones sobre cuentas |
| `ntf_` | Notificaciones | notificaciones, dispositivos |
| `plt_` | Compartido (plataforma) | bitácoras, configuraciones |
| `prv_` | Proveedores | proveedores, operadores, auxiliares, cambios de estado |
| `rcl_` | Reclamos | reclamos, mensajes, resoluciones, cambios de estado |
| `sop_` | Soporte | tickets, mensajes, adjuntos, cambios de estado |
| `sec_` | Seguridad | usuarios, roles, permisos, menús, personas, tokens, preferencias… |
| `sol_` | Solicitudes | clientes, terrenos, solicitudes, catálogos de ubicación y cultivos |
| `ver_` | Verificacion | documentos de identidad (ADR 0096, ADR 0100) |
| `ope_`, `man_`, `mez_`, `per_` | Sistema anterior (Operaciones, Mantenimiento, Mezclas, Personal) | ver abajo |
| `respaldo_` | Datos retirados (invariante 15) | copia de la tabla original |

Un módulo nuevo agrega su fila aquí y en `ConvencionEsquema::PREFIJOS`. Las vistas se llaman
`vw_<tema>` (ADR 0012) y no llevan prefijo de módulo.

- **Plural en el núcleo**: el sustantivo principal va en plural y sus complementos en singular:
  `sec_tokens_dispositivo`, `ope_categorias_insumo`, `per_equipos_trabajo`.
- **Tablas hijas y pivotes**: `<prefijo>_<padre_en_singular>_<hijos_en_plural>`: `sec_usuario_roles`,
  `sec_rol_permisos`, `sol_terreno_fotos`, `per_equipo_integrantes`.
- **Historial de estados**: `<prefijo>_<entidad>_cambios_estado` (una fila por cambio):
  `flo_dron_cambios_estado`, `sol_solicitud_cambios_estado`; `prv_cambios_estado` es polimórfica
  (`sujeto_tipo`, `sujeto_id`).

### Tablas del sistema anterior

Siguen en la base, sin uso del marketplace, y cumplen la misma convención: `ope_actas`, `ope_alertas`,
`ope_categorias_insumo`, `ope_condiciones`, `ope_evidencias`, `ope_evidencias_equipo`, `ope_incidencias`,
`ope_pausas`, `ope_recargas`, `ope_recepciones_caldo`, `ope_reportes_tecnicos`, `ope_sesiones`,
`ope_sesion_rechazos`, `ope_trabajos`, `man_baterias`, `man_drones`, `mez_mezclas`, `mez_mezcla_detalles`,
`mez_productos`, `per_accesorios`, `per_bases`, `per_equipos_trabajo`, `per_equipo_accesorios`,
`per_equipo_integrantes`, `per_equipo_recursos`, `per_personas`. `ope_drones` sigue en uso (la ficha del
dron de `flo_drones` la referencia).

## Columnas

- **Clave foránea**: `<entidad_en_singular>_id` (`solicitud_id`, `usuario_id`, `rol_id`, `permiso_id`).
  Cuando la tabla referencia dos veces a la misma entidad, o el papel importa, `<papel>_<entidad>_id`
  (`autor_usuario_id`, `admin_usuario_id`, `oferta_anterior_id`). Una clave natural se nombra por su
  columna: `<entidad>_codigo` (`departamento_codigo`). La autoría de una acción es `<participio>_por`
  (`aprobado_por`, `revisado_por`), simétrica con `created_by`/`updated_by`.
- **Fechas de dominio**: `<participio>_en` (`vence_en`, `publicada_en`, `iniciada_en`).
- **Auditoría y borrado lógico** (todas las tablas de dominio, ADR 0007): `created_by`, `updated_by`,
  `created_at`, `updated_at`, `deleted_at`, con los nombres que espera Laravel. Se conservan siempre, igual
  que `plt_bitacoras` y sus triggers por tabla (ADR 0055).
- **Columna generada de un único condicional**: `<columna>_<condición>`, virtual e invisible. La condición
  es `activo` cuando solo excluye el borrado lógico (`username_activo`) y el valor del estado cuando además
  filtra por él (`solicitud_id_vigente`, `dron_id_abierto`, `cliente_id_principal`).

## Índices, claves foráneas y CHECK

`<tabla>_<columnas>_<sufijo>`, con las columnas en el orden del índice:

| Objeto | Sufijo | Ejemplo |
|---|---|---|
| Índice | `_index` | `neg_ofertas_estado_vence_en_index` |
| Único | `_unique` | `sol_cultivos_nombre_activo_unique` |
| Clave foránea | `_foreign` | `neg_ofertas_solicitud_id_foreign` |
| CHECK | `_check` | `neg_ofertas_estado_check` |

- **Únicos condicionales**: se nombran por las columnas base y la condición una sola vez, al final:
  sobre `solicitud_id_vigente` y `proveedor_id_vigente`, `neg_ofertas_solicitud_id_proveedor_id_vigente_unique`.
- **CHECK**: las columnas que nombra la condición, en el orden en que aparecen. El CHECK `json_valid` que
  MariaDB agrega solo a una columna `json` lleva el nombre de la columna y queda fuera de la regla.
- **Prefijo de tablas**: Laravel antepone `DB_TABLE_PREFIX` a los nombres que genera solo. Un nombre
  explícito se escribe sin prefijo, salvo los que son únicos en toda la base: la clave foránea
  (`DB::getTablePrefix().'…_foreign'`) y el CHECK en SQL crudo (`` `{$p}…_check` ``). El índice es único
  por tabla y no lo necesita. Una clave foránea cuyo nombre generado ya cumple no lleva nombre explícito.
- **La app reconoce una violación de unicidad por el nombre del índice**: esos nombres viven solo en
  `App\Dominios\Compartido\Infraestructura\Eloquent\IndiceUnico` (constantes y `violado()`, que también
  reconoce el mensaje de SQLite). Renombrar uno de esos índices obliga a cambiar la constante.

### Abreviación (cuando el nombre pasa de 56)

1. Se escribe el nombre completo.
2. Si no cabe, se quita `_id` o `_codigo` del final de cada columna:
   `sol_solicitudes_servicio_departamento_provincia_foreign`.
3. Si aún no cabe, las columnas se resumen en un descriptor corto y el nombre se registra en
   `ConvencionEsquema::DESCRIPTORES` y en esta tabla:

| Nombre | Columnas |
|---|---|
| `cal_calificaciones_sujeto_activo_unique` | `solicitud_id`, `autor_rol`, `sujeto_tipo`, `sujeto_id` (activos) |
| `ope_evidencias_equipo_foto_ciclo_bateria_activo_unique` | `foto_ciclo_bateria_balanceo_id` (activo) |
| `ope_evidencias_equipo_foto_ciclo_bateria_foreign` | `foto_ciclo_bateria_balanceo_id` |
| `per_equipo_accesorios_equipo_accesorio_activo_unique` | `equipo_trabajo_id`, `accesorio_id` (activos) |
| `sec_codigos_verificacion_usuario_proposito_index` | `usuario_id`, `proposito`, `usado_en` |
| `sec_personas_documento_activo_unique` | `documento_tipo`, `documento_numero` (activos) |
| `sec_tokens_dispositivo_usuario_uuid_activo_unique` | `usuario_id`, `uuid_dispositivo` (activos) |
| `neg_mensajes_coherencia_check` | `tipo`, `archivo`, `evento`, `autor_rol`, `autor_usuario_id` |
| `ope_condiciones_autorizado_observacion_check` | `autorizado`, `observacion_agronomo`, `firma_observacion` |
| `sol_solicitudes_servicio_cancelacion_check` | `estado`, `motivo_cancelacion`, `cancelada_por` |
| `sol_solicitudes_servicio_urgencia_check` | `urgente`, `fecha_limite`, `motivo_urgencia` |
| `sol_solicitudes_servicio_ventana_check` | `ventana_hasta`, `ventana_desde` |

## Excepciones

- **Tablas del framework**: `cache`, `cache_locks`, `failed_jobs`, `jobs`, `job_batches`, `migrations`,
  `password_reset_tokens`, `sessions` (con su `sessions.user_id`).
- **Columnas que lee un framework o paquete**: `password` y `remember_token` (autenticación de Laravel);
  `token`, `abilities`, `last_used_at` y `expires_at` en `sec_tokens_dispositivo` (Sanctum).
- **Columnas en inglés heredadas del modelo de seguridad** (ADR 0004), pendientes de pasar al español en
  un cambio propio porque el panel y las validaciones las nombran: `sec_usuarios.name`, `username`,
  `type`, `state`, `email`; `sec_roles.name`, `description`, `state`; `sec_permisos.code`,
  `description`, `state`; `sec_menus.label`. Una columna nueva no sigue este ejemplo.
- **Campos de la API y del panel**: el nombre de una columna no define el del contrato. El token del
  dispositivo guarda `rol_id`, pero `POST /api/auth/token` sigue recibiendo `role_id`, y el selector de
  rol del panel envía `id_role`.
- **Clases**: los modelos conservan su nombre de clase (`SecUser`, `SecRole`…); lo que sigue la
  convención es su `$table`.
