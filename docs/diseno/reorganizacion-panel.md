# Reorganización del panel: Cuentas, Verificación y Atención

**Estado:** plan aprobado por el dueño el 2026-12-18 y ajustado el mismo día con el análisis de las dos apps; lo registra el [ADR 0096](../decisiones/0096-reorganizacion-del-panel-cuentas-verificacion-atencion.md). Se ejecuta por fases (§5); cada fase entra en un PR propio contra `develop`, con sus pruebas, y deja el panel usable.

Los principios son alta cohesión y bajo acoplamiento: cada módulo de dominio escribe sus tablas y se consulta por contrato; el menú agrupa por tarea de la oficina, no por módulo de código.

## 1. Problema actual

### 1.1 Inventario del sidebar

El menú vive en la base (`sec_menus`), lo siembra `database/seeders/Catalogo/SecMenuSeeder.php` (método `run()`, líneas 105 a 179), sus textos están en `lang/es/menu.php` y sus rutas en `rutas-panel.php` de cada módulo (`app/Dominios/<Modulo>/Infraestructura/Http/`), que `routes/web.php` carga dentro del grupo de middleware del panel. El tono de cada módulo en la matriz de permisos sale de `app/Dominios/Seguridad/Infraestructura/Http/Presentacion/ColorDeModulo.php`, y la matriz agrupa los permisos por el ítem del menú del que cuelgan (`app/Dominios/Seguridad/Aplicacion/CatalogoDePermisos.php::arbolDeConcesiones()`).

| Módulo (clave) | Ítem (clave) | Etiqueta | Ruta | Permiso del ítem | Controlador |
|---|---|---|---|---|---|
| Inicio (`inicio`) | `tablero` | Tablero | `panel.dashboard` (`/panel/dashboard`) | `seguridad.dashboard.ver` | `Seguridad/…/Web/DashboardController` |
| | `mapas` | Mapas | `panel.inicio.mapa.index` (`/panel/inicio/mapa`) | `solicitudes.solicitud.ver` | `Solicitudes/…/Web/InicioMapaController` |
| Mercado (`solicitudes`) | `metricas` | Métricas del mercado | `panel.metricas.index` | `metricas.panel.ver` | `Metricas/…/Web/MetricasController` |
| | `solicitudes` | Solicitudes | `panel.solicitudes.index` | `solicitudes.solicitud.ver` | `Solicitudes/…/Web/SolicitudesController` |
| | `calificaciones` | Calificaciones | `panel.calificaciones.index` | `calificaciones.calificacion.ver` | `Calificaciones/…/Web/CalificacionesController` |
| | `cultivos` | Cultivos | `panel.cultivos.index` | `solicitudes.cultivo.ver` | `Solicitudes/…/Web/CultivosController` |
| | `sanciones` | Penalizaciones | `panel.sanciones.index` | `calificaciones.sancion.ver` | `Calificaciones/…/Web/SancionesController` |
| Proveedores (`proveedores`) | `proveedores` | Cuentas (hoy se llama así el listado de proveedores) | `panel.proveedores.index` | `proveedores.proveedor.ver` | `Proveedores/…/Web/ProveedoresController` (+ `AprobacionController`) |
| | `operadores` | Operadores | `panel.operadores.index` | `proveedores.operador.ver` | `Proveedores/…/Web/OperadoresController` (+ `AprobacionController`) |
| | `drones_flota` | Drones | `panel.drones-flota.index` | `flota.dron.ver` | `Flota/…/Web/DronesController` |
| | `documentos` | Documentos | `panel.documentos.index` | `proveedores.documento.ver` | `Proveedores/…/Web/DocumentosController` |
| Atención (`atencion`) | `clientes` | Clientes | `panel.clientes.index` | `solicitudes.cliente.ver` | `Solicitudes/…/Web/ClientesController` |
| | `reclamos` | Reclamos | `panel.reclamos.index` | `reclamos.reclamo.ver` | `Reclamos/…/Web/ReclamosController` |
| | `soporte` | Soporte | `panel.soporte.index` | `soporte.ticket.ver` | `Soporte/…/Web/TicketsController` |
| | `reportes_chat` | Reportes del chat | `panel.reportes-chat.index` | `negociacion.reporte.ver` | `Negociacion/…/Web/ReportesDelChatController` |
| | `solicitudes_datos` | Cambios de datos | `panel.solicitudes-datos.index` | `seguridad.solicitud_datos.ver` | `Verificacion/…/Web/SolicitudesCambioDatosController` (F2a) |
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
5. **«Proveedores» y «Operadores» listan a la misma persona.** El independiente es titular y operador a la vez, y aparece en los dos listados con dos aprobaciones. El ítem «Proveedores» expone una tabla interna (`prv_proveedores`) como si fuera un tipo de cuenta, y el registro de la app no pide el tipo de proveedor (el servidor guarda `independiente`).
6. **Clientes vive en Atención, lejos de las demás cuentas.** Clientes y operadores son cuentas con el mismo ciclo (alta, verificación, aprobación, suspensión, cambio de celular y de correo), pero una está en Atención y los operadores en Proveedores. Atención mezcla «quién es la persona» con «qué pidió».

