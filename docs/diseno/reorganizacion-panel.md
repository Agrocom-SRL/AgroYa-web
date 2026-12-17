# Reorganización del panel: Cuentas, Verificación y Atención

**Estado:** plan aprobado en su dirección por el dueño el 2026-12-17; la ejecución queda para el fin de semana. No es un ADR: la decisión final (y las preguntas abiertas del §6) se toma al ejecutarlo, y entonces se registra un ADR que cite este documento.

Este documento es un plan de migración por fases. Cada fase entra en un PR propio contra `develop`, con sus pruebas, y deja el panel usable.

## 1. Problema actual

### 1.1 Inventario del sidebar

El menú vive en la base (`sec_menus`), lo siembra `database/seeders/Catalogo/SecMenuSeeder.php` (método `run()`, líneas 105 a 179), sus textos están en `lang/es/menu.php` y sus rutas en `routes/web.php`. El tono de cada módulo en la matriz de permisos sale de `app/Dominios/Seguridad/Infraestructura/Http/Presentacion/ColorDeModulo.php`, y la matriz agrupa los permisos por el ítem del menú del que cuelgan (`app/Dominios/Seguridad/Aplicacion/CatalogoDePermisos.php::arbolDeConcesiones()`).

| Módulo (clave) | Ítem (clave) | Etiqueta | Ruta | Permiso del ítem | Controlador |
|---|---|---|---|---|---|
| Inicio (`inicio`) | `tablero` | Tablero | `panel.dashboard` (`/panel/dashboard`) | `seguridad.dashboard.ver` | `Seguridad/…/Web/DashboardController` |
| | `mapas` | Mapas | `panel.inicio.mapa.index` (`/panel/inicio/mapa`) | `solicitudes.solicitud.ver` | `Solicitudes/…/Web/InicioMapaController` |
| Mercado (`solicitudes`) | `metricas` | Métricas del mercado | `panel.metricas.index` | `metricas.panel.ver` | `Metricas/…/Web/MetricasController` |
| | `solicitudes` | Solicitudes | `panel.solicitudes.index` | `solicitudes.solicitud.ver` | `Solicitudes/…/Web/SolicitudesController` |
| | `calificaciones` | Calificaciones | `panel.calificaciones.index` | `calificaciones.calificacion.ver` | `Calificaciones/…/Web/CalificacionesController` |
| | `cultivos` | Cultivos | `panel.cultivos.index` | `solicitudes.cultivo.ver` | `Solicitudes/…/Web/CultivosController` |
| | `sanciones` | Penalizaciones | `panel.sanciones.index` | `calificaciones.sancion.ver` | `Calificaciones/…/Web/SancionesController` |
| Proveedores (`proveedores`) | `proveedores` | Cuentas | `panel.proveedores.index` | `proveedores.proveedor.ver` | `Proveedores/…/Web/ProveedoresController` (+ `AprobacionController`) |
| | `operadores` | Operadores | `panel.operadores.index` | `proveedores.operador.ver` | `Proveedores/…/Web/OperadoresController` (+ `AprobacionController`) |
| | `drones_flota` | Drones | `panel.drones-flota.index` | `flota.dron.ver` | `Flota/…/Web/DronesController` |
| | `documentos` | Documentos | `panel.documentos.index` | `proveedores.documento.ver` | `Proveedores/…/Web/DocumentosController` |
| Atención (`atencion`) | `clientes` | Clientes | `panel.clientes.index` | `solicitudes.cliente.ver` | `Solicitudes/…/Web/ClientesController` |
| | `reclamos` | Reclamos | `panel.reclamos.index` | `reclamos.reclamo.ver` | `Reclamos/…/Web/ReclamosController` |
| | `soporte` | Soporte | `panel.soporte.index` | `soporte.ticket.ver` | `Soporte/…/Web/TicketsController` |
| | `reportes_chat` | Reportes del chat | `panel.reportes-chat.index` | `negociacion.reporte.ver` | `Negociacion/…/Web/ReportesDelChatController` |
| | `solicitudes_datos` | Cambios de datos | `panel.solicitudes-datos.index` | `seguridad.solicitud_datos.ver` | `Seguridad/…/Web/SolicitudesCambioDatosController` |
| Seguridad (`seguridad`) | `usuarios` | Usuarios | `panel.usuarios.index` | `seguridad.usuario.ver` | `Seguridad/…/Web/UsuariosController` |
| | `roles` | Roles | `panel.roles.index` | `seguridad.rol.ver` | `Seguridad/…/Web/RolesController` |
| | `bitacora` | Bitácora | `panel.bitacora.index` | `seguridad.bitacora.ver` | `Seguridad/…/Web/BitacoraController` |
| Sistema (`sistema`) | `organizacion` | Organización | `panel.organizacion.index` | `seguridad.organizacion.ver` | `Seguridad/…/Web/OrganizacionController` |
| | `avisos` | Historial de notificaciones | `panel.avisos.index` | `notificaciones.aviso.ver` | `Notificaciones/…/Web/AvisosController` |
| | `configuracion` | Configuración | `panel.configuracion.index` | `seguridad.configuracion.ver` | `Seguridad/…/Web/ConfiguracionController` |

