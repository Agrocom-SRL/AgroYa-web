# ADR 0082 — Verificación del celular con un código por WhatsApp y registro sin contraseña

> **Retirado:** el dueño descartó SMS y WhatsApp el 2026-12-21; rige el [ADR 0089](0089-acceso-solo-con-codigo-por-correo.md). Lo que este ADR dice del código por SMS o por WhatsApp se conserva solo como historia.

> **Reemplazada por el [ADR 0086](0086-codigo-de-verificacion-por-sms-o-por-correo-sin-whatsapp.md) el 2026-12-16** en todo lo referido a WhatsApp: el producto ya no usa WhatsApp ni Meta. El texto de abajo se conserva como registro histórico.

**Estado:** Aceptada, revisable · **Fecha:** 2026-12-14 · **Decide:** el dueño · **Reemplaza:** ADR 0071 (verificación del teléfono por WhatsApp «a la inversa») y ADR 0081 (acceso a las apps solo con el celular, propuesta) · **Relacionada con:** ADR 0046 (cuentas separadas por app, teléfono único por tipo, códigos de un solo uso), ADR 0047 (datos personales y eliminación de la cuenta), ADR 0079 (WhatsApp Business en Integraciones), ADR 0004 (acceso del panel), ADR 0016 (cascada de configuración). Contraparte en la app: ADR 0045 de `AgroYa` (`docs/decisiones/0045-verificacion-del-celular-por-codigo-de-whatsapp-y-registro-sin-contrasena.md`).

## Contexto

El ADR 0071 verificaba el celular «a la inversa»: la persona enviaba por WhatsApp un código al número de la empresa y un webhook comprobaba al remitente. Se eligió porque recibir mensajes no cuesta. Tenía costos propios: la persona sale de la app para escribir un mensaje, la app sondea, el número de la empresa tiene que recibir y filtrar mensajes de cualquiera, y el ADR 0081 dejaba abiertas las respuestas automáticas y su costo.

El dueño aprobó el presupuesto para pagar los mensajes de autenticación que Meta cobra por envío. Con eso se usa el modo normal: el servidor envía el código a la persona con una **plantilla de autenticación** de la WhatsApp Cloud API. La experiencia es mejor: en Android el código llega a la app solo (autocompletado de Meta) y en iOS basta copiarlo desde WhatsApp.

Al mismo tiempo, el dueño decidió que el celular verificado sea el identificador de las cuentas de las apps: el registro ya no pide usuario ni contraseña, y por etapas desaparece el ingreso con usuario y contraseña. Este ADR recoge las dos decisiones y absorbe la propuesta del ADR 0081.

## Decisión

### 1. El servidor envía el código por WhatsApp

1. **Plantilla de autenticación.** El código sale por la WhatsApp Cloud API (`POST /{phone_number_id}/messages`) con una plantilla de categoría *authentication* aprobada por Meta, en español. La plantilla lleva:
   - **Android:** el botón de autocompletado (*zero-tap* o *one-tap*) con el nombre del paquete de cada app (`com.agrocom.agroya.cliente` y el del operador) y el hash de su firma. Ese hash es el de la **clave de firma de Play (Play App Signing)** de cada app, con la que Google Play firma lo que instala la persona, **no el de la clave de subida**. WhatsApp entrega el código a la app y la app lo envía sola al servidor, sin que la persona escriba.
   - **iOS:** el botón «Copiar código»; la persona lo copia en WhatsApp y la app lo pega.
   - En las dos plataformas la app conserva el campo para escribir el código a mano como respaldo.
