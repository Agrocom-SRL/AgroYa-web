# Estado de la API

> **Vigente desde el ADR 0089 (2026-12-17):** el código de acceso llega **solo por correo**. El SMS, Firebase Phone Auth y
> sus rutas (`/api/verificacion-celular/firebase`, `/api/cuenta/telefono/verificacion*`) se retiraron; `iniciar` recibe
> `correo` y `app`, el ingreso y el registro canjean el token del correo, y el celular es un dato de contacto obligatorio
> sin verificar. Las altas (operador desde la app, y cliente, proveedor y operador desde el panel) exigen `email`. Donde
> el texto de abajo hable de SMS, Firebase o celular verificado, manda esta nota.

Qué está hecho en `agroya-web` para las apps móviles (`cliente` y `operador` de `agroya`) y qué falta. La fuente de verdad funcional es `docs/especificacion/marketplace.md`; el contrato técnico es `docs/api/openapi.yaml`, generado desde el código (ADR 0014).

## Hecho

### Dominio del marketplace

| Área | Qué existe en la API | Decisión |
|---|---|---|
| Proveedores y flota | Registro público de proveedor con datos de la persona y del dron, operadores, documentos, drones con dueño y fotos, equipos; aprobación y reenvío tras un rechazo. | ADR 0028, 0029, 0032, 0036, 0042 |
| Solicitud | Terrenos del cliente (con departamento y provincia del catálogo oficial más municipio), solicitud idempotente por `uuid_cliente` con precio por hectárea propuesto, estimación, apertura al mercado (exige ubicación y la congela), cambio de precio y cancelación sin penalidad. La solicitud no vence sola y la fecha deseada es opcional. | ADR 0027, 0034, 0037, 0045 |
| Ubicación | Catálogo oficial de Bolivia de solo lectura (9 departamentos y 112 provincias con código INE) en `GET /api/catalogos/ubicaciones`, sin token. | ADR 0045 |
| Negociación | Mapa de solicitudes abiertas con filtros, ofertas y contraofertas por rondas, adjudicación atómica que requiere red, vencimiento de ofertas (`negociacion:procesar`; la solicitud no vence), rescisión con penalización tras adjudicar y reputación sin sanciones automáticas. El total estimado lo calcula el servidor y es de solo lectura; cada parte puede explicar su precio con una justificación de hasta 500 caracteres (en la solicitud del cliente y en cada oferta); el comparador del cliente se ordena y filtra por precio, total, calificación, tipo de proveedor y capacidad del dron. | ADR 0030, 0038, 0041, 0049 |
| Chat y avisos | Chat entre cliente y proveedor adjudicado con cursor y preferencias de aviso por hectáreas mínimas. La API no recibe inicio, avance, fotos de avance, cierre del operador ni ubicación: la ejecución salió de la API (ADR 0052) y las tablas `neg_avances`, `neg_evidencias`, `neg_ubicaciones`, `neg_pagos_confirmados` y `neg_precios_finales_confirmados` se eliminaron. | ADR 0040, 0041, 0052 |
| Calificación y reclamos | Calificación bidireccional (el cliente ve las reseñas que le dejan los proveedores, ADR 0051), reporte de una calificación abusiva, reclamos con mensajes, retiro y una apelación, y métricas. | ADR 0031, 0033, 0034, 0039 |
| Servicios del proveedor | `GET /api/proveedores/mi/servicios`: los servicios adjudicados al proveedor (titular) o a un equipo en el que la cuenta es operador, en `adjudicada`, `en_ejecucion`, `finalizada`, `calificada`, `en_reclamo` y `cancelada` por rescisión, con el contacto del cliente y `puede_calificar_cliente`. Reemplaza al pull `GET /api/sync/catalogo`; ya no hay `POST /api/sync` ni `POST /api/evidencias`. | ADR 0052; especificación §10.3 |
| Cierre y rescisión | El cliente finaliza un servicio adjudicado (`POST /api/solicitudes/{id}/finalizar`, monto final = hectáreas solicitadas por precio acordado) y cualquiera de las partes lo rescinde con motivo y penalización (`POST /api/solicitudes/{id}/rescindir`); `cancelar` y `cancelar-proveedor` responden `usar_rescindir`. | ADR 0052 |
| Roles del panel | El panel parte de un solo rol, `administrador` (id 1, rol del sistema: todos los permisos del panel, matriz fija, no se elimina); el administrador crea, edita y elimina más roles en /panel/roles (`seguridad.rol.crear|editar|eliminar`, reservados). Los permisos reservados al administrador no se asignan a ningún otro rol y los sensibles se asignan con aviso. Una cuenta de panel tiene un solo rol. Los roles `cliente`, `proveedor` y `operador` son de ámbito `app` y siguen vivos solo hasta la fase del contrato del token. | ADR 0046 |
| Cuentas por app | `sec_usuarios.tipo_cuenta` vale `panel`, `cliente` o `proveedor` y una cuenta tiene un solo tipo. El panel autentica solo cuentas `panel` y el token de dispositivo se emite solo a cuentas de app. `POST /api/auth/token` recibe `app` (`cliente` o `proveedor`; `operador` es alias) y responde `403 tipo_de_cuenta_incorrecto` con el tipo de la cuenta si no coincide; una cuenta de panel recibe el mismo rechazo que una credencial inválida. Mientras la app no envíe `app`, el tipo se deduce de la cuenta, y el rol sigue viajando como alias hasta el contrato del token. «Ver como» solo sobre cuentas de panel; el portal web del cliente y su guard se retiraron. | ADR 0046 |
| Persona única, teléfono y correo | `sec_personas` identifica a la persona por su documento normalizado; una persona tiene a lo sumo una cuenta de cliente y una de proveedor. El teléfono de la cuenta (`sec_usuarios.telefono`, E.164 con Bolivia por defecto) y el correo son únicos por tipo de cuenta: el mismo teléfono puede estar en una cuenta de cliente y en una de proveedor, nunca en dos del mismo tipo. Si el teléfono o el documento ya tienen una cuenta de ese tipo, el registro responde `409 cuenta_ya_registrada` sin datos de nadie, con un tope de 5 por hora por IP, por teléfono y por documento (después, `429`). El login acepta el teléfono. Hoy el registro verifica el teléfono con la verificación inversa del ADR 0071; por implementar (ADR 0082, etapa 1): el servidor envía el código por SMS o correo (ADR 0086) y crea la cuenta recién con el código verificado, sin usuario ni contraseña. | ADR 0046, ADR 0082 |
| Estado de la cuenta y compuerta | El cliente sigue el mismo ciclo de aprobación que proveedores y operadores (`pendiente → aprobado ⇄ suspendido`, `rechazado`, `baja`), con historial de autor, motivo y momento; nace `pendiente` y la oficina lo aprueba o rechaza desde su ficha (`solicitudes.cliente.aprobar`). Una cuenta de app que no está aprobada entra, ve sus pantallas y arma terrenos y borradores, pero publicar una solicitud (cliente), aceptar o contraofertar (cliente y proveedor) y ofertar (proveedor) responden `403 cuenta_no_aprobada` con el estado y lo que falta; rechazar y retirar no se frenan. Distinto de `proveedor_no_habilitado` (falta un equipo apto). Un proveedor no oferta sobre lo publicado por su propia cuenta de cliente ni por otra cuenta de la misma persona (`persona_id`). | ADR 0046 |
| Verificación de identidad del cliente | `GET /api/verificacion`, `PUT /api/verificacion/selfie` y `PUT /api/verificacion/documento` (ADR 0060): selfie con la cámara y documento en `prv_documentos` (sujeto `cliente`), con los mismos `siguiente_paso` y `documentos_faltantes` del proveedor; el panel revisa cada foto y aprueba al cliente con su verificación o «verificada por la oficina»; el rechazo de una foto avisa a la cuenta. |
| Códigos, recuperación y eliminación de cuenta | Códigos de un solo uso (`sec_codigos_verificacion`) solo por `correo` (ADR 0089); `POST /api/auth/recuperar` y `/confirmar`, cambio de contraseña (`POST /api/cuenta/contrasena/codigo`, `PUT /api/cuenta/contrasena`), verificación del teléfono (`POST /api/cuenta/telefono/verificacion` y `/confirmar`), contraseña de 4 caracteres con bloqueo temporal del login, renovación del token (`POST /api/auth/renovar`), `siguiente_paso` del registro en `GET /api/proveedores/mi` (`subir_documentos`, `registrar_dron`, `subir_fotos_dron`, `en_revision`, `corregir`, `suspendido`, `baja`, `listo`), `Retry-After` en todo `429` con intervalo de 30 s entre códigos del mismo canal, y eliminar mi cuenta (`GET/POST /api/cuenta/eliminacion`, `/codigo`, `/cancelar`; gracia de 7 días, `eliminacion` en la sesión de `/auth/token`, `/auth/sesion` y `/auth/renovar`, y tarea `cuentas:ejecutar-eliminaciones`). El código sale por `Notification` con el SMTP del panel (ADR 0089). | ADR 0046, 0047 |
| Paginación por cursor de las listas | `GET /api/ofertas`, `/api/terrenos`, `/api/notificaciones`, `/api/solicitudes/{id}/ofertas` y `/api/clientes/mi/contactos` aceptan `cursor` (opaco) y `limite` (20 por defecto, 50 como máximo; fuera de rango responde `422`) y devuelven `siguiente_cursor` (nulo al llegar al final) junto a su lista de siempre. Compatibilidad: sin `cursor` ni `limite` responden exactamente como antes, sin `siguiente_cursor`. Orden estable con el `id` de desempate (`PaginaPorCursor`): ofertas del proveedor por `id` descendente; terrenos por nombre; avisos por fecha descendente (con cursor ya no van los no leídos primero, para que el cursor no repita ni salte filas); el comparador y los contactos paginan sobre el orden ya calculado. El chat (`GET /api/solicitudes/{id}/mensajes`) suma `antes` (id del mensaje; `0` = los últimos) para traer los más viejos con el mismo orden y forma y devuelve `cursor_antes` (nulo si no hay más viejos). `GET /api/solicitudes` suma `resumen` (`hectareas_fumigadas`, `hectareas_por_mes` de los últimos 12 meses, `conteos` `todas`/`activas`/`terminadas`) calculado sobre todas las solicitudes del cliente, y en cada fila `oferta_adjudicada` (proveedor y su teléfono, solo con oferta adjudicada), `puntaje_cliente` y `ofertas_vigentes`. | |
| Retiro de la operación interna | El alcance de finanzas, inventario y mantenimiento de flota no forma parte del marketplace; sus endpoints y esquemas no están en el contrato. | ADR 0035 |