## 2. Estructura objetivo

| Módulo | Ítems | Qué agrupa |
|---|---|---|
| **Inicio** | Tablero, Mapa | Igual que hoy. |
| **Mercado** | Solicitudes, Métricas, Calificaciones, Sanciones, Cultivos | Igual que hoy, con Solicitudes primero. |
| **Cuentas** (nuevo) | Clientes, Propiedades, Operadores, Drones | Una fila por cuenta de app, más las propiedades del cliente y los drones del operador. Cada ficha sigue el principio rector (§2.1). |
| **Verificación** (nuevo) | Documentos, Fotos de drones, Cambios de datos | Las bandejas de aprobación: selfie y documento de las dos apps, fotos de drones y cambios de datos de la cuenta. |
| **Atención** | Soporte, Reclamos, Reportes del chat | Lo que las personas piden o reportan, con el filtro «Cliente / Operador» y avisos de respuesta. |
| **Seguridad** | Usuarios, Roles, Bitácora | Igual que hoy. |
| **Sistema** | Organización, Notificaciones, Configuración | Igual que hoy, sin el informe retirado. |

El ítem «Proveedores» no existe como concepto visible. La tabla `prv_proveedores` sigue por dentro (ofertas, drones, calificaciones y bloqueos apuntan a ella) y el contrato de la API no cambia. El módulo raíz `proveedores` desaparece del riel; su fila se renombra (§3.1) para que los ítems conserven su id, su permiso y su bitácora.

### 2.1 Principio rector y secciones de la ficha

Todo lo que la persona crea o ve en las apps se puede ver en el panel. Cada ficha de cuenta tiene: Datos y empresa de referencia · Verificación y documentos · Propiedades (cliente) o Drones y operadores vinculados (operador) · Solicitudes u ofertas · Calificaciones y sanciones · Bloqueos del chat · Dispositivos y sesiones (de `sec_tokens_dispositivo` y `ntf_dispositivos`, con un botón para cerrar una sesión, auditado) · Notificaciones y disponibilidad (`ntf_preferencias_avisos` y `neg_preferencias`; del operador, disponibilidad y filtros de departamentos y hectáreas) · Términos aceptados (`sec_aceptaciones`) · Eliminación de cuenta (`sec_eliminaciones`).

Hoy el panel no muestra: sesiones, aceptaciones, eliminaciones, preferencias, disponibilidad, filtros del operador, bloqueos, fotos del terreno, foto de perfil ni la lista de propiedades. Tampoco muestra las reprogramaciones y rescisiones mutuas, que además las apps no usan: son API sin uso en las apps, a revisar.

### 2.2 Propiedades

Ítem de Cuentas en `/panel/cuentas/propiedades`: listado, filtros por departamento y provincia, mapa y ficha con datos, punto en el mapa, cliente dueño, fotos del terreno y solicitudes de esa propiedad. La propiedad es del cliente igual que el dron es del operador. No hay control de duplicados: no se marca ni se bloquea nada por cercanía.

### 2.3 Atención responde a las personas

- Aviso por push y campana cuando soporte escribe en un reclamo (hoy no se envía).
- Aviso a quien reportó en el chat cuando la oficina resuelve el reporte («Revisamos tu reporte», sin el detalle de la sanción).
- Se quita la categoría «Reclamo» del ticket de soporte: un reclamo sobre un trabajo va solo por Reclamos. El ticket queda con consulta, problema técnico, queja y sugerencia.

### 2.4 Documentos del cliente

