# 0112. Formulario público de soporte

Fecha: 2026-12-29. Estado: aceptada. Amplía el ADR 0057.

## Contexto

`/soporte` solo informaba: quien no tiene cuenta, o no puede entrar a la suya, no tenía cómo abrir un ticket.

## Decisión

- `POST /soporte` crea un ticket en `sop_tickets` sin cuenta (`usuario_id` nulo, `app = web`) con nombre y correo o celular **sin verificar**. El tipo elegido se traduce a las categorías existentes; `reclamo` no se reactiva.
- El ticket no se vincula a ninguna cuenta. El panel muestra «Podría ser» cuando el correo o el celular coinciden, para que la oficina lo compruebe. La respuesta pública no depende de que exista una cuenta.
- La oficina responde desde el panel: con correo, la respuesta sale por correo en cola; solo con celular, llama o escribe por WhatsApp.
- Contra el abuso, sin servicios externos: CSRF, campo trampa, tiempo mínimo de llenado y límite de 3 envíos por hora por IP y por contacto. Sin adjuntos.
- Se emite `TicketCreado` como con las apps: un correo al administrador por cada solicitud, que dice que alguien escribió desde la página web, sin contacto ni mensaje.
- Además del límite por IP y por contacto hay un tope global de 30 tickets web por hora y 150 por día (`config/soporte.php`). Al llegar se ofrece la vía de contacto de la página y se anota en el log sin datos personales.
- Cada formulario servido sirve para un ticket: doble clic y recarga devuelven la misma confirmación.
- Lo que se anota en un ticket de solo celular no lo pasa a `respondido` ni cuenta para el cierre automático.
- **Retención:** 12 meses después de cerrar un ticket web sin cuenta, una tarea diaria borra nombre, contacto y mensajes, también en la bitácora. Quedan número, tipo, fechas y estado, y el panel muestra «Datos borrados». Reabrirlo antes reinicia el plazo. La cola de correo guarda solo identificadores.

## Consecuencias

- La eliminación de una cuenta (ADR 0047) no alcanza estos tickets, porque no están vinculados a ella.
- El límite por IP depende de la cabecera que entrega el proxy de confianza; el límite por contacto se aplica aparte.
