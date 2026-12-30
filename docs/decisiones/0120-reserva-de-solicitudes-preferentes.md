# ADR 0120 — Reserva temporal de las solicitudes preferentes

**Estado:** Aceptada · **Fecha:** 2026-12-29 · **Decide:** el dueño · **Relacionada con:** ADR 0099, 0118, 0119.

## Contexto

El equipo Agrocom (ADR 0119) ya va primero en las oleadas, pero el mapa lo ve cualquiera desde el primer minuto.

## Decisión

1. Es preferente la solicitud que cumple al menos N de cuatro criterios configurados (hectáreas, limpieza, cultivo, provincia; N = 3). Un dato nulo no cumple y un criterio sin configurar no cuenta.
2. Al abrirse, una preferente queda reservada (30 minutos) para quien tiene prioridad. No si es urgente, relanzada o nadie del equipo puede tomarla. La decisión y la hora de fin quedan en `neg_reservas`; cambiar la configuración no las altera.
3. Mientras dura, quien no tiene prioridad ni una negociación previa no recibe aviso, no la ve y no puede ofertar, con la misma respuesta que una solicitud ajena. `ReservaPreferente::ocultas()` es el único lugar que lo decide y depende de la hora, no del programador.
4. Termina al vencer, si todos los avisados la omiten, si ya nadie del equipo puede tomarla o si pasa a urgente.
5. Nace apagada. El cliente no nota nada y `publicada_en` no cambia.
6. No se dice en las apps, el sitio, los términos, la privacidad, la API ni `openapi.yaml`.

## Consecuencias

- El anillo siguiente puede tardar hasta un minuto cuando el equipo deja de poder tomarla sin omitirla (lo detecta `negociacion:avanzar-oleadas`).
- La reserva se escribe justo después de publicar, no en la misma transacción.
