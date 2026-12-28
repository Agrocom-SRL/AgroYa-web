# ADR 0104 — Fotos del avance del trabajo y cierre por el administrador

**Estado:** aceptada · **Fecha:** 2026-12-28 · **Decide:** el dueño · **Modifica:** [ADR 0052](0052-alcance-reducido-rescision-con-penalizacion-y-cierre-por-el-cliente.md), punto 1 (vuelven solo las fotos de avance) · **Completa:** [ADR 0102](0102-el-operador-marca-trabajo-terminado.md), punto 8 (cierre por el administrador) · **Referencia:** ADR 0061 de la app (`AgroYa`).

## Contexto

El ADR 0052 retiró de la API toda la ejecución: avance, fotos, cierre con hectáreas y ubicación. El dueño decidió el 28/12/2026 que el operador pueda subir fotos de su progreso para que el cliente vea cómo va el trabajo.

El ADR 0102 dejó el cierre en manos del operador. Si terminó y nunca lo marca, el cliente no puede calificar ni reclamar. El dueño decidió que ese caso lo cierra el administrador.

## Decisión

### Fotos del avance

1. **Solo fotos,** con un comentario opcional de hasta 280 caracteres y su fecha. No vuelven el porcentaje, las hectáreas declaradas, la ubicación ni el cierre con hectáreas. Son opcionales: nunca condicionan finalizar.
2. **Sube el proveedor adjudicado,** titular u operador (`PartesDelServicio`), con el trabajo `adjudicada` o `en_ejecucion`. Las leen las dos partes, también después de terminar. Para otra cuenta el trabajo no existe (404).
3. **Cada cuenta quita solo las suyas** y mientras el trabajo está en curso. Al quitarla se borra el archivo. Terminado el trabajo no se sube ni se quita: 409 `estado_no_permite_avances`.
4. **Endpoints:** `GET` y `POST /api/solicitudes/{id}/avances`, `DELETE /api/solicitudes/{id}/avances/{avance}` y el archivo por URL firmada relativa de 15 minutos. La subida es idempotente por `uuid_cliente`.
5. **Límites.** Formatos y peso de las fotos del dron y del terreno; 20 por trabajo (`medios.limites.por_entidad.trabajo_avances`), que la app lee de `GET /api/medios/limites`.
   - **Sin ubicación.** El servidor reescribe la foto antes de guardarla, a su mismo tamaño: quita EXIF, GPS y demás metadatos y aplica la orientación. HEIC, HEIF, AVIF y GIF quedan en JPG. Si no la puede leer, responde 422 y no guarda nada: el original con ubicación nunca llega al disco de fotos.
6. **Un aviso por tanda.** Se avisa al cliente con la primera foto y no se vuelve a avisar durante 30 minutos (`solicitudes.avances.agrupar_aviso_minutos`). Cada cambio manda el evento en vivo `solicitud.cambio` con `tipo` `avance_registrado` a las dos partes, no al canal de la solicitud, donde escuchan quienes solo ofertaron.
7. **Tabla nueva** `sol_solicitud_avances`, del módulo Solicitudes, dueño del ciclo del trabajo. No se reciclan `neg_avances` ni `neg_evidencias`.
8. **Retención igual a la del chat:** se borran, con sus archivos, 12 meses después de cerrar los plazos (`servicios:purgar-retencion`), y al ejecutar la eliminación de la cuenta que las subió.
9. **El panel** las muestra en la ficha de la solicitud, con el permiso de verla.

### Cierre por el administrador

10. **`POST /panel/solicitudes/{solicitud}/finalizar`,** desde la ficha, con confirmación y motivo obligatorio. Usa `FinalizarTrabajo`: mismo monto, mismos plazos y mismo evento, con `finalizadaPor` `administrador`.
11. **Avisa a las dos partes,** deja la línea en el chat, el paso en el historial con su autor y su motivo, y la bitácora. El cliente y el operador ven el motivo en el historial; el formulario lo advierte.
12. **Permiso propio** `solicitudes.solicitud.finalizar`. Una migración idempotente lo crea y lo otorga al rol `administrador` en las instalaciones existentes, sin tocar otros roles; `SeguridadSeeder` lo siembra en una base nueva.

## Consecuencias

- La foto guardada no es una copia exacta de la que tomó el operador: se recomprime (calidad 92) y no conserva la fecha ni el lugar de la toma. La fecha que se muestra es la de la subida.
- `avance_registrado` vuelve a emitirse, con otro texto. Los avisos viejos, con porcentaje, se siguen leyendo con el suyo.
- Las fotos no tienen «Reportar» propio: una foto indebida se reporta con un reclamo.
- Los textos legales publicados (`lang/es/legal.php` y `leg_versiones`) todavía dicen que la plataforma no recibe fotos de avance. Publicar una versión nueva es una decisión del dueño, aparte.

## Alternativas descartadas

- **Mandarlas por el chat.** Se mezclan con la conversación y gastan su tope de fotos.
- **Exigir una foto para finalizar.** Bloquea el cierre a quien trabajó sin señal.
- **Cierre automático por tiempo.** El servidor no sabe si el trabajo terminó.