La app cliente pide selfie y documento en Perfil › «Verificación de identidad»; no los pide en el registro, pero sin aprobación no publica. Verificación › Documentos sirve para las dos apps.

**Operadores.** El listado muestra una fila por cuenta de la app operador, sin duplicar al independiente. La ficha del operador absorbe lo que muestra hoy la ficha del proveedor: datos, documentos, drones, aprobación y, si es encargado de una empresa, sus operadores vinculados.

**Aprobación única.** Aprobar al operador independiente (titular) aprueba en el mismo paso a su proveedor. El operador vinculado a una empresa tiene su propia aprobación.

**Empresa.** Es un dato de referencia opcional que declara la persona, en las dos apps (cliente: razón social opcional; operador: «Empresa (opcional)»). No se exige registrar la organización y no se fusionan duplicados: dos personas pueden escribir la misma empresa con variantes. El panel la muestra y permite filtrar por persona o empresa. «Propio de Agrocom» lo marca solo la oficina en el panel; las apps nunca muestran ni mencionan a Agrocom (se corrigen el nombre de dispositivo «Agrocom cliente» y los textos «administrador de Agrocom» y «equipo de Agrocom»; los textos legales donde Agrocom SRL figura como titular no cambian).

**Filtro «Cliente / Operador» de Atención.** Las dos apps se distinguen por `sec_usuarios.tipo_cuenta` (`cliente` o `proveedor`); el titular y su operador usan la misma app (flavor `operador`). «Cliente» = `cliente`, «Operador» = `proveedor` (la etiqueta visible es el nombre de la app). En Soporte se filtra por `sop_tickets.tipo_cuenta`; en Reclamos, por `rcl_reclamos.abierta_por_rol`; en Reportes del chat se confirma la columna equivalente al implementarlo y, si no existe, se resuelve por `sec_usuarios.tipo_cuenta` del autor mediante un contrato de Seguridad.

## 3. Tabla de migración por elemento

Convenciones: las rutas viejas de `GET` responden `301` a la nueva (con la misma query string) durante al menos un release; las de `POST`, `PUT` y `DELETE` no se redirigen (un `301` convierte el método en `GET`): se renombran en el mismo PR que cambia los formularios que las llaman. Los **nombres** de ruta cambian con la URL; no hace falta alias porque todas las llamadas a `route()` están en el repo y se cambian juntas (se buscan con `git grep`).

### 3.1 Menú

| Elemento | Fila actual (`sec_menus.label`) | Fila nueva | Cómo |
|---|---|---|---|
| Módulo Cuentas | `menu.proveedores.label` | `menu.cuentas.label` | Se renombra la fila (mismo id). Tono en `ColorDeModulo`: hereda `info`. |
| Módulo Verificación | — | `menu.verificacion.label` | Fila nueva; tono nuevo en `ColorDeModulo`. |
| Clientes | `menu.atencion.items.clientes` | `menu.cuentas.items.clientes` | `SecMenuSeeder::mover()` a Cuentas, orden 1. |
| Proveedores | `menu.proveedores.items.proveedores` | F1: `menu.cuentas.items.proveedores` (orden 2, transitorio). F5: se retira | En F5 se da de baja la fila (`RETIRADAS`) y sus rutas `GET` redirigen. |
| Operadores | `menu.proveedores.items.operadores` | `menu.cuentas.items.operadores` | Se mueve, orden 3 con Propiedades (4 mientras exista Proveedores). |
| Propiedades | — | `menu.cuentas.items.propiedades` | Ítem nuevo (F7), orden 2 entre Clientes y Operadores. |
| Cambios de datos | `menu.atencion.items.solicitudes_datos` | `menu.verificacion.items.solicitudes_datos` | Se mueve a Verificación, orden 3 (F1). |
| Drones | `menu.proveedores.items.drones_flota` | `menu.cuentas.items.drones` | Se mueve, orden 4 (5 mientras exista Proveedores). |
| Documentos | `menu.proveedores.items.documentos` | `menu.verificacion.items.documentos` | Se mueve a Verificación, orden 1. |
| Fotos de drones | — | `menu.verificacion.items.fotos_drones` | Ítem nuevo, orden 2. |
| Solicitudes (Mercado) | orden 2 | orden 1 | Solo el orden; Métricas pasa a 2. |

