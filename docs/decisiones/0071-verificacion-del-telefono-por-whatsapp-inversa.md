# ADR 0071 — Verificación del teléfono por WhatsApp «a la inversa»

> **Retirado:** el dueño descartó SMS y WhatsApp el 2026-12-21; rige el [ADR 0089](0089-acceso-solo-con-codigo-por-correo.md). Lo que este ADR dice del código por SMS o por WhatsApp se conserva solo como historia.

> **Reemplazada por el [ADR 0086](0086-codigo-de-verificacion-por-sms-o-por-correo-sin-whatsapp.md) el 2026-12-16** en todo lo referido a WhatsApp: el producto ya no usa WhatsApp ni Meta. El texto de abajo se conserva como registro histórico.

**Estado:** Reemplazada por el [ADR 0082](0082-verificacion-del-celular-por-codigo-de-whatsapp-y-registro-sin-contrasena.md) el 2026-12-14 (el servidor envía el código por WhatsApp con una plantilla de autenticación; la verificación inversa se retira) · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Relacionada con:** ADR 0046 (puntos 17, 24 y 27 a 29: teléfono, códigos y verificación), ADR 0047 (datos personales), ADR 0036 (registro público), ADR 0003 (módulos). Puesta en marcha y costos: secciones «Puesta en marcha» y «Enmienda 2026-12-10: costos» de este ADR. Contraparte en la app: ADR del mismo nombre en `AgroYa` (rama `feature/verificacion-whatsapp`).

## Contexto

Un teléfono único no prueba que quien se registra sea su dueño (ADR 0046, punto 29). Enviar un código por SMS o por WhatsApp Business cuesta por mensaje y exige plantillas aprobadas. En la Cloud API de WhatsApp, recibir los mensajes que inicia la persona no tiene costo: si el código lo envía la persona a nosotros (verificación «inversa»), no hace falta enviarle nada para verificar y WhatsApp autentica al remitente por nosotros. Las respuestas de servicio sí tienen costo por encima de un cupo mensual (ver «Enmienda 2026-12-10: costos»).

## Decisión

