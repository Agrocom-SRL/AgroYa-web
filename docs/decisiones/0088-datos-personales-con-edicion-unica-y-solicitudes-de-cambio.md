# ADR 0088 — Datos personales con una edición única y solicitudes de cambio que aprueba un administrador

**Estado:** Aceptada, enmendada por el ADR 0093 (edición libre hasta la aprobación; ya no hay edición única) · **Fecha:** 2026-12-17 · **Decide:** el dueño · **Relacionada con:** ADR 0046 (persona única por documento, cuentas separadas), ADR 0087 paso 4 (correo y celular verificados desde el perfil). Contraparte en la app: `docs/gestion/solicitud-api-datos-personales.md` de `AgroYa`.

## Contexto

La persona (cliente u operador/proveedor) necesita corregir sus datos personales si se equivocó al registrarse, sin que los datos verificados queden abiertos a cambios sin control. `PATCH /api/cuenta/mis-datos` dejaba editar nombres y apellidos sin límite hasta la aprobación, y el documento nunca.

## Decisión

1. **Una edición única directa** de nombres, apellidos y documento de identidad: `PUT /api/cuenta/datos`. Se gasta en la misma transacción que guarda, con la fila de la cuenta bloqueada (`sec_usuarios.datos_editados_en`); la segunda responde `409 edicion_agotada`. Editar nombres o apellidos por `PATCH /api/cuenta/mis-datos` también la gasta.
2. **Después, cada cambio es una solicitud**: `POST /api/cuenta/datos/solicitudes` con `motivo` y los `datos` propuestos. Se guarda en `sec_solicitudes_cambio_datos` con los datos de antes y los propuestos (solo lo que cambia). A lo sumo una `pendiente` por cuenta (`409 solicitud_abierta`); antes de usar la edición responde `409 edicion_disponible`; sin diferencias, `422 sin_cambios`.
3. **Estados:** `pendiente` → `aprobada` | `rechazada` (tabla en `EstadoDeSolicitudDeCambio`, terminales). Solo `MaquinaEstadosSolicitudCambioDatos` (`Seguridad/Aplicacion/MaquinaEstados`) crea la solicitud y cambia su estado (invariante 7). Aprobar aplica los datos propuestos; rechazar guarda `motivo_rechazo`, visible para la persona. Resolver no gasta ni devuelve la edición única.
4. **El servidor decide el estado**: `GET /api/cuenta/datos` entrega `datos`, `puede_editar`, `edicion_usada_en`, `puede_solicitar` y `solicitud` (la pendiente o la última resuelta).
5. **La cuenta en revisión no se bloquea**: ninguna de estas rutas exige la cuenta aprobada. La revisión solo bloquea publicar u operar (invariante 16).
6. **Correo y celular quedan fuera**: se cambian verificándolos con un código o con Firebase (ADR 0087, paso 4: `POST /api/cuenta/correo/verificacion` y `/confirmar`, `POST /api/cuenta/telefono/verificacion/firebase`). No se duplica esa verificación; `GET /api/cuenta/datos` los muestra solo para lectura.
7. **La persona es compartida** por la cuenta de cliente y la de proveedor de la misma gente (ADR 0046): el cambio se ve en las dos, pero la edición se gasta solo en la cuenta que la usó. Un documento de otra persona responde `422 documento_en_uso`.

## Diferencias con la propuesta de la app

- La app proponía que la solicitud llevara solo un motivo y que el administrador editara los datos a mano; manda la regla del dueño: la solicitud lleva los datos propuestos y aprobar los aplica.
- Estados `pendiente | aprobada | rechazada` en lugar de `pendiente | en_revision | resuelta`, con `motivo_rechazo`.
- `nombres` y `apellidos` separados y `documento_identidad {tipo, numero}` en lugar de `nombre` y `documento`; `correo` y `telefono` no son editables aquí; `empresa` queda fuera (ver pendientes).
- El cuerpo de `POST /api/cuenta/datos/solicitudes` es `{motivo, datos}` y responde `{solicitud}` con `id`, `datos_anteriores`, `datos_propuestos`, `motivo_rechazo` y `resuelta_en`.

## Consecuencias y pendientes

- **Hecho (segundo paso):** cola del panel en `/panel/solicitudes-datos` (Atención › Cambios de datos): lista con las pendientes primero y filtro por estado, ficha con la persona, su cuenta, el motivo y el antes y el después campo por campo, aprobar y rechazar con motivo obligatorio (`POST .../aprobar` y `.../rechazar`), las dos por `ResolverSolicitudDeCambioDeDatos`; una ya resuelta responde 409. Permisos `seguridad.solicitud_datos.ver` y `seguridad.solicitud_datos.resolver` (el administrador los tiene siempre; los demás roles, si se los asigna en /panel/roles).
- **Hecho:** al resolver, el caso de uso anuncia `SolicitudDeCambioDeDatosResuelta` (tras confirmar) y `Notificaciones` avisa solo a la cuenta que la envió, en la bandeja y por push (canal y categoría `cuenta`): tipos `cambio_de_datos_aprobado` y `cambio_de_datos_rechazado`, recurso `solicitud_cambio_datos` con el id de la solicitud. El motivo del rechazo va en el texto de la bandeja; el push lleva un texto genérico, como los demás. El panel muestra en el menú un contador de las pendientes.
- Pendiente: aviso a la campana del panel al crear una solicitud (hoy solo el contador del menú).
- Datos de la empresa (razón social, documento fiscal): pendiente de decidir si entran.
- Si una cuenta ya aprobada cambia nombre o documento en su edición única, la aprobación no se reabre: pendiente de decidir con el dueño.

## Enmienda (2026-12-17, ADR 0093)

La edición única (puntos 1 y 2) se reemplaza: mientras la cuenta no está aprobada, `PUT /api/cuenta/datos` edita nombres, apellidos y documento sin límite y el celular se edita libre siempre; aprobada, los tres datos personales van por solicitud (`409 requiere_solicitud`). `datos_editados_en` ya no se usa. El registro pide la cédula y crea la persona. Detalle en `0093-edicion-libre-de-datos-hasta-la-aprobacion-y-cedula-en-el-registro.md`.