`SecMenuSeeder` ya mueve filas conservando su id (`mover()`) y da de baja las retiradas (`RETIRADAS`). Como producción no vuelve a sembrar, cada fase trae una **migración idempotente** que hace lo mismo sobre `sec_menus` (actualiza `label`, `padre_id` y `orden` por la etiqueta vieja, solo si la nueva no existe; con `down()` que lo revierte). `lang/es/menu.php` gana `cuentas` y `verificacion` y pierde `proveedores`; `tests/Unit/MenuDelPanelTest.php` fija el orden y las etiquetas.

### 3.2 Rutas

| Página | Módulo actual → nuevo | Ruta actual → nueva | Permiso actual → nuevo | Controlador / vista |
|---|---|---|---|---|
| Clientes (listado, ficha, alta) | Atención → Cuentas | `/panel/clientes…` → `/panel/cuentas/clientes…` (`panel.clientes.*` → `panel.cuentas.clientes.*`) | `solicitudes.cliente.*` (sin cambio) | `Solicitudes/…/Web/ClientesController`; vistas `solicitudes::pages.clientes.*`. La ficha deja de usar `proveedores::pages._documentos-sujeto` y usa el parcial que publica Verificación (F2a). |
| Proveedores (transitorio) | Proveedores → Cuentas (F1) → sin ítem (F5) | F1: `/panel/proveedores…` → `/panel/cuentas/proveedores…`. F5: `GET` con `301` a la ficha del operador titular | `proveedores.proveedor.*` (sin cambio) | `Proveedores/…/Web/ProveedoresController`, `AprobacionController` (`/espera`, `/resolver`). En F5 su contenido pasa a la ficha del operador. |
| Operadores | Proveedores → Cuentas | `/panel/operadores…` → `/panel/cuentas/operadores…` | `proveedores.operador.*` (sin cambio) | `Proveedores/…/Web/OperadoresController`, `AprobacionController`; vistas `proveedores::pages.operadores.*`. En F5 la ficha absorbe la del proveedor. |
| Drones | Proveedores → Cuentas | `/panel/drones-flota…` → `/panel/cuentas/drones…` | `flota.dron.*` (sin cambio) | `Flota/…/Web/DronesController`; vistas `flota::pages.drones.*`. |
| Documentos | Proveedores → Verificación | `/panel/documentos…` → `/panel/verificacion/documentos…` | `proveedores.documento.{ver,revisar,descargar,eliminar,cargar_oficina}` → `verificacion.documento.*` (F4) | F1: sigue en `Proveedores/…/Web/DocumentosController`. F2a: pasa al módulo `Verificacion`. |
| Fotos de drones (nueva) | — → Verificación | `/panel/verificacion/fotos-drones` | `verificacion.foto_dron.ver` y `verificacion.foto_dron.revisar` (nuevos) | Controlador nuevo (lee `flo_dron_fotos` por `estado = en_revision`, con miniatura y enlace a la ficha del dron) que reutiliza `GestionarFotosDeDron`. Vista `flota::pages.fotos-drones.index` o la del módulo `Verificacion`, según el contrato definido en F2a. |
| Propiedades (nueva) | — → Cuentas | `/panel/cuentas/propiedades` | `solicitudes.propiedad.ver` (a confirmar en F7) | Controlador y vistas nuevos; lee las propiedades del cliente y sus fotos. |
| Soporte | Atención (igual) | igual | igual | `Soporte/…/Web/TicketsController::index()` gana el filtro `cuenta=cliente|proveedor`. |
| Reclamos | Atención (igual) | igual | igual | `Reclamos/…/Web/ReclamosController::index()` gana el filtro por `abierta_por_rol`. |
| Reportes del chat | Atención (igual) | igual | igual | `Negociacion/…/Web/ReportesDelChatController::index()`: filtro (§2) y aviso al resolver (F3). |
| Cambios de datos | Atención → Verificación | `/panel/solicitudes-datos…` → `/panel/verificacion/cambios-de-datos…` | `seguridad.solicitud_datos.*` (sin cambio) | `Verificacion/…/Web/SolicitudesCambioDatosController` (F1; F2a lo mueve al módulo `Verificacion`, que consulta a Seguridad por `Seguridad\Contratos\BandejaDeCambiosDeDatos`). |
| Resto (Inicio, Mercado, Seguridad, Sistema) | igual | igual | igual | Sin cambios. |