(`…` = `Infraestructura/Http/Controllers`, bajo `app/Dominios/`.) La entrada «Cuentas sin celular verificado» de Sistema se retira en un PR aparte (rama `feature/quita-informe-cuentas-sin-telefono`).

### 1.2 Problemas

1. **Clientes depende de Proveedores para sus documentos.** La ficha de un cliente (`app/Dominios/Solicitudes/Infraestructura/Http/Controllers/Web/ClientesController.php`, método `show()`, líneas 146 a 190) lee sus documentos con la lectura del módulo Proveedores, los pinta con el parcial `proveedores::pages._documentos-sujeto` y decide los botones con permisos de Proveedores: `proveedores.documento.revisar` (línea 150), `proveedores.documento.descargar`, `proveedores.documento.ver` y `proveedores.documento.cargar_oficina` (líneas 174 a 177). Un rol de atención que solo atiende clientes necesita permisos «de proveedores» para ver la selfie de un cliente.
2. **Proveedores › Documentos no es de proveedores.** `panel.documentos.index` (`app/Dominios/Proveedores/Infraestructura/Http/Controllers/Web/DocumentosController.php`) es la cola de revisión de **todos** los documentos de identidad: `prv_documentos` guarda `sujeto_tipo` (`cliente`, `proveedor`, `operador`) y `sujeto_id` (`database/migrations/2026_01_01_000056_create_prv_documentos_table.php`), y el controlador ya filtra por `sujeto_tipo` y enlaza a la ficha de cada tipo (`RUTA_FICHA`, líneas 52 a 57). El catálogo de requisitos también es por sujeto (`config/proveedores.php`, `documentos_requeridos`).
3. **Las fotos de los drones no tienen bandeja.** Se revisan una por una dentro de la ficha del dron (`DronesController::revisarFoto`, `POST /panel/drones-flota/fotos/{foto}/revisar`, permiso `flota.dron.revisar_foto`). Para saber qué fotos esperan revisión hay que abrir dron por dron.
4. **Soporte y Reclamos no distinguen quién los abrió.** Atienden a clientes y a cuentas de la app del proveedor (titulares y operadores), pero sus listados solo filtran por estado, categoría y texto (`Soporte/…/Web/TicketsController.php` líneas 53 a 55; `Reclamos/…/Web/ReclamosController.php` líneas 55 a 57). El dato ya existe: `sop_tickets.tipo_cuenta` y `sop_tickets.app` (`2026_12_29_100000_create_sop_tickets_table.php`) y `rcl_reclamos.abierta_por_rol` (`2026_01_01_000058_create_rcl_reclamos_table.php`).
5. **Clientes vive en Atención, lejos de las demás cuentas.** Clientes, Proveedores y Operadores son cuentas con el mismo ciclo (alta, verificación, aprobación, suspensión, cambio de celular y de correo), pero una está en Atención y las otras dos en Proveedores. Atención mezcla «quién es la persona» con «qué pidió».

## 2. Estructura objetivo

