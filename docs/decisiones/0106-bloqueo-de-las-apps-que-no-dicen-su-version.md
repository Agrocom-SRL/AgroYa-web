# ADR 0106 — Bloqueo de las apps que no dicen su versión

**Estado:** aceptada · **Fecha:** 2026-12-28 · **Decide:** el dueño · **Completa:** [ADR 0099](0099-sincronia-web-apps-el-servidor-decide-el-panel-ve-todo-y-las-oleadas-se-miden.md), principio 5 (versión mínima)

## Contexto

El servidor responde `426 actualizacion_requerida` a la app que declara una versión menor que la mínima. La 1.0.1 y las anteriores no envían `X-App`, `X-App-Plataforma` ni `X-App-Version`, así que subir la mínima no las alcanza. El dueño decidió retirar las versiones anteriores a la 1.0.2.

## Decisión

1. **Un interruptor, apagado por defecto:** `apps.bloquear_sin_cabeceras` (`APPS_BLOQUEAR_SIN_CABECERAS`). Encendido, una petición sin ninguna de las tres cabeceras recibe el mismo `426`, con `minima` y `url_tienda` en `null` porque no se sabe qué app ni qué plataforma es.
2. **Vive en `config/apps.php`,** junto a la versión mínima, que se retiró del panel en el PR #741. Las cuatro mínimas también se leen del entorno (`APPS_<APP>_<PLATAFORMA>_MINIMA`), para cambiarlas sin otro release.
3. **Alcanza solo lo que usan las apps:** el código por correo, la entrada, los dos registros y toda ruta con `auth:sanctum`. Una ruta nueva con token queda cubierta sin tocar nada.
4. **Basta una cabecera para no contar como vieja.** La 1.0.2 envía siempre `X-App` y `X-App-Plataforma`, pero omite `X-App-Version` si el teléfono no la puede leer.
5. **Se enciende cuando la versión nueva ya se puede descargar en las dos tiendas,** según [`despliegue.md`](../seguridad/despliegue.md#retirar-versiones-viejas-de-las-apps).

### Lo que nunca se bloquea

| Qué | Por qué |
|---|---|
| Archivos por URL firmada: fotos del terreno, del avance y de perfil, vista de un documento | Los pide el widget de imágenes, sin cabeceras |
| `GET /api/apps/version` | La app la consulta para saber que debe actualizarse |
| `/api/legal/*` y `/api/catalogos/*` | Públicos y de solo lectura; pueden leerlos otros |
| `POST /api/broadcasting/auth` y el socket de Reverb | El socket no pasa por Laravel; su firma se deja fuera para no cortar el canal en vivo |
| `/up`, panel, páginas públicas y documentación de la API | No pasan por el grupo `api` o no llevan token de dispositivo |

No hay webhooks en la API. En la 1.0.2 todas las llamadas a la API salen por `ApiClient`, que pone las cabeceras: también las subidas, las descargas con token (dron, chat, soporte), la renovación del token y el registro del push. El aviso en segundo plano no llama a la API.

## Consecuencias

- La 1.0.1 no conoce el `426`: muestra su error general, no el mensaje del servidor. No se puede corregir en una app ya instalada.
- Las cabeceras las declara la app: esto ordena versiones, no es una medida de seguridad.
- Quien consuma la API con un token de dispositivo sin ser la app (scripts, pruebas a mano) tiene que enviar `X-App` con el interruptor encendido.

## Alternativas descartadas

- **Encenderlo al subir la mínima.** Bloquearía en las dos plataformas aunque la versión nueva esté solo en una.
- **Responder `422`,** que la 1.0.1 sí muestra en varias pantallas. Cambia el contrato y no cubre el acceso.
- **Bloquear todo `/api/*`.** Rompe las imágenes de la app nueva.
