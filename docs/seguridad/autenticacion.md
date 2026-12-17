# Autenticación de las apps y del panel

> **Vigente desde el ADR 0089 (2026-12-17):** el código de acceso llega **solo por correo**. El SMS, Firebase Phone Auth y
> sus rutas (`/api/verificacion-celular/firebase`, `/api/cuenta/telefono/verificacion*`) se retiraron; `iniciar` recibe
> `correo` y `app`, el ingreso y el registro canjean el token del correo, y el celular es un dato de contacto obligatorio
> sin verificar. Las altas (operador desde la app, y cliente, proveedor y operador desde el panel) exigen `email`. Donde
> el texto de abajo hable de SMS, Firebase o celular verificado, manda esta nota.

> **Etapa 3 del ADR 0082 aplicada (2026-12-15).** Las cuentas de las apps (cliente y proveedor) ya no tienen usuario ni
> contraseña: entran solo con el celular verificado por un código por SMS (`POST /api/sesion/por-celular`) y se
> registran con `POST /api/clientes/registro-por-celular` y `POST /api/proveedores/registro-por-celular`. Se retiraron
> `POST /api/auth/token` (el login con usuario o teléfono y contraseña, con su limitador `login-campo` y el bloqueo
> temporal), `GET /api/auth/recuperar/metodos`, `POST /api/auth/recuperar` y `/confirmar`, `POST /api/cuenta/contrasena/codigo`,
> `PUT /api/cuenta/contrasena`, `POST /api/clientes/registro` y `POST /api/proveedores/registro`. `POST /api/cuenta/eliminacion`
> se confirma solo con el `codigo`. Siguen `GET /api/auth/sesion`, `POST /api/auth/renovar` y `DELETE /api/auth/token`. El
> login del panel (usuario y contraseña de las cuentas `panel`) no cambia. Las menciones de los endpoints retirados en las
> secciones de abajo quedan como historia hasta que se reescriban.
>
> **ADR 0086 (2026-12-16), que reemplaza al 0082:** WhatsApp salió del producto. El código de un solo uso sale por SMS
> (al celular) o por correo; sin proveedor de SMS el canal responde `503 canal_no_disponible`. El SMS llegará con Firebase
> Phone Auth y el ingreso y registro por correo en PR siguientes.

## Tres tipos de cuenta

`sec_usuarios.tipo_cuenta` es `panel`, `cliente` o `proveedor` (ADR 0046). El panel autentica solo cuentas `panel`; `POST /api/auth/token` emite token solo a cuentas `cliente` o `proveedor` y recibe `app` (`cliente` o `proveedor`), la app desde la que se ingresa. Si el tipo de la cuenta no es el de la app, responde `403 tipo_de_cuenta_incorrecto` con el tipo de la cuenta y no emite token. Una cuenta del otro mundo (panel desde la app, o app desde el panel) recibe la misma respuesta que una credencial inválida, para no revelar qué cuentas existen. El token identifica cuenta y dispositivo, no un rol: la respuesta de `POST /api/auth/token` y de `GET /api/auth/sesion` trae `cuenta` (con su `tipo`, su estado de aprobación y lo que falta para aprobarla), `persona` y `verificacion`. Qué puede hacer la cuenta lo decide el servidor en cada caso de uso según su tipo y su estado (`403 cuenta_no_aprobada`).

## Teléfono, correo de respaldo y una cuenta de cada tipo

Toda cuenta de app se identifica por su **celular** (en formato internacional) **o su correo**, al menos uno verificado con un código antes de crear la cuenta (ADR 0082, 0086 y 0087). En el registro la persona puede dar los dos: el que verificó queda verificado (`telefono_verificado_en` o `correo_verificado_en`) y el otro queda sin verificar hasta que lo verifique desde el perfil. Las cuentas que ya tienen usuario y contraseña siguen entrando con el usuario o el teléfono hasta la etapa 3 del ADR 0082. `sec_usuarios` tiene índices únicos parciales `(telefono, tipo_cuenta)` y `(email, tipo_cuenta)`, y `sec_personas` uno por `(documento_tipo, documento_numero)` con `sec_usuarios` por `(persona_id, tipo_cuenta)`: no hay dos cuentas de cliente con el mismo teléfono o el mismo correo, ni dos de proveedor; el mismo teléfono sí sirve a una cuenta de cada tipo. Registrarse otra vez en un tipo que ya tiene cuenta con ese teléfono o ese documento responde `409 cuenta_ya_registrada` con el tipo, sin crear nada ni devolver datos: la app dice «Ya tienes una cuenta, inicia sesión» y, si le falta completar algo (selfie, documentos), la guía el `falta` de la sesión.

