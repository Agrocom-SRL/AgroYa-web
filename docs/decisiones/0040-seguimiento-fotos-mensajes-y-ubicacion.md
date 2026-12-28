# ADR 0040 — Seguimiento del servicio: avance con fotos, mensajes y ubicación del operador

**Estado:** aceptada, revisable; **sustituida en parte por el ADR 0052**: los puntos 1, 2, 3, 5 y 8 (avance, fotos, precio final, ubicación y pago informativo) ya no rigen; siguen los puntos 4, 6 y 7 (mensajes, datos de contacto y un solo escritor); el punto 4, modificado por el ADR 0102: el chat se cierra al finalizar el trabajo · **Fecha:** 2026-11-24 · **Decide:** el dueño

> **Nota de retiro (1/12/2026, ADR 0052):** la ejecución del servicio salió de la API. Ya no hay `seg_avances`, fotos de avance, ubicación del operador, precio final confirmado ni pago informativo, y las tablas que los guardaban se eliminaron. El servicio lo finaliza el cliente o lo rescinde una de las partes. Lo que este ADR dice de esos puntos es historia; el chat, los datos de contacto tras adjudicar y la regla de un solo escritor siguen vigentes.

> **Nota de retiro (26/11/2026):** el auxiliar se eliminó del sistema (rol, permisos `proveedores.auxiliar.*`, página del panel, endpoints `/api/proveedores/auxiliares`, documentos y calificación del auxiliar). Donde este ADR lo menciona, ya no aplica; las tablas `prv_auxiliares` y la columna `flo_equipos.auxiliar_id` siguen en el esquema, sin uso, hasta la reconsolidación de migraciones. Un reemplazo (integrantes del equipo del servicio) se define aparte.

## Contexto

Tras adjudicar, cliente y operador se ven en el lote y acuerdan cómo trabajar; eso queda fuera de la plataforma. Lo que el cliente necesita de la plataforma es confirmar que el servicio avanza: ver fotos, conversar y saber dónde está el operador. El lote no tiene señal, y la ubicación y los datos de contacto son datos personales.

## Decisión

1. **Avance (`seg_avances`).** El operador del equipo adjudicado registra `inicio`, `avance` (hectáreas acumuladas o porcentaje) y `cierre` (hectáreas ejecutadas). Son registros del lote: nacen en el dispositivo con `uuid_cliente`, `secuencia` y outbox, y se aplican por `POST /sync` de forma idempotente.
2. **Fotos (`seg_evidencias`).** Operador y auxiliar suben fotos de avance comprimidas a menos de 300 KB, en una cola separada de los registros livianos. El cierre exige al menos las fotos mínimas del parámetro ya subidas para pasar a `finalizada`.
3. **Precio final.** Al finalizar se congela `monto_final = hectareas_ejecutadas × precio_ha_acordado` y se muestra a ambos (ADR 0034).
4. **Mensajes (`seg_mensajes`).** Chat de texto entre el cliente y el proveedor adjudicado, desde `adjudicada` hasta el cierre del plazo de calificación o del reclamo. El cliente escribe en línea; el operador escribe por el outbox y la entrega ocurre al recuperar red. La entrega es por consulta con cursor y aviso push; si el producto exige un canal en tiempo real, se cambia el transporte sin cambiar los recursos.
5. **Ubicación (`seg_ubicaciones`).** Solo la última posición de la app del operador, enviada en línea (sin outbox) durante `en_ejecucion` cada 30 segundos. El cliente la consulta como un punto que se refresca; no hay ruta ni tiempo estimado. Al finalizar o cancelar la fila se elimina. No se registra en historial, bitácora, logs ni analíticas. El operador puede desactivarla; el cliente entonces ve «sin ubicación reciente».
6. **Datos de contacto.** Nombre, teléfono, documento y referencia de dirección del cliente se entregan al proveedor adjudicado, y el teléfono del operador al cliente, solo al adjudicar. Antes de adjudicar el operador ve lotes, hectáreas, cultivo, accesos, observaciones y fotos del terreno para decidir su precio, no quién es el cliente.
7. **Un solo rol escritor por registro.** El avance y la ubicación los escribe el operador; los mensajes, cada autor los suyos; la calificación, su autor.
8. **Pago informativo.** El proveedor puede registrar que recibió el pago; no cambia el estado.

## Alternativas descartadas

- **Seguimiento en vivo con ruta y tiempo de llegada**: costo y privacidad desproporcionados para el valor que aporta al cliente.
- **Guardar el historial de ubicaciones**: dato personal sin uso de negocio.
- **Mostrar el contacto del cliente desde la oferta**: invita a cerrar fuera de la plataforma y expone datos a quien no fue elegido.
- **Mensajes con adjuntos**: las fotos ya tienen su cola comprimida y su control.

## Consecuencias

Nuevo módulo `Seguimiento` (`seg_`) con sus contratos hacia `Solicitudes`. Los registros `inicio`, `avance`, `cierre` y `mensaje` entran en el protocolo de sincronización y en la prueba de replay. Política en `docs/politicas/seguimiento_y_privacidad.md`.

## Revisión (27/11/2026) — mensajes con reportar y bloquear, y ubicación de emergencia

El dueño decidió ajustarse a lo que exigen las tiendas (ADR 0047). Cambia respecto de la primera versión de este ADR:

1. **Mensajes (punto 4).** El chat tiene «Reportar» (un mensaje, la conversación o una foto de avance) y «Bloquear». Reportar crea un reclamo de tipo `conducta` y abre a soporte la lectura acotada de lo reportado (el mensaje y 10 antes y después, o los últimos 50 de la conversación); sin reclamo no hay lectura. Bloquear cierra el chat de esa solicitud para las dos partes y no rompe un servicio adjudicado. Los mensajes y las fotos se conservan 12 meses después de que cierra el plazo de reclamo y de calificación, y luego se eliminan.
2. **Ubicación (punto 5).** La regla de que no hay historial ni ubicación guardada se formula con exactitud: la ubicación del operador durante la ejecución se guarda solo como última posición y se elimina al finalizar; la única otra ubicación que se guarda es la de una emergencia o una incidencia (`seg_incidencias.ubicacion`), solo si la persona pulsa el SOS o reporta, con finalidad de seguridad, y se elimina 90 días después de cerrar la incidencia. Motivo: la especificación ya prevé guardar esa posición (SOS e incidencias) y la regla absoluta lo contradecía; las tiendas piden declararlo y fijar su retención.
3. **Datos de una cuenta eliminada (punto 7).** Cada autor es el único escritor de lo suyo; al eliminar su cuenta se borra el texto de sus mensajes y el autor pasa a «Cuenta eliminada» (ADR 0047).
