# Política de cancelación

**Agrocom SRL · Vigente** · Decisión: ADR 0033 y ADR 0052 · Especificación: `docs/especificacion/marketplace.md` §5.1, §8.1

## Principios

- Cancelar debe ser fácil.
- La plataforma no cobra, así que no impone penalidades en dinero; registra quién cancela y deja que la reputación y la moderación actúen. La única excepción es la rescisión de un servicio ya adjudicado o en ejecución, que suma una calificación de 1 estrella a quien rescinde (ADR 0052).
- Nadie queda marcado por causas que no controla.

## Cancelación del cliente

| Momento | Efecto |
|---|---|
| Antes de adjudicar (`borrador`, `abierta`, `con_ofertas`) | Ninguno; las ofertas vigentes se cierran |
| Adjudicada o en ejecución | No se cancela: la única salida es rescindir (ver «Rescisión»), o el cliente finaliza el servicio; si hay desacuerdo, se abre un reclamo. `POST /cancelar` responde 409 `usar_rescindir` |

## Cancelación del proveedor

- Antes de adjudicar, el proveedor retira su oferta.
- Después de adjudicar, la única salida es rescindir: `POST /cancelar-proveedor` responde 409 `usar_rescindir` y la app muestra «Rescindir contrato».

## Rescisión (ADR 0052)

- El cliente de la solicitud o el proveedor adjudicado pueden rescindir un servicio `adjudicada` o `en_ejecucion`, con motivo obligatorio de 10 a 500 caracteres.
- La solicitud pasa a `cancelada` con quién rescindió, el motivo y la fecha; se avisa a la contraparte.
- Quien rescinde recibe una **penalización**: cuenta como una calificación de 1 estrella en su promedio, una sola vez por solicitud, y suma a sus `rescisiones`. Es un registro propio: no escribe en las calificaciones de la otra parte.
- No hay cobro ni restricción automática; los umbrales de calificación siguen generando alertas y decide un administrador.
- La contraparte puede calificar a quien rescindió durante 7 días desde la rescisión.
- Antes de adjudicar el cliente cancela con motivo y sin penalización; después de adjudicar ni el cliente ni el proveedor pueden cancelar: solo rescindir. El mensaje de la API dice que se usa «Rescindir contrato».

## Sin registro para nadie

- Una causa de fuerza mayor declarada con motivo y reconocida por soporte: clima fuera de lo operable, emergencia o incidencia de seguridad, falla comprobada del equipo, error de datos de la solicitud.
- Falta de ofertas: el cliente cancela una solicitud que sigue esperando operador. La solicitud no vence sola.

## Alertas y decisiones

Un umbral de tasa de cancelación (parámetro) genera una alerta en el panel con el detalle. Un administrador revisa, avisa por escrito y decide; no hay restricción automática. El proveedor puede apelar.

## Registro

Toda cancelación guarda quién, cuándo y motivo en el historial de la solicitud.
