# Demo local del marketplace

**Agrocom SRL · Documento vigente**

Una API local con el catálogo, la configuración de la plataforma y el administrador del panel, sin cuentas de las apps, para recorrer las dos apps (`cliente` y `operador` de `agroya`) de punta a punta: el cliente abre una solicitud con su precio por hectárea, los operadores la ven en el mapa y ofertan o contraofertan, el cliente compara y elige, el operador ejecuta y sube fotos de avance, el cliente ve el avance, conversa por el chat y ve la última ubicación del operador, y al final califica o abre un reclamo.

## Un solo comando

```bash
bin/demo up      # MariaDB en docker + migra + siembra + sirve la API
```

| Subcomando | Qué hace |
|---|---|
| `bin/demo up` | Levanta MariaDB en docker (imagen de `docker/mariadb`, un puerto libre desde el 55440), migra, siembra catálogo y demo, y sirve la API en `0.0.0.0:8000`. Se puede repetir: solo completa lo que falta. |
| `bin/demo seed` | Vuelve a sembrar sobre la base actual (idempotente). |
| `bin/demo reset` | Borra todos los esquemas de la base, migra y siembra de cero. |
| `bin/demo down` | Detiene la API y la MariaDB; los datos se conservan. Con `--borrar` elimina también el contenedor y su volumen. |
| `bin/demo estado` | Dice qué está corriendo. |
| `bin/demo logs` | Sigue el log de la API (`storage/demo/`). |

Variables de entorno opcionales: `DEMO_PORT` (puerto de la API, 8000), `DEMO_HOST` (interfaz, `0.0.0.0`), `DEMO_DB_PORT` (puerto de MariaDB), `DEMO_NOMBRE` (nombre del contenedor, `agrocom-demo-mariadb`), `DEMO_PHP` (binario de PHP) y `DEMO_SCHEDULER=1` para correr también el planificador: con él las ofertas y solicitudes vencen como en producción (`negociacion:procesar` cada minuto); sin él quedan vigentes mientras recorres la demo.

El comando no lee ni escribe el `.env`: toda la configuración entra por variables de entorno del proceso y el estado (clave de la app, pid, log) vive en `storage/demo/`, fuera de git. Para levantar una segunda demo en paralelo basta con otro nombre y otros puertos: `DEMO_NOMBRE=agrocom-demo-2 DEMO_PORT=8001 bin/demo up`.

## A dónde apuntar las apps

| Dónde corre la app | `API_BASE_URL` |
|---|---|
| Simulador de iOS o escritorio | `http://localhost:8000` |
| Emulador de Android | `http://10.0.2.2:8000` |
| Teléfono en la misma red | `http://<ip-de-tu-equipo>:8000` (`bin/demo up` imprime la IP) |

El tráfico `http` a `localhost` en iOS necesita la excepción de transporte solo en las compilaciones de desarrollo; las de release usan HTTPS.

## Usuarios

La beta no trae cuentas de las apps (decisión del dueño del 2026-12-15): `Demo\DemoSeeder` no crea clientes, proveedores ni operadores, ni datos que cuelguen de ellos (terrenos, solicitudes, ofertas, chat, drones del marketplace, calificaciones, avisos). Cada persona se registra con su celular desde la app cliente u operador y entra con el código que le llega.

La única cuenta sembrada es la del panel: `admin` / `0000` (la crea `DatabaseSeeder` con `AdminPlataformaSeeder`; hasta el 2026-12-15 se llamaba `miguelo`). No se siembra ningún otro usuario del panel.

## Ver el código del celular en Mailpit

Si el SMS no está configurado en tu entorno local, el código de 6 dígitos del registro y el ingreso por celular llega por correo a Mailpit en lugar de responder `503 canal_no_disponible`:

1. En el `.env` de la API: `APP_ENV=local`, `VERIFICACION_CELULAR_ACTIVO=true` y `VERIFICACION_CODIGO_POR_CORREO_LOCAL=true` (destino opcional: `VERIFICACION_CODIGO_CORREO_LOCAL_DESTINATARIO`, por defecto `codigos@agroya.local`). El correo sale siempre por el mailer `codigo_local` hacia el Mailpit de Docker (`mail:1025`, sin cifrado ni usuario), aunque en el panel (Configuración > Correo) haya un SMTP real cargado; fuera de Docker se cambia con `VERIFICACION_CODIGO_CORREO_LOCAL_HOST` y `VERIFICACION_CODIGO_CORREO_LOCAL_PORT`.
2. Limpia la configuración en caché: `docker compose exec -T app php artisan optimize:clear`.
3. Pide el código desde la app con tu número.
4. Abre `http://localhost:8025`: llega «Código AgroYa para +591…» con el código y el teléfono. Escríbelo en la app.

