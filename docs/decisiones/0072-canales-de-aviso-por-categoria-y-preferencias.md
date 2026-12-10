# ADR 0072 — Canales de aviso por categoría y preferencias con interruptor general

**Estado:** aceptada, revisable · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Relacionada con:** ADR 0059 (push con FCM), ADR 0068 (sonido propio y alarma), ADR 0045 (avisos por oleadas y filtros), ADR 0064 (republicar) y ADR 0065 (editar solicitud)

## Contexto

Había cuatro categorías de push (`nuevas_solicitudes`, `ofertas`, `mensajes`, `cuenta`) y una sola preferencia real: `neg_preferencias.nuevas_solicitudes`, que apagaba el aviso entero. El dueño quiere un canal de notificación para cada caso particular y un interruptor general para activar o cancelar todo. Ejemplo: alguien no quiere aviso cuando le cancelan, pero sí cuando llega un mensaje (lo central es hablar con la otra parte y acordar el trato). Las ofertas, además, necesitan varios canales.

## Decisión

1. **Catálogo de categorías de aviso (`CategoriaDeAviso`), contrato estable con las apps.** Cada `TipoNotificacion` pertenece a una sola categoría; la función es total y una prueba falla si se agrega un tipo sin categoría. Cada categoría tiene su canal de Android, su familia de sonido, su categoría de iOS (el mismo id) y los roles a los que se ofrece.
2. **Compatibilidad.** `data.canal` y `CanalPush` (la categoría vieja: `nuevas_solicitudes`, `ofertas`, `mensajes`, `cuenta`) no cambian de valor ni de tipos: siguen siendo el filtro de `POST /api/notificaciones/leidas`. Se agrega `data.categoria` con la categoría nueva. `aps.category` de iOS pasa a ser la categoría nueva. Las apps ya instaladas que no conocen un canal nuevo caen al canal por defecto de FCM (ADR 0068, punto 7); nada se rompe. La lista cerrada de lo que sale por push sigue siendo `CanalPush::deTipo` y ahora incluye `solicitud_editada` (la categoría `cambios_de_solicitud`; antes solo vivía en la campana).
3. **Preferencias por cuenta, en el servidor, solo para el push.** Tabla `ntf_preferencias_avisos` (una fila por cuenta): `general` y la lista de categorías **apagadas**. Se guardan solo las apagadas para que una categoría nueva nazca encendida sin migrar nada. Apagar algo no borra ni oculta el aviso: sigue en la campana y en `GET /api/notificaciones`.
4. **Interruptor general.** Apagado, no suena ningún push salvo las categorías con `ignora_general`: hoy solo `cuenta` (aprobación, suspensión, restricciones, documentos), porque la persona necesita saber que perdió el acceso o que le vence un documento aunque haya silenciado el resto. `cuenta` solo se calla con su propio interruptor, y la app lo marca con `ignora_general: true`.
5. **Migración sin pérdida.** `neg_preferencias.nuevas_solicitudes = 0` pasa a la categoría `nuevas_solicitudes` apagada; la columna vieja se conserva sin uso (invariante 15). `GET/PUT /api/notificaciones/preferencias` sigue funcionando: su `nuevas_solicitudes.activo` lee y escribe ese mismo interruptor. Cambio de comportamiento aceptado: quien lo tenía apagado antes no recibía el aviso; ahora lo recibe en la campana pero sin push (los filtros del proveedor, ADR 0045, siguen decidiendo quién recibe el aviso). Las preferencias viejas `ofertas`, `mensajes`, `avance` y `calificaciones` (que impiden crear el aviso) no se tocan.
6. **API.** `GET /api/preferencias/avisos` devuelve `{general, categorias[{id, titulo, descripcion, activo, ignora_general}]}` con las categorías del rol del token; `PUT` acepta `{general?, categorias?: {id: bool}}` (parcial), responde el mismo catálogo y devuelve 422 si una categoría no existe para el rol. La app pinta lo que el servidor entrega.
7. **Corrección.** El aviso de «nueva solicitud» que emite la edición de una republicación excluye al proveedor que rescindió la solicitud origen (`republicada_de_id` y `rescindida_por = proveedor`), igual que al publicar (ADR 0064): `SolicitudEditada` trae `proveedorExcluidoId`.

## Catálogo

| Categoría | Tipos de aviso | Canal de Android | Sonido | Alarma | Roles |
|---|---|---|---|---|---|
| `nuevas_solicitudes` | `nueva_solicitud_abierta` | `nuevas_solicitudes_v2` | `agroya_nueva_solicitud` | sí | operador |
| `ofertas_recibidas` | `oferta_recibida`, `oferta_creada` | `ofertas_v2` | `agroya_oferta` | no | cliente, operador |
| `estado_de_mis_ofertas` | `oferta_rechazada`, `oferta_retirada_por_autor`, `oferta_no_adjudicada`, `oferta_vencida`, `oferta_retirada` | `estado_de_mis_ofertas_v1` | por defecto | no | cliente, operador |
| `cambios_de_solicitud` | `precio_cambiado`, `solicitud_editada`, `solicitud_reabierta` | `cambios_de_solicitud_v1` | por defecto | no | operador |
| `adjudicacion` | `solicitud_adjudicada`, `solicitud_asignada`, `solicitud_reasignada` | `adjudicacion_v1` | `agroya_oferta` | no | cliente, operador |
| `cancelaciones` | `solicitud_cancelada`, `solicitud_sin_proveedor` | `cancelaciones_v1` | `agroya_rescision` | no | cliente, operador |
| `rescisiones` | `solicitud_rescindida`, `rescision_mutua_propuesta`, `rescision_mutua_resuelta`, `penalizacion_resuelta` | `rescisiones_v1` | `agroya_rescision` | no | cliente, operador |
| `mensajes` | `mensaje_nuevo` | `mensajes_v2` | `agroya_mensaje` | no | cliente, operador |
| `trabajo` | `trabajo_iniciado`, `reprogramacion_*`, `inicio_vencido`, `solicitud_finalizada`, `calificacion_registrada` y los del modelo anterior | `trabajo_v1` | por defecto | no | cliente, operador |
| `cuenta` (crítica) | `sujeto_*`, `documento_*`, `reincidencia_aviso`, `restriccion_*`, y los del panel | `cuenta` | por defecto | no | cliente, operador |
| `soporte` | `ticket_respondido`, `ticket_creado`, `ticket_con_respuesta` | `soporte_v1` | por defecto | no | cliente, operador |

Los tipos que solo viven en la campana (panel de administración y modelo anterior de ejecución, ADR 0052) tienen categoría pero no salen por push. Los sonidos reutilizan los cuatro de ADR 0068; el resto va con el sonido por defecto del sistema, para que lo que suena distinto siga significando algo.

## Consecuencias

- Las apps crean un canal de Android por categoría con los ids de la tabla (los canales viejos quedan huérfanos y pueden borrarse) y piden `GET /api/preferencias/avisos` para pintar la pantalla de avisos.
- Un tipo de aviso nuevo exige categoría (la prueba de mapeo falla) y, si sale por push, su texto en `lang/es/push.php`.
- Cambiar el sonido o la importancia de una categoría exige un id nuevo (`_v2`, `_v3`).
- La decisión de enviar se toma en `EntregarNotificacion`, antes de encolar el job: una categoría apagada nunca llega a FCM.
