# Verificación del teléfono por WhatsApp: puesta en marcha

Para el dueño. Explica cómo conectar el número de la empresa (**+591 77316593**) a la WhatsApp Cloud API de Meta para que la app verifique el celular de cada persona al registrarse. Las decisiones y el funcionamiento están en `docs/decisiones/0071-verificacion-del-telefono-por-whatsapp-inversa.md`.

## Cómo funciona (en corto)

1. La persona escribe su celular en la app. La app muestra un código de 6 dígitos y abre WhatsApp con un mensaje ya escrito hacia el número de la empresa.
2. La persona envía el mensaje. Meta lo entrega al servidor (webhook) y el servidor comprueba que llegó **desde el número declarado**.
3. El servidor responde por WhatsApp («Tu número quedó verificado. Vuelve a la app AgroYa.») y la app, que sondea cada 2 o 3 segundos, sigue con el registro.

Es gratis: Meta no cobra los mensajes que inicia el usuario ni las respuestas de servicio dentro de las 24 horas siguientes. No se usan plantillas.

## Antes de empezar

- Una cuenta personal de Facebook que será administradora, y acceso al **Business Manager** (business.facebook.com) de Agrocom SRL (o crear uno).
- El teléfono con el número **+591 77316593** a mano: Meta enviará un código de verificación por SMS o llamada.
- **Advertencia importante.** Un número registrado en la Cloud API **deja de poder usarse en la app WhatsApp o WhatsApp Business del teléfono** mientras esté en la API (no se pueden tener las dos cosas a la vez). Si hoy atiendes clientes con ese número en el teléfono, no lo uses: consigue otro número para eso o tendrás que migrar esas conversaciones. El número no puede estar ya registrado en WhatsApp; si lo está, primero hay que eliminar esa cuenta desde la propia app (Ajustes > Cuenta > Eliminar cuenta) y esperar unos minutos.
- La URL pública del servidor de producción con HTTPS válido (Meta no acepta webhooks sin certificado).

## 1. Crear la app en Meta for Developers

1. Entra a developers.facebook.com con la cuenta administradora y pulsa **Mis apps > Crear app**.
2. Elige el caso de uso **Otro** y el tipo **Empresa** (Business). Nómbrala, por ejemplo, «AgroYa Verificación», y asóciala al Business Manager de Agrocom SRL.
3. En el panel de la app, pulsa **Agregar producto** en **WhatsApp** y elige **Configurar**.
4. En **Configuración de la app > Básica** copia el **Secreto de la app** (App Secret) con «Mostrar». Es `WHATSAPP_APP_SECRET`. No lo compartas ni lo subas a git.

## 2. Registrar el número +591 77316593

1. En **WhatsApp > Configuración de la API** pulsa **Agregar número de teléfono**.
2. Escribe el nombre visible del negocio (aparece ante la persona; usa «AgroYa»), la categoría y la descripción.
3. Escribe **+591 77316593** y confirma el código que llega por SMS o llamada.
4. Al terminar verás el número en la lista con su **Identificador del número de teléfono** (Phone number ID, una cifra larga). Es `WHATSAPP_PHONE_NUMBER_ID`. (No es el número de teléfono ni el id de la cuenta de WhatsApp Business.)
5. Mientras la app esté en **modo de desarrollo** el número de prueba que da Meta solo envía a hasta 5 números autorizados; con tu número real registrado, **recibir** mensajes de cualquiera funciona, pero para que la app esté disponible al público debe pasar a modo activo (ver el paso 7).

## 3. Token permanente (usuario del sistema)

El token de la pantalla de pruebas caduca en 24 horas. Para producción:

1. En business.facebook.com > **Configuración del negocio > Usuarios > Usuarios del sistema** pulsa **Agregar** y crea uno con rol **Administrador** (por ejemplo «agroya-whatsapp»).
2. Pulsa **Asignar activos**, elige **Apps**, selecciona la app y dale **Control total**. Haz lo mismo con la **Cuenta de WhatsApp Business** (si te la pide).
3. Pulsa **Generar token**, elige la app y marca los permisos **`whatsapp_business_messaging`** y **`whatsapp_business_management`**. Con la caducidad en **Nunca**.
4. Copia el token (solo se muestra una vez). Es `WHATSAPP_TOKEN`. Guárdalo en un gestor de contraseñas.

El token solo sirve para **responder** a la persona. Si falta o falla, la verificación funciona igual (la persona verá que la app avanza, solo que no recibe el mensaje de confirmación).

## 4. Variables de entorno

En el `.env` del servidor (nunca en git; `.env.example` trae las claves vacías):

| Variable | Valor |
|---|---|
| `WHATSAPP_VERIFICACION_NUMERO` | `+59177316593`: el número que recibe el mensaje. El servidor se lo entrega a la app; la app no lo tiene fijo. Vacío: la verificación responde 503. |
| `WHATSAPP_APP_SECRET` | El secreto de la app del paso 1. Sin él se rechazan todos los mensajes del webhook. |
| `WHATSAPP_VERIFY_TOKEN` | Un texto largo que tú inventas (por ejemplo 32 caracteres al azar). Lo escribirás también en Meta en el paso 5. |
| `WHATSAPP_PHONE_NUMBER_ID` | El identificador del paso 2. |
| `WHATSAPP_TOKEN` | El token permanente del paso 3. |
| `WHATSAPP_GRAPH_VERSION` | Opcional (por defecto `v21.0`). |
| `VERIFICACION_TELEFONO_OBLIGATORIA` | `false` mientras haya apps publicadas que no verifican; **`true` al publicar la app nueva**. |

Tras cambiar el `.env`, limpia la configuración en caché (`php artisan config:clear`) o reinicia el contenedor según cómo despliegues. Debe haber un worker de cola corriendo (`php artisan queue:work`), porque los mensajes se procesan en segundo plano.

## 5. Configurar el webhook

1. En **WhatsApp > Configuración** (Webhook) pulsa **Editar**.
2. **URL de devolución de llamada:** `https://<tu-dominio-de-produccion>/api/webhooks/whatsapp`.
3. **Token de verificación:** el mismo valor de `WHATSAPP_VERIFY_TOKEN`.
4. Pulsa **Verificar y guardar**. Meta hace un `GET` y el servidor responde si el token coincide. Si falla, revisa que el `.env` esté cargado y que la URL sea pública con HTTPS.
5. En **Campos del webhook** pulsa **Administrar** y **suscríbete a `messages`**.

## 6. Probar

1. Con el `.env` completo, abre la app (o llama `POST /api/registro/telefono`), escribe tu celular y pulsa verificar.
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

- El secreto de la app y el token permanente son credenciales: rótalos si se filtran (Meta > Secreto de la app > Restablecer; Usuarios del sistema > Generar token nuevo) y actualiza el `.env`.
- Un comando programado (`cuentas:limpiar-verificaciones-telefono`, cada hora) borra el teléfono y los códigos de las verificaciones vencidas hace más de 24 horas.
- El servidor no guarda el texto de los mensajes de las personas: solo se toma el código de 6 dígitos y el número del remitente para comprobar la verificación.
