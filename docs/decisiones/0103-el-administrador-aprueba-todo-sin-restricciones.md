# ADR 0103 — El administrador aprueba todo lo de una cuenta, sin restricciones

**Estado:** aceptada · **Fecha:** 2026-12-28 · **Decide:** el dueño · **Modifica:** ADR 0046 (puntos 16, 19 y 20), ADR 0062 (motivo obligatorio y separación de funciones del dron), ADR 0091 (la foto como requisito para aprobar) y ADR 0101 (la cascada salteaba los drones sin fotos) · **Conserva:** ADR 0032 (ciclo de aprobación) · **En la app:** ADR 0063 del repo `AgroYa`.

## Contexto

Una cuenta aprobada podía seguir sin ofertar: el dron sin fotos no se aprobaba, el que cargó el propio administrador tampoco, y el equipo podía quedar atado a un dron sin aprobar. El administrador tenía que resolver cada pieza por separado y el operador solo veía «necesitas un equipo apto».

## Decisión

1. **Nada le impide aprobar al administrador con permiso.** Ni documentos o fotos que faltan, ni haber cargado él mismo la cuenta, los documentos o el dron. Vale para la aprobación suelta y para «Aprobar todo». El motivo es opcional.
2. **Queda escrito.** El historial dice quién, cuándo, qué faltaba, el motivo si lo dio y si él mismo lo había registrado. Si faltaban documentos, la cuenta queda «verificada por la oficina». Todo eso es interno del panel: no viaja en avisos ni en la API.
3. **«Aprobar todo»** (`AprobarTodoDelOperador`, `AprobarTodoDelCliente`) aprueba en una transacción documentos, cuenta, proveedor, fotos y drones, y termina con un equipo apto. Es idempotente y repara cuentas ya aprobadas a las que les quedó algo. Si algo no puede quedar aprobado, no cambia nada y dice qué.
4. **Lo rechazado también**, porque la confirmación lo lista. No es una transición nueva de las tablas de estado: la aprobación suelta de algo rechazado sigue pasando por el reenvío. Un documento o una foto rechazados solo se aprueban si no hay otro que valga. La confirmación lleva la huella de lo que mostró; si los datos cambiaron, se pide revisarla.
5. **Lo suspendido y lo dado de baja no se toca.** Tienen su propia rehabilitación, que sigue exigiendo los documentos.
6. **Un dron registrado después de aprobar la cuenta** queda pendiente solo él. La cuenta sigue aprobada y el operador trabaja con los que ya tenía.
7. **Equipo.** Al aprobar un dron, si el equipo vigente del operador usa uno sin aprobar, se cierra y se arma con el aprobado. Un equipo con dron aprobado no se reemplaza.
8. **Las fotos del dron son un aviso.** `faltan_fotos` no bloquea, y `siguiente_paso` es `listo` con un dron aprobado aunque no tenga fotos.
9. **La API explica qué falta.** `GET /api/cuenta/mis-datos` suma `requisitos`, `drones` y `aptitud`; `422 equipo_no_apto` conserva el código y su mensaje dice la causa.

La cuenta dueña de un proveedor o de un operador sigue sin poder aprobarse a sí misma (`SeparacionDeFunciones`): no es un administrador aprobando lo que cargó.

## Alternativas descartadas

- **Exigir motivo cuando falta algo:** el dueño pidió que nada frene la aprobación; el historial ya dice qué faltaba.
- **Agregar `rechazado → aprobado` a las tablas de estado:** abriría esa acción en todas las pantallas, sin una confirmación que lo advierta.

## Consecuencias

- Una persona sola puede cargar y aprobar una cuenta completa. El control pasa de impedirlo a poder auditarlo.
- Los clientes pueden recibir ofertas de un dron sin fotos.
- Elegir el dron principal lo resuelve el [ADR 0105](0105-dron-principal-del-operador.md), sobre el equipo vigente.