## Registro y verificación del celular (ADR 0082)

El registro de las dos apps no pide usuario ni contraseña:

1. La app pide nombre y apellido y los guarda solo en las preferencias del teléfono.
2. La persona escribe su celular o su correo (`telefono` o `correo`, uno solo, y `canal` opcional que tiene que corresponder al destino); con correo, el servidor le envía un código de 6 dígitos y responde `202 {modo: codigo, verificacion_id, expira_en, reenviar_en}`; con celular la API no envía SMS y responde `202 {modo: firebase}`: la app envía y valida el SMS con Firebase Phone Auth (proyecto `FIREBASE_PROJECT_ID`) y canjea el ID token en `POST /api/verificacion-celular/firebase` (`firebase_id_token`, `app`), que verifica firma RS256 con las claves públicas de Google, `aud`/`iss` del proyecto, `exp`, `iat`, `auth_time` (10 minutos), `sub`, proveedor `phone` y `phone_number`, y responde el mismo `token_de_verificacion` que `confirmar` (`422 firebase_token_invalido`; límites: 5 por minuto y 20 por hora por IP, 5 por hora por celular). En `local`/`testing`, `FIREBASE_VERIFICADOR_FALSO=true` acepta el token `prueba:+591XXXXXXXX` sin red (ADR 0087, enmienda del paso 3).
3. Con el código confirmado el servidor entrega un `token_de_verificacion` (un solo uso, 30 minutos, atado al teléfono y a la app) y, con él, crea la cuenta con nombre, apellido, teléfono verificado y el tipo que fija la app. Antes de verificar no se guarda nada de la persona en el servidor, salvo la verificación en curso (teléfono y hash del código), que se limpia a las 24 horas de vencida.
4. Después la persona completa su documento, su correo y, en el cliente, los datos de su empresa si corresponde; el proveedor sigue con la selfie, el documento, el dron y sus documentos.

El código vence a los 10 minutos, se usa una vez, admite 5 intentos y se guarda solo su hash (nunca en claro en la base, los logs, la bitácora ni las colas). El inicio responde igual para cualquier celular o correo y se limita por IP (5 por minuto, 20 por hora) y por destino (5 por hora por celular y 5 por hora por correo, 30 segundos entre envíos). Por etapas, la entrada a las apps pasa a ser solo el celular con el código (etapa 2) y se retiran el usuario, la contraseña y su recuperación (etapa 3); el panel conserva usuario y contraseña (ADR 0004). Lo que falta decidir está en el ADR 0082, «Pendiente de decidir».

**Entrar con el celular (etapa 2).** `POST /api/sesion/por-celular` recibe el `token_de_verificacion`, la `app` y el dispositivo (`uuid_dispositivo`, `nombre_dispositivo`, `role_id` opcional). El contacto sale del token: un celular busca la cuenta por su teléfono y un correo por su correo (ADR 0087). Si ese contacto tiene una cuenta del tipo de la app, gasta el token (el contacto queda verificado) (si esa única cuenta tenía el teléfono sin verificar, queda verificada: el código que llegó por SMS a ese número ya lo prueba; decisión del dueño, 2026-12-15) en la misma transacción y responde `200` con la misma sesión que `POST /api/auth/token` (incluida `eliminacion`) más `falta` (`telefono` y/o `correo` si la cuenta no los tiene; el documento de la ficha queda pendiente). Sin cuenta responde `404 sin_cuenta` sin gastar el token, y la app sigue al registro por celular con el mismo. Tampoco lo gastan `403 cuenta_deshabilitada`, `409 telefono_en_conflicto` (más de una cuenta de esa app con ese teléfono: va al informe del panel) ni `409 rol_dispositivo_requerido` (se reintenta con `role_id`). Un token inexistente, vencido, usado o de otra app responde el `422 token_de_verificacion_invalido` del registro. Límite `sesion-por-celular`: 10 por minuto y 60 por hora por IP.

