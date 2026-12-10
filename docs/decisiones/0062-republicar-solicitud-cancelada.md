# ADR 0062 — Republicar una solicitud cancelada

**Estado:** aceptada, revisable · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Relacionada con:** ADR 0027 (solicitud y máquina de estados), ADR 0052 y 0058 (rescisión y penalizaciones), ADR 0045 (avisos por oleadas), ADR 0046 (cuenta aprobada)

## Contexto

Cuando una solicitud termina `cancelada` (la canceló el cliente, o la rescindió él o el proveedor), el cliente que aún necesita el servicio tiene que cargarla de nuevo: terreno, hectáreas, producto, aplicaciones, precio. Se quiere volver a publicarla con un toque, sin tocar la auditoría de lo que pasó ni la penalización de la rescisión.

## Decisión

1. **Clonar, no resucitar.** `cancelada` sigue siendo terminal (`TransicionesSolicitud` no cambia): la cancelada conserva su historial, su motivo y la penalización que generó. `POST /api/solicitudes/{id}/republicar` crea una solicitud **nueva** en `borrador` por la máquina de estados (`MaquinaEstadosSolicitud::crear`), nunca con un `estado` asignado a mano.
2. **Qué se copia y qué no.** Se copian lo que el cliente pidió: terreno, contacto, hectáreas, cultivo, tipo de aplicación, productos, tipo de insumo, número de aplicaciones, quién aporta el producto, producto indicado, observaciones, limpieza, precio por hectárea propuesto y su justificación. La fecha deseada y la urgencia se revalidan contra hoy (`PublicarSolicitud::validarVentanaDe`, `UrgenciaDeSolicitud`): la que ya no se sostiene se limpia en la copia en vez de rechazarla. No se copian ofertas, adjudicación, rescisión, calificaciones, historial ni la ubicación congelada (se recalcula al publicar desde el terreno de hoy). El `uuid_cliente` de la copia es nuevo.
3. **Publicar o dejar en borrador.** El cuerpo admite `publicar` (por defecto `true`). Con `true` se reutiliza `PublicarSolicitud` con todas sus guardas (cuenta aprobada, teléfono, publicación limitada, precio, hectáreas, ubicación); el aviso a los operadores sale solo, porque `SolicitudAbierta` lleva el id nuevo y la clave del aviso es la solicitud. Si publicar falla por una regla, la copia queda en `borrador` y la respuesta es ese error; repetir la llamada publica la misma copia.
4. **Idempotente.** La copia guarda `republicada_de_id` (único) y la cancelada `republicada_en_id`. Se bloquea la fila de la cancelada dentro de una transacción: un segundo intento (o dos a la vez) devuelve la misma copia con 200 en vez de duplicar. La primera vez responde 201.
5. **Quién y cuándo.** Solo el cliente dueño (una solicitud ajena responde 404, invariante 5). Solo desde `cancelada` (otro estado: 409 `estado_no_permite_republicar`) y con el terreno todavía existente (422).
6. **Historial de la copia.** Su primera fila dice «Republicada desde #id».
7. **Quién no recibe el aviso.** Si la original la rescindió el proveedor (`rescindida_por = proveedor`), ese proveedor queda fuera del aviso de la copia (`SolicitudAbierta::proveedorExcluidoId`); sigue viéndola en el mapa.
8. **El servidor dice qué acciones hay.** `SolicitudServicioResource` agrega `acciones: { puede_republicar }` (verdadero si está `cancelada`, es del cliente que consulta, su terreno existe y aún no se republicó). El bloque queda como lugar de las acciones futuras; `calificacion.puede_calificar` no se mueve para no romper las apps instaladas. También viajan `republicada_de_id` y `republicada_en_id`. Es un cambio compatible (campos y endpoint nuevos).

## Consecuencias

- Una cancelada se republica una sola vez; si la copia también se cancela, se republica esa.
- Rescindir sigue penalizando a quien rescinde aunque la solicitud se republique: la copia no hereda ni borra nada.
- Esquema: `republicada_de_id` y `republicada_en_id` (nulos, con llave foránea a la misma tabla y único en la primera) en `sol_solicitudes_servicio`.
- App: ADR par en el repo `AgroYa`, que consume el endpoint y `acciones.puede_republicar`.