| Módulo | Ítems | Qué agrupa |
|---|---|---|
| **Inicio** | Tablero, Mapa | Igual que hoy. |
| **Mercado** | Solicitudes, Métricas, Calificaciones, Sanciones, Cultivos | Igual que hoy, con Solicitudes primero. |
| **Cuentas** (nuevo) | Clientes, Proveedores, Operadores, Drones | Cada ficha completa: datos, estado y aprobación, documentos, contacto (celular y correo), dispositivos e ingresos. |
| **Verificación** (nuevo) | Documentos, Fotos de drones | Las bandejas de revisión: selfie y carnet de todas las cuentas, y la bandeja nueva de fotos de drones. |
| **Atención** | Soporte, Reclamos, Reportes del chat, Solicitudes de datos | Lo que las personas piden o reportan, con un filtro nuevo «Cliente / Operador». |
| **Seguridad** | Usuarios, Roles, Bitácora | Igual que hoy. |
| **Sistema** | Organización, Avisos, Configuración | Igual que hoy, sin el informe retirado. |

El módulo raíz `proveedores` desaparece del riel. La fila del módulo se conserva y se renombra (ver §3.1) para que los ítems que cuelgan de ella mantengan su id, su permiso y su bitácora.

**Filtro «Cliente / Operador» de Atención.** En la base, las dos apps se distinguen por `sec_usuarios.tipo_cuenta` (`cliente` o `proveedor`); el titular de un proveedor y su operador usan la misma app (flavor `operador`) y la misma `tipo_cuenta = proveedor`. El filtro se basa en ese valor: «Cliente» = `cliente`, «Operador» = `proveedor` (la etiqueta visible dice «Operador» porque es el nombre de la app). En Soporte se filtra por `sop_tickets.tipo_cuenta`; en Reclamos, por `rcl_reclamos.abierta_por_rol`; en Reportes del chat y en Solicitudes de datos hay que confirmar la columna equivalente antes de implementarlo (si no existe, se resuelve por `sec_usuarios.tipo_cuenta` del autor, a través de un contrato de Seguridad).

## 3. Tabla de migración por elemento

Convenciones: las rutas viejas de `GET` responden `301` a la nueva (con la misma query string) durante al menos un release; las de `POST`, `PUT` y `DELETE` no se redirigen (un `301` convierte el método en `GET`): se renombran en el mismo PR que cambia los formularios que las llaman. Los **nombres** de ruta cambian con la URL; un alias del nombre viejo no hace falta porque todas las llamadas a `route()` están en el repo y se cambian juntas (se buscan con `git grep`).

### 3.1 Menú

| Elemento | Fila actual (`sec_menus.label`) | Fila nueva | Cómo |
|---|---|---|---|
| Módulo Cuentas | `menu.proveedores.label` | `menu.cuentas.label` | Se renombra la fila (mismo id). Tono en `ColorDeModulo`: hereda `info`. |
| Módulo Verificación | — | `menu.verificacion.label` | Fila nueva; tono nuevo en `ColorDeModulo`. |
| Clientes | `menu.atencion.items.clientes` | `menu.cuentas.items.clientes` | `SecMenuSeeder::mover()` a Cuentas, orden 1. |
| Proveedores | `menu.proveedores.items.proveedores` | `menu.cuentas.items.proveedores` | Se mueve, orden 2. La etiqueta pasa de «Cuentas» a «Proveedores». |
| Operadores | `menu.proveedores.items.operadores` | `menu.cuentas.items.operadores` | Se mueve, orden 3. |
| Drones | `menu.proveedores.items.drones_flota` | `menu.cuentas.items.drones` | Se mueve, orden 4. |
| Documentos | `menu.proveedores.items.documentos` | `menu.verificacion.items.documentos` | Se mueve a Verificación, orden 1. |
| Fotos de drones | — | `menu.verificacion.items.fotos_drones` | Ítem nuevo, orden 2. |
| Solicitudes (Mercado) | orden 2 | orden 1 | Solo el orden; Métricas pasa a 2. |

`SecMenuSeeder` ya sabe mover filas conservando su id (`mover()`) y dar de baja las retiradas (`RETIRADAS`). Como producción no vuelve a sembrar, cada fase trae además una **migración idempotente** que hace lo mismo sobre `sec_menus` (actualiza `label`, `padre_id` y `orden` por la etiqueta vieja, solo si la nueva no existe todavía; con `down()` que lo revierte). `lang/es/menu.php` gana `cuentas` y `verificacion` y pierde `proveedores`; `tests/Unit/MenuDelPanelTest.php` fija el orden nuevo y las etiquetas.

