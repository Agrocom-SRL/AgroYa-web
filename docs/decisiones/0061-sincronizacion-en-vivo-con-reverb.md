# ADR 0061 — Sincronización en vivo con Laravel Reverb

**Estado:** aceptada, revisable (parcial: el despliegue del proceso, el proxy y el worker llegan con el PR de infraestructura) · **Fecha:** 2026-12-08 · **Decide:** el dueño · **Relacionada con:** ADR 0059 (push con FCM), ADR 0056 (seguridad del pipeline y de la imagen firmada), ADR 0045 (oleadas), ADR 0047 (chat seguro)

## Contexto

Las apps solo se enteran de un cambio al consultar (cada 30 s) o al abrir la campana; el push (ADR 0059) avisa con la app cerrada, pero no sincroniza la pantalla abierta. Se quiere que la oferta, el cambio de estado y el chat se vean al instante sin sondeo agresivo, sin agregar infraestructura que haya que operar aparte.

## Decisión

1. **El socket avisa y la API decide.** Un evento dice «relee»; nunca concede acceso ni es fuente de verdad. La app vuelve a pedir por la API autenticada, que aplica todas las reglas. Contrato y cargas: [`docs/api/sincronizacion-en-vivo.md`](../api/sincronizacion-en-vivo.md).
2. **Laravel Reverb (`laravel/reverb` 1.15)**, protocolo Pusher, sin Redis (`scaling` apagado: un solo proceso) y sin canales de presencia ni eventos de cliente.
3. **Mismo contenedor, misma imagen firmada.** `php artisan reverb:start` corre como un programa más del supervisor de la imagen (ADR 0056), no como servicio aparte. El proxy externo termina TLS y reenvía `wss` a Reverb. *Parcial: lo entrega el PR de infraestructura.*
4. **Cola `database` con un worker permanente** (cola `envivo`), sin Redis. Los eventos son `ShouldBroadcast` + `ShouldDispatchAfterCommit`, con 3 intentos: nunca se avisa de un hecho que se revierte. Publicar es secundario: un fallo del broadcaster se reporta y no rompe la petición. *El worker llega con el PR de infraestructura.*
5. **Canales privados**, firmados por `POST /api/broadcasting/auth` con el token del dispositivo: `usuario.{id}`, `solicitud.{id}` y `conversacion.{solicitudId}.{proveedorId}` (solo con el proveedor adjudicado). La regla vive en `AutorizarCanalEnVivo`, **se revalida en cada suscripción** consultando la base sin caché, y ante la duda responde `403` sin distinguir entre ajeno e inexistente. Una cuenta con restricción vigente no entra.
6. **Carga mínima de lista cerrada.** `solicitud.cambio` lleva solo `solicitud_id`, `estado`, `rescindida`, `tipo` y `ocurrido_en`; nunca precios, nombres, teléfonos ni datos de otras ofertas. `mensaje.nuevo` lleva el mensaje del chat con `propio` siempre `false` y las fotos como ruta, solo en la conversación del servicio. `mensaje_nuevo` no va al canal de la solicitud. `avisos.retirados` lleva solo `solicitud_id` y `ocurrido_en`, va a `usuario.{id}` de quien tenía el aviso de «nueva solicitud» de una solicitud que dejó de ser ofertable, y no genera push.
7. **La sincronización se emite aunque el usuario apague las notificaciones.** Es estado de pantalla, no un aviso: sale antes del filtro de preferencias de `Avisador`.
8. **Orígenes restringidos.** `REVERB_ALLOWED_ORIGINS` lista los hosts permitidos; Reverb rechaza un cliente sin `Origin` (salvo `*`), de modo que la app envía el dominio de la API. Ningún secreto tiene valor por defecto.
9. **500 conexiones iniciales** (`REVERB_MAX_CONNECTIONS`) y 20 canales por conexión; se sube según la carga real.
10. **Respaldo y apagado.** La consulta de 30 s de las apps no se retira, y al reconectar la app relee. `BROADCAST_CONNECTION=null` apaga el tiempo real sin tocar código.
11. **Relación con el push (ADR 0059).** El push avisa con la app cerrada y vive en la campana; el socket sincroniza la pantalla abierta. Son independientes y no se deduplican entre sí.

## Lo que se cuida

- Un suscriptor ya conectado no se expulsa al perder el permiso; por eso la carga no contiene nada sensible y la relectura por la API manda.
- La clave del socket es pública (va en la URL); el secreto (`REVERB_APP_SECRET`) solo está en el servidor y se genera con `openssl rand -hex 24`.
- Las pruebas fijan que ningún evento filtra datos fuera de la lista cerrada y que cada canal rechaza a quien no corresponde.

## Decisiones revisables

El tope de 500 conexiones; escalar a varios procesos con Redis si la carga lo pide; retirar el sondeo de 30 s cuando el socket se muestre estable; expulsar suscriptores al perder el permiso.
