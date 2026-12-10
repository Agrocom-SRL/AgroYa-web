# Verificación del teléfono por WhatsApp: puesta en marcha

Para el dueño. Explica cómo conectar **el número dedicado a verificación** a la WhatsApp Cloud API de Meta para que la app verifique el celular de cada persona (al registrarse y, si se aprueba el ADR 0081, también al entrar). Las decisiones y el funcionamiento están en `docs/decisiones/0071-verificacion-del-telefono-por-whatsapp-inversa.md`; el acceso solo con el celular, en `docs/decisiones/0081-acceso-solo-con-el-celular-verificado-por-whatsapp.md` (propuesta).

**Dos números distintos.** El número de verificación es un chip nuevo comprado solo para esto: **no lo atiende nadie, responde el servidor**. El número de atención a clientes (+591 77316593) sigue en WhatsApp Business del celular y no se conecta a la API.

## Cómo funciona (en corto)

1. La persona escribe su celular en la app. La app muestra un código de 6 dígitos y abre WhatsApp con un mensaje ya escrito hacia el número de verificación.
2. La persona envía el mensaje. Meta lo entrega al servidor (webhook) y el servidor comprueba que llegó **desde el número declarado**.
3. El servidor responde por WhatsApp («Tu número quedó verificado. Vuelve a la app AgroYa.») y la app, que sondea cada 2 o 3 segundos, sigue con el registro.

Es gratis: Meta no cobra los mensajes que inicia el usuario ni las respuestas de servicio dentro de las 24 horas siguientes. No se usan plantillas.

## Antes de empezar

- Una cuenta personal de Facebook que será administradora, y acceso al **portfolio comercial** (business.facebook.com, antes «Business Manager») de Agrocom SRL.
- El **chip dedicado a verificación** puesto en un teléfono: Meta enviará un código por SMS o llamada para confirmarlo.
- **Un número que ya está en la app WhatsApp o WhatsApp Business del teléfono no sirve.** Meta responde «Este número de teléfono no se puede usar para esta configuración. Usa otro.». Opciones:
  - **Chip nuevo dedicado** (decisión tomada, 2026-12-10): se compró un chip solo para verificación; el número de atención +591 77316593 sigue en WhatsApp Business del celular.
  - Eliminar la cuenta de WhatsApp de ese número desde la propia app (Ajustes > Cuenta > Eliminar cuenta): se pierden los chats.
  - Coexistencia (el mismo número en la app y en la API): requiere el registro integrado (Embedded Signup) mediante un proveedor de soluciones (BSP); no se activa desde el panel de Meta for Developers.
- Mientras el número esté registrado en la Cloud API, **no se puede usar en la app WhatsApp o WhatsApp Business** del teléfono.
- La URL pública del servidor de producción con HTTPS válido (Meta no acepta webhooks sin certificado).

## 1. Crear la app en Meta for Developers

1. Entra a developers.facebook.com con la cuenta administradora y pulsa **Mis apps > Crear app**.
2. En el asistente, elige el caso de uso **«Conectarte con los clientes a través de WhatsApp»** (ya no aparece «Otro > Empresa»). Nómbrala, por ejemplo, «AgroYa Verificación».
3. El caso de uso exige un **portfolio comercial**. Revisa que el elegido sea **el de Agrocom SRL** antes de seguir: el número quedará asociado a ese portfolio.
4. En **Configuración de la app > Básica** copia el **Secreto de la app** (App Secret) con «Mostrar». No lo compartas ni lo subas a git; se carga en el panel (sección 4).

## 2. Registrar el número dedicado a verificación

1. En el panel de la app, entra a **Configurar y enviar mensajes** > pestaña **Número de producción** > **Ingresar un nuevo número de teléfono**.
2. Escribe el nombre visible del negocio (aparece ante la persona; usa «AgroYa»), la categoría y la descripción.
3. Escribe el número del chip dedicado y confirma el código que llega por SMS o llamada. Si Meta responde «Este número de teléfono no se puede usar para esta configuración», el número está en la app WhatsApp o WhatsApp Business (ver «Antes de empezar»).
4. Al terminar verás el número en la lista con su **Identificador del número de teléfono** (Phone number ID, una cifra larga). (No es el número de teléfono ni el id de la cuenta de WhatsApp Business.)
5. **Para probar mientras llega el chip** sirve el número de prueba que da Meta: solo envía a hasta 5 números autorizados y **el token de la pantalla de pruebas dura 24 horas**. Para que la app esté disponible al público debe pasar a modo activo (ver la sección 7).

## 3. Token permanente (usuario del sistema)

El token de la pantalla de pruebas caduca en 24 horas. Para producción:

1. En business.facebook.com > **Configuración del negocio > Usuarios > Usuarios del sistema** pulsa **Agregar** y crea uno con rol **Administrador** (por ejemplo «agroya-whatsapp»).
2. Pulsa **Asignar activos**, elige **Apps**, selecciona la app y dale **Control total**. Haz lo mismo con la **Cuenta de WhatsApp Business** (si te la pide).
3. Pulsa **Generar token**, elige la app y marca los permisos **`whatsapp_business_messaging`** y **`whatsapp_business_management`**. Con la caducidad en **Nunca**.
4. Copia el token (solo se muestra una vez). Es el «Token de acceso» del panel (sección 4). Guárdalo en un gestor de contraseñas.

El token solo sirve para **responder** a la persona. Si falta o falla, la verificación funciona igual (la persona verá que la app avanza, solo que no recibe el mensaje de confirmación).

