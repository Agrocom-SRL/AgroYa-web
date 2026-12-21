# ADR 0089 — Acceso solo con código por correo; el celular queda como contacto sin verificar

> **Nota (2026-12-21):** el dueño descartó SMS y WhatsApp definitivamente por sus trabas. El correo es el único canal del código; la revisión «si aparece un proveedor de SMS barato» ya no aplica.

**Estado:** Aceptada · **Fecha:** 2026-12-17 · **Decide:** el dueño · **Reemplaza en parte:** ADR 0086 (código por SMS o por correo) y ADR 0087 (acceso por celular o correo, paso 3 con Firebase Phone Auth y paso 4 del celular) en todo lo que es SMS · **Relacionada con:** ADR 0046 (cuentas separadas por app, contacto único por tipo de cuenta). Contraparte en la app: ADR 0053 de `AgroYa`.

## Contexto

El ADR 0086 dejó el código por SMS o por correo y el 0087 resolvió el SMS con Firebase Phone Auth. En Bolivia cada SMS de Firebase cuesta alrededor de USD 0,22: demasiado para una plataforma que verifica en cada registro e ingreso. WhatsApp ya se había descartado (ADR 0086). La base de datos se resetea en el próximo release, así que no hay cuentas existentes que migrar.

## Decisión

1. **El único canal del código es el correo.** La cuenta de app se identifica y entra solo con su correo verificado. Se retira el SMS por completo: ni código propio por SMS ni Firebase Phone Auth.
2. **Rutas.** Se conservan los nombres (la app ya los usa):
   - `POST /api/verificacion-celular/iniciar` recibe solo `correo` (y `canal` opcional, solo `correo`). Si llega `telefono` o `canal: sms` responde siempre `422` con el mismo cuerpo: `codigo: canal_no_disponible`, `canal: sms`.
   - `POST /api/sesion/por-celular` acepta solo tokens de correo; un token de celular responde `422 token_de_verificacion_invalido`. Al abrir la sesión el correo queda verificado.
   - `POST /api/clientes/registro-por-celular` y `/api/proveedores/registro-por-celular`: el token tiene que ser de correo (`422 token_de_verificacion_invalido` si es de celular); `telefono` pasa a obligatorio.
   - `POST /api/cuenta/eliminacion/codigo` solo con `canal: correo` (`sms` responde `422 canal_no_disponible`); `POST /api/cuenta/eliminacion` solo con `codigo`.
   - Se retiran `POST /api/verificacion-celular/firebase`, `POST /api/cuenta/telefono/verificacion/firebase`, `POST /api/cuenta/telefono/verificacion` y `/confirmar`.
3. **El celular es un dato de contacto obligatorio en el registro, sin verificar.** Se guarda normalizado (E.164) y sigue siendo único por tipo de cuenta (`409 cuenta_ya_registrada`). Ya no se verifica en ninguna parte; `telefono_verificado` queda en `false` en las cuentas nuevas.
4. **Cambio de correo desde el panel** (otro PR, `feature/panel-correo-de-cuenta`): la oficina puede cargar o cambiar el correo de una cuenta para que la persona recupere el acceso cuando pierde su correo. Al entrar con el código enviado a ese correo, queda verificado.
5. **Limpieza.** Se borran `CanjearTokenDeFirebase`, `VerificadorDeTokenDeFirebase*`, `TokenDeFirebaseInvalido`, `VerificarTelefonoDeCuenta`, el bloque `verificacion.firebase` y las variables `FIREBASE_ANTIGUEDAD_MAXIMA_MINUTOS` y `FIREBASE_VERIFICADOR_FALSO`, el limitador `verificacion-celular-firebase` y la dependencia `firebase/php-jwt`. `FIREBASE_CREDENTIALS` y `FIREBASE_PROJECT_ID` se quedan: son del push (FCM, ADR 0059).

## Servidor de correo (SMTP)

Todo el acceso depende ahora del correo. **En producción el SMTP tiene que ser un correo institucional de la empresa** (dominio propio o Microsoft 365/Google Workspace de Agrocom). El Gmail de desarrollo sirve solo para pruebas:

- Gmail personal admite alrededor de 500 envíos por día; pasado el límite, nadie puede registrarse ni entrar hasta el día siguiente.
- Los correos desde un Gmail personal con muchos destinatarios suelen caer en spam.
- Gmail fuerza el remitente a esa cuenta: los códigos saldrían a nombre de una persona y no de AgroYa.

Con Gmail se usa `smtp.gmail.com`, puerto 587, TLS y una contraseña de aplicación. El panel (Configuración > Correo) lo avisa. Si la empresa decide producir con el Gmail de desarrollo, asume esos límites.

## Consecuencias

- Costo por código: cero (fuera del servidor de correo).
- Una persona sin correo no puede registrarse; la oficina puede cargarle uno desde el panel.
- La política de privacidad (`lang/es/legal.php`) todavía menciona Firebase Authentication y el SMS: hay que actualizarla con una versión nueva de los textos legales (ADR 0077).
- Revisable si aparece un proveedor de SMS barato (ver la enmienda: el punto de extensión ya no existe).

## Enmienda (2026-12-17)

El dueño pidió quitar todo lo del SMS, también lo que quedaba dormido:

1. **Restos del SMS retirados.** `CanalDeCodigo` tiene solo `correo`; `EnviadorEnrutado` solo envía por correo; se quitaron el punto de extensión `verificacion.canales.sms.adaptador`, el canal de desarrollo que reemplazaba al SMS con Mailpit (`EnviadorDeCodigoPorCorreoLocal`, `CorreoDeCodigoLocal`, mailer `codigo_local`, `VERIFICACION_CODIGO_POR_CORREO_LOCAL*`; en local el SMTP ya es Mailpit) y la respuesta `422 canal_no_disponible` con `canal: sms`. `POST /api/verificacion-celular/iniciar` sin `correo` o con `canal` distinto de `correo`, y `POST /api/cuenta/eliminacion/codigo` con `canal: sms`, responden ahora `422` de validación. `IniciarVerificacionDeCelular::ejecutar()` recibe solo el correo y la app. La migración `2027_01_17_100000_borra_los_codigos_por_sms` borra las filas `canal = sms` de `sec_codigos_verificacion` y `sec_verificaciones_telefono` (temporales; las columnas son texto, no enum). Las columnas `telefono` de las cuentas se quedan: el celular sigue como contacto obligatorio.
2. **Correo obligatorio en las altas.** Sin correo una cuenta no puede entrar, así que el `email` es obligatorio (formato válido, guardado en minúsculas, único por tipo de cuenta, sin verificar) en el alta de operador desde la app del proveedor (`POST /api/proveedores/operadores`, `422` con el error en `email`) y en las altas manuales del panel de clientes, proveedores y operadores. Se prueba la primera vez que la persona entra con el código.
3. **Sin el informe «Cuentas sin celular verificado».** La página de Sistema que listaba las cuentas sin teléfono verificado o con el teléfono repetido (recomendada en el ADR 0082 y construida con el 0086) se retiró con su ruta `GET /panel/informe-cuentas-sin-telefono`, su caso de uso, su vista y sus textos: el celular ya no se verifica y toda cuenta del servidor entró con el código por correo. La migración `2027_01_22_100000_retira_el_menu_de_cuentas_sin_telefono` da de baja su entrada de `sec_menus` en las bases ya sembradas.
