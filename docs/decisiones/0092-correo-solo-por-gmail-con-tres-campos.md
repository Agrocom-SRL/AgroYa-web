# ADR 0092 — Correo solo por Gmail o Google Workspace, con tres campos

**Estado:** Aceptada · **Fecha:** 17/12/2026 · **Reemplaza en lo referido al correo:** [ADR 0079](0079-correo-simplificado-por-proveedor-y-whatsapp-en-integraciones.md) · **Origen:** decisión del dueño del 17/12/2026.

## Contexto

Desde el ADR 0089 el código de acceso de las apps sale solo por correo. La pestaña Correo de `/panel/configuracion` todavía pedía proveedor (Gmail, Outlook u «otro»), servidor, puerto, cifrado, usuario y remitente, con un bloque «Avanzado». El dueño usa Gmail para pruebas y Google Workspace en producción, y quiere configurarlo como la llave de Google Maps: pegar los datos, sin elegir nada.

## Decisión

1. **Una sola cuenta, de Gmail o de Google Workspace.** La conexión es fija: SMTP en `smtp.gmail.com`, puerto 465 y SSL (smtps), en `config('configuracion.correo_gmail')`. No hay selector de proveedor, ni Outlook, ni servidor propio.
2. **Tres campos:** correo del remitente (es a la vez el usuario SMTP y la dirección From), contraseña de aplicación (secreta, como hasta ahora) y nombre visible.
3. **Configurado = remitente y contraseña guardados.** Mientras falte alguno, el sistema sigue con el `.env` (Mailpit en desarrollo).
4. **Datos viejos:** la migración `2027_01_20_100000_simplifica_la_configuracion_de_correo` pasa `correo.usuario` (si es un correo válido) a `correo.remitente`, aunque el remitente tuviera otro valor, porque ahora el remitente es el usuario SMTP y borra `correo.proveedor`, `correo.host`, `correo.puerto`, `correo.cifrado` y `correo.usuario` (configuración sin valor de negocio, como `mapas.proveedor_preferido`).

## Consecuencias

- Un correo institucional que no sea de Google (p. ej. Microsoft 365) no se puede usar sin volver a abrir esta decisión.
- El servidor de producción tiene que tener salida al puerto 465.
