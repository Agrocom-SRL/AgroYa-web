# ADR 0077 — Re-aceptación de los documentos legales

**Estado:** retirada por la enmienda del 2026-12-22; la aceptación por cuenta vuelve, una sola vez, con el [ADR 0108](0108-aceptacion-unica-de-los-documentos-legales.md) · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Relacionada con:** ADR 0046 (punto 31), ADR 0076 · App: ADR 0041 de `agroya` · Política: `docs/politicas/legal.md`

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

## Enmienda (2026-12-22): se retira por completo

Decisión del dueño: «nadie que no acepte se va a registrar; no deberíamos ni guardar ese check, y peor aún mostrarlo en el panel». Esta ADR queda retirada entera, no solo el punto 4 (el bloqueo en servidor nunca se construyó):

1. El servidor ya no exige que la versión aceptada sea la vigente, ni al registrarse (ADR 0046 punto 31) ni con `POST /api/cuenta/aceptaciones`: esa ruta se conserva solo para no romper una app instalada, pero ya no hace nada y siempre responde `200` con `legal_pendiente: null`.
2. Ya no se guarda ninguna constancia: `AceptacionesLegalesEloquent` perdió los métodos `exigirVigentes`, `registrarAlCrearCuenta`, `pendientesDe` y `aceptarVigentes`; el contrato `AceptacionesLegales` solo conserva `vigentes()` (lo que sigue usando `GET /api/legal/vigentes` y el editor versionado de `/terminos` y `/privacidad`, que no se tocan). `sec_usuarios.mayoria_declarada_en` deja de escribirse.
3. La ficha del panel (ADR 0096 F6) deja de mostrar aceptaciones: `LecturaAceptacionesDeUsuario` (su implementación `ObtenerAceptacionesDeUsuario`) ahora siempre devuelve una lista vacía.
4. La purga programada (`cuentas:purgar-constancias`, ADR 0047 punto 6) se retira: sin aceptaciones nuevas no hay nada que purgar. La tabla `sec_aceptaciones` sigue en el esquema por ahora (fila sembrada antes del retiro, o de datos reales si ya los hubiera); queda pendiente reconsolidarla y quitarla por completo siguiendo el patrón de otros retiros (invariante 15 de `CLAUDE.md`, excepción vigente en beta).
5. Lo que una app instalada todavía mande (`mayor_de_edad`, `acepta_terminos_version`, `acepta_privacidad_version` en el registro; `terminos_version`/`privacidad_version` en `POST /api/cuenta/aceptaciones`) se recibe y se ignora: ningún `422` por eso.

## Enmienda (2026-12-28): aceptación única (ADR 0108)

El [ADR 0108](0108-aceptacion-unica-de-los-documentos-legales.md) reemplaza los puntos 1, 2 y 5 de la enmienda del 2026-12-22: el servidor vuelve a guardar la aceptación y `POST /api/cuenta/aceptaciones` vuelve a tener efecto, para las cuentas que creó otra persona. Sigue vigente lo demás: no se vuelve a aceptar cuando cambia una versión, el panel no muestra aceptaciones y no hay plazo ni purga.