1. **El registro empieza por el teléfono y se verifica antes de crear la cuenta.** `POST /api/registro/telefono` (sin sesión) recibe el celular y devuelve `verificacion_id`, un `codigo` de 6 dígitos, el `texto` a enviar, el `enlace_whatsapp` (`https://wa.me/<numero sin +>?text=<texto>`), el `numero_empresa` y `expira_en` (10 minutos). La app muestra el código, abre WhatsApp con el texto ya escrito y sondea `GET /api/registro/telefono/{verificacion_id}` cada 2 o 3 segundos (`pendiente`, `verificada` o `vencida`). Pedir otra verificación para el mismo teléfono anula la anterior.
2. **El número de la empresa no está en el código ni en la app.** Va en `WHATSAPP_VERIFICACION_NUMERO` (`config/verificacion.php`, `whatsapp.numero_empresa`); el servidor lo entrega en cada inicio. Sin él, `503 canal_no_disponible`.
3. **El webhook** `GET|POST /api/webhooks/whatsapp` es de Meta, no de la app. El `GET` responde `hub.challenge` si `hub.verify_token` coincide con `WHATSAPP_VERIFY_TOKEN`. El `POST` exige `X-Hub-Signature-256` (HMAC SHA-256 del cuerpo con `WHATSAPP_APP_SECRET`, comparado en tiempo constante); sin firma válida, o sin secreto configurado, `403` (falla cerrado). Responde `200` enseguida: por cada mensaje de texto que trae un código de 6 dígitos encola un trabajo con solo el id del mensaje, el remitente (`from`) y el código; **el texto de la persona no se guarda, no entra a la cola ni a los logs**.
4. **El remitente manda.** El trabajo busca la verificación vigente por el HMAC del código (el código se genera sin repetirse entre verificaciones vigentes) y la da por buena solo si el `from` normalizado es el teléfono declarado. Si no coincide, no verifica y le responde que el código es de otro número; si venció o no existe, que venció. Quien no tiene el teléfono no puede verificarlo aunque conozca el código.
5. **Idempotencia y límites.** Cada id de mensaje se atiende una vez (Meta reintenta). Por remitente se atienden como máximo 10 mensajes con código por hora; el resto se ignora sin responder, para que el webhook no sirva de relevo de respuestas. El inicio se limita por IP (5 por minuto, 20 por hora) y por teléfono (5 por hora), el sondeo por IP y por verificación, y la verificación de la cuenta por cuenta.
6. **Respuesta al usuario.** Mensaje de texto libre de servicio por la Graph API (`POST /{phone_number_id}/messages`, `WHATSAPP_PHONE_NUMBER_ID` y `WHATSAPP_TOKEN`): «Tu número quedó verificado. Vuelve a la app AgroYa.», «Este código es para otro número…» o «Este código no es válido o venció…». Si faltan las credenciales o la llamada falla, la verificación queda hecha y solo se deja un aviso en el log sin datos de la persona. La respuesta es opcional: la app sondea y avanza sola, y sin respuesta el costo por WhatsApp es cero (ver «Enmienda 2026-12-10: costos»).
7. **Token de verificación.** Al verificarse, la primera consulta del sondeo entrega `token_de_verificacion` (40 caracteres, se guarda su HMAC): **una sola vez**, de un solo uso y con vida de 30 minutos. Si la respuesta se pierde, la persona verifica de nuevo. `POST /api/clientes/registro` y `/api/proveedores/registro` lo reciben: **el teléfono de la cuenta sale del token y se ignora el del cuerpo**, el token se gasta en la misma transacción que crea la cuenta y la cuenta nace con `telefono_verificado_en`. Un registro que falla (p. ej. un 409) no gasta el token. Token inválido, vencido, usado o de otro teléfono: `422 token_de_verificacion_invalido`.
8. **Compatibilidad con la app publicada.** `VERIFICACION_TELEFONO_OBLIGATORIA` (`verificacion.telefono_obligatoria_en_registro`, **falso por defecto**): sin token se crea la cuenta sin verificar, como hasta ahora. **Al publicar la app nueva se cambia a `true`** (en `.env` del servidor) y el registro sin token responde `422 verificacion_de_telefono_requerida`. Solo el autorregistro verifica: el alta de la oficina (panel) no lleva token.
9. **Anti-sondeo.** El inicio no mira si el teléfono ya tiene cuenta: la respuesta es la misma para cualquier número. El `409 cuenta_ya_registrada` aparece recién al registrar, con el tope vigente de `sondeo.cuentas` (ADR 0046); con la bandera encendida, un registro sin token da `422` antes de llegar a ese `409`.
10. **Login con el teléfono.** `POST /api/auth/token` ya aceptaba el teléfono en lugar del usuario; desde ahora **solo si el teléfono está verificado** y, sin `app`, identifica a una sola cuenta (el teléfono es único por tipo de cuenta). Uno sin verificar recibe el mismo rechazo que una credencial inválida.
11. **Cuentas existentes.** `POST /api/cuenta/telefono/verificacion/whatsapp` y `GET /api/cuenta/telefono/verificacion/whatsapp/{verificacion_id}` (con sesión) hacen el mismo flujo sobre el teléfono de la cuenta; al llegar el mensaje del número propio el webhook marca `telefono_verificado_en` y no hay token. `telefono_verificado` ya viaja en mis datos y en la sesión: la app lo pide sin bloquear. El código por WhatsApp Business o SMS del ADR 0046 (punto 29) sigue como alternativa.
12. **Datos y limpieza.** Tabla `sec_verificaciones_telefono`: `uuid`, `usuario_id` (nulo en el registro), `telefono`, `codigo_hash`, `vence_en`, `verificada_en` y los datos del token (`token_hash`, `token_vence_en`, `token_entregado_en`, `token_usado_en`). Nunca el código ni el token en claro. Cada hora (`cuentas:limpiar-verificaciones-telefono`) las vencidas hace más de 24 horas (`retencion_horas`) pierden el teléfono y los hashes y se dan de baja; el modelo no admite borrado físico (invariante 8), así que la fila queda sin datos personales.
13. **Probar sin Meta.** `php artisan seguridad:simular-whatsapp {telefono} {codigo}` ejecuta el mismo caso de uso del webhook sin firma ni respuesta; solo con `APP_ENV` `local` o `testing`. No hay endpoint de simulación: nada que cerrar en producción.

## Lo que se cuida

- La seguridad no está en el código (6 dígitos, con 10 minutos y límites), está en que el remitente lo autentica WhatsApp: hay que ser dueño del número para verificarlo.
- El número de la empresa queda en la Cloud API: **deja de poder usarse en la app WhatsApp o WhatsApp Business del teléfono** mientras esté registrado ahí (ver «Puesta en marcha»).
- Meta reintenta los webhooks fallidos durante días y puede enviarlos fuera de orden: la idempotencia por id de mensaje y el estado de la verificación lo absorben.
- Un tercero puede mandar mensajes con códigos al número de la empresa: se limita por remitente y solo se responde si hay una verificación o un código con forma de código.

## Consecuencias

- Hay un contrato nuevo para la app (sección `Seguridad` de `docs/api/openapi.yaml`) y un campo nuevo en los dos registros (`token_de_verificacion`).
- La app nueva debe publicarse antes de encender `VERIFICACION_TELEFONO_OBLIGATORIA`; la API puede salir antes.
- El login por teléfono sin verificar deja de funcionar (la app publicada entra con el usuario).
- Hace falta un worker de cola (`QUEUE_CONNECTION=database` ya es el valor del proyecto) para procesar los mensajes.

