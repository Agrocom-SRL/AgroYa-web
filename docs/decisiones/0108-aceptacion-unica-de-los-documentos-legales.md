# ADR 0108 — Aceptación única de los documentos legales

**Estado:** aceptada · **Fecha:** 2026-12-28 · **Decide:** el dueño · **Enmienda:** [ADR 0077](0077-reaceptacion-de-los-documentos-legales.md) · **App:** ADR 0065 de `agroya` · **Política:** [`legal.md`](../politicas/legal.md)

## Contexto

Google exige aceptar los términos antes de crear contenido, sin poder saltarlo ([`tiendas-y-privacidad.md`](../politicas/tiendas-y-privacidad.md) 1.9). La casilla del registro lo cumple. Las cuentas que crea la oficina desde el panel, y los operadores que registra el encargado de una empresa, entraban sin aceptar nada. Ninguna tienda pide aceptar cada versión nueva ni guardar la constancia por un plazo.

## Decisión

1. **Cada cuenta de app acepta una sola vez.** Quien se registra en la app, con la casilla del registro. La cuenta que creó otra persona, en su primer ingreso. Después no se vuelve a pedir, aunque los documentos cambien.
2. **Quién creó la cuenta lo dice `sec_usuarios.created_by`:** nulo si la persona se registró sola, con autor si la creó otra. Una cuenta debe aceptar si tiene autor y ninguna fila en `sec_aceptaciones`, de cualquier versión. Las cuentas que ya se registraron en la app no ven nada; las que ya había creado la oficina aceptan una vez.
3. **Se guarda lo mínimo:** documento, versión, fecha y app. Sin el identificador del dispositivo y sin copia en la bitácora. Se borra al eliminar la cuenta; no hay plazo de conservación. El registro nunca se rechaza por la versión: si la app no la envía, se anota la vigente.
4. **Se reutiliza lo que las apps ya conocen,** incluida la 1.0.2: `legal_pendiente` en la sesión y `POST /api/cuenta/aceptaciones`, con `422 version_legal_desactualizada` si la persona leyó un texto viejo. Una cuenta que no debe nada recibe `200` sin efecto.
5. **El servidor lo hace cumplir.** Con la aceptación pendiente, publicar, negociar, escribir y subir fotos o documentos responden `403` con `codigo: aceptacion_pendiente` y `legal_pendiente`. La lista de rutas está en `ExigirAceptacionLegal`. Leer, rechazar o retirar una oferta, pedir soporte y eliminar la cuenta siguen disponibles.

## Consecuencias

- Es `403` y no `409`: las apps leen un `409` de la negociación como «la oferta cambió».
- Una ruta nueva que publique o suba contenido se agrega a la lista a mano.
- Las cuentas demo (`agroya:demo`, `agroya:cuentas-demo`) se crean en nombre de un administrador, así que nacen con la aceptación anotada para entrar directo. Las demo ya creadas la ven una vez.
- El panel sigue sin mostrar aceptaciones (ADR 0077, enmienda del 2026-12-22).

- La versión aceptada no decide qué términos rigen un trabajo: rige la publicada el día en que se adjudicó ([`legal.md`](../politicas/legal.md)).

## Alternativas descartadas

- **Una columna nueva para marcar la cuenta creada por la oficina.** `created_by` ya lo dice y no hace falta migrar datos.
- **Pedir de nuevo en cada versión.** El dueño lo descartó y las tiendas no lo exigen.
- **Confiar solo en la pantalla de la app.** Deja pasar cuando no puede consultar la sesión.