Solo actúa con `APP_ENV=local` y sin adaptador de SMS: en `production`, `staging` o `testing` se ignora aunque la variable esté en `true`. El acceso por celular de las apps ya no pasa por aquí: usa Firebase Phone Auth (en simulador, números de prueba de Firebase o `FIREBASE_VERIFICADOR_FALSO=true` con el token `prueba:+591XXXXXXXX`, ADR 0087 paso 3). El código sigue sin escribirse en logs ni en respuestas de la API. Si Mailpit está apagado, la API responde `503 canal_no_disponible` (no un 500) y el log deja un aviso sin el código.

## Qué hay sembrado

- `DatabaseSeeder`: catálogos (roles, permisos, ubicaciones…) y el administrador del panel.
- `Demo\DemoSeeder`: los datos de la empresa y la configuración de la plataforma (`PlataformaDemoSeeder`) y los tres drones operativos de Agrocom (`FlotaDemoSeeder`, centinela `AG-02`).

## Resembrar una base que ya tenía la demo anterior

La demo anterior sembraba 17 cuentas de las apps con todos sus datos; correr el `DemoSeeder` nuevo no las borra. Para dejar la base sin ellas (y con `admin` como único usuario del panel) hay que sembrar de cero (borra **todos** los datos, también las cuentas reales que se hayan registrado y la configuración cargada en el panel: respaldar `plt_configuraciones` antes si hace falta):

```bash
docker compose exec -T app php artisan migrate:fresh --seed --force
docker compose exec -T app php artisan db:seed --class='Database\Seeders\Demo\DemoSeeder' --force
```

Con `bin/demo` es `bin/demo reset`.

## El recorrido

1. **Cliente.** Un cliente recién registrado con su celular crea una solicitud sobre su terreno con `precio_ha_propuesto` (`POST /api/solicitudes`), ve la estimación (`GET /api/solicitudes/{id}/estimacion`) y la abre (`POST /api/solicitudes/{id}/publicar`). Los operadores con avisos activos reciben la notificación.
2. **Mapa.** Un operador o proveedor ve las solicitudes abiertas (`GET /api/solicitudes-abiertas`, con filtros de hectáreas y precio) y el detalle con los lotes antes de ofertar (`GET /api/solicitudes-abiertas/{id}`). Nada de eso trae datos del cliente.
3. **Oferta.** El proveedor acepta el precio propuesto o contraoferta el suyo (`POST /api/solicitudes/{id}/ofertas`).
4. **Negociación.** El cliente compara (`GET /api/solicitudes/{id}/ofertas`), contraoferta (`POST /api/ofertas/{id}/contraofertar`), rechaza o acepta (`POST /api/ofertas/{id}/aceptar`). Aceptar adjudica: las demás ofertas se cierran y se abren el contacto y el chat.
5. **Chat.** Cliente y proveedor conversan (`GET` y `POST /api/solicitudes/{id}/mensajes`, con `despues` como cursor).
6. **Mis servicios.** El proveedor y su operador ven lo que les adjudicaron, con el contacto del cliente (`GET /api/proveedores/mi/servicios`). Cómo se trabaja en el lote lo acuerdan las partes en persona: la API no recibe avance, fotos ni ubicación (ADR 0052).
7. **Cierre.** El cliente finaliza (`POST /api/solicitudes/{id}/finalizar`): la solicitud queda `finalizada` con el monto a pagar, que se acuerda fuera de la app. Cualquiera de las partes puede en cambio rescindir con motivo (`POST /api/solicitudes/{id}/rescindir`).
8. **Calificación.** El cliente califica al proveedor y al operador (`POST /api/solicitudes/{id}/calificaciones`); el proveedor califica al cliente en privado (`POST /api/solicitudes/{id}/calificar-cliente`) y ve su reputación (`GET /api/reputacion`). Cualquiera de las partes puede abrir un reclamo.

El contrato de cada endpoint es `docs/api/openapi.yaml`.

## Lo que no hace la demo

- No envía notificaciones push del sistema operativo: los avisos viven en la campana de la app (`GET /api/notificaciones`).
- Las fotos se guardan en el disco local, no en el almacenamiento de objetos.
- No trae cuentas de las apps: se crean desde cada app con el celular.