La verificación «a la inversa» del ADR 0071 (la persona enviaba el código al número de la empresa y un webhook lo comprobaba) está reemplazada y se retira del código al implementar la etapa 1.

### Contraseña de las cuentas existentes

Solo las cuentas creadas antes del registro sin contraseña la tienen, hasta la etapa 3 del ADR 0082. La contraseña de una cuenta de app pide **4 caracteres como mínimo** (100 como máximo) y ninguna regla de composición: sin mayúsculas, números ni símbolos obligatorios y sin lista de prohibidas. Lo compensan el límite de intentos y el bloqueo temporal del login (ver «Límite de intentos del login»), que responden igual exista o no la cuenta. El panel conserva sus propias reglas.

### Qué prueba el teléfono y qué no

Un teléfono único **no prueba que quien se registra sea su dueño**: un impostor podría registrar primero el de otra persona. La prueba de posesión es el **código enviado por SMS** al número (ADR 0086, que reemplaza al 0082; con Firebase Phone Auth desde el ADR 0087, paso 3). En el registro nuevo la cuenta nace con el teléfono verificado; en una cuenta anterior, mientras la persona no lo confirma, `telefono_verificado_en` es nulo, el teléfono es dato de contacto y el control real de identidad es la aprobación de un administrador con selfie en cámara y documento; sin ella nadie opera en el mercado. Controles:

- **Verificar el teléfono**: `POST /api/cuenta/telefono/verificacion` (`canal`: `sms`) envía el código al teléfono de la cuenta y `POST /api/cuenta/telefono/verificacion/confirmar` (`codigo`) lo confirma y marca `telefono_verificado_en`. `POST /api/auth/token` y `GET /api/auth/sesion` devuelven `usuario.telefono_verificado` para que la app lo pida mientras sea `false`. `verificacion.telefono.exigido_para_aprobar` (falso por defecto) impide aprobar una cuenta con el teléfono sin verificar.
- **Frecuencia**: `registro-publico` (5 por minuto y 20 por hora por IP), un tope de `409` por IP (5 por hora, luego `429`) y límites por teléfono y documento consultados, también en el cambio de teléfono.
- **No revelar de más**: mensajes iguales y sin datos. **Riesgo aceptado y mitigado**: «ya tienes una cuenta» confirma que un teléfono o documento está registrado en Agrocom; es un dato de poco valor y está limitado por frecuencia.
- **Comprobación manual**: la ficha muestra «Teléfono sin verificar» y el administrador puede llamar o escribir al número antes de aprobar y marcarlo verificado (con su nombre y motivo).
- **Recurso de la víctima**: la oficina compara selfie y documento, elimina la cuenta falsa con motivo y libera el teléfono.

## Códigos de un solo uso

Un mismo mecanismo sirve a la verificación del teléfono y a la eliminación de la cuenta. El propósito va en `sec_codigos_verificacion.proposito` (`verificar_telefono` y `eliminar_cuenta`; `recuperar_acceso`, `cambiar_contrasena` y `cambiar_telefono` quedan en el enum por las filas ya guardadas y nadie los emite) y el canal en `canal`:

| Canal | Destino | Cómo sale |
|---|---|---|
| `correo` | correo de respaldo | `Notification` con el correo configurado en el panel (`plt_configuraciones`, grupo `correo`) o, sin él, el del `.env`; en local y en la demo es Mailpit (`http://localhost:8025`). Ver `docs/seguridad/correo.md` |

`EnviadorDeCodigo` es la interfaz de dominio; el dominio no conoce a ningún proveedor. Un canal sin adaptador responde `503 canal_no_disponible` (sin tocar la cuenta) y la app ofrece otro. El único canal es `correo` (ADR 0089): WhatsApp y el SMS se retiraron.