2. **El código.** 6 dígitos, vence a los 10 minutos, un solo uso, 5 intentos y un solo código vigente por teléfono y app (pedir otro anula el anterior). Se guarda solo su hash: nunca en claro en la base, los logs, la bitácora, las colas ni las respuestas de la API. El trabajo que llama a Meta lleva el id de la verificación, no el código; el código existe en claro solo en memoria durante el envío.
3. **Límites** (los del ADR 0071 que siguen aplicando): inicio por IP (5 por minuto, 20 por hora) y por teléfono (5 por hora), 30 segundos como mínimo entre dos envíos al mismo teléfono, confirmación limitada por verificación (5 intentos) y por IP. Todo `429` lleva `Retry-After`.
4. **Anti-sondeo.** La respuesta del inicio es la misma para cualquier número, tenga cuenta o no: el inicio no dice si el número está registrado.
5. **El servidor decide.** El número, la plantilla, el idioma y los tokens de Meta viven en el servidor (Configuración > Integraciones > WhatsApp Business, ADR 0079, con respaldo en `WHATSAPP_*`); ningún dato de Meta está en la app. Sin canal configurado, `503 canal_no_disponible`.
6. **Modo de desarrollo.** `VERIFICACION_MODO_DESARROLLO=true` (solo con `APP_ENV` `local` o `testing`) no envía nada y acepta `000000`, como el resto de los códigos (ADR 0046, punto 30).

### 2. Endpoints, a nivel de diseño

Los nombres y esquemas finales los fija el código y se publican en `docs/api/openapi.yaml`, que se regenera desde el código.

- **Iniciar la verificación** (sin sesión): recibe `telefono` y `app` (`cliente` o `proveedor`), envía el código y responde `202` con `verificacion_id`, `expira_en` y `reenviar_en`, igual para cualquier número.
- **Confirmar el código** (sin sesión): recibe `verificacion_id` y `codigo`. Con el código válido entrega un `token_de_verificacion` (40 caracteres, se guarda su hash, un solo uso, 30 minutos, atado al teléfono y a la app), como en el ADR 0071, punto 7. Cualquier fallo responde el mismo `422 codigo_invalido`.
- **Crear la cuenta** (registro del cliente y del proveedor): recibe el `token_de_verificacion`, `nombre`, `apellido` y la aceptación de los términos y la privacidad vigentes. El teléfono y el tipo de cuenta salen del token; el token se gasta en la misma transacción que crea la cuenta, que nace con `telefono_verificado_en`, y la respuesta trae el token de dispositivo. Un registro que falla no gasta el token.
- **Cuentas existentes con el teléfono sin verificar** usan el mismo envío con sesión, sobre el teléfono de la cuenta.

La verificación inversa del ADR 0071 (inicio con código para enviar, sondeo, webhook de mensajes entrantes, respuestas automáticas y el comando de simulación) se retira: el webhook de Meta no se usa para verificar.

### 3. Registro en las dos apps

1. La app pide **nombre y apellido** y los guarda **solo en las preferencias del teléfono**; todavía no viajan al servidor.
2. La persona escribe su **celular** y el servidor le envía el código por WhatsApp.
3. La app recupera el código (autocompletado, «Copiar código» o a mano) y lo confirma. **Recién con el código verificado el servidor crea la cuenta**, con nombre, apellido, teléfono verificado y el tipo de cuenta que fija la app que llama. **Antes de la verificación no se guarda nada de la persona en el servidor** (solo la verificación en curso, con el teléfono y el hash del código, que se limpia a las 24 horas de vencida).
4. Después la persona completa su información: **documento de identidad (CI), correo** y, en el cliente, **los datos de su empresa si corresponde**. El proveedor sigue con la selfie, el documento, el dron y los documentos de aprobación que ya existen (`siguiente_paso`, ADR 0046, punto 26). La aprobación del administrador no cambia: sin ella nadie opera en el mercado.

- **El registro no pide usuario ni contraseña.** El celular es el identificador de todas las cuentas de las apps.
- **Un número por plataforma.** El teléfono es único por tipo de cuenta (ADR 0046, punto 25): el mismo número puede tener una cuenta de cliente y una de proveedor, nunca dos de cliente ni dos de proveedor. El documento sigue siendo único por persona y tipo de cuenta.
- **Eliminar la cuenta sin contraseña.** Una cuenta que nació sin contraseña confirma la eliminación (ADR 0047, punto 2) **solo con el código** que envía el servidor; la contraseña sirve solo a las cuentas que la tienen.
- **Edición única del perfil** (del ADR 0081, se conserva): la persona carga sus datos en el registro y después puede editarlos **una sola vez**, esté aprobada o no. Usada esa edición, el perfil queda bloqueado; para volver a editarlo abre un ticket de soporte y el administrador le habilita una nueva edición única desde el panel. El servidor guarda y aplica el estado; la app solo lo muestra.