### Contrato

- `docs/api/openapi.yaml` se regenera con `composer openapi` y coincide con el código: 106 operaciones documentadas, ninguna ruta de `/api` sin documentar ni documentada sin ruta, y la seguridad declarada coincide con la que exigen las rutas.
- La sección 10 de la especificación lista las rutas reales y el prefijo `/api`; `GET /api/proveedores/mi/servicios` reemplaza a la sincronización del lote.
- Los campos que pueden ser nulos y apuntan a un esquema se declaran con `allOf` y `nullable: true`; el esquema de entrada de terrenos (`TerrenoEntrada`) es distinto del de salida.
- `docs/api/ejemplos/` guarda 107 intercambios reales (petición y respuesta) de 62 operaciones, capturados con `bin/generar-ejemplos` contra una MariaDB desechable. Cubren éxito, validación, recurso ajeno (404), rol equivocado (403), token ausente o revocado (401), reintento idempotente, finalizar y rescindir. El formato está en `docs/api/ejemplos/README.md`.

### Pruebas de contrato

Corren siempre en CI (son parte del humo del selector de impacto):

- `tests/Feature/Contrato/RutasDelContratoTest.php`: las rutas registradas y las documentadas son la misma superficie.
- `tests/Unit/Contrato/EjemplosDeApiTest.php`: cada ejemplo corresponde a una operación del contrato, su estado HTTP está documentado, sus cuerpos cumplen los esquemas (sin campos sin documentar, con nullables y enums respetados), ningún ejemplo guarda una credencial viva y hectáreas, litros y montos viajan como decimal exacto en cadena. Además verifica que que un registro inválido no frena el resto.
- Las apps pueden usar los mismos fixtures en sus pruebas de contrato: son lo que el servidor devuelve de verdad.

