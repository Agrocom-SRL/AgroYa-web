# ADR 0119 — Equipo Agrocom: cada operador con su cuenta y una marca de la oficina

**Estado:** Aceptada · **Fecha:** 2026-12-29 · **Decide:** el dueño · **Relacionada con:** ADR 0028, 0101, 0115.

## Contexto

Los operadores de Agrocom colgaban de un único proveedor `propio`, compartido, y el panel no permitía crear más.

## Decisión

1. El equipo Agrocom son cuentas `independiente` normales con `prv_proveedores.es_de_agrocom`. Mismos requisitos de aprobación que cualquier operador.
2. La marca la pone la oficina, en el alta o en la ficha, con el permiso `proveedores.operador.marcar_agrocom` (por defecto solo el Administrador). El cambio queda en la bitácora.
3. Los marcados tienen la misma prioridad que `propio` en las oleadas de avisos y en el orden recomendado. `Proveedores` la responde (`DatosProveedor::tienePrioridad()` y el grupo de `aprobadosDelGrupo()`).
4. Ni la API ni las apps muestran la marca.
5. `proveedores:separar-equipo-agrocom` (simula sin `--aplicar`, repetible) da a cada operador de la cuenta interna su cuenta del equipo, con su `operador_id`, documentos y drones. No mueve al titular ni a quien tiene ofertas vigentes o trabajos sin cerrar.
6. El tipo `propio` y `AlcanceDelIntegrante` se conservan.

## Consecuencias

- La historia anterior (solicitudes, ofertas, calificaciones y equipos cerrados) queda en la cuenta `propio`: la cuenta nueva empieza sin calificación propia. Los bloqueos de un cliente contra la cuenta interna no pasan a las cuentas nuevas, ni los auxiliares.
- Los privilegios por hectáreas, cultivos o sectores quedan para otra iteración.
