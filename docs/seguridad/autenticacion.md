# Autenticación de las apps y del panel

Las cuentas de las apps (cliente y proveedor) no tienen usuario ni contraseña: se registran y entran con su **correo**, probado con un código de un solo uso que llega por correo (ADR 0089). El **celular** es un dato de contacto obligatorio en el registro y no se verifica. El panel conserva usuario y contraseña (ADR 0004 y 0083).

## Tres tipos de cuenta

`sec_usuarios.tipo_cuenta` es `panel`, `cliente` o `proveedor` (ADR 0046). El panel autentica solo cuentas `panel`; las rutas de acceso de las apps (`POST /api/sesion/por-celular` y los registros) solo trabajan con cuentas `cliente` o `proveedor` y reciben `app` (`cliente` o `proveedor`), la app desde la que se entra, que fija el tipo de cuenta que se busca o se crea. El token identifica cuenta y dispositivo, no un rol: la respuesta de `POST /api/sesion/por-celular` y de `GET /api/auth/sesion` trae `cuenta` (con su `tipo`, su estado de aprobación y lo que falta para aprobarla), `persona` y `verificacion`. Qué puede hacer la cuenta lo decide el servidor en cada caso de uso según su tipo y su estado (`403 cuenta_no_aprobada`).

## Correo, celular y una cuenta de cada tipo

Toda cuenta de app se identifica por su **correo**, verificado con un código antes de crear la cuenta o de abrir la sesión (ADR 0089). El registro exige también el **celular** (formato internacional, E.164): queda guardado como contacto, sin verificar (`telefono_verificado` es `false`). `sec_usuarios` tiene índices únicos parciales `(email, tipo_cuenta)` y `(telefono, tipo_cuenta)`, y `sec_personas` uno por `(documento_tipo, documento_numero)` con `sec_usuarios` por `(persona_id, tipo_cuenta)`: no hay dos cuentas de cliente con el mismo correo o el mismo celular, ni dos de proveedor; el mismo correo sí sirve a una cuenta de cada tipo. Registrarse otra vez en un tipo que ya tiene cuenta con ese correo, ese celular o ese documento responde `409 cuenta_ya_registrada` con el tipo, sin crear nada ni devolver datos: la app dice «Ya tienes una cuenta, inicia sesión» y, si le falta completar algo (selfie, documentos), la guía el `falta` de la sesión.

Las altas que no hace la propia persona también exigen correo, porque sin él la cuenta no podría entrar: el alta de un operador desde la app del proveedor (`POST /api/proveedores/operadores`, `422` con el error en `email`) y las altas manuales de clientes, proveedores y operadores en el panel. El correo se guarda en minúsculas, único por tipo de cuenta y sin verificar; queda verificado la primera vez que la persona entra con el código que llega a él. La oficina puede cargar o cambiar el correo de una cuenta desde el panel para que la persona recupere el acceso si perdió el suyo.

## Registro y entrada con el código por correo

Las rutas conservan el nombre `por-celular` porque la app ya las usa; el canal es solo el correo. El interruptor `VERIFICACION_CELULAR_ACTIVO` (`verificacion.celular.activo`) las enciende; apagado, responden `503 canal_no_disponible`.

1. La app pide nombre y apellido y los guarda solo en las preferencias del teléfono.
2. La persona escribe su correo: `POST /api/verificacion-celular/iniciar` (`correo`, `app` y `canal` opcional, que solo admite `correo`). El servidor envía un código de 6 dígitos y responde `202 {modo: codigo, verificacion_id, expira_en, reenviar_en}`. Si llega `telefono` o `canal: sms` responde siempre `422` con `codigo: canal_no_disponible`.
3. `POST /api/verificacion-celular/confirmar` comprueba el código y entrega un `token_de_verificacion` (un solo uso, 30 minutos, atado al correo y a la app). Antes de verificar no se guarda nada de la persona en el servidor, salvo la verificación en curso (correo y hash del código), que se limpia a las 24 horas de vencida.
4. Con el token la app entra o registra la cuenta (abajo). Después la persona completa su documento y, en el cliente, los datos de su empresa si corresponde; el proveedor sigue con la selfie, el documento, el dron y sus documentos.