## Puesta en marcha

Resumen de lo que hace falta para conectar el número de verificación a la Cloud API de Meta.

- **Dos números distintos.** El número de verificación es un chip dedicado solo a esto (comprado el 2026-12-10): no lo atiende nadie, responde el servidor. El número de atención (+591 77316593) sigue en WhatsApp Business del celular y no se conecta a la API.
- **Un número que ya está en la app WhatsApp o WhatsApp Business no sirve.** Meta responde «Este número de teléfono no se puede usar para esta configuración. Usa otro.». Para usarlo habría que eliminar su cuenta de WhatsApp (se pierden los chats) o usar coexistencia mediante un proveedor de soluciones (BSP, registro integrado); no se activa desde Meta for Developers. Mientras un número esté en la Cloud API, no se puede usar en la app.
- **App en Meta for Developers:** Mis apps > Crear app, caso de uso **«Conectarte con los clientes a través de WhatsApp»**, asociada al portfolio comercial de la empresa. El **Secreto de la app** está en Configuración de la app > Básica.
- **Registrar el número:** Configurar y enviar mensajes > pestaña **«Número de producción»** > Ingresar un nuevo número de teléfono; se confirma con un código por SMS o llamada. Al registrarlo Meta pide los datos de facturación (nombre del negocio, dirección, fin comercial), la moneda (no se puede cambiar después) y un método de pago. Queda el **Phone number ID**. El número de prueba de Meta solo envía a hasta 5 números autorizados y su token dura 24 horas.
- **Token permanente** (solo para responder): usuario del sistema con rol Administrador en la Configuración del negocio, con la app y la cuenta de WhatsApp Business asignadas y los permisos `whatsapp_business_messaging` y `whatsapp_business_management`, sin caducidad.
- **Datos en el panel** (ADR 0079): **Configuración > Integraciones > WhatsApp Business**: número de la empresa (con `+591`), secreto de la app, token de verificación del webhook (un texto al azar que se inventa), Phone number ID y token de acceso. Los `WHATSAPP_*` del `.env` quedan como respaldo (ADR 0016). Hace falta un worker de cola corriendo.
- **Webhook:** en WhatsApp > Configuración, URL `https://<dominio>/api/webhooks/whatsapp` (HTTPS válido) y el mismo token de verificación del panel; después, en Campos del webhook, suscribirse a **`messages`**.
- **Salir del modo de desarrollo:** publicar la app de Meta (con política de privacidad pública e ícono) para que cualquier persona pueda escribirle al número. La verificación del negocio no afecta este flujo (inicia la persona), pero muestra el nombre del negocio.
- **Probar en local, sin Meta:** `docker compose exec -T app php artisan seguridad:simular-whatsapp +59170012345 123456` (teléfono y código que muestra la app), punto 13.
- **Después de publicar la app nueva:** `VERIFICACION_TELEFONO_OBLIGATORIA=true` (punto 8).

## Enmienda 2026-12-10: costos

El contexto original afirmaba que Meta no cobra las respuestas de servicio dentro de las 24 horas. Eso dejó de ser cierto el 1 de octubre de 2026. Los datos verificados:

- **Recibir** los mensajes que inicia la persona (el webhook) no tiene costo.
- Desde el 1 de octubre de 2026 Meta **cobra por mensaje de servicio** (las respuestas dentro de la ventana de 24 horas), con **1.000 mensajes de servicio gratis por mes y por número**; para seguir enviando por encima de eso exige un método de pago.
- Al registrar un número de producción, Meta pide datos de facturación (nombre del negocio, dirección, fin comercial), la moneda (no se puede cambiar después) y un método de pago.
- La cuenta de Meta configurada el 2026-12-10 (app «AgroYa», portfolio comercial «fe.rnande2892») es **de prueba**, no la definitiva de la empresa.

Fuentes: [precios de la WhatsApp Business Platform (Meta)](https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing), [aviso de Twilio sobre los cambios de octubre de 2026](https://support.twilio.com/hc/en-us/articles/53100480177819-Notice-Changes-to-WhatsApp-s-Pricing-October-2026), [Techloy: cambios de precios de WhatsApp Business](https://www.techloy.com/whatsapp-business-pricing-changes/).

Decisión:

- **La respuesta por WhatsApp es opcional.** La verificación no depende de ella: la app sondea y avanza sola (punto 1). Sin token o sin método de pago, o por encima de las 1.000 respuestas al mes, la respuesta se omite (la llamada falla o no se hace) sin afectar la verificación (punto 6). Sin respuesta, el costo por WhatsApp es cero.
- **Pendiente (no implementado):** un interruptor en el panel para apagar la respuesta por WhatsApp sin quitar el token.
