# ADR 0058 — Penalizaciones escalonadas por rescisión, cumplimiento y reincidencia

**Estado:** aceptada, revisable · **Fecha:** 2026-12-08 · **Decide:** el dueño · **Modifica:** ADR 0052 (una sola penalización de 1 estrella por rescisión, sin restricción de cuenta) y la excepción del ADR 0033 a «sin penalidades automáticas» · **Conserva:** el cierre por el cliente, la calificación tras rescindir y la anonimización del ADR 0052. · **Enmendado por:** ADR 0113 (ninguna sanción se aplica sola).

## Contexto

El ADR 0052 penaliza igual toda rescisión, sin importar cuándo ocurre ni por qué. Rescindir un minuto después de adjudicar cuesta lo mismo que dejar plantado a la otra parte con el dron en la puerta, y una causa de fuerza mayor no tiene salida. El dueño decidió el 8/12/2026 graduar la penalización por cuánto falta para el trabajo, distinguir las causas, mostrar el cumplimiento de cada parte antes de negociar y reaccionar a la reincidencia. Agrocom sigue sin cobrar ni acompañar el lote: todo se resuelve con registros y con el criterio de un administrador.

## Decisión

1. **Rango de inicio.** Al adjudicar se congela `inicio_desde`–`inicio_hasta` (días de Bolivia, `America/La_Paz`) con lo que acordaron las partes; es una fecha acordada, no un instante. Cualquiera de las partes puede proponer otro con `POST /api/solicitudes/{id}/reprogramar`; la otra acepta o rechaza en 48 h y, aceptado, el rango cambia sin penalización. Sin respuesta en 48 h la propuesta vence y sigue el rango vigente.
2. **«Trabajo iniciado» lo marca una persona.** `POST /api/solicitudes/{id}/iniciado` lo pide cualquiera de las dos partes y pasa la solicitud a `en_ejecucion`. El sistema nunca la inicia por llegar la fecha. Si `inicio_hasta` pasa sin marca no hay penalización automática: se avisa a las dos partes (campana) para que reprogramen o rescindan, una sola vez por rango.
3. **Tramos, calculados por el servidor** (`config/penalizaciones.php`): `gracia` (hasta 2 h desde la adjudicación: 0 estrellas, 0 puntos), `anticipada` (faltan más de 72 h para `inicio_desde`: peso 1, 1 punto), `cercana` (72 h o menos, o rango abierto sin «Trabajo iniciado»: peso 2, 2 puntos) e `iniciada` (ya marcada: peso 3, 3 puntos). El peso es cuántas calificaciones de 1 estrella suma la penalización al promedio de quien rescinde; los puntos alimentan la reincidencia. Sin rango el tramo es `anticipada`, o `gracia` dentro de las 2 h.
4. **Causas.** `propia` es firme. `fuerza_mayor` e `incumplimiento_contraparte` son **provisionales**: cuentan en el promedio pero no en los puntos; quien rescindió tiene 72 h para subir evidencia (`POST /api/solicitudes/{id}/rescision/evidencias`) y un administrador **exonera** (deja de contar), **confirma** (queda firme) o, si se probó el incumplimiento, **traslada** la penalización a la contraparte, que la recibe firme. **Mutuo acuerdo:** una parte propone con motivo (`POST /api/solicitudes/{id}/rescision-mutua`), la otra confirma o rechaza en 48 h; confirmado, la solicitud queda `cancelada` con `rescindida_por: mutuo`, sin penalización ni plazo de calificación.
5. **Vista previa y confirmación.** `GET /api/solicitudes/{id}/rescision/consecuencia` entrega la consecuencia exacta por causa (tramo, peso, puntos, promedio y nivel resultantes, `version_consecuencia`). `POST /api/solicitudes/{id}/rescindir` acepta `causa` (por defecto `propia`) y `version_consecuencia`: si la consecuencia cambió entre ambas llamadas responde 409 `consecuencia_cambio` con la vigente y no escribe nada.
6. **Cumplimiento.** Trabajos terminados sobre los últimos 20 trabajos cerrados (terminados más rescisiones firmes de esa parte), visible desde 5 trabajos (`nuevo` antes), para las dos partes: el cliente lo ve del proveedor en el comparador (reemplaza la tasa de cancelación, que sigue llegando marcada como obsoleta) y el operador ve el del cliente en el mapa y el detalle antes de ofertar. El nivel `bajo` es la insignia de cumplimiento bajo (3 o más puntos firmes en 90 días).
7. **Reincidencia** (puntos firmes por cuenta en 90 días): **1–5** aviso en la campana; desde **3**, además, insignia de cumplimiento bajo, sin cambiar avisos ni orden (ADR 0113); **6–8** el sistema **propone** una suspensión de 14 días y un administrador la confirma en el panel (no es automática): con ella el operador no oferta, contraoferta ni acepta y el cliente no publica, contraoferta ni acepta (403 `cuenta_restringida`), y los trabajos ya adjudicados siguen; **9 o más**, o una segunda suspensión en 180 días, el sistema propone una revisión del administrador, con apelación de la cuenta restringida (`POST /api/restricciones/{id}/apelar`, una vez, en 7 días). La restricción alcanza solo a la cuenta que rescindió y rige igual para los proveedores propios de Agrocom.
8. **Migración.** Las penalizaciones existentes quedan con peso 1, 0 puntos y firmes: pesan como antes en el promedio y no suman a la reincidencia.

