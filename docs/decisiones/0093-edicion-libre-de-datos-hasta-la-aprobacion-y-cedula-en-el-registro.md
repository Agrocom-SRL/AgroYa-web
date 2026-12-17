# ADR 0093 — Edición libre de datos hasta la aprobación y cédula en el registro

**Estado:** Aceptada · **Fecha:** 2026-12-17 · **Decide:** el dueño · **Enmienda:** ADR 0088 (la edición única) · **Relacionada con:** ADR 0046 (persona única por documento), ADR 0089 (celular sin verificar). Contraparte en la app: ADR 0056 de `AgroYa`.

## Contexto

El dueño probó la app del operador con un registro nuevo. En «Datos personales» la app decía «Ya usaste tu única edición» sin que la hubiera usado, y Nombres, Apellidos y Documento salían «Sin registrar», aunque «Mis datos» sí mostraba el nombre.

Causa: el registro por celular (`RegistrarClientePorCelular` y `RegistrarProveedorPorCelular`) nunca pedía la cédula, así que creaba la cuenta **sin persona** (`sec_usuarios.persona_id = null`): el nombre quedaba solo en `sec_usuarios.name` (lo que lee «Mis datos» en `nombre_completo`) y en la ficha del proveedor. `GET /api/cuenta/datos` lee nombres, apellidos y documento de la persona (`sec_personas`), que no existía, y calculaba `puede_editar = persona && datos_editados_en == null`, o sea `false`; la app leía ese `false` como «edición gastada». `PUT /api/cuenta/datos` respondía además `409 sin_persona`. La regla de la edición única no se había gastado: nunca pudo empezar.

## Decisión

1. **Una sola fuente.** Los datos personales (nombres, apellidos y documento) viven solo en la persona (`sec_personas`); el nombre de la cuenta (`sec_usuarios.name`) la sigue. El registro crea la persona.
2. **Cédula obligatoria en el registro.** `POST /api/clientes/registro-por-celular` y `POST /api/proveedores/registro-por-celular` piden `documento_identidad: {tipo?, numero}`: `tipo` opcional (`ci` por defecto; `pasaporte` o `licencia_conducir`), `numero` de 4 a 20 caracteres (letras, números, espacios, puntos y guiones, la misma regla que la edición) y, si es `ci`, con la forma boliviana `1234567`, complemento y extensión opcionales (`1234567-1A LP`). Se guarda normalizado (`1234567-1ALP`). La persona se busca por documento (ADR 0046): si no existe se crea; si existe y ya tiene una cuenta de este tipo responde `409 cuenta_ya_registrada`; si tiene la del otro tipo, la cuenta nueva se enlaza a ella. En el proveedor también se guarda en `prv_proveedores.documento_identidad`. La regla vive en `ReglasDeContacto::reglasDocumentoDeIdentidad()`.
3. **Edición libre hasta la aprobación** (reemplaza la edición única del ADR 0088, puntos 1 y 2). Mientras la cuenta no está aprobada (pendiente, rechazada o en revisión), `PUT /api/cuenta/datos` cambia nombres, apellidos y documento sin límite. «Aprobada» es la ficha de cliente o proveedor en `aprobado` o que lo estuvo (`aprobado_en`), en `CuentaAprobada`. Aprobada, un cambio de esos tres responde `409 requiere_solicitud` y va por `POST /api/cuenta/datos/solicitudes`, con el flujo de la oficina que ya existe (Atención › Solicitudes de datos). Pedir una solicitud sin estar aprobada responde `409 edicion_disponible`. Aplica igual a clientes y a operadores y proveedores.
4. **El celular se edita libre siempre**, también aprobada, por `PUT /api/cuenta/datos` (`telefono`): es un dato de contacto que no se verifica (ADR 0089) y no sirve para entrar, así que pedirle una solicitud a la oficina no protege nada. Sigue único por tipo de cuenta (`422 telefono_en_uso`) y queda sin verificar.
5. **El correo no entra en este flujo**: sigue con su verificación por código.
6. **Edición parcial por bloques.** `PUT /api/cuenta/datos` recibe solo lo que cambia (al menos un campo): la app manda `nombres` y `apellidos`, o `documento_identidad` y `telefono`. Un valor igual al actual no cuenta como cambio, así que una cuenta aprobada puede mandar el bloque con la misma cédula y otro celular.
7. **Cuentas sin persona** (registradas antes de este cambio): `GET /api/cuenta/datos` responde `datos_incompletos: true` y `puede_editar: true`, y `PUT` debe llevar nombres, apellidos y documento juntos (`422 datos_incompletos`, con el campo que falta en `errors`). No se enlaza a una persona ya existente: un documento de otra persona responde `422 documento_en_uso`.
8. **Registrarse no cuenta como edición** y editar no gasta nada: `sec_usuarios.datos_editados_en` deja de escribirse y de leerse (la columna se queda, sin `DROP`). `edicion_usada_en` sigue en la respuesta, siempre `null`, por las apps instaladas. `PATCH /api/cuenta/mis-datos` sigue la misma regla para nombres y apellidos (cerrados solo con la cuenta aprobada) y ya no responde `edicion_agotada`.

## Apps sin la versión nueva

La API exige la cédula desde ya: una app vieja recibe `422` con `errors.documento_identidad` y no completa el registro. Se acepta porque las apps no están publicadas en las tiendas y la base de beta se reinicia con este release; el PR de la app (ADR 0056) agrega el campo. Las cuentas ya creadas sin cédula la completan desde «Datos personales» (punto 7).

## Datos del proveedor independiente en «Mis datos»

`GET /api/cuenta/mis-datos` entrega en `proveedor` los campos `rol`, `tipo`, `razon_social` y `documento_fiscal`. Para el independiente (`titularEsOperador()`), `rol` es siempre `titular`, `razon_social` es el nombre de la persona y `documento_fiscal` es `null`: no se le piden. No se dejan de enviar (las apps instaladas los leen y el tercero los usa): la app deja de mostrarlos al independiente y muestra solo `tipo`.

## Consecuencias

- No hace falta migración de datos: la marca de edición ya no se usa, y las cuentas sin persona se completan solas.
- Pendiente: el celular cambiado no se copia a `sol_clientes.telefono` ni a `prv_proveedores.telefono` (copias de la ficha que escribe el registro); el panel muestra el de la cuenta.
- Si una cuenta rechazada corrige su nombre o documento, la revisión de la oficina lo verá en la nueva revisión; una cuenta aprobada nunca cambia su identidad sin la oficina.