El código vence a los 10 minutos, se usa una vez, admite 5 intentos y se guarda solo su hash (nunca en claro en la base, los logs, la bitácora ni las colas). El inicio responde igual para cualquier correo y se limita por IP (5 por minuto, 20 por hora) y por correo (5 por hora), con 30 segundos entre envíos; la confirmación, a 30 por hora por IP.

**Entrar.** `POST /api/sesion/por-celular` recibe el `token_de_verificacion`, la `app` y el dispositivo (`uuid_dispositivo`, `nombre_dispositivo`, `role_id` opcional), y busca la cuenta del tipo de la app por el correo del token. Si existe, gasta el token en la misma transacción (el correo queda verificado) y responde `200` con la sesión (incluida `eliminacion`) más `falta` (`telefono` y/o `correo` si la cuenta no los tiene; el documento de la ficha queda pendiente). Sin cuenta responde `404 sin_cuenta` sin gastar el token, y la app sigue al registro con el mismo. Tampoco lo gastan `403 cuenta_deshabilitada` ni `409 rol_dispositivo_requerido` (se reintenta con `role_id`). Un token inexistente, vencido, usado, de otra app o que no sea de correo responde `422 token_de_verificacion_invalido`. Límite `sesion-por-celular`: 10 por minuto y 60 por hora por IP.

**Registrarse.** `POST /api/clientes/registro-por-celular` y `POST /api/proveedores/registro-por-celular` reciben el token (de correo, si no `422 token_de_verificacion_invalido`), el nombre, el apellido y el `telefono` obligatorio, y crean la cuenta con el correo verificado y el tipo que fija la app. Límite `registro-publico`: 5 por minuto y 20 por hora por IP.

### Qué prueba el correo y qué no

El código prueba que quien entra controla ese correo; el celular, en cambio, es un dato declarado: nadie comprueba que sea de quien lo escribe. El control real de identidad es la aprobación de un administrador con selfie en cámara y documento; sin ella nadie opera en el mercado. Controles:

- **Frecuencia**: los límites por IP y por correo del inicio, `registro-publico` y el cupo de códigos de cada cuenta.
- **No revelar de más**: el inicio responde igual exista o no la cuenta y los mensajes no traen datos. **Riesgo aceptado y mitigado**: «ya tienes una cuenta» confirma que un correo, celular o documento está registrado en Agrocom; es un dato de poco valor y está limitado por frecuencia.
- **Comprobación manual**: la ficha muestra el celular como no verificado y el administrador puede llamar o escribir al número antes de aprobar.
- **Recurso de la víctima**: si alguien registró el celular o el documento de otra persona, la oficina compara selfie y documento, elimina la cuenta falsa con motivo y libera el celular.

## Códigos de un solo uso

Un mismo mecanismo sirve al acceso, a la verificación del correo desde el perfil y a la eliminación de la cuenta. El propósito va en `sec_codigos_verificacion.proposito` (`verificar_correo` y `eliminar_cuenta`; `verificar_telefono`, `recuperar_acceso`, `cambiar_contrasena` y `cambiar_telefono` quedan en el enum por las filas ya guardadas y nadie los emite) y el canal en `canal`:

| Canal | Destino | Cómo sale |
|---|---|---|
| `correo` | correo de la cuenta | `Notification` con el correo configurado en el panel (`plt_configuraciones`, grupo `correo`) o, sin él, el del `.env`; en local y en la demo es Mailpit (`http://localhost:8025`). Ver `docs/seguridad/correo.md` |