**Otros lugares que enlazan a las rutas que cambian** (buscar con `git grep -nE "panel\.(clientes|proveedores|operadores|drones-flota|documentos)\."`): `DocumentosController::RUTA_FICHA`, `app/Dominios/Notificaciones/Infraestructura/DestinoDeNotificacion.php` (ruta y permiso del destino de los avisos de documentos), el buscador global (`BuscarEnElPanel`), el tablero, las fichas cruzadas (operador → proveedor, dron → proveedor), los enlaces de correo y las pruebas de `tests/Unit` y `tests/Feature` que llaman a esas URL. Los avisos ya guardados en `ntf_*` con una URL vieja siguen funcionando por el `301`.

### 3.3 Módulo `Verificacion` y su tabla

El módulo de dominio `app/Dominios/Verificacion/` (con `Contratos/`, `Aplicacion/`, `Dominio/`, `Infraestructura/`) recibe el código de documentos de identidad que hoy vive en Proveedores: el modelo, la cola de revisión, la descarga auditada, la carga desde la oficina y el parcial de documentos de las fichas. Es el único escritor de sus tablas.

- **Tabla:** `prv_documentos` pasa a `ver_documentos`, con el prefijo `ver_` del módulo según `docs/base-de-datos/convencion.md`. La fase agrega la fila `ver_` | Verificación | documentos (y, si se mudan, las fotos de dron en revisión) a la tabla de prefijos de la convención y a `ConvencionEsquema::PREFIJOS`. La migración renombra la tabla y sus índices y claves con los nombres que fija la convención (`<tabla>_<columnas>_unique|_index|_foreign|_check`, máximo 56 caracteres) y su `down()` lo revierte.
- **Contrato:** Clientes y Proveedores consumen Verificación por una interfaz en `Verificacion/Contratos/` (documentos de un sujeto, faltantes, estado de verificación, parcial de la ficha). Ningún módulo importa vistas ni modelos de otro; `ArquitecturaModulosTest` lo vigila.
- **Vigilancia del acoplamiento:** `AcoplamientoEntreModulosTest` falla si un módulo importa `Infraestructura\Http` de otro o si una vista Blade incluye vistas con el espacio de nombres de otro módulo; las infracciones previas viven en listas de excepciones que solo pueden achicarse (una excepción que ya no existe también falla).
- **Sujeto:** `sujeto_tipo` (`cliente`, `proveedor`, `operador`) y `sujeto_id` se conservan. El catálogo de requisitos por sujeto (`config/proveedores.php`, `documentos_requeridos`) pasa a la configuración del módulo.
- **API:** el endpoint de las apps y su permiso `proveedores.documento.cargar` no cambian; solo cambia qué módulo implementa el caso de uso.

## 4. Permisos

### 4.1 Cambios

| Actual | Nuevo | Notas |
|---|---|---|
| `proveedores.documento.ver` | `verificacion.documento.ver` | Abrir la cola y el archivo en el visor. |
| `proveedores.documento.revisar` | `verificacion.documento.revisar` | Aprobar o rechazar. |
| `proveedores.documento.descargar` | `verificacion.documento.descargar` | Descargar el original (auditado). |
| `proveedores.documento.eliminar` | `verificacion.documento.eliminar` | Borrado lógico con motivo. |
| `proveedores.documento.cargar_oficina` | `verificacion.documento.cargar_oficina` | Subir desde la oficina. |
| `proveedores.documento.cargar` | **sin cambio** | Es un permiso de las apps (`config/permisos_app.php`), no del panel; la API lo sigue usando. |
| — | `verificacion.foto_dron.ver` | Ver la bandeja de fotos de drones. |
| `flota.dron.revisar_foto` | `verificacion.foto_dron.revisar` | Se unifican: un solo permiso rige la bandeja y el botón de la ficha del dron. |

### 4.2 Migración de datos de permisos y roles

El catálogo vive en `sec_permisos` (`code` único) y los otorgamientos en `sec_rol_permisos` (`rol_id`, `permiso_id`, con soft delete y unicidad sobre las filas vivas). Lo siembra `database/seeders/Catalogo/SeguridadSeeder.php` (`PERMISOS`, `PERMISOS_RETIRADOS`; el rol `administrador` recibe todo el catálogo del panel en cada corrida).

Una migración idempotente por fase, que para cada par (viejo → nuevo):

