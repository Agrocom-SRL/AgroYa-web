# Bitácora de despliegues a producción

Registro de lo que se hizo a mano en cada despliegue real, en orden, con los comandos usados. Sirve de guía para montar el servidor nuevo ([`puesta-en-marcha.md` § Mudanza al servidor nuevo](puesta-en-marcha.md#mudanza-al-servidor-nuevo)): cada paso dice si se repite allí o si viaja con la copia del `.env`, el volcado de la base o el volumen de `storage`.

**Reglas de esta página:**

- Una entrada por despliegue, la más reciente arriba. No se reescriben entradas viejas: una corrección va como nota fechada.
- Cada comando sale de [`puesta-en-marcha.md`](puesta-en-marcha.md) o de [`despliegue.md`](despliegue.md), o se verificó en el servidor ([`despliegue.md`, trampa 8](despliegue.md#checklist-pre-release-y-trampas-conocidas)). Lo que no está decidido figura como `<POR COMPLETAR: …>`.
- Ningún secreto se escribe aquí: ni valores del `.env`, ni el JSON de la credencial, ni tokens del panel.

Columna **«¿En el servidor nuevo?»**: *se repite* (hay que hacerlo otra vez), *viaja* (llega con la copia de `~/agroya-web.env`, con la base restaurada o con el volumen `agroya-web_agroya-storage-prod`, y solo se comprueba) o *no aplica*.

## v2.2.0 — 2026-12-11, servidor actual (LXC 119 «Drones»)

**Release.** Tag `v2.2.0` sobre `master` `7eb40cb4c7`; `release.yml` en verde. Borrador con el informe de Trivy: 4 CRITICAL y 268 HIGH, todas sin versión con arreglo (0 arreglables). La versión que corría antes era `v2.1.0` ([`puesta-en-marcha.md`](puesta-en-marcha.md), «Verificado en el servidor el 2026-12-11»).

**Decisiones del dueño para este despliegue:**

- Las migraciones destructivas de v2.2.0 ([`despliegue.md`, trampa 5](despliegue.md#checklist-pre-release-y-trampas-conocidas)) se aprobaron el 2026-12-10, con su pérdida de datos.
- **Sin respaldo manual adicional**, a diferencia de lo que pide la trampa 5: se usa el respaldo previo verificado que hace `desplegar` (paso 12 de la [secuencia](despliegue.md#secuencia-en-el-servidor)), que exige el volcado no vacío y terminado en `-- Dump completed` y aborta con salida `8` si falla, sin tocar la app.
- `drones.agrocom.com.bo` es el dominio de producción; el Cloudflare Tunnel que se usó fue solo para pruebas internas de la oficina ([`puesta-en-marcha.md` § 5](puesta-en-marcha.md#5-exposición-a-internet)).

Comandos en la consola del servidor, como `root`, salvo que se indique otra cosa.

| Paso | Qué | ¿En el servidor nuevo? |
|---|---|---|
| a | Variables nuevas en `~/agroya-web.env`, antes de publicar | **Viaja** con la copia de `~/agroya-web.env` (misma `APP_KEY`, [`puesta-en-marcha.md` § 3](puesta-en-marcha.md#3-el-env-de-producción)); se comprueba que estén |
| b | Credencial FCM de `agroya-b37c8` en el volumen | **Viaja** si se copia el volumen de `storage`; si no, **se repite** |
| c | Publicar el borrador `v2.2.0` | **No aplica**: el nuevo arranca con `--version` del tag que corra en ese momento |
| d | Verificar el despliegue | **Se repite** completo ([`puesta-en-marcha.md` § 8](puesta-en-marcha.md#8-verificación-final)) |
| e | `CatalogoSeeder` a mano | **No aplica**: en un traslado no se siembra, se restaura la base |
| f | Configuración en el panel (WhatsApp, correo, Maps) y webhook de Meta | **Viaja** con la base (`plt_configuraciones`, cifrada con `APP_KEY`); el webhook de Meta no cambia si el dominio sigue siendo el mismo; se comprueba |
| g | Proxy con TLS: subida de 60 MB o más | **Se repite**: el proxy del servidor nuevo se configura de cero |

### a. Variables nuevas en `~/agroya-web.env`

Se editan en `/home/agroya-despliegue/agroya-web.env` y **no** en el `.env` de la versión vigente: `desplegar` copia ese archivo a `versiones/v2.2.0/.env` al desplegar ([`despliegue.md`, trampa 4](despliegue.md#checklist-pre-release-y-trampas-conocidas)). Por eso no hace falta recrear el contenedor ahora.

- [ ] Respaldo del archivo antes de editarlo (el nombre de la copia es libre; anota el que uses):

  ```bash
  H=/home/agroya-despliegue
  cp -p $H/agroya-web.env $H/agroya-web.env.antes-v2.2.0
  ls -l $H/agroya-web.env       # dueño agroya-despliegue, permisos 600
  ```

- [ ] Dejar estas líneas (agregarlas o corregirlas):

  ```
  FIREBASE_PROJECT_ID=agroya-b37c8
  FIREBASE_CREDENTIALS=storage/app/firebase/agroya-firebase-credenciales.json
  LOG_STACK=daily
  LOG_DAILY_DAYS=14
  ```

  Fuentes: [`puesta-en-marcha.md` § 3](puesta-en-marcha.md#3-el-env-de-producción) (filas `FIREBASE_*`, `LOG_STACK` y `LOG_DAILY_DAYS`) y § 4, punto 4.

- [ ] Comprobar los nombres sin mostrar valores: `cut -d= -f1 $H/agroya-web.env | grep -v '^#' | sort`.

**En el servidor nuevo:** la copia de `~/agroya-web.env` ya trae estas líneas. Se comprueba con el mismo `cut` y se compara con el viejo.

### b. Credencial FCM del proyecto `agroya-b37c8`

Variante base64 + SHA-256 sin archivo temporal, de [`puesta-en-marcha.md` § 4](puesta-en-marcha.md#4-credencial-de-firebase-cuenta-de-servicio), punto 3. Escribe en el volumen `agroya-web_agroya-storage-prod` a través del contenedor `agroya-web` (el de `v2.1.0`, corriendo); el archivo sobrevive al despliegue de `v2.2.0`.

- [ ] En la máquina con el JSON descargado de Firebase:

  ```bash
  shasum -a 256 agroya-firebase-credenciales.json      # anota el hash
  base64 -i agroya-firebase-credenciales.json | fold -w 76   # copia todas las líneas
  ```

- [ ] En la consola del servidor:

  ```bash
  docker exec -i agroya-web sh -c 'umask 077 && mkdir -p storage/app/firebase && base64 -d > storage/app/firebase/agroya-firebase-credenciales.json' <<'FIN'
  <pega aquí las líneas de base64>
  FIN
  docker exec agroya-web sha256sum storage/app/firebase/agroya-firebase-credenciales.json   # igual al anotado
  docker exec agroya-web chown -R www-data:www-data storage/app/firebase
  docker exec agroya-web chmod 700 storage/app/firebase
  docker exec agroya-web chmod 600 storage/app/firebase/agroya-firebase-credenciales.json
  ```

**En el servidor nuevo:** viaja con el volumen si se copia (el procedimiento de copia del volumen sigue `<POR COMPLETAR>` en [`puesta-en-marcha.md` § 7](puesta-en-marcha.md#7-respaldos-y-restauración)). Si no se copia, se repite este paso con el mismo JSON. En los dos casos se corre la comprobación del paso d.

### c. Publicar el borrador `v2.2.0`

[`despliegue.md` § Aprobar un despliegue](despliegue.md#aprobar-un-despliegue-publicar-el-release). Solo después de los pasos a y b.

- [ ] En GitHub, **Releases** > borrador `v2.2.0` > **Edit**: revisar `trivy.txt` y que estén `imagen.txt`, `docker-compose.prod.yml`, `SHA256SUMS` y `SHA256SUMS.sigstore.json`. **Set as the latest release** marcado, **Set as a pre-release** sin marcar, **Publish release**. Desde la terminal:

  ```bash
  gh release edit v2.2.0 --repo Agrocom-SRL/agroya-web --draft=false --latest
  ```

- [ ] `agroya-desplegar.timer` lo despliega en el siguiente ciclo (consulta cada 5 minutos; [`despliegue.md`](despliegue.md) habla de 5 a 6 minutos). El respaldo previo (paso 12), la migración con la app detenida (paso 14) y el arranque con `/up` (paso 15) los hace `desplegar`.

**En el servidor nuevo:** no se publica nada. El primer despliegue se hace con el mismo tag que corre en el viejo: `sudo -u agroya-despliegue -H /opt/agroya/despliegue/desplegar --version vX.Y.Z` ([`despliegue.md` § Uso a mano](despliegue.md#uso-a-mano)).

### d. Verificar el despliegue

- [ ] Seguir el ciclo y confirmar el tag:

  ```bash
  journalctl -u agroya-desplegar -f                        # termina en «la app responde»
  cat ~agroya-despliegue/agroya-despliegues/actual-tag     # v2.2.0
  systemctl --failed                                       # vacío
  ```

  Si la unidad falla, la salida y su causa están en la tabla de [`despliegue.md` § Secuencia en el servidor](despliegue.md#secuencia-en-el-servidor); `8` es el respaldo previo, `9` la migración (la app queda detenida).

- [ ] Push activo con la credencial nueva ([`puesta-en-marcha.md` § 4](puesta-en-marcha.md#4-credencial-de-firebase-cuenta-de-servicio), «Comprobación»):

  ```bash
  docker exec -u www-data agroya-web php artisan tinker --execute='echo get_class(app(App\Dominios\Notificaciones\Contratos\EnviadorDePush::class)), PHP_EOL;'
  # App\Dominios\Notificaciones\Infraestructura\Fcm\EnviadorDePushFcm   -> push activo
  ```

- [ ] Procesos: `docker exec agroya-web supervisorctl status` con `php-fpm`, `nginx`, `reverb`, `queue-envivo` y `scheduler` en `RUNNING`.

**En el servidor nuevo:** se repite, junto con toda la [verificación final](puesta-en-marcha.md#8-verificación-final).

### e. Seeder del catálogo

`desplegar` solo corre `migrate` ([`despliegue.md`, trampa 6](despliegue.md#checklist-pre-release-y-trampas-conocidas)); entre `v2.1.0` y `v2.2.0` cambiaron 3 archivos de `database/seeders/Catalogo/` (`git diff --stat v2.1.0 v2.2.0 -- database/seeders/Catalogo`).

- [ ] Tras el paso d:

  ```bash
  docker exec agroya-web php artisan db:seed --class='Database\Seeders\Catalogo\CatalogoSeeder' --force
  ```

**En el servidor nuevo:** no se corre. En un traslado se restaura la base, que ya trae el catálogo sembrado ([`puesta-en-marcha.md` § 6](puesta-en-marcha.md#6-migraciones-seeders-caches-y-procesos)).

### f. Configuración en el panel y webhook de Meta

Con la cuenta de administrador, en `/panel/configuracion` (ADR 0016; ADR 0079):

- [ ] **Integraciones > WhatsApp Business**: número de la empresa (con `+591`), secreto de la app, token de verificación del webhook, Phone number ID y token de acceso (ADR 0071, «Datos en el panel»).
- [ ] **Correo**: proveedor, cuenta y contraseña de aplicación; enviar el correo de prueba ([`correo.md`](correo.md), «Configurar el correo (panel)» y «Correo de prueba»).
- [ ] **Mapas**: la clave de Google Maps del sector `mapas`.
- [ ] **Webhook en Meta for Developers**: WhatsApp > Configuración, URL `https://drones.agrocom.com.bo/api/webhooks/whatsapp` (ruta en `routes/api.php` líneas 99 y 102) y el mismo token de verificación del panel; en Campos del webhook, suscribirse a `messages` (ADR 0071). Meta exige HTTPS válido: depende del paso g.

**En el servidor nuevo:** los valores viajan en la base (`plt_configuraciones`), cifrados con `APP_KEY`; con la misma `APP_KEY` no se cargan de nuevo ([`puesta-en-marcha.md` § 3](puesta-en-marcha.md#3-el-env-de-producción)). El webhook no se toca si el dominio sigue siendo `drones.agrocom.com.bo`; tras cambiar el DNS o el proxy se comprueba que Meta lo siga verificando. Se envía otra vez el correo de prueba.

### g. Proxy con TLS: límite de subida

Requisitos de [`puesta-en-marcha.md` § 5](puesta-en-marcha.md#5-exposición-a-internet) y [`despliegue.md` § Uso a mano](despliegue.md#uso-a-mano), «Límite de subida»:

- [ ] Tope de cuerpo de **60 MB** o más (`client_max_body_size 60m` si es nginx), igual al de `docker/nginx.conf`.
- [ ] Timeouts de lectura y envío de **120 s** o más.
- [ ] `/app` y `/apps` con `Upgrade` y `Connection` propagados para el socket.

Proxy usado en el servidor actual: `<POR COMPLETAR: dónde termina el TLS de drones.agrocom.com.bo en el LXC 119>`. El Cloudflare Tunnel de pruebas de la oficina no es la vía de producción.

**En el servidor nuevo:** se repite completo en el proxy que se elija.