- **El código**: 6 dígitos, guardado con hash, vence a los 10 minutos (`verificacion.codigo.vigencia_minutos`), un solo uso, 5 intentos, un código vigente por cuenta y propósito (pedir otro anula el anterior), máximo 3 envíos por hora y 10 por día por cuenta, más el límite por IP. No se escribe en logs, bitácora ni respuestas; la fila guarda cuándo se pidió y cuándo se confirmó, y los cambios de la cuenta que provoca (contraseña, teléfono verificado) quedan en la bitácora sin valores.
- **Canal probado**: confirmar un código marca `email_verificado_en`.
- **Modo de desarrollo**: `VERIFICACION_MODO_DESARROLLO=true` fija el código en `000000` y solo se respeta con `APP_ENV` en `local` o `testing`. Sin correo configurado (mailer `log` y sin servidor en el panel) el canal `correo` responde `503 canal_no_disponible`.

## Recuperar el acceso y cambiar el teléfono desde la app

No hay página web ni enlace de restablecimiento para las cuentas de app (el del ADR 0004 queda solo para el panel), y tampoco recuperación ni cambio de contraseña: las cuentas de app no la tienen (ADR 0082, etapa 3). Quien pierde la sesión vuelve a entrar con su celular y el código por SMS (`POST /api/verificacion-celular/iniciar` y `/confirmar`, luego `POST /api/sesion/por-celular`). Los casos de uso `RecuperarAcceso` y `CambiarContrasenaDeCuenta` se borraron del código; los valores `recuperar_acceso`, `cambiar_contrasena` y `cambiar_telefono` de `sec_codigos_verificacion.proposito` siguen en el enum `PropositoDeCodigo` solo porque puede haber filas guardadas con ellos: nadie los emite.

- **Límites de los códigos y `Retry-After`.** Cada cuenta puede pedir 3 códigos por hora y 10 por día, y entre dos códigos por el mismo canal pasan al menos 30 segundos (`verificacion.codigo.intervalo_reenvio_segundos`). Pasarse responde `429` (`demasiados_codigos` o `reenvio_demasiado_pronto`). **Todo `429` de la API lleva `Retry-After` en segundos**, calculados con la ventana real (la hora o el día del cupo, el intervalo, el bloqueo temporal del login o el límite por IP); el manejador de errores conserva el encabezado.
- **Contactos de recuperación desde el perfil (ADR 0087, paso 4).** La persona agrega, cambia o verifica su correo o su celular para recuperar la cuenta si pierde uno de los dos:
  - **Correo:** `POST /api/cuenta/correo/verificacion` (`correo`) envía un código (`propósito = verificar_correo`) **atado a ese correo** (el HMAC incluye el correo: no sirve para otro); `POST /api/cuenta/correo/verificacion/confirmar` (`correo`, `codigo`) lo deja como correo de la cuenta con `correo_verificado_en`. `409 correo_ya_verificado` si ya es el verificado; `409 correo_en_uso` si lo tiene otra cuenta del mismo tipo (sin datos de ella). Si reemplaza a un correo verificado, el anterior recibe `CorreoDeRespaldoCambiado`. Límites: por IP 5 por minuto y 20 por hora, por correo 5 por hora, por cuenta 10 por hora, más el cupo de códigos de la cuenta.
  - **Celular:** `POST /api/cuenta/telefono/verificacion/firebase` (`firebase_id_token`): la API verifica el ID token de Firebase Phone Auth y su `phone_number` queda como celular verificado (`409 telefono_en_uso`, `422 firebase_token_invalido`, `503` con el acceso por celular apagado). Límites: por IP los del canje (5 por minuto, 20 por hora), por celular y por cuenta 5 por hora. No revoca sesiones: el cambio lo hace la propia persona, probando el número nuevo. La ruta con código propio por SMS (`/api/cuenta/telefono/verificacion`) sigue sin adaptador (`503`).
  - **Nunca sin contacto verificado:** el contacto nuevo queda verificado al reemplazar al anterior, y `PATCH /api/cuenta/mis-datos` con `correo_respaldo` (que deja el correo sin verificar) responde `422 ultimo_contacto_verificado` si ese correo era el único contacto verificado.
  - La sesión (`usuario` de `GET /api/auth/sesion`) trae `telefono`, `correo`, `telefono_verificado` y `correo_verificado`.

## Eliminar mi cuenta