1. Crea el permiso nuevo en `sec_permisos` si no existe (`description` actualizada, `ambito = panel`, `state = true`).
2. Por cada fila viva de `sec_rol_permisos` con el permiso viejo, inserta la fila con el permiso nuevo para el mismo `rol_id` si no hay una viva (ningún rol pierde acceso).
3. Para `verificacion.foto_dron.ver` (sin equivalente), lo otorga a todo rol vivo que tenga `flota.dron.ver` o `flota.dron.revisar_foto`, además del administrador.
4. Recién después da de baja (soft delete) las filas de `sec_rol_permisos` del permiso viejo y el permiso viejo en `sec_permisos`. `down()` hace el camino inverso.

En el mismo PR: `SeguridadSeeder::PERMISOS` cambia los códigos y los viejos pasan a `PERMISOS_RETIRADOS`; cada `tienePermiso(…, 'proveedores.documento.*')` del código (fichas de cliente, proveedor y operador, el controlador de documentos, `DestinoDeNotificacion`) cambia al nuevo; `tests/Unit/Medios/DocumentosDelPanelTest.php`, `tests/Unit/Medios/EliminarDocumentoTest.php` y `tests/Unit/Seguridad/MatrizDeRolesTest.php` se ajustan. La migración se prueba contra MariaDB con `bin/probar-esquema-mariadb` y con una base que tenga un rol creado a mano con permisos parciales.

## 5. Fases

Cada fase es un PR.

### F1: menú y rutas con 301
- **Qué:** módulos Cuentas y Verificación en el menú (seeder y migración de `sec_menus`); Clientes, Proveedores (de forma transitoria), Operadores y Drones bajo Cuentas; Documentos bajo Verificación (todavía con sus permisos `proveedores.documento.*`); rutas nuevas `/panel/cuentas/…` y `/panel/verificacion/documentos`; `301` desde las viejas de `GET`; textos de `lang/es/menu.php`; tonos de `ColorDeModulo`.
- **Pruebas:** `MenuDelPanelTest`, `PaginasFueraDelMenuTest`, `PanelHomogeneoTest`, `ClavesDeIdiomaTest`, `RedaccionNeutraTest`, `ArquitecturaModulosTest`, una prueba nueva que recorra las rutas viejas de `GET` y espere `301`, y las pruebas de cada controlador movido.
- **Riesgos:** enlaces internos sin prueba (correos, avisos, buscador); se mitigan con el `301` y un `git grep` de las URL viejas en `app/`, `resources/` y `lang/`. La matriz de roles cambia de agrupación: revisar `/panel/roles/{rol}/permisos` a mano.

### F2a: módulo `Verificacion`
- **Qué:** crear `app/Dominios/Verificacion/`, mover el código de documentos desde Proveedores, renombrar `prv_documentos` a `ver_documentos` (§3.3), publicar el contrato y el parcial que consumen las fichas de Clientes, Proveedores y Operadores.
- **Pruebas:** `ArquitecturaModulosTest`, `ConvencionEsquemaTest`, pruebas de documentos del panel y de la API, migración con `bin/probar-esquema-mariadb` (el `down()` restituye el nombre).
- **Riesgos:** consultas o vistas con el nombre viejo de la tabla (buscar con `git grep prv_documentos`); la API de las apps no debe cambiar de comportamiento.

### F2b: bandeja de fotos de drones
- **Qué:** `/panel/verificacion/fotos-drones` con los permisos `verificacion.foto_dron.ver` y `.revisar`, creados y otorgados por migración (§4.2, paso 3); mientras no llegue F4, el botón de la ficha conserva `flota.dron.revisar_foto`.
- **Pruebas:** solo fotos `en_revision`, sin drones dados de baja, revisión con y sin permiso, `EscapePropsBladeTest`.
- **Riesgos:** exponer fotos sin permiso (misma ruta de archivo con su control de acceso); doble revisión simultánea de la misma foto (la revisión debe ser idempotente).

