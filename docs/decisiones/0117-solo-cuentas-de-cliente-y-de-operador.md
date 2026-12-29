# ADR 0117 — Solo hay cuentas de cliente y de operador

**Estado:** aceptada · **Fecha:** 2026-12-29 · **Decide:** el dueño · **Enmienda:** ADR 0028 (puntos 1 y 2: un proveedor con operadores a su cargo), 0044 (el alta de un operador bajo una cuenta existente), 0045 (punto 8: el encargado que marca a un operador), 0101 (la ruta que respondía `410` y la gestión de operadores existentes) y 0105 (ver las reglas pendientes) · **Relacionada con:** ADR 0047 (eliminación) y 0115 (solo personas).

## Contexto

Las apps tienen dos tipos de cuenta: cliente y operador. La API seguía ofreciendo lo que solo servía a un titular con operadores vinculados (listarlos, marcar su disponibilidad, reenviarlos a revisión y armar equipos a mano), y ninguna app lo usa.

## Decisión

1. **Solo hay cuentas de cliente y de operador.** Un operador es una persona, con uno o varios drones, y quien acepta un trabajo lo hace. Una segunda persona crea su propia cuenta y compite. No hay titular con integrantes, delegación ni disponibilidad de otra persona.
2. **Los nombres internos se quedan:** tablas `prv_*`, módulo `Proveedores`, rutas `/api/proveedores/*` y códigos de error.
3. **Se retiran** `GET` y `POST /api/proveedores/operadores`, `PUT /api/proveedores/operadores/{id}/disponibilidad`, `POST /api/proveedores/operadores/{id}/reenviar`, `GET` y `POST /api/proveedores/equipos`, `PUT /api/proveedores/equipos/{id}` y el permiso `proveedores.operador.crear`. Ninguna responde ya: una llamada vieja recibe `404`. La tabla `flo_equipos` sigue, y el equipo lo arma solo el sistema (ADR 0101, punto 4).
4. **No cambian** las cuentas `tercero` y `propio` ya existentes ni sus datos, lo que ve un operador vinculado, `PUT /api/proveedores/mi/disponibilidad` ni los campos que las apps leen (`disponibilidad_proveedor`, `cambiada_por_propia`, `rol`).

## Reglas decididas, pendientes de implementar

Ninguna de estas rige todavía; cada una llega en un PR posterior.

1. **Un trabajo a la vez.** Con uno en marcha, el operador solo puede ofertar o cerrar otro que termine más de 3 días antes del inicio del primero. Sin fecha, no puede.
2. **Al cerrar un trato, sus demás ofertas se retiran.** A esos clientes solo se les dice que el operador ya no está disponible, nunca el motivo.
3. **El operador elige con cuál dron aprobado oferta.**
4. **Los operadores de Agrocom tienen cada uno su cuenta**, con una marca que pone la oficina.

## Pendiente: eliminar una cuenta con operadores vinculados

`GET /api/cuenta/eliminacion` sigue respondiendo `operadores_vinculados` / `pedir_cambio_de_encargado` al titular de una empresa con otro operador aprobado. No se puede retirar todavía: la eliminación del titular alcanza a toda la empresa (retira las ofertas vigentes de sus operadores y borra las fotos y los documentos de todos sus drones, incluidos los que registró otra persona), así que sin el impedimento se borrarían datos ajenos. Tampoco hay otro motivo que sirva: la app descarta los que no conoce.

Para retirarlo, antes hay que limitar la eliminación del titular a sus propios drones y ofertas, o resolver las empresas que quedan (`proveedores:revisar-terceros`, ADR 0115). Los valores del contrato se retiran después, cuando la app ya no los interprete.
