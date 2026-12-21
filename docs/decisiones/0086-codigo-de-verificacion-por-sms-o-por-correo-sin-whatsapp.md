# ADR 0086 — Código de verificación por SMS o por correo, sin WhatsApp

> **Retirado:** el dueño descartó SMS y WhatsApp el 2026-12-21; rige el [ADR 0089](0089-acceso-solo-con-codigo-por-correo.md). Lo que este ADR dice del código por SMS o por WhatsApp se conserva solo como historia.

**Estado:** Aceptada · **Reemplazado en parte por ADR 0089** (el SMS se retira; el código va solo por correo), revisable · **Fecha:** 2026-12-16 · **Decide:** el dueño · **Reemplaza:** ADR 0082 (código por WhatsApp con plantilla de autenticación y registro sin contraseña), y con él lo que quedaba del ADR 0071 (verificación inversa), del 0081 (propuesta de acceso solo por WhatsApp) y la parte de WhatsApp del ADR 0079 (WhatsApp Business en Integraciones) · **Relacionada con:** ADR 0046 (cuentas separadas por app, teléfono único por tipo, códigos de un solo uso), ADR 0047 (datos personales). Contraparte en la app: ADR 0048 de `AgroYa` (`docs/decisiones/0048-codigo-de-verificacion-por-sms-o-por-correo-sin-whatsapp.md`).

## Contexto

El ADR 0082 enviaba el código del celular por WhatsApp con una plantilla de autenticación de la Cloud API de Meta. Para enviar plantillas de autenticación Meta exige verificar la empresa (error 141010); el dueño decidió no seguir ese camino. WhatsApp sale del producto por completo: ni envío de códigos, ni webhook, ni credenciales de Meta en la base o en el `.env`.

## Decisión

1. **El código de un solo uso sale por SMS (al celular) o por correo.** `CanalDeCodigo` queda con `sms` y `correo`; el valor `whatsapp` desaparece. Las rutas de códigos con sesión (`/api/cuenta/telefono/verificacion`, `/api/cuenta/eliminacion/codigo`) aceptan solo esos valores.
2. **El acceso sin contraseña se mantiene** (registro e ingreso con un código, sin usuario ni contraseña, como fijó el ADR 0082 en lo que no era WhatsApp). El servidor decide el canal según lo que la persona escribe: un celular va por `sms`, un correo por `correo` (SMTP configurado en el panel, Configuración > Correo).
3. **Sin proveedor de SMS el canal responde de forma explícita:** `503` con `codigo: canal_no_disponible` y `canal: sms`. En `local` y `testing`, con `VERIFICACION_SMS_FALSO=true`, el `EnviadorDeSmsFalso` deja el código en el log para probar en simuladores; fuera de esos entornos se ignora. En `local` sigue disponible además el correo a Mailpit (`VERIFICACION_CODIGO_POR_CORREO_LOCAL`).
4. **Punto de extensión:** el proveedor real de SMS se enchufa como otra implementación de `EnviadorDeCodigo` declarada en `verificacion.canales.sms.adaptador`; el dominio no cambia.
5. **Limpieza:** se borran `EnviadorWhatsappPlantilla`, el bloque `whatsapp` de `config/verificacion.php` (sus plazos pasan a `verificacion.celular`), las variables `WHATSAPP_*`, las claves `integraciones.whatsapp_*` del catálogo y la pestaña Integraciones del panel (quedó vacía). Una migración borra esas filas de `plt_configuraciones`.

## Proveedor de SMS

**Estado: decidido: Firebase Phone Auth** (decisión del dueño, 2026-12-16; proyecto Firebase de AgroYa, plan Blaze). Los costos se completarán aparte.

- **Elegida: Firebase Phone Auth.** La app envía y valida el SMS con Firebase; la API recibe el ID token de Firebase, lo verifica (firma, emisor y audiencia del proyecto) y saca el teléfono de ahí, en lugar de generar y comparar su propio código. Esa verificación se implementa en un PR siguiente.
- *Descartada por ahora:* proveedor del lado del servidor (Twilio o Plivo) con un `EnviadorSms` y su configuración en el panel.

## Consecuencias

- Mientras el PR de Firebase no esté, el canal `sms` responde `503 canal_no_disponible` en producción; el correo funciona si el SMTP está configurado.
- El ingreso y registro por correo de punta a punta (correo único por tipo de cuenta, límites por IP, por destino y por cuenta, anti-sondeo) quedan descritos en el PR de este ADR y en sus pendientes.
- El número de WhatsApp de soporte del sitio público y de las páginas legales es un dato de contacto de la empresa, no un canal de verificación: no lo toca este ADR.