### 4. Etapas

El orden lo fijó el dueño:

1. **Etapa 1 — Meta y registro nuevo.** Cuenta de Meta y de WhatsApp Business **definitiva a nombre de la empresa** (la del 2026-12-10, app «AgroYa», es de prueba), verificación del negocio, número de envío, plantilla de autenticación aprobada (con el autocompletado de Android), método de pago; y el registro sin usuario ni contraseña de la sección 3.
2. **Etapa 2 — Entrada solo con el celular.** La persona escribe su número, recibe el código por WhatsApp y, al confirmarlo, el servidor decide: **cuenta existente** del tipo de la app → inicia sesión con todos sus datos; **sin cuenta** → registro; **registro incompleto** → inicia sesión y la sesión indica lo que falta (`falta`) para completarlo.
3. **Etapa 3 — Retiro de usuario y contraseña** de las cuentas de las apps (login con usuario, «Olvidé mi contraseña», restablecimiento por correo, cambio de contraseña, endpoints, pantallas y datos), cuando el dueño lo indique. No habrá «Olvidé mi contraseña» ni restablecimiento de contraseña ni login con usuario.

- Las cuentas del **panel** siguen con usuario y contraseña (ADR 0004); este cambio es solo para las apps.
- Hasta la etapa 3, las cuentas que ya tienen usuario y contraseña siguen entrando así.

**Nota (2026-12-15): etapa 3 aplicada por decisión del dueño.** La API retira el login con usuario y contraseña de las
apps (`POST /api/auth/token`), la recuperación del acceso (`/api/auth/recuperar*`), el cambio de contraseña
(`/api/cuenta/contrasena*`) y el registro con usuario y contraseña (`POST /api/clientes/registro`, `POST /api/proveedores/registro`);
la eliminación de la cuenta se confirma solo con el código. Es una beta con datos de demostración: no se migran cuentas, la
demo se resiembra y sus cuentas de app quedan sin usuario ni contraseña, cada una con un celular único y verificado. Además,
`POST /api/sesion/por-celular` ya no responde `409 telefono_en_conflicto` a una única cuenta con el teléfono sin verificar:
entra y la deja verificada; el 409 queda solo para más de una cuenta de la app con ese teléfono. El login del panel no cambia.

## Pendiente de decidir

Cada punto lleva entre paréntesis la recomendación.

- **Cuentas nuevas sin contraseña entre la etapa 1 y la 2.** Una cuenta creada en la etapa 1 no tiene contraseña: si pierde su token (desinstala la app, cambia de teléfono o caduca), no puede entrar hasta la etapa 2. (Recomendado: que desde la etapa 1 la confirmación del código inicie sesión si el número ya tiene cuenta del tipo de la app, es decir, publicar las etapas 1 y 2 juntas.)
- **Canal del código para eliminar una cuenta sin contraseña.** (Recomendado: el código por WhatsApp al celular de la cuenta, que es el canal con el que la persona entra, y el correo de respaldo verificado como alternativa si lo tiene. Alternativa: solo el correo verificado.)
- **Documento repetido al completar el registro.** Ahora la cuenta nace antes de pedir el documento, así que el `409 cuenta_ya_registrada` por documento aparece al completarlo. (Recomendado: responder el `409` en ese paso, dejar la cuenta nueva incompleta sin operar y que la app ofrezca «¿No fuiste tú? Escríbenos».)
- **Cambio de número si se perdió el chip, y el papel del correo.** Sin el número viejo no llega ningún código y aceptar el número nuevo sin más permitiría robar cuentas. (Recomendado: correo obligatorio al completar el registro y verificado con un código; el cambio de número se habilita con un código al correo verificado, después se verifica el número nuevo por WhatsApp, se cierran las sesiones anteriores y se avisa al correo. Alternativa: sin correo, ticket con el documento revisado por el administrador.)
- **Reciclaje de números por las operadoras** (Entel, Tigo, Viva): un número reasignado puede dar acceso a la cuenta anterior. (Recomendado: si la cuenta lleva mucho tiempo sin uso o entra desde un dispositivo nuevo, pedir además el código del correo; aviso al correo en cada ingreso desde un dispositivo nuevo.)
- **WhatsApp no disponible.** Si Meta falla, o la persona no tiene WhatsApp, nadie se registra ni entra. (Recomendado: respaldo con un código al correo verificado para quien ya tiene cuenta; SMS como alternativa de pago por la misma interfaz `EnviadorDeCodigo`.)
- **Revisión de Apple y Google:** los revisores necesitan entrar sin recibir un WhatsApp. (Recomendado: un número de revisión con código fijo, configurable en el panel y deshabilitable.)
- **Operadores creados por la oficina desde el panel.** (Recomendado: también entran con su celular; la oficina registra el número al darlos de alta y el primer ingreso lo verifica.)
- **Duración de la sesión sin contraseña.** (Recomendado: token de dispositivo de larga vida con renovación, `POST /api/auth/renovar`; nueva verificación por WhatsApp al caducar o al cambiar de dispositivo.)
- **Compatibilidad con las apps publicadas.** La transición va detrás de un interruptor del servidor: apagado, el registro y el login actuales siguen igual para las apps publicadas. Un duplicado heredado del mismo tipo con el mismo teléfono se depura antes de encenderlo. (Recomendado: un informe en el panel de las cuentas sin teléfono verificado o con conflicto antes de encender el interruptor.)