### Endurecimiento

- `laravel/framework` sube a 13.43 y `larastan/larastan` a 3.15; PHPStan (nivel 6) pasa sin errores y sin baseline.
- Las referencias a documentos y módulos inexistentes (`docs/legacy`, `docs/negocio`, los planes de sprint y los módulos comerciales, de finanzas e inventario) se apuntan a `docs/especificacion/marketplace.md` o se quitan en `README.md`, `CLAUDE.md`, `CONTRIBUTING.md`, los agentes y skills de `.claude/`, las plantillas de `prompts/`, los ADR y los comentarios del código.

## Falta

### Negociación de ofertas

El motor está implementado; lo que sigue pendiente de `negociacion-contrato.md`:

- Aviso push al sistema operativo: `POST /api/dispositivos` y `DELETE /api/dispositivos/{token}` para registrar el token de push (el aviso vive en la lista `GET /api/notificaciones`).
- `PUT /api/proveedores/perfil/foto` y `POST /api/terrenos/{id}/fotos`.
- Revisión de las fotos del dron desde el panel (`panel/drones-flota`) y la exigencia de las fotos obligatorias para aprobar el dron.

### Retiro de la ejecución (ADR 0052): lo que queda a propósito

- Las columnas `hectareas_ejecutadas`, `porcentaje_avance`, `iniciada_en`, `ultimo_avance_en` y `cierre_solicitado_en` de `sol_solicitudes_servicio` siguen: las usan el cierre por el cliente y el serializador. Se revisan cuando el contrato deje de exponer el avance.
- El estado `en_ejecucion` sigue en la máquina de estados (finaliza y se rescinde como `adjudicada`) pero nadie lo alcanza: se revisa si se quita.
- La categoría de aviso `avance` sigue en las preferencias (`GET|PUT /api/notificaciones/preferencias`) hasta que las apps dejen de enviarla.
- Los avisos `ejecucion_iniciada`, `avance_registrado`, `precio_final_confirmado` y `solicitud_reabierta` ya no se emiten; se conservan en el catálogo y en la restricción CHECK de `ntf_notificaciones` para leer los ya entregados.
- El módulo legado `Operaciones` (trabajos, sesiones, pausas, alertas, recargas) y sus tablas `ope_*` ya no tienen quien las escriba desde la API; se retiran en una tarea aparte.
- `en_reclamo`: el motivo de reclamo `evidencia_faltante` sigue en el catálogo aunque ya no haya fotos de avance.

