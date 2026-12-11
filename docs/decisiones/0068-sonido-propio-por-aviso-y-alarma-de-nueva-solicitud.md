# ADR 0068 — Sonido propio por aviso y alarma de nueva solicitud

**Estado:** aceptada, revisable · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Relacionada con:** ADR 0059 (push con FCM), ADR 0045 (avisos por oleadas), ADR 0058 (rescisión)

## Contexto

Todos los push sonaban igual. El dueño quiere un sonido propio y distinto para: nueva solicitud (operador, con carácter de alarma), oferta recibida (cliente), trabajo rescindido (ambas partes) y mensaje de la conversación (ambas). La nueva solicitud debe sonar aunque la app esté en segundo plano o la pantalla apagada. En Android el sonido pertenece al canal de notificación y un canal creado no se puede modificar, así que cambiar el sonido exige ids de canal nuevos.

## Decisión

1. **La categoría no cambia; el perfil sonoro es aparte.** `CanalPush` sigue siendo la categoría estable (`nuevas_solicitudes`, `ofertas`, `mensajes`, `cuenta`): viaja en `data.canal`, es la categoría de iOS y el filtro de `POST /api/notificaciones/leidas`. El canal de Android y el sonido salen de `PerfilSonoroPush`, que se deduce del tipo de aviso. La rescisión (`solicitud_rescindida`) sigue en la categoría `ofertas` pero tiene su propio perfil.
2. **Canales y sonidos** (contrato con las apps; los ids cuyo sonido cambia llevan versión):

| Aviso | Canal de Android | Sonido Android (`res/raw`) | Sonido iOS | Alarma |
|---|---|---|---|---|
| `nueva_solicitud_abierta` (operador) | `nuevas_solicitudes_v2` | `agroya_nueva_solicitud` | `agroya_nueva_solicitud.caf` | sí |
| Ofertas y estado de la negociación, incl. `oferta_recibida` (cliente) | `ofertas_v2` | `agroya_oferta` | `agroya_oferta.caf` | no |
| `solicitud_rescindida` (ambas partes) | `rescisiones_v1` | `agroya_rescision` | `agroya_rescision.caf` | no |
| `mensaje_nuevo` (ambas partes) | `mensajes_v2` | `agroya_mensaje` | `agroya_mensaje.caf` | no |
| Lo demás (cuenta, trabajo, soporte) | `cuenta` | por defecto | `default` | no |

   Las demás ofertas y avisos de estado de la categoría `ofertas` (adjudicada, precio cambiado, etc.) comparten el canal y por tanto el sonido de oferta.
3. **Payload FCM.** `android.notification.channel_id` y `android.notification.sound` (nombre del recurso sin extensión), `apns.payload.aps.sound` (con `.caf`). Se agrega `apns-push-type: alert` en todos. En Android anterior a 8 el campo `sound` aplica directo; desde 8 manda el canal.
4. **Alarma de nueva solicitud.** `data.alarma: "1"`; Android suma `notification_priority: PRIORITY_MAX`; iOS suma `interruption-level: time-sensitive` (con `apns-priority: 10`). **No** se usan alertas críticas (requieren un entitlement de Apple).
5. **`notification` frente a solo `data` en Android.** Se envía por defecto `notification` + `data`: el sistema la muestra y suena por el canal aunque el proceso esté muerto, en Doze o con la pantalla apagada, sin depender de la app. Su límite: no puede llevar intención de pantalla completa ni repetir el sonido. El solo `data` con prioridad alta deja que la app arme una notificación `fullScreenIntent` en `onBackgroundMessage`, pero Android puede no entregarlo si la app fue detenida a la fuerza o está restringida por ahorro de batería, y desde Android 14 la pantalla completa requiere el permiso `USE_FULL_SCREEN_INTENT`. Por eso es opcional: `FCM_ALARMA_SOLO_DATOS=true` (`fcm.alarma_solo_datos`) lo activa solo para la alarma, con `titulo` y `cuerpo` dentro de `data` e iOS conservando su alerta. Recomendación: dejarlo apagado y que el canal de la alarma (importancia alta, sonido largo, atributos de uso alarma) haga el trabajo; activarlo solo si las pruebas en aparatos lo justifican.
6. **Preferencia que silencia la alarma.** Hoy no existe: `neg_preferencias.nuevas_solicitudes` apaga el aviso completo (no sale push), y los filtros de proveedor lo acotan. El servidor deja listo el interruptor (`MensajePush::$alarma`, que `ArmarPush` fija solo en la nueva solicitud): una preferencia futura de «sin alarma» enviaría el mismo aviso con `alarma = false` (sin prioridad máxima, sin `time-sensitive` ni `data.alarma`). Mientras tanto, el operador puede bajar el volumen del canal desde los ajustes del sistema.
7. **Compatibilidad y despliegue.** La API puede salir antes que las apps: un `channel_id` que la app instalada no conoce cae al canal por defecto de FCM (suena con el sonido del sistema) y el `sound` de un recurso inexistente se ignora; nada se rompe. `data.canal` y el filtro de lecturas no cambian. Orden: API primero, luego las apps (que crean los canales nuevos y agregan los archivos de sonido). Los canales viejos quedan huérfanos en el aparato y la app puede borrarlos.

## Consecuencias

- Cambiar otra vez un sonido exige un id nuevo (`_v3`): el id es parte del contrato.
- Un tipo nuevo en `CanalPush::deTipo` obtiene perfil por su categoría sin tocar más.
- No hay cambio de rutas ni de esquemas de la API: solo la descripción de `POST /api/dispositivos-push`.