### F3: Atención
- **Qué:** filtro «Cliente / Operador» en Soporte, Reclamos y Reportes del chat, con contador por opción; aviso por push y campana cuando soporte escribe en un reclamo; aviso a quien reportó cuando se resuelve un reporte del chat («Revisamos tu reporte», sin el detalle de la sanción); se quita la categoría «Reclamo» del ticket (queda consulta, problema técnico, queja y sugerencia).
- **Pruebas:** unitarias de cada consulta filtrada, de cada aviso (destinatario y texto sin el detalle de la sanción) y de la validación de categorías; `PanelHomogeneoTest`.
- **Riesgos:** filas viejas sin el dato (`app` nulo en tickets antiguos): cuentan en «Todos» y en ninguna opción; tickets existentes con la categoría retirada (se conservan y se muestran, sin ofrecerla al crear).

### F4: permisos
- **Qué:** `proveedores.documento.*` → `verificacion.documento.*` y unificación de `flota.dron.revisar_foto` con `verificacion.foto_dron.revisar`, con la migración de §4.2.
- **Pruebas:** `MatrizDeRolesTest`, `RolesDelPanelTest`, pruebas de documentos y de la bandeja, prueba de la migración (un rol con permisos parciales conserva exactamente su acceso).
- **Riesgos:** un rol que pierde acceso si se borra antes de copiar (por eso el orden copiar → dar de baja); la guarda anti-escalada de `AsignarPermisosRol` puede bloquear la edición de un rol si el editor no recibió el permiso nuevo, y la migración lo resuelve copiando a todos los roles por igual.

### F5: ficha única de Operadores y aprobación única
- **Qué:** el listado Operadores muestra una fila por cuenta de la app operador; la ficha absorbe datos, documentos, drones, aprobación y, para el encargado de una empresa, sus operadores vinculados; aprobar al independiente aprueba también a su proveedor en el mismo paso (un solo caso de uso transaccional, con una sola entrada en la bitácora por cuenta); el ítem Proveedores sale del menú y sus rutas `GET` responden `301` a la ficha del operador titular.
- **Pruebas:** aprobación única (el titular independiente aprueba a ambos; el vinculado a empresa se aprueba por separado), listado sin duplicados, `301` de cada ruta `GET` de Proveedores, `MenuDelPanelTest`.
- **Riesgos:** proveedores sin operador titular visible (por ejemplo los creados por la oficina): definir en el PR a qué ficha redirigen y cubrirlo con una prueba; las rutas `POST` de Proveedores se renombran junto con los formularios.

### F6: secciones de la ficha de cuenta
- **Qué:** las secciones del principio rector (§2.1) que hoy faltan, en las fichas de Clientes y Operadores: Dispositivos y sesiones (nombre y plataforma, creación, último uso, vencimiento y revocación; vivas y revocadas; botón para cerrar una sesión, auditado), Notificaciones y disponibilidad, Bloqueos del chat, Términos aceptados, Eliminación de cuenta, foto de perfil y, en el operador, disponibilidad y filtros de departamentos y hectáreas; además la etiqueta «Nunca ingresó» (`correo_verificado_en` nulo) y «Datos complementarios» con «Sin completar» (solo informa, no bloquea la aprobación).
- **Dónde están los datos:** `sec_tokens_dispositivo` (una sesión viva por usuario y dispositivo; `ListarDispositivosDeUsuario` da las vivas y el panel necesita una variante con las revocadas), `ntf_dispositivos`, `ntf_preferencias_avisos`, `neg_preferencias`, `sec_aceptaciones` y `sec_eliminaciones`.
- **Pruebas:** etiqueta con y sin `correo_verificado_en`, lista de sesiones con una revocada, cierre de sesión con su entrada en la bitácora, ficha sin datos complementarios, permisos de cada sección.
- **Riesgos:** no se guarda IP ni ciudad y el invariante 13 limita la ubicación: ninguna sección la muestra ni la agrega.

### F7: Cuentas › Propiedades
- **Qué:** `/panel/cuentas/propiedades` (§2.2) con listado, filtros por departamento y provincia, mapa y ficha con datos, punto, cliente dueño, fotos del terreno y solicitudes; la sección Propiedades de la ficha del cliente enlaza aquí. Sin control de duplicados.
- **Pruebas:** listado y filtros, ficha con fotos y solicitudes, permiso del ítem, ausencia de cualquier marca por cercanía.
- **Riesgos:** fotos del terreno sin control de acceso (misma ruta de archivo con permiso); mapa sin clave de Google (aviso «Mapa no disponible»).