La persona elimina su cuenta desde la app: `GET /api/cuenta/eliminacion` informa el estado y los motivos que la impiden, `POST /api/cuenta/eliminacion/codigo` envía el código (`propósito = eliminar_cuenta`, por el canal elegido, mismos límites que la recuperación) y `POST /api/cuenta/eliminacion` la solicita con el **código** (desde la etapa 3 del ADR 0082 las cuentas de app no tienen contraseña). Con canal `sms` y el acceso por celular activo, `codigo` no envía nada y responde `modo: firebase`: la app valida el SMS con Firebase y confirma con `firebase_id_token` en lugar del código; el celular del token tiene que ser el de la cuenta (si no, `422 codigo_invalido`) (ADR 0087, paso 4). También puede hacerlo desde la página pública `GET /eliminar-cuenta` (teléfono, usuario o correo, la app y el canal; respuesta siempre igual; el resultado se muestra solo después del código). Responde `409 eliminacion_bloqueada` con los `motivos` si hay un servicio adjudicado o en ejecución, un reclamo o una incidencia grave abiertos, o operadores vinculados activos. Al pedirla se revocan las sesiones y la cuenta queda `solicitada` durante 7 días: puede iniciar sesión, pero la sesión solo permite ver el estado, cancelar (`POST /api/cuenta/eliminacion/cancelar`), renovar el token y cerrar sesión; lo demás responde `403 cuenta_en_eliminacion`. Esa sesión lo sabe sin otra consulta: `POST /api/auth/token`, `GET /api/auth/sesion` y `POST /api/auth/renovar` traen siempre `eliminacion` (el objeto de `GET /api/cuenta/eliminacion` si hay una solicitud vigente, `null` si no o si se canceló) para mostrar «Conservar mi cuenta». La tarea diaria `EjecutarEliminacionesDeCuenta` la ejecuta (anonimiza en el lugar, sin pasar por `respaldo_*`), y todo queda en la bitácora sin valores personales. Detalle en `docs/politicas/eliminacion_de_cuenta.md`.

## Aceptación de términos y privacidad

El registro exige la versión vigente de los términos y de la privacidad (`GET /api/legal/vigentes`); se guarda en `sec_aceptaciones` la versión y la fecha por cuenta, y cuando cambia la versión la sesión trae `legal_pendiente` y la app pide aceptar antes de operar en el mercado.

## Verificación de identidad

La selfie y el documento de identidad del cliente se suben por HTTPS a `PUT /api/verificacion/selfie` y `PUT /api/verificacion/documento`, y `GET /api/verificacion` informa el estado (`siguiente_paso`, `documentos_faltantes`, cada foto con su revisión); guardan en `prv_documentos` con el mecanismo del proveedor (ADR 0060). La selfie lleva `capturada_en` y el servidor la rechaza si es de hace más de 10 minutos. Se guardan en el disco privado con ruta por objeto (ADR 0026), solo se sirven con URL firmada de corta vida a quien tiene el permiso `seguridad.verificacion.ver`, y su contenido no se escribe en logs ni en la bitácora (cada acceso sí queda registrado: quién, cuándo y de qué verificación). Se conservan mientras exista la cuenta; después, 12 meses si hubo antecedentes o una baja administrativa, 90 días si la persona eliminó su cuenta sin antecedentes y 90 días las rechazadas o reemplazadas (retención B, ADR 0047); una tarea diaria elimina entonces los archivos, deja un evento en la bitácora sin los datos y conserva solo un registro mínimo antifraude (huella del documento con la clave `ANTIFRAUDE_CLAVE`, motivo y fecha; sin imágenes ni nombre). Cada apertura de un archivo registra quién, cuándo y por qué motivo. El servidor no puede probar que una imagen salió de la cámara: guarda `selfie_capturada_en` y rechaza una captura anterior al plazo del parámetro (10 minutos por defecto); el control real es la revisión humana de la selfie contra el documento. La carga la hace la persona desde la app, o el administrador desde el panel con la marca «cargado por administrador».

## Límite de intentos del login y bloqueo temporal

`POST /api/auth/token` usa el limitador `login-campo` (definido en `SeguridadServiceProvider`) con dos cubos:

| Cubo | Clave | Límite |
|---|---|---|
| Usuario + IP | `username` normalizado (minúsculas, sin espacios) + IP | 6 por minuto |
| IP | IP | 60 por minuto |

