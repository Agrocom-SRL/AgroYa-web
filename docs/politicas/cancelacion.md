# Política de cancelación

**Agrocom SRL · Vigente** · Decisión: ADR 0033, ADR 0052 y ADR 0058 · Especificación: `docs/especificacion/marketplace.md` §5.1, §8.1

## Principios

- Cancelar debe ser fácil.
- La plataforma no cobra, así que no impone penalidades en dinero; registra quién cancela y deja que la reputación y la moderación actúen. La única excepción es la rescisión de un servicio ya adjudicado o en ejecución, que suma de 1 a 3 calificaciones de 1 estrella a quien rescinde, según el tramo (ADR 0052 y 0058).
- Nadie queda marcado por causas que no controla.

## Cancelación del cliente

| Momento | Efecto |
|---|---|
| Antes de adjudicar (`borrador`, `abierta`, `con_ofertas`) | Ninguno; las ofertas vigentes se cierran |
| Adjudicada o en ejecución | No se cancela: la única salida es rescindir (ver «Rescisión»), o el operador finaliza el trabajo (ADR 0102); si hay desacuerdo, se abre un reclamo. `POST /cancelar` responde 409 `usar_rescindir` |

## Cancelación del proveedor

- Antes de adjudicar, el proveedor retira su oferta.
- Después de adjudicar, la única salida es rescindir: `POST /cancelar-proveedor` responde 409 `usar_rescindir` y la app muestra «Rescindir trabajo».

## Rescisión (ADR 0052 y 0058)

- El cliente de la solicitud o el proveedor adjudicado pueden rescindir un trabajo `adjudicada` o `en_ejecucion`, con motivo obligatorio de 10 a 500 caracteres y una causa. La solicitud pasa a `cancelada` con quién rescindió, el motivo, la causa y la fecha; se avisa a la contraparte.
- Antes de confirmar, `GET /api/solicitudes/{id}/rescision/consecuencia` muestra la consecuencia exacta por causa; si cambió al confirmar, el servidor responde 409 `consecuencia_cambio`.
- **Tramos** (los calcula el servidor): gracia (hasta 2 h desde la adjudicación: sin estrellas ni puntos), anticipada (faltan más de 72 h para el inicio: 1 estrella y 1 punto), cercana (72 h o menos, o el rango abierto sin «Trabajo iniciado»: 2 y 2) e iniciada (ya marcado «Trabajo iniciado»: 3 y 3).
- Quien rescinde recibe una **penalización**: suma al promedio tantas calificaciones de 1 estrella como el peso del tramo y, si queda firme, los puntos de reincidencia; suma a sus `rescisiones`. Es un registro propio: no escribe en las calificaciones de la otra parte.
- **Causas:** `propia` es firme. `fuerza_mayor` e `incumplimiento_contraparte` son provisionales: cuentan en el promedio pero no en los puntos; hay 72 h para subir evidencia y un administrador exonera, confirma o, si se probó el incumplimiento, traslada la penalización a la contraparte. **Mutuo acuerdo:** una parte propone, la otra confirma en 48 h y no hay penalización para nadie.
- **Rango de inicio:** se congela al adjudicar; cualquiera de las partes propone otro y la otra responde en 48 h, sin penalización. «Trabajo iniciado» lo marca una persona; el sistema nunca lo marca y, si el rango pasa sin marca, avisa a las dos partes para reprogramar o rescindir.
- **Reincidencia** (puntos firmes en 90 días): 1–2 aviso; 3–5 aviso e insignia de cumplimiento bajo, sin cambiar avisos ni orden (ADR 0113); 6–8 el sistema propone una suspensión de 14 días que confirma un administrador (no es automática; los trabajos adjudicados siguen); 9 o más, o una segunda suspensión, revisión del administrador con apelación. Solo alcanza a la cuenta que rescindió, también a los proveedores propios.
- La contraparte puede calificar a quien rescindió durante 7 días desde la rescisión (no tras un mutuo acuerdo).
- Antes de adjudicar el cliente cancela con motivo y sin penalización; después de adjudicar ni el cliente ni el proveedor pueden cancelar: solo rescindir. El mensaje de la API dice que se usa «Rescindir trabajo».

## Sin registro para nadie

- Una causa de fuerza mayor declarada con motivo y reconocida por soporte: clima fuera de lo operable, emergencia o incidencia de seguridad, falla comprobada del equipo, error de datos de la solicitud.
- Falta de ofertas: el cliente cancela una solicitud que sigue esperando operador. La solicitud no vence sola.

## Alertas y decisiones

Un umbral de tasa de cancelación (parámetro) genera una alerta en el panel con el detalle. Un administrador revisa, avisa por escrito y decide; no hay restricción automática. El proveedor puede apelar.

## Registro

Toda cancelación guarda quién, cuándo y motivo en el historial de la solicitud.
