# ADR 0077 — Re-aceptación de los documentos legales

**Estado:** aceptada, revisable · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Relacionada con:** ADR 0046 (punto 31), ADR 0076 · App: ADR 0041 de `agroya` · Política: `docs/politicas/legal.md`

## Contexto

La aceptación de los términos y la privacidad se guardaba solo al registrarse desde la app (`sec_aceptaciones`). Las cuentas creadas por la oficina desde el panel y los operadores que registra el encargado de una empresa nunca aceptaban, y subir una versión no obligaba a nadie a aceptar de nuevo (el ADR 0076 dejó la re-aceptación sin decidir).

## Decisión

1. **Se pide aceptar de nuevo.** Si la versión vigente de los términos o de la privacidad (`config/legal.php`) es más nueva que la última que aceptó la cuenta, o la cuenta nunca aceptó, la app muestra «Actualizamos los términos» y no deja seguir hasta aceptar.
2. **`legal_pendiente` en la sesión.** `POST /api/auth/token`, `GET /api/auth/sesion` y `POST /api/auth/renovar` devuelven `legal_pendiente`: `null` si la cuenta está al día, o un objeto con solo los documentos pendientes, `{terminos?: {version, url}, privacidad?: {version, url}}`. Las cuentas sin ninguna aceptación lo reciben con los dos.
3. **`POST /api/cuenta/aceptaciones`** con `{terminos_version, privacidad_version}` (las que la app mostró). Si las dos son las vigentes, inserta una fila en `sec_aceptaciones` por documento pendiente (fecha, app según el tipo de cuenta, dispositivo del token; el registro no guarda la IP, esto tampoco) y responde `{legal_pendiente: null}`. Si alguna no coincide, `422 version_legal_desactualizada` con las `vigentes`, el mismo código del registro. Repetirlo no duplica filas. Límite de 10 por minuto.
4. **El servidor no bloquea otros endpoints; la app hace de puerta.** Es una decisión: mantiene el cambio chico y no arriesga cortar a una cuenta con una versión mal configurada. Un bloqueo en el servidor (un middleware que responda `403 legal_pendiente` en las rutas de operación salvo sesión, aceptaciones, eliminación de cuenta y cierre de sesión, junto al de `cuenta.sin-eliminacion`) queda como mejora posible; haría falta consultar `sec_aceptaciones` en cada solicitud o cachear el resultado por cuenta.
5. **Los términos lo dicen.** Suben a `2026-6` (vigente desde 2026-12-10): al cambiar una versión, la app pide aceptarla antes de seguir.

## Consecuencias

- Cada subida de versión de `config/legal.php` pone a todas las cuentas ante la pantalla de aceptación: subir la versión es una decisión de fondo.
- La app lo implementa en su ADR 0041.