## 4. Cargar los datos en el panel

Según el ADR 0079, los datos de WhatsApp se cargan en el panel, **Configuración > Integraciones > WhatsApp Business**, no en el `.env`. Token, secreto de la app y token de verificación del webhook se guardan cifrados y el panel solo muestra «configurada» o «sin configurar» y los últimos 4.

| Campo del panel | Valor |
|---|---|
| Número de la empresa | El número dedicado a verificación, con `+591`. El servidor se lo entrega a la app; la app no lo tiene fijo. Vacío: la verificación responde 503. |
| Secreto de la app | El de la sección 1. Sin él se rechazan todos los mensajes del webhook. |
| Token de verificación del webhook | Un texto largo que tú inventas (por ejemplo 32 caracteres al azar). Lo escribirás también en Meta en la sección 5. |
| Phone number ID | El identificador de la sección 2. |
| Token de acceso | El token permanente de la sección 3 (o, para probar, el de 24 horas). |

Las variables `WHATSAPP_*` del `.env` quedan solo como respaldo cuando el campo del panel está vacío (cascada del ADR 0016). Siguen en el `.env`:

| Variable | Valor |
|---|---|
| `WHATSAPP_GRAPH_VERSION` | Opcional (por defecto `v21.0`). |
| `VERIFICACION_TELEFONO_OBLIGATORIA` | `false` mientras haya apps publicadas que no verifican; **`true` al publicar la app nueva**. |

Tras cambiar el `.env`, limpia la configuración en caché (`php artisan config:clear`) o reinicia el contenedor según cómo despliegues. Debe haber un worker de cola corriendo (`php artisan queue:work`), porque los mensajes se procesan en segundo plano.

## 5. Configurar el webhook

1. En **WhatsApp > Configuración** (Webhook) pulsa **Editar**.
2. **URL de devolución de llamada:** `https://<tu-dominio-de-produccion>/api/webhooks/whatsapp`.
3. **Token de verificación:** el mismo valor del campo «Token de verificación del webhook» del panel.
4. Pulsa **Verificar y guardar**. Meta hace un `GET` y el servidor responde si el token coincide. Si falla, revisa que el token esté guardado en el panel y que la URL sea pública con HTTPS.
5. En **Campos del webhook** pulsa **Administrar** y **suscríbete a `messages`**.

## 6. Probar

1. Con los datos completos en el panel, abre la app (o llama `POST /api/registro/telefono`), escribe tu celular y pulsa verificar.
2. Envía el mensaje que abre WhatsApp. En unos segundos debes recibir «Tu número quedó verificado» y la app debe avanzar.
3. Prueba también con otro número enviando el mismo código: debe responder «Este código es para otro número» y no verificar.
4. Si no avanza: revisa `storage/logs`, que el worker de cola esté corriendo, y en Meta **WhatsApp > Configuración > Webhook** que `messages` esté suscrito. En Meta puedes ver los envíos fallidos del webhook.

**Sin Meta (desarrollo local):** con la app de Flutter pidiendo un código, simula el mensaje con

```
docker compose exec -T app php artisan seguridad:simular-whatsapp +59170012345 123456
```

(el teléfono de la persona y el código que mostró la app). Solo funciona con `APP_ENV` `local` o `testing`.

## 7. Verificación del negocio y salir del modo de prueba

- En modo de desarrollo la app solo funciona para los administradores, desarrolladores y probadores de la app de Meta. Para que cualquier persona pueda escribirle al número hay que **publicar la app** (interruptor **En vivo** arriba del panel). Meta lo pide con una **Política de privacidad** pública (la de AgroYa) y un ícono.
- Meta puede pedir la **verificación del negocio** (Business Manager > Configuración del negocio > Centro de seguridad > Verificación del negocio): sube el NIT, el testimonio de constitución o una factura de servicio a nombre de Agrocom SRL y espera la revisión (de unos días a un par de semanas). Mientras no esté verificado, el número tiene un límite bajo de conversaciones iniciadas por la empresa; **no afecta a este flujo**, porque aquí inicia la persona, pero sí conviene verificarlo para mostrar el nombre del negocio y subir los límites.
- Revisa en **WhatsApp > Configuración de la API** que el número tenga el estado **Conectado**.

## 8. Después de publicar la app nueva

Cuando la app nueva (con la verificación) esté en las tiendas y la gente la haya actualizado, cambia `VERIFICACION_TELEFONO_OBLIGATORIA=true` en el `.env`. A partir de ahí, registrar una cuenta sin haber verificado el teléfono responde `422 verificacion_de_telefono_requerida`. La verificación de las cuentas que ya existen es opcional: la app la ofrece sin bloquear.

## Mantenimiento

- El secreto de la app y el token permanente son credenciales: rótalos si se filtran (Meta > Secreto de la app > Restablecer; Usuarios del sistema > Generar token nuevo) y actualiza el panel (Configuración > Integraciones > WhatsApp Business).
- Un comando programado (`cuentas:limpiar-verificaciones-telefono`, cada hora) borra el teléfono y los códigos de las verificaciones vencidas hace más de 24 horas.
- Los mensajes al número de verificación que no traen un código hoy se ignoran sin responder. El ADR 0081 propone una respuesta automática que remita al número de atención (configurable en el panel).
- El servidor no guarda el texto de los mensajes de las personas: solo se toma el código de 6 dígitos y el número del remitente para comprobar la verificación.
