# ADR 0079 — Correo simplificado por proveedor y WhatsApp Business en Integraciones

> **Retirado:** el dueño descartó SMS y WhatsApp el 2026-12-21; rige el [ADR 0089](0089-acceso-solo-con-codigo-por-correo.md). Lo que este ADR dice del código por SMS o por WhatsApp se conserva solo como historia.

> **Reemplazada por el [ADR 0092](0092-correo-solo-por-gmail-con-tres-campos.md) el 2026-12-17** en todo lo referido al correo: solo Gmail o Google Workspace, con conexión fija y tres campos.

> **Reemplazada por el [ADR 0086](0086-codigo-de-verificacion-por-sms-o-por-correo-sin-whatsapp.md) el 2026-12-16** en todo lo referido a WhatsApp: el producto ya no usa WhatsApp ni Meta. El texto de abajo se conserva como registro histórico.

**Estado:** Aceptada · **Fecha:** 10/12/2026 · **Amplía:** [ADR 0016](0016-configuracion-sistema-y-secretos.md) · **Origen:** decisión del dueño del 10/12/2026.

> **Nota (2026-12-14):** el [ADR 0082](0082-verificacion-del-celular-por-codigo-de-whatsapp-y-registro-sin-contrasena.md) reemplaza la verificación inversa del ADR 0071: el número de la empresa solo envía el código con una plantilla de autenticación, así que el secreto de la app y el token de verificación del webhook dejan de hacer falta para verificar al implementarse; el número, el Phone number ID y el token de acceso siguen en Integraciones.

## Contexto

La pestaña Correo de `/panel/configuracion` pedía servidor, puerto y cifrado aunque con Gmail u Outlook son siempre los mismos, y traía una guía larga de Gmail. La verificación del teléfono por WhatsApp (ADR 0071) solo se podía configurar en `.env`, contra la cascada del ADR 0016.

## Decisión

1. **Correo por proveedor.** Con Gmail u Outlook la persona ve solo proveedor, cuenta de correo y contraseña de aplicación. Servidor, puerto y cifrado salen del preset de `config/configuracion.php` (`proveedores_correo`) y se guardan y aplican sin mostrarse. El remitente es por defecto la cuenta y el nombre, «AgroYa»; ambos quedan en un bloque plegado «Avanzado». Con «Otro» se muestran además servidor, puerto y cifrado. Se quita la guía de contraseña de aplicación.
2. **«Hay correo en la base»** (`ConfiguracionDeCorreo::definidaEnBase()`) significa ahora un proveedor Gmail/Outlook guardado o un servidor guardado; con preset, `aplicar()` ignora cualquier host o puerto viejo de la base. Se conserva la limpieza de espacios de la contraseña de Gmail y el correo de prueba.
3. **WhatsApp Business en Integraciones**: número de la empresa, Phone number ID, token de acceso, secreto de la app y token de verificación del webhook entran al catálogo del grupo `integraciones` con la cascada del ADR 0016 (base, luego `WHATSAPP_*` del `.env`). Token, secreto de la app y token de verificación son secretos: solo se muestra «configurada» o «sin configurar» y los últimos 4. El webhook y el respondedor leen por `LecturaConfiguracion`. Un valor vacío en la base cuenta como ausente y responde el respaldo.

Firebase no cambia.

## Consecuencias

- Menos campos que equivocar; el correo de Gmail/Outlook no depende de que alguien conozca el puerto.
- Los secretos de WhatsApp quedan cifrados en reposo con `APP_KEY` y se pueden rotar sin tocar el servidor.
