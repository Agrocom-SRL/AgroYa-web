# ADR 0073 — Versiones de los documentos de identidad: reemplazo pendiente de verificación

**Estado:** aceptada, revisable · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Relacionados:** ADR 0046 (verificación y aprobación), ADR 0050 (medios), ADR 0054 (selfie y cédula), ADR 0060 (verificación del cliente), ADR 0070 (formatos y PDF) y el ADR de la subida múltiple y la verificación lado a lado del panel. Base de las renovaciones futuras (`ReglaDocumentoPorVencer`). **Zona crítica:** documentos de identidad.

## Contexto

Hasta ahora una foto nueva reemplazaba a la que nadie había revisado y se rechazaba si ya estaba aprobada (cliente), o se sumaba a las anteriores sin orden (proveedor y operador). No había forma de que alguien con la cuenta aprobada actualizara su documento sin perder lo aprobado, ni de que la oficina viera qué cambió antes de aceptarlo.

## Decisión

1. **Cada archivo subido es una versión de un requisito.** El requisito es (sujeto, tipo, página). Una fila de `prv_documentos` es una versión; el estado de la versión es el de siempre más dos de historia:

   | `estado` (columna) | En el contrato de versiones | Significa |
   |---|---|---|
   | `en_revision` | `pendiente_verificacion` | espera a quien verifica |
   | `aprobado` | `aprobado` | **la versión vigente** del requisito |
   | `rechazado` | `rechazado` | no pasó la verificación; no reemplaza a nada |
   | `vencido` | `vencido` | la vigente venció (proceso diario, sin cambios) |
   | `anulado` | `anulado` | la retiró su dueño antes de que se revisara, o la reemplazó otra sin revisar |
   | `archivado` | `archivado` | era la vigente y una versión nueva aprobada la reemplazó |

   `estado` conserva sus valores anteriores para las apps publicadas; `version` es el mismo estado con el nombre del contrato. `anulado` y `archivado` no salen en las listas anteriores salvo con `historial=1`.
2. **Subir.** Si el requisito **no** tiene una vigente, la subida es libre: la versión nueva reemplaza a la que nadie revisó (esa queda `anulado`, con su archivo; no se borra). Si **tiene** una vigente, la subida **no la reemplaza**: nace `pendiente_verificacion` con `reemplaza_a_id` apuntando a la vigente, y la vigente sigue mostrándose y valiendo. Una subida nueva anula al reemplazo pendiente anterior: solo uno espera a la vez. Vale igual para la persona (app) y para la oficina (panel); `origen_subida` (`usuario` u `oficina`) y `subido_por` dicen quién.
3. **Verificar (puntual).** Quien revisa ve la vigente y la que la quiere reemplazar lado a lado. Aprobar el reemplazo la deja vigente y **archiva** a la anterior en la misma transacción (queda `archivado_en`; `revisado_por` y `revisado_en` dicen quién y cuándo verificó). Rechazarla (con motivo) o no verificarla deja la vigente como estaba. Si la vigente ya había vencido, la aprobación del reemplazo no la archiva (ya es historia).
4. **El estado de la cuenta no cambia por un reemplazo pendiente:** no se cierra, no se deshabilita, no vuelve a pendiente, no levanta ni pone suspensiones. Lo obligatorio se cumple con la vigente; un reemplazo en espera no cuenta como «sin subir» ni como faltante.
5. **Anular.** Se puede anular una versión sin revisar: un reemplazo pendiente, siempre (es cancelar el pedido, la vigente sigue); una primera versión, solo mientras la cuenta no está aprobada. La vigente nunca se anula: se reemplaza. El archivo anulado se conserva (auditoría) y se borra con la cuenta (ADR 0047).
6. **Páginas.** `pagina` (1 por defecto) permite que un requisito admita varias páginas (`proveedores.paginas_por_requisito`); hoy cada tipo tiene una (anverso y reverso son dos tipos). El requisito obligatorio se cumple con su página 1 vigente.
7. **Las reglas viven en dominio y aplicación**, no en controladores: `ReglasDeVersionesDeDocumento` (puras), la máquina de estados (`anular`, `archivar`), `CargarDocumento` (la subida), `RevisarDocumento` (aprobar y rechazar), `VersionesDeDocumento` (resumen y anulación, contrato `VersionesDeDocumentos`). El servidor expone las `acciones` (`puede_reemplazar`, `puede_anular`) y la app no replica reglas.
8. **Vista previa para el dueño.** El resumen entrega `url_miniatura` y `url_media` como rutas firmadas de corta vida (`proveedores.vista_previa_url_minutos`, 15) a `GET /api/documentos/{id}/vista`: solo derivados (sin metadatos de ubicación, ADR 0070), `Cache-Control: private, no-store`, `nosniff`; el original no llega a la app. Un HEIC o PDF sin derivado responde 404 (la app muestra un ícono). Las URL las emite solo el servidor para el sujeto que la cuenta gestiona.
9. **Bitácora.** Todo cambio de estado queda en `plt_bitacoras` por el trait del modelo (quién, cuándo, antes y después). Su contenido y nombre de archivo no entran (invariante 13). Verlo en el panel sigue exigiendo permiso y deja constancia del acceso (ADR 0050).
10. **Compatibilidad.** `PUT /api/verificacion/selfie|documento` y `POST /api/proveedores/documentos` no cambian de forma. Cambia el comportamiento: una cuenta de cliente aprobada ya no recibe 422 al subir (queda un reemplazo pendiente) y los documentos del proveedor ya no se acumulan en revisión sino que reemplazan al anterior sin revisar.

## Consecuencias

- Migración `2027_01_05_100400_agrega_versiones_a_prv_documentos`: `reemplaza_a_id` (FK a sí misma, `ON DELETE SET NULL`), `pagina`, `origen_subida`, `anulado_por`, `anulado_en`, `archivado_en`, y el `CHECK` de `estado` con los dos nuevos. Aditiva; `down()` mapea `anulado` a `rechazado` y `archivado` a `vencido`, sin borrar filas.
- Contrato aditivo: `GET /api/proveedores/documentos/resumen`, `DELETE /api/proveedores/documentos/{id}`, `DELETE /api/verificacion/documentos/{id}`, `GET /api/documentos/{id}/vista`, `requisitos` en `GET /api/verificacion` y campos nuevos en `DocumentoProveedor`.
- Las renovaciones futuras (`ReglaDocumentoPorVencer`) subirán una versión nueva que reemplaza a la que vence, con el mismo flujo.

## Enmienda (2026-12-17): la vista previa también en la lista del cliente

`GET /api/verificacion` ya traía la vista previa en `requisitos` (punto 8), con la misma forma que el resumen del proveedor. Para que la lista plana `documentos` sirva igual en las dos apps, cada foto suma `url_miniatura` y `url_media`: las mismas URL firmadas que su versión en `requisitos`, sin lógica nueva de firma. Vienen en `null` si el archivo no tiene vista previa o si la foto ya no es una versión visible del requisito (un rechazo anterior). Contrato aditivo; la vista sigue sirviendo solo derivados y solo a quien recibe la firma.
