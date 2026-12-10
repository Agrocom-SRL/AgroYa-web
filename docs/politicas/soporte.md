# Política de soporte

**Agrocom SRL · Vigente** · Decisión: ADR 0057, ADR 0047 · Especificación: `docs/especificacion/marketplace.md` §4.11 y §10

## Qué es

Un ticket es un mensaje de una persona a Agrocom desde la app (cliente u operador). No es un reclamo de servicio (`reclamos.md`) ni cambia nada en una solicitud.

## Quién ve qué

- La persona ve solo sus tickets. Soporte (permiso `soporte.ticket.ver` en el panel) ve todos; atender requiere `soporte.ticket.atender`.
- Un ticket de otra persona responde como inexistente (404).
- Las capturas se sirven solo con la sesión del autor o desde el panel; nunca con enlaces públicos.

## Estados y plazos

- `abierto`: recién escrito. `en_atencion`: soporte lo tomó o la persona respondió. `respondido`: soporte contestó. `cerrado`: terminado.
- Un ticket `respondido` sin respuesta de la persona durante 7 días se cierra solo.
- La persona puede reabrir un ticket cerrado durante 14 días; soporte puede reabrirlo siempre.

## Límites contra abuso

- Hasta 5 tickets sin cerrar por cuenta; hasta 10 tickets nuevos por hora; hasta 30 mensajes por minuto.
- Hasta 5 capturas por ticket, imágenes de hasta 300 KB.

## Datos y retención

- Se guarda el texto, las capturas, la app y su versión y el servicio mencionado, mientras exista la cuenta.
- Al eliminar la cuenta se borran las capturas y el texto de la persona; quedan la categoría, los estados, las fechas y las respuestas de soporte.
- Las capturas viven en almacenamiento privado y rotan con los respaldos de archivos (30 días tras borrarse).
- Soporte no pide contraseñas ni códigos por este canal; la app lo recuerda al escribir.

## Lo que no hay

- Ticket sin sesión (decisión diferida, ADR 0057).
- Chat en vivo: la respuesta llega a la campana de la app y, según tus preferencias de notificaciones (ADR 0072, categoría `soporte`), como notificación push.
