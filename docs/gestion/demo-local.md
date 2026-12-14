# Demo local del marketplace

**Agrocom SRL · Documento vigente**

Una API local con datos de ejemplo para recorrer las dos apps (`cliente` y `operador` de `agroya`) de punta a punta: el cliente abre una solicitud con su precio por hectárea, los operadores la ven en el mapa y ofertan o contraofertan, el cliente compara y elige, el operador ejecuta y sube fotos de avance, el cliente ve el avance, conversa por el chat y ve la última ubicación del operador, y al final califica o abre un reclamo.

## Un solo comando

```bash
bin/demo up      # MariaDB en docker + migra + siembra + sirve la API
```

| Subcomando | Qué hace |
|---|---|
| `bin/demo up` | Levanta MariaDB en docker (imagen de `docker/mariadb`, un puerto libre desde el 55440), migra, siembra catálogo y demo, y sirve la API en `0.0.0.0:8000`. Se puede repetir: solo completa lo que falta y renueva el plazo de las ofertas abiertas. |
| `bin/demo seed` | Vuelve a sembrar sobre la base actual (idempotente) y renueva el plazo de las ofertas abiertas y las fechas deseadas que ya pasaron. La solicitud no vence, así que no hay nada que renovar en ella. |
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

Las cuentas de cliente y proveedor de la demo no tienen usuario ni contraseña: se identifican por un teléfono E.164 de ejemplo, ya verificado, que fija `database/seeders/Demo/CuentasDemo.php` (la columna «Usuario» de la tabla es el nombre interno de cada cuenta). Solo tres conservan usuario y contraseña `0000` para entrar por `/auth/token` mientras no exista el ingreso por celular: `rodrigo.suarez`, `agro.sanrafael` y `carlos.mamani` (las usa `bin/generar-ejemplos`). El administrador del panel (`miguelo` / `0000`) también conserva los suyos. El login pide `uuid_dispositivo`; si la cuenta tiene más de un rol, la respuesta lista los roles y se repite el pedido con `role_id`.

| Usuario | Rol | Qué muestra |
|---|---|---|
| `agro.sanrafael` | cliente | Una solicitud con cuatro ofertas y contraofertas en curso, una en ejecución con fotos y ubicación, una calificada, una rescindida por el proveedor y un borrador. |
| `luis.antelo` | cliente | Un año de servicios con Carlos Mamani (ver «Un año de historial»), solicitudes abiertas en la Chiquitania, una con una oferta rechazada, una adjudicada con chat, una finalizada sin calificar, una cancelada y la negociación de hoy con Jorge Vaca. |
| `coop.valle.grande` | cliente | Abiertas en valles y en la Chiquitania, una adjudicada con chat, una en ejecución, una en reclamo y una abierta sin trato desde hace nueve días. |
| `rodrigo.suarez` | operador (Agrocom) | El mapa de abiertas, su negociación por 100 ha y su servicio en ejecución. |
| `valeria.montano` | operador (Agrocom) | Un servicio ya calificado por el cliente. |
| `carlos.mamani` | operador y proveedor (independiente) | Ofertas vigentes, un servicio adjudicado y uno finalizado, calificaciones recibidas. |
| `jorge.vaca`, `daniel.rojas` | operadores y proveedores (independientes) | Trabajan desde hace un año: servicios calificados, regateos, ofertas rechazadas o retiradas y rescisiones. Jorge negocia hoy con Luis. |
| `hacienda.chane`, `ana.roca`, `agricola.guarayos`, `pedro.justiniano` | clientes | Un año de solicitudes: las que pagan bien y se adjudican en horas, regateos, rescindidas y las que nadie respondió y el cliente canceló. |
| `fumigaciones.oriente` | proveedor (tercero) | Su flota y sus negociaciones. |
| `marcelo.terrazas`, `ivan.cuellar` | operadores del tercero | Marcelo recibe avisos solo de la Chiquitania y los valles, desde 50 ha; Iván tiene documentos pendientes. |
| `rosa.condori` | proveedor independiente **pendiente** | La app no le muestra solicitudes hasta que se apruebe. |
| `alberto.hurtado` | proveedor tercero **rechazado** | El motivo del rechazo y cómo reenviar. |

