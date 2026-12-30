# ADR 0105 — El operador elige su dron principal

**Estado:** aceptada · **Fecha:** 2026-12-28 · **Decide:** el dueño · **Completa:** [ADR 0101](0101-toda-cuenta-de-campo-es-operador.md) (punto 5) y [ADR 0103](0103-el-administrador-aprueba-todo-sin-restricciones.md) (puntos 6 y 7) · **En la app:** ADR 0064 del repo `AgroYa`.

## Contexto

Un operador aprobado puede registrar otro dron: queda pendiente solo ese dron y la cuenta sigue aprobada. Con dos drones aprobados no había forma de decir con cuál trabaja: el sistema dejaba el equipo con el primero (ADR 0101, punto 5).

## Decisión

1. **El principal es el dron aprobado del equipo vigente del operador.** No se guarda en otra columna: el equipo ya es lo que se usa para ofertar y lo que ve el cliente, y un operador tiene uno solo. Las cuentas existentes quedan con el de su equipo, sin migrar datos.
2. **`PUT /api/proveedores/drones/{id}/principal`** cierra el equipo del operador y arma uno con ese dron, en una transacción. Es del titular, sobre su propia ficha de operador (o la del único operador que tenga). Repetirlo no cambia nada. Un dron ajeno responde 404; uno que no está aprobado, `409 dron_no_aprobado`; uno que vuela otro operador, `409 dron_en_otro_equipo`; una cuenta que no puede armar equipos, `409 operador_no_disponible`.
3. **Aprobar otro dron no cambia el elegido.** El primero aprobado es el principal por defecto.
4. **Si el principal deja de estar aprobado**, el equipo pasa al dron aprobado más antiguo del operador, que recibe el aviso `dron_principal_cambiado`. Sin otro, la cuenta queda sin principal y conserva su equipo, que vuelve a servir si el dron se rehabilita. Rehabilitarlo no le quita el lugar al que lo reemplazó.
5. **Las ofertas y los trabajos conservan su equipo, y por lo tanto su dron.** Una oferta enviada con el dron anterior se puede aceptar mientras ese dron siga aprobado, no lo use otro operador y el operador tenga otro equipo apto. Si el equipo se cerró sin reemplazo, sigue sin poder aceptarse.
6. **Cambiar de dron no libera la agenda.** El cruce de fechas al adjudicar mira todos los equipos que comparten operador o dron, no solo el de la oferta.
7. **Un trabajo adjudicado sigue siendo de quien lo ejecuta.** `GET /api/proveedores/mi/servicios` y su detalle incluyen los de equipos ya cerrados de la cuenta. Antes, un operador de empresa que no es titular dejaba de verlos al cerrarse su equipo. Finalizar, subir avances y chatear no dependían de la vigencia.
8. **`principal`** se agrega a `GET /api/proveedores/drones`, a `drones` de `GET /api/cuenta/mis-datos` y a la ficha del operador en el panel. Es el de la cuenta que consulta.

## Alternativas descartadas

- **Una columna `principal` en `flo_drones`:** serían dos fuentes para lo mismo, y podrían contradecir al equipo con el que de verdad se oferta.
- **Varios equipos abiertos por operador:** rompe el índice que garantiza uno solo y deja a una persona en dos trabajos a la vez.

## Consecuencias

- La única migración amplía el CHECK de tipos de `ntf_notificaciones` para el aviso del punto 4.
- Un equipo que empezó hoy se retira con borrado lógico al cambiar de dron, porque dos vigencias no comparten un día. Las lecturas de ofertas, trabajos y calificaciones incluyen los equipos retirados.
- En una empresa con varios operadores, por ahora elige solo el titular, y solo el suyo (decisión del 2026-12-28). Los demás siguen con el equipo que se les arme.

## Nota (2026-12-29, ADR 0117)

Queda decidido, sin implementar, que el operador elige con cuál dron aprobado oferta. Detalle en el [ADR 0117](0117-solo-cuentas-de-cliente-y-de-operador.md).
