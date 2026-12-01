# ADR 0052 — Alcance reducido: la app conecta, acuerda y reserva; rescisión con penalización; cierre por el cliente

**Estado:** aceptada, revisable · **Fecha:** 2026-12-01 · **Decide:** el dueño · **Modifica:** ADR 0033 (cancelación sin penalidad automática) en lo que toca a la rescisión, y ADR 0040 (seguimiento) en su alcance.

## Contexto

La app conecta al cliente con el proveedor, acuerda el precio por hectárea y reserva el servicio. Lo que ocurre en el lote lo acuerdan las partes en persona. Acompañar la ejecución dentro de la app (avance, fotos de avance, cierre con hectáreas, ubicación en vivo) agrega trabajo al piloto y no cambia lo que Agrocom registra: quién acordó qué, a qué precio y cómo terminó. El dueño decidió el 1/12/2026 reducir el alcance a eso.

## Decisión

1. **La ejecución en la app queda fuera del alcance:** avance, fotos de avance, cierre con hectáreas y ubicación del piloto. Hoy no se borra nada: las apps la ocultan y su código y sus endpoints (`inicio`, `avance`, `cierre`, `evidencias`, `ubicacion`) siguen en el servidor. Se retiran en un PR posterior.
2. **Rescisión.** `POST /api/solicitudes/{id}/rescindir` con `motivo` (10 a 500 caracteres) la pide el cliente de la solicitud o el proveedor adjudicado (titular o piloto de su equipo), solo con la solicitud `adjudicada` o `en_ejecucion`. En una sola transacción la solicitud pasa a `cancelada` con `rescindida_por` (`cliente` o `proveedor`), `motivo_rescision` y `rescindida_en`, y se registra la penalización de quien rescinde. Se cierran las ofertas, se elimina la última ubicación del piloto y se avisa a la contraparte (`solicitud_rescindida`).
3. **Penalización.** Es un registro propio de quien rescinde (`cal_penalizaciones`, única por solicitud y parte), no una fila de `cal_calificaciones`: nunca dos roles editan la misma fila. Cuenta como una calificación de 1 estrella en el promedio de quien rescinde (el del proveedor, con el peso del proveedor y contando el servicio; el del cliente, como una estrella más de las que recibe), dentro de la misma ventana de 100. `GET /api/reputacion` y `GET /api/clientes/mi/calificaciones` informan `rescisiones`. No hay cobro, restricción de cuenta ni sanción automática: los umbrales existentes siguen generando alertas al panel y decide un administrador.
4. **Cierre por el cliente.** `POST /api/solicitudes/{id}/finalizar` (sin cuerpo) lo pide solo el cliente, desde `adjudicada` o `en_ejecucion`. Pasa a `finalizada` con `monto_final` = hectáreas solicitadas × precio acordado (decimal exacto), `hectareas_ejecutadas` igual a las solicitadas y `porcentaje_avance` en 100, para que el monto siga siendo hectáreas ejecutadas por precio acordado. Abre el plazo de calificación como lo abre el cierre del piloto.
5. **Calificar tras rescindir.** Una solicitud `cancelada` por rescisión se califica en los dos sentidos durante el mismo plazo de 7 días, contado desde `rescindida_en`. El proveedor califica sin depender de que el cliente haya calificado antes. Una cancelación común no se califica.
6. **Después de adjudicar, la única salida es rescindir.** `POST /api/solicitudes/{id}/cancelar` (cliente) y `POST /api/solicitudes/{id}/cancelar-proveedor` rechazan una solicitud `adjudicada` o `en_ejecucion` con 409 `codigo: usar_rescindir` y un mensaje que dice que se usa «Rescindir contrato». Antes de adjudicar no cambian: el cliente cancela con motivo y el proveedor retira su oferta. Así no hay un camino sin penalización.
7. **Eliminación de cuenta.** El `motivo` de la penalización y el motivo de la rescisión copiado en la solicitud y su historial se anonimizan al eliminar la cuenta de quien rescindió, como los demás textos libres de la persona (ADR 0047).

## Lo que se cuida

- **Quien no es parte** ve la solicitud como inexistente (404, invariante 5), no como prohibida; el 403 es para un rol de cuenta que no corresponde (por ejemplo, un proveedor que pide finalizar).
- **Una sola penalización** aunque la rescisión se repita o dos pedidos lleguen a la vez: la solicitud ya no está en un estado que la admita (409 `estado_no_permite_rescindir`) y el índice único lo garantiza.
- **Cliente y proveedor no se penalizan mutuamente:** rescindir penaliza solo a quien rescinde.

## Alternativas descartadas

- **Escribir una calificación de 1 estrella en la contraparte.** Rompe la regla de un solo escritor por registro.
- **Sanción automática.** Contradice el ADR 0033; la rescisión solo suma al promedio y a las alertas existentes.
- **Retirar hoy la ejecución del servidor.** Riesgoso la víspera de una presentación; se hace en un PR aparte.

## Consecuencias

- Tabla `cal_penalizaciones`, columnas `rescindida_por`, `motivo_rescision` y `rescindida_en` en `sol_solicitudes_servicio`, y el tipo de aviso `solicitud_rescindida`.
- Transiciones nuevas: `adjudicada` → `finalizada` y `en_ejecucion` → `cancelada` (esta solo por rescisión). `adjudicada` → `cancelada` queda solo para rescisión y para soporte desde el panel.
- Contrato de API y ejemplos actualizados; las políticas de cancelación y calificación describen la rescisión.
