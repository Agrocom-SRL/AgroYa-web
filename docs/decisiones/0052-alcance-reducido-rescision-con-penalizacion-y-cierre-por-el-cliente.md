# ADR 0052 — Alcance reducido: la app conecta, acuerda y reserva; rescisión con penalización; cierre por el cliente

**Estado:** aceptada, revisable · **Fecha:** 2026-12-01 · **Decide:** el dueño · **Modificada por:** [ADR 0058](0058-penalizaciones-escalonadas-por-rescision.md) en los puntos 3 y 5 (la penalización pasa a ser escalonada, con causas, cumplimiento y reincidencia) y en la ausencia de restricción de cuenta y por [ADR 0102](0102-el-operador-marca-trabajo-terminado.md) en el punto 4 (finaliza el operador, no el cliente) y por [ADR 0104](0104-fotos-de-avance-y-cierre-por-el-administrador.md) en el punto 1 (vuelven solo las fotos de avance) · **Modifica:** ADR 0033 (cancelación sin penalidad automática) en lo que toca a la rescisión, y ADR 0040 (seguimiento) en su alcance.

## Contexto

La app conecta al cliente con el proveedor, acuerda el precio por hectárea y reserva el servicio. Lo que ocurre en el lote lo acuerdan las partes en persona. Acompañar la ejecución dentro de la app (avance, fotos de avance, cierre con hectáreas, ubicación en vivo) agrega trabajo al operador y no cambia lo que Agrocom registra: quién acordó qué, a qué precio y cómo terminó. El dueño decidió el 1/12/2026 reducir el alcance a eso.

## Decisión

1. **La ejecución en la app queda fuera del alcance:** avance, fotos de avance, cierre con hectáreas y ubicación del operador. La app deja de acompañarla y el servidor la retira (sección «Retiro de la ejecución del servidor»).
2. **Rescisión.** `POST /api/solicitudes/{id}/rescindir` con `motivo` (10 a 500 caracteres) la pide el cliente de la solicitud o el proveedor adjudicado (titular o operador de su equipo), solo con la solicitud `adjudicada` o `en_ejecucion`. En una sola transacción la solicitud pasa a `cancelada` con `rescindida_por` (`cliente` o `proveedor`), `motivo_rescision` y `rescindida_en`, y se registra la penalización de quien rescinde. Se cierran las ofertas y se avisa a la contraparte (`solicitud_rescindida`).
3. **Penalización.** Es un registro propio de quien rescinde (`cal_penalizaciones`, única por solicitud y parte), no una fila de `cal_calificaciones`: nunca dos roles editan la misma fila. Cuenta como una calificación de 1 estrella en el promedio de quien rescinde (el del proveedor, con el peso del proveedor y contando el servicio; el del cliente, como una estrella más de las que recibe), dentro de la misma ventana de 100. `GET /api/reputacion` y `GET /api/clientes/mi/calificaciones` informan `rescisiones`. No hay cobro, restricción de cuenta ni sanción automática: los umbrales existentes siguen generando alertas al panel y decide un administrador.
4. **Cierre por el cliente.** _Modificado por el ADR 0102 (28/12/2026): «Trabajo terminado» lo marca el operador; el cliente queda solo por compatibilidad con las apps 1.0.2. Lo demás de este punto sigue igual._ `POST /api/solicitudes/{id}/finalizar` (sin cuerpo) lo pide solo el cliente, desde `adjudicada` o `en_ejecucion`. Pasa a `finalizada` con `monto_final` = hectáreas solicitadas × precio acordado (decimal exacto), `hectareas_ejecutadas` igual a las solicitadas y `porcentaje_avance` en 100, para que el monto siga siendo hectáreas ejecutadas por precio acordado. Abre el plazo de calificación como lo abre el cierre del operador.
5. **Calificar tras rescindir.** Una solicitud `cancelada` por rescisión se califica en los dos sentidos durante el mismo plazo de 7 días, contado desde `rescindida_en`. El proveedor califica sin depender de que el cliente haya calificado antes. Una cancelación común no se califica.
6. **Después de adjudicar, la única salida es rescindir.** `POST /api/solicitudes/{id}/cancelar` (cliente) y `POST /api/solicitudes/{id}/cancelar-proveedor` rechazan una solicitud `adjudicada` o `en_ejecucion` con 409 `codigo: usar_rescindir` y un mensaje que dice que se usa «Rescindir trabajo». Antes de adjudicar no cambian: el cliente cancela con motivo y el proveedor retira su oferta. Así no hay un camino sin penalización.
7. **Eliminación de cuenta.** El `motivo` de la penalización y el motivo de la rescisión copiado en la solicitud y su historial se anonimizan al eliminar la cuenta de quien rescindió, como los demás textos libres de la persona (ADR 0047).

## Lo que se cuida

- **Quien no es parte** ve la solicitud como inexistente (404, invariante 5), no como prohibida; el 403 es para un rol de cuenta que no corresponde (por ejemplo, un proveedor que pide finalizar).
- **Una sola penalización** aunque la rescisión se repita o dos pedidos lleguen a la vez: la solicitud ya no está en un estado que la admita (409 `estado_no_permite_rescindir`) y el índice único lo garantiza.
- **Cliente y proveedor no se penalizan mutuamente:** rescindir penaliza solo a quien rescinde.

## Alternativas descartadas

- **Escribir una calificación de 1 estrella en la contraparte.** Rompe la regla de un solo escritor por registro.
- **Sanción automática.** Contradice el ADR 0033; la rescisión solo suma al promedio y a las alertas existentes.
- **Retirar la ejecución del servidor la víspera de la presentación.** Riesgoso; se hizo en un PR aparte, una vez que las apps dejaron de usarla (ver el retiro, abajo).