`EnviadorDeCodigo` es la interfaz de dominio y `CanalDeCodigo` tiene un solo valor, `correo` (ADR 0089). Sin correo configurado (mailer `log` y sin servidor en el panel) el canal responde `503 canal_no_disponible` sin tocar la cuenta. En producción el servidor de correo tiene que ser un correo institucional de la empresa; un Gmail personal sirve solo para pruebas (límite diario de envíos, spam y remitente forzado; ver el ADR 0089, «Servidor de correo»).

- **El código**: 6 dígitos, guardado con hash, vence a los 10 minutos (`verificacion.codigo.vigencia_minutos`), un solo uso, 5 intentos, un código vigente por cuenta y propósito (pedir otro anula el anterior), máximo 3 envíos por hora y 10 por día por cuenta, más el límite por IP. No se escribe en logs, bitácora ni respuestas; la fila guarda cuándo se pidió y cuándo se confirmó.
- **Canal probado**: confirmar un código marca `email_verificado_en`.
- **Modo de desarrollo**: `VERIFICACION_MODO_DESARROLLO=true` fija el código en `000000` y solo se respeta con `APP_ENV` en `local` o `testing`.
- **Cuentas de revisión de las tiendas** (ADR 0097): los correos que la oficina lista en Configuración > Cuentas de revisión entran con un código fijo propio de 6 dígitos, solo en la app de su lista y solo con el interruptor «Activas» encendido (apagado por defecto), en cualquier entorno. A esos correos no se envía ningún correo; se respetan la espera entre envíos, la vigencia y los 5 intentos. El código se guarda cifrado y no entra a la bitácora; cada ingreso con él suma uno al contador de la cuenta y deja su fila en la bitácora. Un correo que no está en la lista nunca acepta un código fijo, y el `000000` sigue valiendo solo en `local` y `testing`. Lo gestiona quien tiene `seguridad.cuenta_revision.gestionar` (el administrador).

## Recuperar el acceso y cambiar el correo

No hay página web ni enlace de restablecimiento para las cuentas de app (el del ADR 0004 queda solo para el panel), ni contraseña que recuperar. Quien pierde la sesión vuelve a entrar con su correo y el código (`POST /api/verificacion-celular/iniciar` y `/confirmar`, luego `POST /api/sesion/por-celular`). Quien perdió el acceso a su correo pide a la oficina que le cargue otro desde el panel; al entrar con el código enviado a ese correo, queda verificado.

- **Límites de los códigos y `Retry-After`.** Cada cuenta puede pedir 3 códigos por hora y 10 por día, y entre dos códigos pasan al menos 30 segundos (`verificacion.codigo.intervalo_reenvio_segundos`). Pasarse responde `429` (`demasiados_codigos` o `reenvio_demasiado_pronto`). **Todo `429` de la API lleva `Retry-After` en segundos**, calculados con la ventana real (la hora o el día del cupo, el intervalo o el límite por IP); el manejador de errores conserva el encabezado.
- **Cambiar el correo desde el perfil.** `POST /api/cuenta/correo/verificacion` (`correo`) envía un código (`propósito = verificar_correo`) **atado a ese correo** (el HMAC incluye el correo: no sirve para otro); `POST /api/cuenta/correo/verificacion/confirmar` (`correo`, `codigo`) lo deja como correo de la cuenta con `correo_verificado_en`. `409 correo_ya_verificado` si ya es el verificado; `409 correo_en_uso` si lo tiene otra cuenta del mismo tipo (sin datos de ella). Si reemplaza a un correo verificado, el anterior recibe `CorreoDeRespaldoCambiado`. Límites: por IP 5 por minuto y 20 por hora, por correo 5 por hora, por cuenta 10 por hora, más el cupo de códigos de la cuenta.
- **Nunca sin correo verificado:** `PATCH /api/cuenta/mis-datos` con `correo_respaldo` (que deja el correo sin verificar) responde `422 ultimo_contacto_verificado` si ese correo era el contacto verificado de la cuenta.
- La sesión (`usuario` de `GET /api/auth/sesion`) trae `telefono`, `correo`, `telefono_verificado` (siempre `false` en las cuentas nuevas) y `correo_verificado`.

