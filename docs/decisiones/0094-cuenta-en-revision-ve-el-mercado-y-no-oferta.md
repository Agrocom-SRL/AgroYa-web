# ADR 0094 — La cuenta en revisión ve el mercado y no oferta

**Estado:** Aceptada · **Fecha:** 2026-12-17 · **Decide:** el dueño · **Enmienda:** ADR 0046, punto 12 (qué ve la cuenta no aprobada) · **Referencia:** ADR 0058 de `AgroYa` (la app lleva al inicio al terminar los pendientes).

## Contexto

El mapa de solicitudes abiertas (`GET /api/solicitudes-abiertas` y su detalle) respondía `403 proveedor_no_habilitado` a toda cuenta de proveedor u operador que no estuviera aprobada y con un equipo apto. La persona que ya subió todo y espera la revisión no veía nada del mercado. El dueño decidió que una cuenta no aprobada puede ver todo, y que lo único que espera a la aprobación es operar: el cliente no publica solicitudes y el proveedor no oferta.

## Decisión

1. **Ven el mapa y el detalle** las cuentas de proveedor u operador `aprobado`, `pendiente` (en revisión) y `rechazado` (con algo por corregir), tengan o no un equipo apto (`DatosProveedor::veElMercado()`). La cuenta `suspendido` o `baja` sigue sin verlo (`403 proveedor_no_habilitado`), igual que la cuenta en espera (`403 cuenta_en_espera`, ADR 0066).
2. **El detalle no cambia**: es el mismo que recibe la cuenta aprobada antes de ofertar, sin nombre, teléfono, documento ni dirección del cliente. Esos datos se siguen entregando solo tras la adjudicación (`negociacion-contrato.md` §3.4).
3. **Operar sigue exigiendo la aprobación** y lo decide el servidor: ofertar, contraofertar y aceptar responden `403 cuenta_no_aprobada` (y ofertar sin equipo apto, `403 proveedor_no_habilitado`); publicar una solicitud responde `403 cuenta_no_aprobada`. Sin cambios en esas compuertas.
4. **`permisos` de `GET /api/cuenta/mis-datos` suma dos campos** para que las apps no deduzcan nada: `ve_solicitudes` (proveedor u operador sin espera y aprobado, en revisión o rechazado) y `puede_ofertar` (aprobado, sin espera ni restricción). `recibe_solicitudes` queda como el aviso de solicitudes nuevas, solo para la cuenta aprobada. Son campos nuevos y opcionales en el contrato: las apps instaladas siguen igual.
5. Los avisos de «nueva solicitud» siguen yendo solo a cuentas aprobadas y disponibles.

## Consecuencias

- Una cuenta recién registrada (todavía sin revisar) ve las solicitudes abiertas de Santa Cruz con sus lotes y fotos del terreno, como cualquier proveedor aprobado antes de ofertar. Es más exposición de la ubicación de los terrenos que antes; no se exponen datos de contacto.
- La app `operador` deja de mostrar el Estado de cuenta en lugar del mapa cuando la persona ya no tiene nada por hacer (ADR 0058 de `AgroYa`).