## Consecuencias

- Tabla `cal_penalizaciones`, columnas `rescindida_por`, `motivo_rescision` y `rescindida_en` en `sol_solicitudes_servicio`, y el tipo de aviso `solicitud_rescindida`.
- Transiciones nuevas: `adjudicada` → `finalizada` y `en_ejecucion` → `cancelada` (esta solo por rescisión). `adjudicada` → `cancelada` queda solo para rescisión y para soporte desde el panel.
- Contrato de API y ejemplos actualizados; las políticas de cancelación y calificación describen la rescisión.

## Retiro de la ejecución del servidor

El servidor deja de ofrecer lo que la app ya no acompaña. Se borran:

- **Rutas:** `POST /solicitudes/{id}/inicio`, `GET|POST /solicitudes/{id}/avance`, `POST /solicitudes/{id}/cierre`, `POST /solicitudes/{id}/evidencias`, `POST /evidencias`, `GET /evidencias/{id}/archivo`, `PUT /ubicacion`, `GET /solicitudes/{id}/ubicacion-operador`, `GET /sync/catalogo`, `POST /sync`, `GET|POST /solicitudes/{id}/pago-confirmado`, `GET /solicitudes/{id}/precio-final` y `POST /solicitudes/{id}/precio-final/confirmar`. En el panel, la ficha de la solicitud ya no muestra avance, fotos ni ubicación (queda el chat) y se borra `panel.evidencias.archivo`.
- **Tablas** (migración nueva con `down()` que las recrea vacías): `neg_avances`, `neg_evidencias`, `neg_ubicaciones`, `neg_pagos_confirmados` y `neg_precios_finales_confirmados`. Borrar `neg_ubicaciones` elimina las últimas posiciones de operador que hubieran quedado. La migración borra datos: vale mientras no haya datos reales (invariante 15 de `CLAUDE.md`, beta con datos de prueba).
- **Código:** el módulo `Sincronizacion`, la escritura del lote de `Operaciones` y `Mezclas`, los casos de uso de seguimiento, ubicación, pago y precio final, el comando `seguimiento:avisar-inactividad` y `config/seguimiento.php` (el peso máximo de una foto del chat pasa a `medios.peso_maximo_kb`). `cancelar-proveedor` y `reputacion` se quedan, en `ProveedorController`, y `cancelar-proveedor` solo responde 409 `usar_rescindir` o `estado_invalido`.
- **Permisos de las apps:** `negociacion.seguimiento.registrar|ver`, `negociacion.evidencia.subir`, `negociacion.pago.confirmar` y `negociacion.precio_final.confirmar`.

Se conservan el chat (`/solicitudes/{id}/mensajes*`, `/mensajes/{id}/archivo`), los reclamos, las calificaciones, las penalizaciones, rescindir, finalizar por el cliente, la disponibilidad, los drones, los terrenos y las notificaciones.

### Endpoint nuevo: `GET /api/proveedores/mi/servicios`

Reemplaza al pull de catálogo para la app del operador. Responde `{"servicios": [...]}` con los servicios de la cuenta: los adjudicados al proveedor del que es titular y los de los equipos en los que es operador con vigencia hoy, en estado `adjudicada`, `en_ejecucion`, `finalizada`, `calificada`, `en_reclamo` y `cancelada` con `rescindida_por` no nulo. Cada ítem tiene la forma de un servicio asignado del antiguo pull más `rescindida_por`, `motivo_rescision`, `rescindida_en`, `monto_final` y `puede_calificar_cliente`, con el terreno y el contacto del cliente (solo porque cada servicio ya está adjudicado a esa cuenta, invariante 13). Los activos van primero y luego el más reciente. **Sin paginación:** un proveedor lleva decenas de servicios y la app los pide completos; si el volumen creciera, se agrega un cursor sin cambiar la forma del ítem. `calificada` y `en_reclamo` sí se incluyen: la calificación es mutua y, si el cliente califica primero, la solicitud pasa a `calificada`; sin ella el operador perdería el servicio y no podría calificar al cliente. `puede_calificar_cliente` es verdadero si el proveedor aún no calificó al cliente en esa solicitud y el plazo de 7 días desde `finalizada_en` o `rescindida_en` sigue abierto (la misma regla de `calificar-cliente`, así que un servicio activo o en reclamo da falso); la app no replica el plazo.

### Lo que queda a propósito

- Las columnas `hectareas_ejecutadas`, `porcentaje_avance`, `iniciada_en`, `ultimo_avance_en` y `cierre_solicitado_en` de `sol_solicitudes_servicio`: las usan el cierre por el cliente y el serializador. Pendiente de revisar.
- El estado `en_ejecucion` queda en la máquina de estados (finaliza y se rescinde como `adjudicada`), pero nadie lo alcanza desde que `inicio` no existe. Pendiente de revisar si se quita.
- Los avisos `ejecucion_iniciada`, `avance_registrado`, `precio_final_confirmado` y `solicitud_reabierta` ya no se emiten; el catálogo de tipos y la restricción CHECK de `ntf_notificaciones` los conservan para poder leer los ya entregados (dejar valores sobrantes es inocuo; no se estrecha el CHECK). `trabajo_cerrado` y los avisos del modelo anterior siguen igual.
- La categoría de aviso `avance` en las preferencias, mientras las apps la envíen.
- El módulo legado `Operaciones` (trabajos, sesiones, alertas) y sus tablas `ope_*`, sin escritura desde la API: se retira aparte.