## Consecuencias

- **Costo por mensaje.** Meta cobra cada mensaje de autenticación entregado, con tarifa por país; el presupuesto está aprobado. El método de pago de la cuenta definitiva es requisito para enviar. Conviene vigilar el gasto (envíos por día) desde el panel y los límites por teléfono e IP lo acotan.
- **Plantillas aprobadas.** Sin una plantilla de autenticación aprobada no sale ningún código; un cambio de texto, de paquete o de firma de la app exige actualizar la plantilla. El hash declarado es el de la clave de firma de Play (Play App Signing) de cada app, no el de la clave de subida; una compilación firmada con otra clave (por ejemplo, la de depuración) no recibe el autocompletado y usa el campo manual.
- **Dependencia de Meta.** Registrarse, y desde la etapa 2 entrar, depende de la Cloud API; el respaldo queda en «Pendiente de decidir».
- **El número de la empresa ya no necesita recibir mensajes.** Solo envía: no hace falta el webhook de mensajes entrantes, las respuestas automáticas ni el filtro por remitente. El número de atención sigue aparte, en WhatsApp Business del celular.
- **Privacidad.** Para enviar el código, el número de la persona y el mensaje con el código pasan por Meta (WhatsApp) como proveedor de envío. La política de privacidad lo declara.
- **Contrato de API nuevo** para la app (iniciar y confirmar la verificación, registro con nombre y apellido sin usuario ni contraseña), publicado en `docs/api/openapi.yaml` desde el código; la app no entra a `develop` antes que él.
- `docs/seguridad/autenticacion.md` se actualiza en cada etapa que toque la contraseña, la recuperación, el cambio de teléfono o la vigencia de los tokens.

**Nota (2026-12-15).** La verificación inversa del ADR 0071 quedó retirada del código: sin `/api/registro/telefono*`, `/api/cuenta/telefono/verificacion/whatsapp*` ni `/api/webhooks/whatsapp`, sin el job, las respuestas automáticas, el comando de simulación ni los límites `verificacion-telefono*`. Los campos de WhatsApp de Configuración > Integraciones se redujeron a los del envío por plantilla: identificador del número, token de acceso, nombre e idioma de la plantilla. Salieron el número de la empresa, el secreto de la app de Meta, el token de verificación del webhook y el WABA ID, que nada usaba.

**Enmienda (2026-12-16).** `PATCH /api/cuenta/mis-datos` deja de pedir la contraseña actual para cambiar el correo de respaldo. Era un resto de antes de la etapa 3: una cuenta de app ya no tiene contraseña, así que nadie podía cambiar su correo (`422` siempre). La autenticación de ese cambio es la sesión del dispositivo, abierta con el celular verificado; el correo anterior sigue recibiendo el aviso. Por las apps ya instaladas, el campo `password` del cuerpo se acepta y se ignora, y `edicion.correo_respaldo.requiere_password` se conserva, siempre en `false`. Salen los códigos `contrasena_incorrecta` y `demasiados_intentos` de ese endpoint. Pedir además un código para cambiar el correo depende de «Cambio de número si se perdió el chip, y el papel del correo», que sigue pendiente de decidir.