Como la contraseña solo exige 4 caracteres, se suma un **bloqueo temporal por fallos**: cada credencial incorrecta cuenta contra el identificador normalizado (usuario o teléfono, exista o no la cuenta) y contra la IP; al llegar a **10 fallos en 15 minutos por identificador** o **30 por IP**, el login responde `429` con `Retry-After` y el mismo mensaje sin importar si la cuenta existe. Un login correcto limpia el contador del identificador. Los mismos topes protegen la confirmación de los códigos (5 intentos por código).

Los dispositivos del lote comparten la IP del enlace satelital: limitar solo por IP bloquearía a todo el equipo por los errores de una persona. El cubo por usuario aísla ese caso, y el cubo por IP, más amplio, frena el barrido de usuarios distintos desde un mismo origen. Superado el límite, la API responde `429` con `Retry-After`.

El panel web conserva su `throttle:6,1` por IP.

## Vigencia de los tokens

El token de dispositivo vence por **inactividad** (ADR 0087): al emitirlo `sec_tokens_dispositivo.expires_at` queda en `ahora + SANCTUM_INACTIVIDAD_MINUTOS` (129600 por defecto, 90 días) y cada petición autenticada lo corre de nuevo a `ahora + 90 días`. Sanctum no compara la fecha de emisión (`sanctum.expiration = null`).

- Un token que pasa 90 días sin usarse vence: la API responde `401` y la app vuelve a pedir el código; lo capturado sin conexión sigue en el outbox hasta enviarse con el token nuevo.
- `POST /api/auth/renovar` sigue rotando el token, pero no hace falta para mantener la sesión.
- El cierre de sesión de la app, la revocación desde el panel y la baja de la cuenta siguen invalidando el token en el request siguiente. Un cambio del estado de aprobación no invalida el token: cambia lo que la cuenta puede hacer.

Las pruebas están en `tests/Feature/Seguridad/LoginCampoSeguridadTest.php`.

## Sesión guardada en el dispositivo

Las apps no tienen bloqueo con huella o rostro (ADR 0052 de la app, `docs/decisiones/0052-sin-bloqueo-biometrico-ni-atajo-a-los-permisos-del-telefono.md` en el repo `AgroYa`): la sesión queda abierta con el token de dispositivo, que la app guarda en el almacenamiento seguro del teléfono (Keychain/Keystore). Al abrirse con una sesión guardada, la app consulta el servidor y renueva el token si corresponde, sin bloquear la entrada. Lo que el servidor garantiza para que eso funcione:

- **Validar**: `GET /api/auth/sesion` con el token guardado dice si sigue vigente (`401` si caducó, se revocó o la cuenta ya no puede entrar); la app la consulta al abrirse cuando hay red y, sin red, opera con lo ya capturado.
- **Renovar**: `POST /api/auth/renovar` (con el token vigente) emite un token nuevo para el mismo dispositivo, con vigencia completa, y revoca el anterior; la app lo llama cuando corresponde (por ejemplo, cuando le quedan menos de 7 días: `dispositivo.expira_en`). Un token ya caducado no se renueva: la persona vuelve a entrar con su celular y el código por SMS.
- **Revocar**: `DELETE /api/auth/token` cierra el dispositivo actual; el panel revoca los demás (`/api/dispositivos` lista los propios). Pedir la eliminación de la cuenta revoca todos los dispositivos.
- **Un solo token vivo por dispositivo** (`uuid_dispositivo`): iniciar sesión o renovar en el mismo dispositivo revoca el token anterior.

## Primer ingreso al panel: cambio obligatorio de contraseña (ADR 0083)

Una cuenta del panel con `sec_usuarios.contrasena_cambiada_en` en NULL (toda cuenta sembrada, como `admin` / `0000`, o creada por un administrador) solo puede abrir `GET /panel/cambiar-contrasena` y cerrar sesión: el middleware `contrasena.cambiada` redirige ahí cualquier otra página del panel. La nueva contraseña tiene mínimo 8 caracteres y no puede ser la actual ni `0000`. Al guardarla se marca la fecha y no se vuelve a pedir. Cambiarla desde «Mi perfil» o con el enlace de recuperación también la marca. La API de las apps no usa este middleware.