La cuenta de panel del administrador es `miguelo` (la crea el catálogo de arranque).

## Qué hay sembrado

Cada solicitud nace con un `uuid_cliente` determinista, así que volver a sembrar no duplica nada. Los pasos de cada una (oferta, contraoferta, mensaje, foto, avance) llevan marcas de hora espaciadas hacia atrás desde el momento de la siembra: todo es relativo a `now()`.

| Estado | Solicitud | Qué muestra |
|---|---|---|
| `borrador` | `agro.sanrafael`, Las Palmas, 30 ha | Antes de abrirla. |
| `abierta`, sin ofertas | `luis.antelo` (Estancia El Cerro, San José de Chiquitos), `coop.valle.grande` (Hacienda Velasco, San Ignacio de Velasco; Fundo Los Valles, Vallegrande), `agro.sanrafael` (Lote Norte, Warnes) | El mapa del operador con terrenos de varias provincias de Santa Cruz; la de Warnes es urgente y otra se reabrió porque el proveedor devolvió el servicio. |
| `con_ofertas` | `agro.sanrafael`, Las Palmas, 100 ha | Tres proveedores ofertan; el cliente y Agrocom negocian por rondas (135, 122, 128) y Carlos baja a 118 y recibe 115. |
| `con_ofertas` | `luis.antelo`, Lote Sur, 90 ha | Una oferta que acepta el precio propuesto y otra que el cliente rechazó. |
| `adjudicada` | `coop.valle.grande` (Marcelo, 118 por ha), `luis.antelo` (Carlos, 120 por ha) | Precio acordado congelado, datos de contacto entregados y chat con mensajes. |
| `en_ejecucion` | `agro.sanrafael` (Rodrigo, 64 %), `coop.valle.grande` (Marcelo, 25 %) | Fotos de avance, chat y la última ubicación del operador. |
| `finalizada` | `luis.antelo`, Lote Sur (Carlos) | Hectáreas ejecutadas y monto final a pagar; el cliente aún no califica. |
| `calificada` | `agro.sanrafael`, Las Palmas (Valeria) | Calificación del cliente y del proveedor. |
| `en_reclamo` | `coop.valle.grande`, Lote Este (Marcelo) | Un reclamo abierto con un mensaje de soporte. |
| `cancelada` | `luis.antelo`, La Esperanza | Sin penalidad. |
| `abierta`, sin trato | `coop.valle.grande`, Parcela Central | Lleva nueve días abierta, sin ofertas y sin fecha deseada: la solicitud no vence y sigue en el mercado hasta que se adjudique o el cliente la cancele. |

### Un año de historial

`HistorialAnualDemoSeeder` le da un pasado a la demo: tres solicitudes por mes durante once meses entre los clientes y los operadores de la tabla, más la historia de `luis.antelo` con `carlos.mamani`. Todo pasa por los casos de uso, con el reloj simulado en el instante de cada paso.

| Hace | `luis.antelo` y los operadores |
|---|---|
| 11 meses | Primer servicio con Carlos: Carlos pide 125, Luis contraoferta 118 y Carlos acepta. Calificado 5 y 5. |
| 10 meses | Carlos acepta el precio propuesto de entrada. |
| 8 meses | Precio bajo: Jorge regatea tres rondas y Luis lo rechaza; Carlos ofrece 118 y gana. Calificado 4 por la lluvia. |
| 7 meses | Carlos queda adjudicado y rescinde (penalización); Luis vuelve a publicar y lo toma Daniel. |
| 6 meses | A 95 Bs/ha nadie oferta: Luis la cancela a las dos semanas. |
| 5 meses | Paga bien: tres ofertas en tres horas y Luis elige a Carlos. |
| 4 meses | El regateo más largo: cuatro ofertas hasta 119. |
| 2 meses y medio | Carlos pierde contra Marcelo, que ofrece 114. Luis le pone 3 estrellas a Marcelo. |
| 1 mes y medio | Carlos oferta y retira; se queda Jorge. |
| 3 semanas | El último servicio juntos, calificado 5 y 5. |
| Hoy | **El juego**: Luis publicó La Esperanza a 118 hace 8 horas; Jorge pidió 135, Luis contraofertó 122 y Jorge bajó a 129. Le toca a Luis. Carlos todavía no ofertó: puede entrar a competir desde la app. |