### 3.2 Rutas

| Página | Módulo actual → nuevo | Ruta actual → nueva | Permiso actual → nuevo | Controlador / vista |
|---|---|---|---|---|
| Clientes (listado, ficha, alta) | Atención → Cuentas | `/panel/clientes…` → `/panel/cuentas/clientes…` (`panel.clientes.*` → `panel.cuentas.clientes.*`) | `solicitudes.cliente.*` (sin cambio) | `Solicitudes/…/Web/ClientesController`; vistas `solicitudes::pages.clientes.*`. La ficha deja de usar `proveedores::pages._documentos-sujeto` y usa el parcial que publique Verificación (fase 2). |
| Proveedores | Proveedores → Cuentas | `/panel/proveedores…` → `/panel/cuentas/proveedores…` | `proveedores.proveedor.*` (sin cambio) | `Proveedores/…/Web/ProveedoresController`, `AprobacionController` (`/espera`, `/resolver`); vistas `proveedores::pages.proveedores.*`. |
| Operadores | Proveedores → Cuentas | `/panel/operadores…` → `/panel/cuentas/operadores…` | `proveedores.operador.*` (sin cambio) | `Proveedores/…/Web/OperadoresController`, `AprobacionController`; vistas `proveedores::pages.operadores.*`. |
| Drones | Proveedores → Cuentas | `/panel/drones-flota…` → `/panel/cuentas/drones…` | `flota.dron.*` (sin cambio) | `Flota/…/Web/DronesController`; vistas `flota::pages.drones.*`. La revisión de fotos sigue también en la ficha. |
| Documentos | Proveedores → Verificación | `/panel/documentos…` → `/panel/verificacion/documentos…` | `proveedores.documento.{ver,revisar,descargar,eliminar,cargar_oficina}` → `verificacion.documento.*` (fase 4) | `Proveedores/…/Web/DocumentosController`; vistas `proveedores::pages.documentos.*`. Ver §5 sobre si el código se muda de módulo. |
| Fotos de drones (nueva) | — → Verificación | `/panel/verificacion/fotos-drones` | `verificacion.foto_dron.ver` y `verificacion.foto_dron.revisar` (nuevos) | Controlador nuevo `Flota/…/Web/FotosDeDronesController` (lee `flo_dron_fotos` por `estado = en_revision`, con miniatura y enlace a la ficha del dron); reutiliza `GestionarFotosDeDron` para aprobar o rechazar. Vista nueva `flota::pages.fotos-drones.index`. |
| Soporte | Atención (igual) | `/panel/soporte…` (igual) | `soporte.ticket.*` (igual) | `Soporte/…/Web/TicketsController::index()` gana el filtro `cuenta=cliente|proveedor`. |
| Reclamos | Atención (igual) | `/panel/reclamos…` (igual) | `reclamos.reclamo.*` (igual) | `Reclamos/…/Web/ReclamosController::index()` gana el filtro por `abierta_por_rol`. |
| Reportes del chat | Atención (igual) | igual | igual | `Negociacion/…/Web/ReportesDelChatController::index()`: filtro, si hay dato (§2). |
| Solicitudes de datos | Atención (igual) | igual | igual | `Seguridad/…/Web/SolicitudesCambioDatosController::index()`: filtro, si hay dato (§2). |
| Resto (Inicio, Mercado, Seguridad, Sistema) | igual | igual | igual | Sin cambios. |

**Otros lugares que enlazan a las rutas que cambian** (buscar con `git grep -nE "panel\.(clientes|proveedores|operadores|drones-flota|documentos)\."`): `DocumentosController::RUTA_FICHA`, `app/Dominios/Notificaciones/Infraestructura/DestinoDeNotificacion.php` (destino de los avisos de documentos: ruta y permiso), el buscador global (`BuscarEnElPanel`), el tablero, las fichas cruzadas (operador → proveedor, dron → proveedor), los enlaces de correo y las pruebas de `tests/Unit` y `tests/Feature` que llaman a esas URL. Los avisos ya guardados en `ntf_*` con una URL vieja siguen funcionando gracias al `301`.

