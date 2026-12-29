# ADR 0118 — Un trabajo a la vez por operador

**Estado:** Aceptada · **Fecha:** 2026-12-29 · **Decide:** el dueño · **Relacionada con:** ADR 0038 (motor de negociación), ADR 0058, ADR 0105 (dron principal).

## Decisión

1. Con un trabajo en marcha (`adjudicada` o `en_ejecucion`), un operador solo puede ofertar o cerrar otro que **termine** (`ventana_hasta`) más de 3 días antes del inicio (`inicio_desde`) del primero. Si a cualquiera de los dos le falta la fecha, no puede. Con varios en marcha manda el inicio más próximo. Se libera al terminar o rescindir; un reclamo posterior (`en_reclamo`) no lo ocupa.
2. La regla es de la **persona que opera** el equipo de la oferta, con todos sus equipos y drones; no del proveedor ni del dron. Reemplaza al cruce de fechas.
3. **Al cerrar un trato**, las demás ofertas vigentes de ese operador se retiran solas (`retirada` y `no_disponible`), todas, incluidas las de trabajos que todavía podría tomar: puede volver a ofertar. No es una cancelación ni penaliza, y no cuenta contra el máximo de rondas.
4. **Al cliente no se le dice por qué.** Recibe el aviso `operador_no_disponible` y, si intenta aceptar o contraofertar, `409 otra_parte_no_disponible`. El operador recibe `409 operador_con_trabajo`.
5. El operador ve su límite en `GET /api/proveedores/mi` (`trabajo_en_marcha`) y en el detalle de la solicitud (`puede_ofertar`). Los avisos de solicitudes nuevas no salen a quien no podría tomarlas.
6. Al ofertar puede elegir el dron (`dron_id`), que pasa a ser el principal en la misma transacción.

## Cómo se garantiza

Cada decisión bloquea la cuenta de quien opera antes que las solicitudes (así van de a una por persona, también sin cuenta titular). Al aceptar se bloquean primero, por id, todas las solicitudes que se van a tocar y después sus ofertas (invariante 12); la transacción se reintenta ante un interbloqueo.

## Consecuencias

- **Reprogramar el inicio** (ADR 0058) no vuelve a aplicar la regla: adelantar un inicio puede dejar dos trabajos cercanos o cruzados. Lo acuerdan las dos partes; el límite para nuevas ofertas se recalcula con el inicio nuevo.
- Los trabajos adjudicados antes de esta regla siguen como estaban, aunque sean dos a la vez.