## Eliminar mi cuenta

La persona elimina su cuenta desde la app: `GET /api/cuenta/eliminacion` informa el estado y los motivos que la impiden, `POST /api/cuenta/eliminacion/codigo` envía el código por correo (`propósito = eliminar_cuenta`, `canal: correo`; `sms` responde `422 canal_no_disponible`; mismos límites que los demás códigos) y `POST /api/cuenta/eliminacion` la solicita con el **código**. La página pública `GET /eliminar-cuenta` explica los pasos y, a quien no puede entrar a la app, le indica escribir desde el correo de su cuenta o acudir a la oficina con su documento. Responde `409 eliminacion_bloqueada` con los `motivos` si hay un servicio adjudicado o en ejecución, un reclamo o una incidencia grave abiertos, o operadores vinculados activos. Al pedirla se revocan las sesiones y la cuenta queda `solicitada` durante 7 días: puede iniciar sesión, pero la sesión solo permite ver el estado, cancelar (`POST /api/cuenta/eliminacion/cancelar`), renovar el token y cerrar sesión; lo demás responde `403 cuenta_en_eliminacion`. Esa sesión lo sabe sin otra consulta: `POST /api/sesion/por-celular`, `GET /api/auth/sesion` y `POST /api/auth/renovar` traen siempre `eliminacion` (el objeto de `GET /api/cuenta/eliminacion` si hay una solicitud vigente, `null` si no o si se canceló) para mostrar «Conservar mi cuenta». La tarea diaria `EjecutarEliminacionesDeCuenta` la ejecuta (anonimiza en el lugar, sin pasar por `respaldo_*`), y todo queda en la bitácora sin valores personales. Detalle en `docs/politicas/eliminacion_de_cuenta.md`.

## Aceptación de términos y privacidad

La app pide marcar la aceptación de los términos y la privacidad antes de crear la cuenta (`GET /api/legal/vigentes`). El servidor guarda la versión y la fecha. Una cuenta creada por la oficina o por el encargado de una empresa acepta en su primer ingreso: la sesión trae `legal_pendiente` y, hasta aceptar con `POST /api/cuenta/aceptaciones`, publicar, negociar, escribir y subir fotos o documentos responden `403 aceptacion_pendiente`. Se acepta una sola vez: no se vuelve a pedir cuando cambia la versión (ADR 0108).

## Verificación de identidad

La selfie y el documento de identidad del cliente se suben por HTTPS a `PUT /api/verificacion/selfie` y `PUT /api/verificacion/documento`, y `GET /api/verificacion` informa el estado (`siguiente_paso`, `documentos_faltantes`, cada foto con su revisión); guardan en `prv_documentos` con el mecanismo del proveedor (ADR 0060). La selfie lleva `capturada_en` y el servidor la rechaza si es de hace más de 10 minutos. Se guardan en el disco privado con ruta por objeto (ADR 0026), solo se sirven con URL firmada de corta vida a quien tiene el permiso `seguridad.verificacion.ver`, y su contenido no se escribe en logs ni en la bitácora (cada acceso sí queda registrado: quién, cuándo y de qué verificación). Se conservan mientras exista la cuenta; después, 12 meses si hubo antecedentes o una baja administrativa, 90 días si la persona eliminó su cuenta sin antecedentes y 90 días las rechazadas o reemplazadas (retención B, ADR 0047); una tarea diaria elimina entonces los archivos, deja un evento en la bitácora sin los datos y conserva solo un registro mínimo antifraude (huella del documento con la clave `ANTIFRAUDE_CLAVE`, motivo y fecha; sin imágenes ni nombre). Cada apertura de un archivo registra quién, cuándo y por qué motivo. El servidor no puede probar que una imagen salió de la cámara: guarda `selfie_capturada_en` y rechaza una captura anterior al plazo del parámetro (10 minutos por defecto); el control real es la revisión humana de la selfie contra el documento. La carga la hace la persona desde la app, o el administrador desde el panel con la marca «cargado por administrador».