## 4. Permisos

### 4.1 Cambios

| Actual | Nuevo | Notas |
|---|---|---|
| `proveedores.documento.ver` | `verificacion.documento.ver` | Abrir la cola y el archivo en el visor. |
| `proveedores.documento.revisar` | `verificacion.documento.revisar` | Aprobar o rechazar. |
| `proveedores.documento.descargar` | `verificacion.documento.descargar` | Descargar el original (auditado). |
| `proveedores.documento.eliminar` | `verificacion.documento.eliminar` | Borrado lógico con motivo. |
| `proveedores.documento.cargar_oficina` | `verificacion.documento.cargar_oficina` | Subir desde la oficina. |
| `proveedores.documento.cargar` | **sin cambio** | Es un permiso de las apps (`config/permisos_app.php`), no del panel; la API (`Proveedores/…/Api/DocumentosController`) lo sigue usando. |
| — | `verificacion.foto_dron.ver` | Ver la bandeja de fotos de drones. |
| — | `verificacion.foto_dron.revisar` | Aprobar o rechazar desde la bandeja. |
| `flota.dron.revisar_foto` | **se conserva** en la fase 2 | Sigue rigiendo el botón dentro de la ficha del dron. Decidir en la fase 4 si se unifica con `verificacion.foto_dron.revisar` (recomendado: unificar, con la misma migración de copia). |

### 4.2 Migración de datos de permisos y roles

El catálogo vive en `sec_permisos` (`code` único) y los otorgamientos en `sec_rol_permisos` (`rol_id`, `permiso_id`, con soft delete y unicidad sobre las filas vivas). Lo siembra `database/seeders/Catalogo/SeguridadSeeder.php` (`PERMISOS`, `PERMISOS_RETIRADOS`; el rol `administrador` recibe todo el catálogo del panel en cada corrida).

Una migración por fase, idempotente, que para cada par (viejo → nuevo):

1. Crea el permiso nuevo en `sec_permisos` si no existe (misma `description` actualizada, `ambito = panel`, `state = true`).
2. Por cada fila viva de `sec_rol_permisos` con el permiso viejo, inserta la fila con el permiso nuevo para el mismo `rol_id` si no hay una viva (así ningún rol pierde acceso).
3. Para los permisos nuevos sin equivalente (`verificacion.foto_dron.*`), los otorga a todo rol vivo que tenga `flota.dron.revisar_foto` (y `.ver` a quien tenga `flota.dron.ver`), además del administrador.
4. Recién después da de baja (soft delete) las filas de `sec_rol_permisos` del permiso viejo y el permiso viejo en `sec_permisos`. `down()` hace el camino inverso.

En el mismo PR: `SeguridadSeeder::PERMISOS` cambia los códigos, los viejos pasan a `PERMISOS_RETIRADOS`; cada `tienePermiso(…, 'proveedores.documento.*')` del código (fichas de cliente, proveedor y operador, `DocumentosController`, `DestinoDeNotificacion`) cambia al nuevo; `tests/Unit/Medios/DocumentosDelPanelTest.php`, `tests/Unit/Medios/EliminarDocumentoTest.php` y `tests/Unit/Seguridad/MatrizDeRolesTest.php` se ajustan. Probar la migración contra MariaDB con `bin/probar-esquema-mariadb` y con una base que tenga un rol creado a mano con permisos parciales.

## 5. Fases sugeridas

### Fase 1: navegación y rutas con redirecciones
- **Qué:** módulos Cuentas y Verificación en el menú (seeder + migración de `sec_menus`), Clientes, Proveedores, Operadores y Drones bajo Cuentas, Documentos bajo Verificación (todavía con sus permisos `proveedores.documento.*`), rutas nuevas `/panel/cuentas/…` y `/panel/verificacion/documentos`, `301` desde las viejas de `GET`, textos de `lang/es/menu.php`, tonos de `ColorDeModulo`.
- **Pruebas:** `MenuDelPanelTest`, `PaginasFueraDelMenuTest`, `PanelHomogeneoTest`, `ClavesDeIdiomaTest`, `RedaccionNeutraTest`, `ArquitecturaModulosTest`, una prueba nueva que recorra las rutas viejas de `GET` y espere `301` a la nueva; las pruebas de cada controlador movido.
- **Riesgos:** enlaces internos rotos que no tienen prueba (correos, avisos, buscador). Mitigación: el `301`, y un `git grep` de las URL viejas en `app/`, `resources/` y `lang/` como paso de revisión. La matriz de roles cambia de agrupación (los permisos cuelgan del ítem nuevo): revisar `/panel/roles/{rol}/permisos` a mano.