## Un solo escritor por registro

La penalización la escribe una vez el caso de uso de la rescisión (o, al trasladarla, la resolución de un administrador, con `origen: resolucion_admin`) y no se edita. Lo que decide un administrador vive en tablas aparte: `cal_penalizacion_resoluciones`; la evidencia de quien rescindió en `cal_penalizacion_evidencias`; la propuesta del sistema en `cal_restricciones`, la decisión del administrador en `cal_restriccion_resoluciones` y la apelación en `cal_restriccion_apelaciones`. Las propuestas pendientes de reprogramación y de mutuo acuerdo tienen sus propias tablas (`sol_reprogramaciones`, `sol_rescisiones_mutuas`). El servidor decide todo; las apps muestran lo que reciben y envían la respuesta.

## Máquinas de estado

Invariante 7: cada estado lo escribe solo su máquina, con la tabla de transiciones en `Dominio/` y el servicio en `Aplicacion/MaquinaEstados/` (las tablas son código, no filas de base de datos). `MaquinaEstadosReprogramacion` y `MaquinaEstadosRescisionMutua` (módulo `Solicitudes`, sobre `TransicionesPropuesta`): `pendiente` → `aceptada`, `rechazada` o `vencida`, todos finales; `vencerPendientes()` vence una por una (al iniciar el trabajo, al vencer el plazo o antes de crear otra propuesta) y no con un `update` masivo. `MaquinaEstadosPenalizacion` (módulo `Calificaciones`, sobre `TransicionesPenalizacion`): la fila solo nace `firme` o `provisional` y no cambia; `exonerada`, `confirmada` y `trasladada` son decisiones de la resolución del administrador (registro propio), y solo una `provisional` admite resolución.

## Lo que se cuida

- **Nada automático contra una cuenta.** El sistema propone suspensiones y revisiones; las confirma una persona en el panel. Los avisos de reincidencia, de inicio vencido y de propuestas llegan a la campana.
- **Módulos.** `Calificaciones` calcula tramos, puntos y cumplimiento; `Solicitudes` aporta fechas y estados por contrato; `Negociacion` solo consulta restricciones y cumplimiento por contrato. Ningún módulo escribe tablas ajenas.
- **Texto visible** dice «trabajo», nunca «contrato».

## Alternativas descartadas

- **Iniciar el trabajo automáticamente al llegar la fecha.** Penalizaría a quien no pudo marcarlo y reglas de ubicación o de tiempo que Agrocom no registra.
- **Suspender automáticamente.** Una persona confirma: una racha de rescisiones de fuerza mayor no debe bloquear una cuenta sola.
- **Seguir con la tasa de cancelación.** Mezcla cancelaciones previas a la adjudicación con rescisiones y no distingue tramos.

## Enmienda (2026-12-21): la contraparte no ve el motivo de la rescisión

El dueño decidió que el motivo que escribe quien rescinde (`motivo_rescision`) solo lo ve quien lo escribió, además del panel; la contraparte recibe el aviso de que se rescindió el trabajo, pero no el motivo. Si fue de mutuo acuerdo, las dos partes lo ven, porque las dos lo acordaron. Esto alcanza también a la rescisión automática por baja de cuenta (ADR 0047/0099 §D, `DarDeBajaTodosMisTrabajos`), cuyo aviso `solicitud_republicada` tampoco nombra el motivo a quien recibe la solicitud reabierta. El campo `motivo_rescision` de la API sigue existiendo por compatibilidad; para quien no rescindió viaja en `null`.