Mientras siembra, el seeder amplía el plazo para calificar (lo mide la hora real y los servicios son de hace meses) y apaga la separación de funciones del alta de proveedores; los dos se restauran al terminar.

Además: nueve terrenos con departamento, provincia y municipio (todos de Santa Cruz) y polígono, proveedores en cada estado de aprobación con sus documentos, drones y equipos, calificaciones y reputación, y avisos in-app para cada cuenta (nuevas solicitudes, ofertas, mensajes, avance). Cada operador tiene su persona operativa vinculada (`usuario.persona_id` en `GET /api/auth/sesion`).

Cada vez que corre `bin/demo up` o `bin/demo seed`, las ofertas abiertas recuperan su plazo (24 horas); las solicitudes no tienen vigencia.

## El recorrido

1. **Cliente.** `agro.sanrafael` crea una solicitud sobre su terreno con `precio_ha_propuesto` (`POST /api/solicitudes`), ve la estimación (`GET /api/solicitudes/{id}/estimacion`) y la abre (`POST /api/solicitudes/{id}/publicar`). Los operadores con avisos activos reciben la notificación.
2. **Mapa.** Un operador o proveedor ve las solicitudes abiertas (`GET /api/solicitudes-abiertas`, con filtros de hectáreas y precio) y el detalle con los lotes antes de ofertar (`GET /api/solicitudes-abiertas/{id}`). Nada de eso trae datos del cliente.
3. **Oferta.** El proveedor acepta el precio propuesto o contraoferta el suyo (`POST /api/solicitudes/{id}/ofertas`).
4. **Negociación.** El cliente compara (`GET /api/solicitudes/{id}/ofertas`), contraoferta (`POST /api/ofertas/{id}/contraofertar`), rechaza o acepta (`POST /api/ofertas/{id}/aceptar`). Aceptar adjudica: las demás ofertas se cierran y se abren el contacto y el chat.
5. **Chat.** Cliente y proveedor conversan (`GET` y `POST /api/solicitudes/{id}/mensajes`, con `despues` como cursor).
6. **Mis servicios.** El proveedor y su operador ven lo que les adjudicaron, con el contacto del cliente (`GET /api/proveedores/mi/servicios`). Cómo se trabaja en el lote lo acuerdan las partes en persona: la API no recibe avance, fotos ni ubicación (ADR 0052).
7. **Cierre.** El cliente finaliza (`POST /api/solicitudes/{id}/finalizar`): la solicitud queda `finalizada` con el monto a pagar, que se acuerda fuera de la app. Cualquiera de las partes puede en cambio rescindir con motivo (`POST /api/solicitudes/{id}/rescindir`).
8. **Calificación.** El cliente califica al proveedor y al operador (`POST /api/solicitudes/{id}/calificaciones`); el proveedor califica al cliente en privado (`POST /api/solicitudes/{id}/calificar-cliente`) y ve su reputación (`GET /api/reputacion`). Cualquiera de las partes puede abrir un reclamo.

Para probar a mano:

```bash
curl -s -X POST http://localhost:8000/api/auth/token \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"username":"agro.sanrafael","password":"0000","uuid_dispositivo":"11111111-1111-4111-8111-111111111111"}'
```

La respuesta trae `token`; las demás peticiones llevan `Authorization: Bearer <token>`. El contrato de cada endpoint es `docs/api/openapi.yaml`.

## Lo que no hace la demo

- No envía notificaciones push del sistema operativo: los avisos viven en la campana de la app (`GET /api/notificaciones`).
- Las fotos se guardan en el disco local, no en el almacenamiento de objetos.
- Las contraseñas de las tres cuentas demo que aún la tienen (`0000`) no cumplen la política de registro público (8 caracteres y una letra): se siembran por los casos de uso, no por el endpoint de registro.