### Fase 2: Verificación y bandeja de fotos
- **Qué:** bandeja `/panel/verificacion/fotos-drones` (permisos nuevos `verificacion.foto_dron.*`, creados y otorgados por migración como en §4.2, paso 3); el parcial de documentos de las fichas pasa a ser del módulo que gestiona los documentos y lo publican tanto la ficha de Clientes como las de Proveedores y Operadores sin importar vistas de otro módulo (por contrato o un componente compartido, según `docs/decisiones/0003-arquitectura-modular-clean-por-feature.md`). Decidir aquí si `prv_documentos` y su código se mudan a un módulo `Verificacion` o se quedan en `Proveedores` con otra navegación (recomendado: quedarse, para no mover tablas; el módulo de dominio no tiene que coincidir con el del menú).
- **Pruebas:** prueba unitaria de la bandeja (solo fotos `en_revision`, sin fotos de drones dados de baja, revisión con y sin permiso), `ArquitecturaModulosTest` (ningún módulo lee modelos ajenos), `EscapePropsBladeTest`.
- **Riesgos:** exponer fotos sin permiso (la bandeja usa la misma ruta de archivo con su control de acceso); doble revisión simultánea de la misma foto (la revisión debe ser idempotente).

### Fase 3: filtros de Atención
- **Qué:** filtro «Cliente / Operador» en Soporte y Reclamos (y en Reportes del chat y Solicitudes de datos si el dato existe), con su contador por opción, como los demás filtros del panel.
- **Pruebas:** unitarias de cada consulta filtrada; `PanelHomogeneoTest`.
- **Riesgos:** filas viejas sin el dato (`app` nulo en tickets antiguos): definir que cuenten en «Todos» y no en ninguna opción.

### Fase 4: permisos
- **Qué:** `proveedores.documento.*` → `verificacion.documento.*` con la migración de §4.2; eventual unificación de `flota.dron.revisar_foto`.
- **Pruebas:** `MatrizDeRolesTest`, `RolesDelPanelTest`, pruebas de documentos del panel, prueba de la migración (un rol con permisos parciales conserva exactamente su acceso).
- **Riesgos:** un rol que pierde acceso si la migración borra antes de copiar (por eso el orden copiar → dar de baja); la guarda anti-escalada de `AsignarPermisosRol` (nadie concede lo que no tiene) puede bloquear la edición de un rol si el editor no recibió el permiso nuevo: la migración lo resuelve porque copia a todos los roles por igual.

## 6. Preguntas abiertas para el dueño

### 6.1 Modelo de cuentas: «Personas» con organización o listados separados

El dueño aclaró que operador y proveedor no son lo mismo: la idea es que una persona se registre y diga si forma parte de una organización, parecido a cliente y empresa.

**Hoy:** `sec_usuarios.tipo_cuenta` es `panel`, `cliente` o `proveedor`. Un proveedor (`prv_proveedores`) tiene `tipo` (`propio`, `independiente`, `tercero`) y un `usuario_titular_id`; un operador (`prv_operadores`) tiene su `usuario_id` y su `proveedor_id`. El independiente es a la vez titular y operador (`app/Dominios/Proveedores/Dominio/TipoProveedor.php::titularEsOperador()`), y el tercero es una organización con operadores propios. El cliente puede ser persona o empresa (`TipoCliente`) con contactos de referencia.

**Opción A: «Personas» con su organización.** Un listado de personas (cada cuenta de app) que muestra a qué organización pertenece (proveedor tercero, empresa cliente) y una ficha de organización aparte.
- A favor: refleja la idea del registro («soy persona y digo si pertenezco a una organización»); un solo lugar para buscar a alguien; la ficha de persona concentra documentos, dispositivos e ingresos.
- En contra: el modelo de datos no está así (el independiente es proveedor y operador a la vez; el cliente empresa no tiene personas propias como cuentas); obliga a una capa de lectura que una cliente, titular y operador; aprobación y estados siguen siendo distintos por tipo, así que la ficha necesita variantes.

