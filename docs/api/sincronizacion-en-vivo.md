# Sincronización en vivo (Reverb)

El socket **avisa** y la API **decide**: un evento dice «algo cambió, vuelve a leer». Nada de lo que viaja por el socket es fuente de verdad ni concede acceso. Decisión: [ADR 0061](../decisiones/0061-sincronizacion-en-vivo-con-reverb.md).

## Conexión

- URL: `wss://<dominio>/app/{clave}` (protocolo Pusher; `{clave}` es `REVERB_APP_KEY`). En local, `ws://localhost:8080/app/{clave}`; si el 8080 de la máquina está ocupado, `REVERB_PUERTO_LOCAL=<puerto>` en el entorno de `docker compose` cambia solo el puerto publicado (dentro de la red de compose sigue siendo 8080) y la app usa ese puerto.
- La app **debe enviar la cabecera `Origin`** con el dominio de la API. Reverb 1.15 rechaza (`InvalidOrigin`) al cliente sin `Origin` salvo que la lista permitida incluya `*`; un cliente nativo no la manda sola. El host del `Origin` tiene que estar en `REVERB_ALLOWED_ORIGINS`.
- Límite inicial: 500 conexiones simultáneas por aplicación (`REVERB_MAX_CONNECTIONS`) y 20 canales por conexión.
- Solo canales privados: no hay canales públicos, de presencia ni eventos enviados por el cliente.

## Autorización

Para cada canal, la app llama `POST /api/broadcasting/auth` con el token del dispositivo (`Authorization: Bearer`) y el cuerpo `{"socket_id": "...", "channel_name": "private-..."}`. La respuesta `200` trae `{"auth": "<clave>:<firma>"}`, que la app entrega al socket en `pusher:subscribe`.

- `403` si la cuenta no puede entrar al canal, si el canal no existe o si la cuenta tiene una restricción vigente. El mismo `403` para todo, sin revelar si existe.
- `401` sin token o con token revocado; `429` por exceso de intentos.
- `503` con `codigo: tiempo_real_no_disponible` si el servidor no difunde por Reverb (`BROADCAST_CONNECTION` distinto de `reverb`). La app no se suscribe y sigue con su consulta cada 30 s; nunca recibe una firma vacía.
- En local, el servicio `app` de `docker-compose.yml` corre con el servidor embebido de PHP y no con `artisan serve`: así `BROADCAST_CONNECTION` y las demás variables del compose mandan sobre el `.env` del repo.
- La regla se consulta a la base **en cada suscripción**, sin caché.

## Canales

| Canal | Quién entra |
|---|---|
| `private-usuario.{id}` | Solo la propia cuenta. |
| `private-solicitud.{id}` | El cliente dueño de la solicitud y el proveedor (titular u operador de su empresa) con oferta vigente en ella o adjudicado. |
| `private-conversacion.{solicitudId}.{proveedorId}` | El cliente dueño y las cuentas del proveedor **adjudicado** de esa solicitud, con la misma regla que `GET /api/solicitudes/{id}/mensajes`. Nadie entra al hilo de otro proveedor. |

## Eventos

### `solicitud.cambio`

Canales: `solicitud.{id}` y el `usuario.{id}` de cada cuenta afectada. Cuando `tipo` es `mensaje_nuevo` o `avance_registrado` (fotos del avance, ADR 0104) **no** va a `solicitud.{id}` (no revela la actividad entre las partes a quien solo ofertó), solo a los usuarios.

```json
{
  "solicitud_id": 42,
  "estado": "adjudicada",
  "rescindida": false,
  "tipo": "solicitud_adjudicada",
  "ocurrido_en": "2026-12-08T15:04:05+00:00"
}
```

`estado` es el de la solicitud (`borrador`, `abierta`, `con_ofertas`, `en_acuerdo`, `adjudicada`, `en_ejecucion`, `finalizada`, `calificada`, `cancelada`, `disputada`). `tipo` es el hecho que lo causó: `nueva_solicitud_abierta`, `oferta_recibida`, `precio_cambiado`, `solicitud_editada`, `oferta_rechazada`, `oferta_retirada_por_autor`, `oferta_vencida`, `oferta_no_adjudicada`, `solicitud_adjudicada`, `solicitud_cancelada`, `solicitud_rescindida`, `solicitud_finalizada`, `servicio_calificado`, `mensaje_nuevo`. La app trata un `tipo` desconocido como «relee». `servicio_calificado` sale al calificar (cliente o proveedor) a las dos partes del servicio, sin estrellas ni comentarios; un reintento idempotente no lo repite. `ocurrido_en` es UTC en ISO 8601.

Se emite a **las dos partes** en cada hecho (publicar, ofertar, contraofertar, rechazar, retirar, adjudicar, cancelar, rescindir también por mutuo acuerdo, cambio de precio, edición de la solicitud (`solicitud_editada`, al cliente y a quienes ofertaron; un cambio de fondo cierra además sus ofertas con `oferta_retirada`), «Trabajo terminado», calificar y mensaje de chat), incluida la cuenta que hizo la acción (sus otros dispositivos); al publicar, el cliente y los proveedores que cumplen los filtros. Se emite **aunque la persona haya apagado esa categoría de avisos**: es sincronización de pantalla, no un aviso.

