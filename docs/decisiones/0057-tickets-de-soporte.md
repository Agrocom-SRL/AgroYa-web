# ADR 0057 — Tickets de soporte: la persona escribe a Agrocom desde la app y el panel los atiende

**Estado:** aceptada, revisable · **Fecha:** 2026-12-08 · **Decide:** el dueño · **Relacionada con:** ADR 0033 (reclamos), ADR 0047 (eliminación de cuenta), ADR 0050 (archivos multimedia)

## Contexto

Las apps de cliente y de operador necesitan un canal de soporte completo: reclamar, quejarse, sugerir, consultar y reportar un problema técnico. Hasta ahora el contacto de soporte era solo un dato público (`/api/legal/vigentes`) y los reclamos de la ADR 0033 cubren únicamente un servicio ya terminado entre dos partes. La API no tenía ningún lugar donde una persona escribiera a Agrocom y recibiera respuesta.

## Decisión

1. **Módulo propio `Soporte`** (`app/Dominios/Soporte`, prefijo de tablas `sop_`): `sop_tickets`, `sop_mensajes`, `sop_adjuntos` y `sop_ticket_cambios_estado`. Se comunica con los demás módulos solo por contratos (`LecturaCuentas`, `LecturaServicios`, `LecturaProveedores`) y eventos.
2. **No es el reclamo de la ADR 0033.** El ticket de categoría `reclamo` es un mensaje a soporte; no tiene monto, resolución ni efecto sobre la solicitud ni sobre calificaciones. Un reclamo de servicio sigue abriéndose en `POST /api/solicitudes/{id}/reclamos`.
3. **Quién lo usa.** Cualquier cuenta de app con el permiso `soporte.ticket.gestionar` (clientes y proveedores, aprobados o no: quien espera la aprobación es quien más necesita escribir). Las cuentas del panel no usan estos endpoints.
4. **Categorías:** `reclamo`, `queja`, `sugerencia`, `consulta`, `problema_tecnico`. Cada ticket lleva `app` (`cliente` u `operador`, debe corresponder al tipo de la cuenta), `version_app` opcional y `solicitud_id` opcional (solo un servicio propio; uno ajeno o inexistente es 404).
5. **Estados y transiciones** (solo por la máquina `TransicionesTicket`, invariante 7):
   - `abierto` pasa a `en_atencion`, `respondido` o `cerrado`.
   - `en_atencion` pasa a `respondido` o `cerrado`.
   - `respondido` pasa a `en_atencion` o `cerrado`.
   - `cerrado` pasa a `abierto` (reapertura).
   Soporte que responde deja el ticket en `respondido`; la persona que escribe sobre uno `respondido` lo devuelve a `en_atencion`; un mensaje sobre uno `abierto` no cambia el estado. Cerrar es idempotente. Cada cambio queda en `sop_ticket_cambios_estado`.
6. **Plazos y límites** (`config/soporte.php`): la persona puede reabrir 14 días después de cerrar (soporte, siempre); un `respondido` sin respuesta durante 7 días se cierra solo (comando `soporte:cerrar-sin-respuesta`, a diario 03:30, cierra «por el sistema»); como máximo 5 tickets sin cerrar por cuenta (429); 10 tickets nuevos por hora (limitador `soporte-tickets`, 429) y 30 mensajes por minuto. Asunto hasta 120 caracteres; texto de 10 a 2000.
7. **Capturas.** Hasta 5 imágenes por ticket en total (categoría `soporte_ticket` de `/api/medios/limites`), jpg, png o webp de hasta 300 KB, en `capturas[]` (multipart). Se guardan en el disco privado bajo `soporte/{ticket_id}/` con nombre generado por el servidor, y solo las ve el autor y quien tiene permiso en el panel (`ADR 0050`).
8. **Un solo escritor por registro** (invariante 3): el ticket y su texto original son de la persona; cada mensaje es de quien lo escribe (`autor_rol`: `cliente`, `proveedor` o `soporte`); soporte nunca edita lo que escribió la persona ni al revés.
9. **Privacidad.** Solo el autor y quien tiene `soporte.ticket.ver` en el panel ven un ticket. Un ticket ajeno es 404 (invariante 5). Las capturas se sirven por la API con el token del dispositivo, nunca con una URL pública.
10. **Avisos** (campana existente): `ticket_creado` a quienes atienden soporte, `ticket_con_respuesta` a quien atiende cuando la persona escribe, y `ticket_respondido` a la persona cuando soporte contesta (cada respuesta avisa, `recurso_tipo` `ticket`).
11. **Panel.** Bandeja con filtros (estado, categoría, app, texto), orden con lo que espera a soporte primero, ficha con el hilo, y acciones tomar, responder, cerrar y reabrir. Permisos del panel: `soporte.ticket.ver` y `soporte.ticket.atender`. La respuesta del panel es solo texto.
12. **Eliminación de cuenta** (ADR 0047). Se borran las capturas (archivos y filas) y el texto de la persona se reemplaza por el mensaje de borrado; se conservan categoría, estados y las respuestas de soporte, que no son datos de la persona.

## Ticket público sin sesión: evaluado y no implementado

Un formulario sin sesión serviría a quien no puede entrar (cuenta bloqueada, no recuerda su usuario). Se evaluó y se difiere: abre la puerta a abuso y spam, no tiene identidad (cualquiera escribe a nombre de otro), exige captcha, límite por IP y verificación del contacto antes de atender, y duplica el canal que ya existe para esos casos (recuperación de acceso desde la app y contacto público de `/api/legal/vigentes`). Si el volumen de personas que no pueden entrar lo justifica, se decide aparte con esas tres defensas y un ticket sin cuenta que solo soporte convierte en caso.

## Alternativas descartadas

- **Reutilizar los reclamos de la ADR 0033:** están atados a una solicitud finalizada, a dos partes y a un monto; un mensaje a soporte no tiene nada de eso.
- **Chat en vivo:** el soporte es asíncrono, como la negociación; el aviso en la campana basta mientras no haya push.
- **Adjuntos de cualquier tipo:** solo imágenes, para no recibir documentos ni video que no se revisan.

## Consecuencias

- La app consume `/api/soporte/*` y la campana; el contacto público de soporte sigue viniendo de `/api/legal/vigentes`.
- Nueva categoría de medios `soporte_ticket` y nuevo prefijo `sop_` en la convención de esquema.
- La política operativa está en `docs/politicas/soporte.md`.