**Opción B: listados separados (Clientes, Proveedores, Operadores) dentro de Cuentas.** Es lo que propone el §2.
- A favor: calza con las tablas y los permisos actuales; cada listado tiene sus filtros y su ciclo de aprobación; la migración es de navegación, no de modelo.
- En contra: la misma persona puede aparecer en dos listados (titular independiente en Proveedores y en Operadores; cliente y proveedor con dos cuentas, ADR 0046); hay que enlazar las fichas entre sí para no perder el hilo.

No se decide aquí. La opción B no cierra la puerta a la A: un buscador de personas sobre las tres listas puede llegar después.

### 6.2 Etiqueta «Nunca ingresó» y lista de dispositivos

El código por correo cumple dos funciones: confirma que el correo existe y no es un bot, y autentica a la persona en cada dispositivo nuevo (no hay login con contraseña). Las cuentas creadas por la oficina, o por un proveedor para su operador, quedan con `sec_usuarios.correo_verificado_en` nulo hasta su primer ingreso (`database/migrations/2027_01_15_100100_agrega_correo_verificado_en_a_sec_usuarios.php`).

**Propuesta:** en los listados y fichas de Cuentas, una etiqueta «Nunca ingresó» cuando `correo_verificado_en` es nulo, y en la ficha una sección «Dispositivos e ingresos».

**Dónde están los datos:**
- `sec_tokens_dispositivo` (`database/migrations/2026_01_01_000071_create_sec_tokens_dispositivo_table.php`): una fila por sesión de dispositivo, con `uuid_dispositivo`, `nombre_dispositivo`, `last_used_at`, `expires_at`, `created_at` (cuándo ingresó en ese aparato) y `deleted_at` (sesión revocada). Hay una sola sesión viva por usuario y dispositivo (`EmitirTokenDispositivo`). Ya existe el caso de uso `app/Dominios/Seguridad/Aplicacion/ListarDispositivosDeUsuario.php` (sesiones vivas, para la app); para la ficha haría falta una variante del panel que incluya las revocadas, consultada siempre desde la relación del usuario.
- `ntf_dispositivos` (`2026_01_01_000035_create_ntf_dispositivos_table.php` y `2026_12_31_100000_agrega_app_y_sesion_a_ntf_dispositivos.php`): el token de push con `plataforma` (Android o iOS), `app` y `token_dispositivo_id` (la sesión). Sirve para mostrar la plataforma de cada sesión.
- `sec_aceptaciones` (`2026_01_01_000062_create_sec_aceptaciones_table.php`): la aceptación de términos y privacidad al registrarse, con `app`, `uuid_dispositivo` y `aceptado_en`. Es lo más cercano a «dónde se creó la cuenta»: el primer `uuid_dispositivo` aceptado identifica el aparato del registro.
- `sec_verificaciones_telefono` guarda los códigos enviados (`correo`, `app`, `enviada_en`, `verificada_en`), pero se limpia: no sirve como historial.

**Falta definir:** si «ingresos» es la lista de sesiones (alcanza con lo que hay) o un historial de cada ingreso con fecha (hoy no existe: una sesión repetida en el mismo aparato reemplaza la fila); si se muestra la ubicación (hoy no se guarda IP ni ciudad, y el invariante 13 limita la ubicación); y cuánto tiempo se conservan las sesiones revocadas.

### 6.3 Datos complementarios del registro

El complemento del registro en la app (los datos que ayudan a aprobar la cuenta, además de la selfie y el carnet) se puede omitir. Hay que definir cómo se ve en la ficha cuando falta:
- Una sección «Datos complementarios» con estado «Sin completar» y la lista de lo que falta, como hoy se muestran los documentos faltantes (`documentosFaltantes` en la ficha de cliente).
- Si la falta de esos datos bloquea la aprobación o solo la informa (hoy la aprobación exige selfie y documento aprobados, o el motivo de la comprobación en persona, ADR 0046 punto 19).
- Si la oficina puede completarlos desde la ficha y cómo queda marcado («cargado por la oficina», como los documentos).