**Enmienda (2026-12-16), alta de operadores.** Decisión del dueño que resuelve «Operadores creados por la oficina desde el panel». El alta de un operador (`POST /api/proveedores/operadores`, que usa el titular de un proveedor `tercero`, y `POST /panel/operadores`, que usa la oficina; ambos por `RegistrarOperador`) ya no pide usuario ni contraseña y exige el teléfono. El teléfono se valida y se normaliza igual que en el resto de los registros (`ReglasDeContacto::reglaTelefono()`, E.164) y es único entre las cuentas de proveedor: si se repite, responde `409 cuenta_ya_registrada`. La cuenta nace sin `username` ni `password` y con el teléfono sin verificar. El operador entra con `POST /api/sesion/por-celular`: como una sola cuenta con ese número sin verificar también entra (decisión del 2026-12-15), el primer ingreso la deja verificada. Por compatibilidad, un `username` o `password` que aún llegue en el cuerpo se ignora y no da `422`. Los operadores dados de alta antes de esta enmienda sin teléfono no tienen cómo entrar mientras la oficina no registre su número.

**Enmienda (2026-12-16), alta de clientes y proveedores desde el panel.** Decisión del dueño: las cuentas de las apps entran solo con el celular y el código de WhatsApp, así que el alta a mano de la oficina sigue el criterio del alta de operadores. `POST /panel/clientes` y `POST /panel/proveedores` (por `RegistrarCliente` y `RegistrarProveedor`) ya no piden usuario ni contraseña y exigen el celular, validado y normalizado con `ReglasDeContacto::reglaTelefono()` (E.164). La cuenta nace sin `username` ni `password` y con el teléfono sin verificar; el primer ingreso por `POST /api/sesion/por-celular` la deja verificada. Si el celular o el documento ya tienen una cuenta del mismo tipo, el panel no crea nada y muestra un aviso propio de la oficina (en la API es `409 cuenta_ya_registrada`). Un `username` o `password` que aún llegue en el formulario se ignora. Los comandos de demostración (`cuentas:demo`, `demo`) siguen creando sus cuentas con usuario y contraseña por los mismos casos de uso. La cuenta del administrador del panel sigue con usuario y contraseña.

**Enmienda (2026-12-16), cambiar el celular desde el panel.** Decisión del dueño: como las cuentas de las apps entran solo con el celular, una cuenta sin él o con uno equivocado no tiene cómo entrar, así que la oficina puede cargarlo o corregirlo desde la ficha. `POST /panel/clientes/{cliente}/celular`, `POST /panel/proveedores/{proveedor}/celular` (la cuenta del titular) y `POST /panel/operadores/{operador}/celular` piden los permisos nuevos `solicitudes.cliente.cambiar_celular`, `proveedores.proveedor.cambiar_celular` y `proveedores.operador.cambiar_celular` (el administrador los recibe con el resto del catálogo del panel). El celular se valida y normaliza con `ReglasDeContacto::reglaTelefono()` (E.164) y es único entre las cuentas del mismo tipo: si otra cuenta lo tiene, no se cambia nada y el panel muestra un aviso propio de la oficina. El caso de uso es de Seguridad (contrato `CambioDeCelular`): guarda el número con `telefono_verificado_en` en nulo, de modo que el primer ingreso por `POST /api/sesion/por-celular` lo verifica, y revoca las sesiones abiertas de la cuenta en sus dispositivos (`RevocarTokensDeCuenta`), para que quien tenía el número anterior no siga adentro. El teléfono de la ficha del cliente o del proveedor se iguala al de la cuenta. El cambio queda en la bitácora de `sec_usuarios` (antes y después, con quién lo hizo). Si el número es el mismo que ya tenía, no se toca nada. De paso, el alta de operadores del panel muestra ante un celular repetido el aviso de la oficina (`proveedores.alta_manual.ya_registrado`) y no el texto de la app. La API pública y el contrato no cambian.
