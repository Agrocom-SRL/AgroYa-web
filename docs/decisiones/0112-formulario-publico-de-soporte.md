# 0112. Formulario público de soporte

Fecha: 2026-12-29. Estado: aceptada. Amplía el ADR 0057.

## Contexto

`/soporte` solo informaba: quien no tiene cuenta, o no puede entrar a la suya, no tenía cómo abrir un ticket.

## Decisión

- `POST /soporte` crea un ticket en `sop_tickets` sin cuenta (`usuario_id` nulo, `app = web`) con nombre y correo o celular **sin verificar**. El tipo elegido se traduce a las categorías existentes; `reclamo` no se reactiva.
- El ticket no se vincula a ninguna cuenta. El panel muestra «Podría ser» cuando el correo o el celular coinciden, para que la oficina lo compruebe. La respuesta pública no depende de que exista una cuenta.
- La oficina responde desde el panel: con correo, la respuesta sale por correo en cola; solo con celular, llama o escribe por WhatsApp.
- Contra el abuso, sin servicios externos: CSRF, campo trampa, tiempo mínimo de llenado y límite de 3 envíos por hora por IP y por contacto. Sin adjuntos.
- Se emite `TicketCreado` como con las apps.

## Consecuencias

- La eliminación de una cuenta (ADR 0047) no alcanza estos tickets, porque no están vinculados a ella.
- El límite por IP depende de la cabecera que entrega el proxy de confianza; el límite por contacto se aplica aparte.