### F8: empresa opcional en el registro
- **Qué:** campo opcional de empresa en el registro y en «Mis datos» (cliente: razón social; operador: «Empresa (opcional)»), primero en la API de `agroya-web` y su contrato, y después en las dos apps; el panel lo muestra en las fichas y lo usa en el filtro de Clientes y de Operadores. Solo la oficina marca «Propio de Agrocom».
- **Pruebas:** contrato OpenAPI y ejemplos, validación del campo opcional, prueba de que ninguna respuesta de las apps expone «Agrocom».
- **Riesgos:** el cambio de contrato debe publicarse antes que las apps; las apps ya publicadas no envían el campo, así que es opcional y con respuesta compatible.

## 6. Decisiones

El dueño cerró el 2026-12-18 las preguntas del plan y las ajustó con el análisis de las dos apps. El ADR 0096 las registra.

1. **Modelo de cuentas: listados separados.** Cuentas lista Clientes, Operadores y Drones. No hay vista «Personas» con organización, y el panel no tiene un ítem «Proveedores»; el proveedor es un dato interno que la ficha del operador muestra.
2. **Tipo de proveedor.** No lo declara la persona al registrarse ni lo pregunta la app; lo marca la oficina en el panel («Propio de Agrocom»). El registro no pide registrar la organización.
3. **Empresa.** Dato de referencia opcional que declara la persona, en las dos apps; no se fusionan duplicados; el panel la muestra y filtra por persona o empresa. Las apps nunca mencionan a Agrocom.
4. **Aprobación.** Una sola por cuenta: el titular independiente aprueba a su proveedor en el mismo paso; el operador vinculado a una empresa tiene la suya.
5. **Documentos de identidad.** Módulo de dominio `Verificacion` (§3.3), con la tabla `ver_documentos`. Clientes y Proveedores lo consumen por contrato.
6. **Permisos.** `proveedores.documento.*` pasa a `verificacion.documento.*`; `flota.dron.revisar_foto` se unifica con `verificacion.foto_dron.revisar`; se agrega `verificacion.foto_dron.ver` (§4).
7. **«Nunca ingresó» y sesiones.** La etiqueta y la lista de sesiones (vivas y revocadas, con cierre auditado) entran; no hay historial de ingresos ni ubicación.
8. **Datos complementarios.** La sección informa lo que falta y no bloquea la aprobación, que sigue exigiendo selfie y documento aprobados (o el motivo de la comprobación en persona, ADR 0046 punto 19).
9. **Propiedades.** Ítem de Cuentas con fotos del terreno; sin control de duplicados.
10. **Atención.** Avisos de respuesta en reclamos y reportes del chat; sin categoría «Reclamo» en el ticket.
11. **Documentos del cliente.** Se piden en Perfil › «Verificación de identidad»; Verificación › Documentos sirve para las dos apps.
12. **Las apps no mencionan a Agrocom.** Se corrigen los textos y el nombre de dispositivo; los textos legales no cambian.

## 7. Matriz apps ↔ panel

| Función de la app | Dónde se ve en el panel (fase) |
|---|---|
| Datos de la cuenta, foto de perfil, empresa | Ficha de Clientes u Operadores (F6, F8) |
| Selfie y documento de identidad | Verificación › Documentos y la ficha (F2a) |
| Propiedades del cliente y fotos del terreno | Cuentas › Propiedades y ficha del cliente (F7) |
| Drones y sus fotos | Cuentas › Drones; Verificación › Fotos de drones (F2b) |
| Solicitudes, ofertas, trabajos | Mercado › Solicitudes y ficha de la cuenta (F6) |
| Calificaciones y penalizaciones | Mercado › Calificaciones y Sanciones; ficha (F6) |
| Bloqueos del chat y reportes | Ficha (F6); Atención › Reportes del chat (F3) |
| Soporte y reclamos | Atención › Soporte y Reclamos, con avisos de respuesta (F3) |
| Cambio de celular, correo o datos | Verificación › Cambios de datos (F1) |
| Sesiones y dispositivos | Ficha › Dispositivos y sesiones, cierre auditado (F6) |
| Preferencias de avisos, disponibilidad y filtros del operador | Ficha › Notificaciones y disponibilidad (F6) |
| Términos aceptados | Ficha › Términos aceptados (F6) |
| Eliminación de cuenta | Ficha › Eliminación de cuenta (F6) |
| Reprogramaciones y rescisiones mutuas | Sin uso en las apps: API a revisar |
