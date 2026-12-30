# 0110. Correos al administrador de lo que hay que revisar o atender

## Estado

Aceptado.

## Contexto

El administrador solo se entera de un registro, un envío a revisión, un ticket o un reclamo si tiene el panel abierto.

## Decisión

El correo es un canal más del motor de avisos (ADR 0025), no un sistema paralelo: sale de las mismas reglas, solo para avisos dirigidos al rol administrador y de algo por revisar o atender (registro de cliente u operador, documentos, dron, cambio de datos, ticket, su respuesta y su reapertura por la persona, reclamo abierto, respondido o apelado, reporte del chat, calificación reportada, restricción propuesta y evidencia o apelación recibida). Los hechos que no tenían aviso lo tienen ahora, también en la campana.

- **Soporte.** Toda vez que la persona pide ayuda sale un correo. Cerrar un ticket o retirar un reclamo no la piden y no llevan correo.
- **Destino.** Configuración › Correo: interruptor y lista de correos. Sin lista, van a los administradores activos con correo.
- **Agrupación.** Lo que una cuenta manda a revisión se junta durante 5 minutos en un solo correo (`ntf_correos_administrador`, con `clave` única; job único por grupo). El resto sale de inmediato.
- **Sin destinatario.** Las filas quedan pendientes y Configuración › Correo lo avisa.
- **Reintento.** `notificaciones:reintentar-correos-administrador`, cada quince minutos, retoma lo no enviado de las últimas 24 horas; lo más viejo ya no se envía.
- **Robustez.** Va por la cola. Un fallo al anotar, encolar o enviar no afecta al registro, la subida ni el ticket; el reintento no duplica.
- **Privacidad.** El correo lleva nombre, app, hora de Bolivia, qué hacer y un botón al panel. Sin adjuntos, enlaces a archivos, documentos, teléfonos ni el texto que escribió la persona. La tabla solo guarda identificadores.
- **Excepciones.** No generan correo las cuentas de revisión de las tiendas (ADR 0097) ni lo que el personal carga desde el panel en nombre de una cuenta.

## Consecuencias

En producción hacen falta el worker de la cola y el correo saliente configurado. La página pública de soporte no tiene formulario: quien escribe desde ahí usa el correo publicado, fuera del sistema.