### Cuenta y acceso

- **Código por SMS y por correo (ADR 0086, que reemplaza al 0082)**: WhatsApp se retiró del producto (paso 1). El ingreso y el registro por correo funcionan de punta a punta (paso 2). El SMS va con Firebase Phone Auth (paso 3): `iniciar` con celular responde `modo: firebase`, la app envía y valida el SMS y la API canjea el ID token en `POST /api/verificacion-celular/firebase`. Pendiente (paso 4): verificar el celular con Firebase desde el perfil y en la eliminación de cuenta.
- **Cambio de teléfono** (`POST /api/cuenta/telefono` y `/confirmar`): descrito en el ADR 0046, punto 28, sin implementar.
- **Eliminación de cuenta**: faltan la página pública `GET /eliminar-cuenta`, la solicitud desde la oficina, los correos al pedirla y al ejecutarla, la retención mínima de la selfie y el documento y el registro antifraude (ADR 0047, punto 2 de «Retención»), la redacción de los valores personales en la bitácora y la anonimización de drones, fotos del dron, equipos, integrantes y calificaciones.
- **Verificación del teléfono exigida para aprobar** (`verificacion.telefono.exigido_para_aprobar`): la sesión devuelve `usuario.telefono_verificado`, pero la aprobación todavía no lo exige.

### Endpoints de la especificación sin implementar

La especificación §10 los define y la API no los expone:

| Endpoint | Para qué | Quién lo necesita |
|---|---|---|
| `POST /api/incidencias` | Reporte de incidencia del cliente o del operador. | Las dos apps |
| `POST /api/emergencias` | SOS con aviso de máxima prioridad a soporte y al contacto de emergencia. | Las dos apps |

### Contrato y ejemplos

- 44 operaciones sin ejemplo real. Las que más importan a las apps son el alta (`clientes/registro`, `proveedores/registro`), `ofertas/{id}/rechazar`, `ofertas/{id}/retirar`, `solicitudes/{id}/mensajes/leidos`, la calificación en ambos sentidos, los reclamos (abrir, ver, mensajes, retirar, apelar), la firma y el PDF del acta, y la alta y edición de operadores, auxiliares, drones y equipos.
- El generador (`bin/lib/generar-ejemplos.php`) escribe instantes de reloj reales, así que cada regeneración cambia `creada_en`, `vence_en` y similares. Las apps no deben comparar esos valores.
- Las pruebas de contrato validan el subconjunto de OpenAPI 3 que emite swagger-php (`$ref`, `allOf`, `oneOf`, `anyOf`, `enum`, `nullable`, formatos `date`, `date-time` y `uuid`); un esquema con `discriminator` o `patternProperties` requiere extender `tests/Soporte/ContratoOpenApi.php`.

### Notificaciones

- El canal in-app (`GET /api/notificaciones`, `POST /api/notificaciones/{id}/leida`) funciona. La notificación push del sistema operativo (oferta con sonido y cuenta regresiva) no tiene proveedor ni registro de token de dispositivo en la API.

### Documentación histórica

- `docs/gestion/cola_tareas.md` es un registro cronológico de tareas con las rutas que tenían al cerrarse; no es una guía y no se reescribe.