## Límites por IP del acceso

Las cuentas de app no tienen contraseña, así que no hay login con usuario ni bloqueo por fallos: los límites del acceso son los del código (ver «Registro y entrada con el código por correo» y «Códigos de un solo uso»). Los dispositivos del lote comparten la IP del enlace satelital, por eso los límites por IP son holgados y el cupo fino va por correo y por cuenta. Superado un límite, la API responde `429` con `Retry-After`.

El panel web conserva su `throttle:6,1` por IP.

## Vigencia de los tokens

El token de dispositivo vence por **inactividad** (ADR 0087): al emitirlo `sec_tokens_dispositivo.expires_at` queda en `ahora + SANCTUM_INACTIVIDAD_MINUTOS` (129600 por defecto, 90 días) y cada petición autenticada lo corre de nuevo a `ahora + 90 días`. Sanctum no compara la fecha de emisión (`sanctum.expiration = null`).

- Un token que pasa 90 días sin usarse vence: la API responde `401` y la app vuelve a pedir el código; lo capturado sin conexión sigue en el outbox hasta enviarse con el token nuevo.
- `POST /api/auth/renovar` sigue rotando el token, pero no hace falta para mantener la sesión.
- El cierre de sesión de la app, la revocación desde el panel y la baja de la cuenta siguen invalidando el token en el request siguiente. Un cambio del estado de aprobación no invalida el token: cambia lo que la cuenta puede hacer.

## Sesión guardada en el dispositivo

Las apps no tienen bloqueo con huella o rostro (ADR 0052 de la app, `docs/decisiones/0052-sin-bloqueo-biometrico-ni-atajo-a-los-permisos-del-telefono.md` en el repo `AgroYa`): la sesión queda abierta con el token de dispositivo, que la app guarda en el almacenamiento seguro del teléfono (Keychain/Keystore). Al abrirse con una sesión guardada, la app consulta el servidor y renueva el token si corresponde, sin bloquear la entrada. Lo que el servidor garantiza para que eso funcione:

- **Validar**: `GET /api/auth/sesion` con el token guardado dice si sigue vigente (`401` si caducó, se revocó o la cuenta ya no puede entrar); la app la consulta al abrirse cuando hay red y, sin red, opera con lo ya capturado.
- **Renovar**: `POST /api/auth/renovar` (con el token vigente) emite un token nuevo para el mismo dispositivo, con vigencia completa, y revoca el anterior; la app lo llama cuando corresponde (por ejemplo, cuando le quedan menos de 7 días: `dispositivo.expira_en`). Un token ya caducado no se renueva: la persona vuelve a entrar con su correo y el código.
- **Revocar**: `DELETE /api/auth/token` cierra el dispositivo actual; el panel revoca los demás (`/api/dispositivos` lista los propios). Pedir la eliminación de la cuenta revoca todos los dispositivos.
- **Un solo token vivo por dispositivo** (`uuid_dispositivo`): iniciar sesión o renovar en el mismo dispositivo revoca el token anterior.

## Primer ingreso al panel: cambio obligatorio de contraseña (ADR 0083)

Una cuenta del panel con `sec_usuarios.contrasena_cambiada_en` en NULL (toda cuenta sembrada, como `admin` / `0000`, o creada por un administrador) solo puede abrir `GET /panel/cambiar-contrasena` y cerrar sesión: el middleware `contrasena.cambiada` redirige ahí cualquier otra página del panel. La nueva contraseña tiene mínimo 8 caracteres y no puede ser la actual ni `0000`. Al guardarla se marca la fecha y no se vuelve a pedir. Cambiarla desde «Mi perfil» o con el enlace de recuperación también la marca. La API de las apps no usa este middleware.