El evento sale **después** de guardar el aviso de la bandeja (cuando la persona lo tiene encendido) y de confirmar la transacción de la acción: cuando el socket avisa, lo que la API responde ya está completo; un rollback no emite nada, el push de FCM sale después, en un job de la cola `default` (tras `envivo`, con reintentos acotados), así un FCM lento nunca retrasa el socket.

### `avisos.retirados`

Canal: `usuario.{id}` de cada cuenta a la que se le retiró un aviso. Silencioso: no genera push ni aviso nuevo.

```json
{
  "solicitud_id": 42,
  "ocurrido_en": "2026-12-08T15:04:05+00:00"
}
```

Sale cuando una solicitud deja de poder ofertarse (pasa a `en_acuerdo`, `adjudicada`, `cancelada` o cualquier estado posterior): el servidor retira de la bandeja de **todas** las cuentas el aviso `nueva_solicitud_abierta` de esa solicitud (baja lógica; `GET /api/notificaciones` ya no lo devuelve y `no_leidas` baja) y emite este evento solo a quienes lo tenían. No se tocan los avisos de la negociación (ofertas, adjudicación, cierre, calificación). La app relee `GET /api/notificaciones`. Si la solicitud se relanza, sus avisos nuevos son registros nuevos.

### `cuenta.actualizada`

Canal: `usuario.{id}` de la cuenta cuyo estado cambió (ADR 0066). Silencioso: no genera push (el aviso de la bandeja y su push salen por su lado).

```json
{
  "motivo": "en_espera",
  "estado": "aprobado",
  "en_espera": true,
  "documentos_completos": false,
  "ocurrido_en": "2026-12-10T15:04:05+00:00"
}
```

`motivo` es `aprobacion` (la aprobaron, rechazaron, suspendieron o rehabilitaron), `en_espera`, `fuera_de_espera` o `documentos` (subió o revisaron un documento). `documentos_completos` es verdadero cuando a la cuenta ya no le queda nada por subir (lo que está en revisión cuenta como subido). El payload es mínimo y no lleva el motivo de la espera: la app relee `GET /api/cuenta/mis-datos`, que trae `estado`, `documentos_faltantes`, `verificada_por_oficina`, `en_espera` y `permisos` (`puede_publicar`, `recibe_solicitudes`) ya calculados por el servidor.

### `mensaje.nuevo`

Canal: `conversacion.{solicitudId}.{proveedorId}`.

```json
{
  "solicitud_id": 42,
  "mensaje": {
    "id": 9, "uuid_cliente": null, "solicitud_id": 42, "autor_rol": "cliente", "propio": false,
    "tipo": "texto", "evento": null, "texto": "Buen día", "url": null, "url_miniatura": null,
    "url_media": null, "bytes": null, "leido_en": null, "creado_en": "2026-12-08T15:04:05+00:00"
  }
}
```

El `mensaje` tiene la forma de `GET /api/solicitudes/{id}/mensajes`. **`propio` es siempre `false`**: el canal lo ven las dos partes y el socket no sabe quién escucha; la app deduce lo propio con `autor_rol` (y `uuid_cliente`, si es un mensaje que ella envió). Una foto viaja como ruta (`url`, `url_miniatura`, `url_media`), nunca como binario, y se descarga por la API autenticada.

## Qué no viaja nunca

Precios, hectáreas, nombres, teléfonos, documentos, direcciones, ubicación, motivos de rescisión, calificaciones ni datos de otras ofertas. `solicitud.cambio` es de lista cerrada (los cinco campos de arriba). El único contenido libre es el texto del chat, y solo en la conversación del servicio adjudicado.

## Reconexión y respaldo

- El socket es una mejora, no un requisito. La app conserva su **consulta cada 30 s** y no depende de que llegue un evento.
- Al reconectar (o volver a primer plano) la app **relee** lo que tiene abierto por la API y vuelve a suscribirse (pidiendo de nuevo la firma). Los eventos no se reenvían ni se guardan: no hay historial en el socket.
- Si Reverb está caído, la API sigue respondiendo con normalidad: publicar es secundario y un fallo se reporta sin romper la petición.

## Límites conocidos

- Un suscriptor ya conectado **no se expulsa** cuando pierde el permiso (rescisión, bloqueo, restricción, oferta retirada): la regla se revalida solo al suscribirse. Por eso la carga es mínima: aunque siguiera escuchando, solo recibiría «algo cambió», y la relectura por la API le devuelve 403/404.
- El chat existe solo tras adjudicar: antes de eso `conversacion.*` responde `403`.
- Las colas del socket (`envivo`) corren con un worker permanente; sin él los eventos se acumulan y la app cae al respaldo de 30 s.
