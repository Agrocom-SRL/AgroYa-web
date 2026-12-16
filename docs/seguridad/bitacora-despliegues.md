# Bitácora de despliegues a producción

Registro de lo que se hizo a mano en cada despliegue real, en orden, con los comandos usados. Sirve de guía para montar el servidor nuevo ([`puesta-en-marcha.md` § Mudanza al servidor nuevo](puesta-en-marcha.md#mudanza-al-servidor-nuevo)): cada paso dice si se repite allí o si viaja con la copia del `.env`, el volcado de la base o el volumen de `storage`.

**Reglas de esta página:**

- Una entrada por despliegue, la más reciente arriba. No se reescriben entradas viejas: una corrección va como nota fechada.
- Cada comando sale de [`puesta-en-marcha.md`](puesta-en-marcha.md) o de [`despliegue.md`](despliegue.md), o se verificó en el servidor ([`despliegue.md`, trampa 8](despliegue.md#checklist-pre-release-y-trampas-conocidas)). Lo que no está decidido figura como `<POR COMPLETAR: …>`.
- Ningún secreto se escribe aquí: ni valores del `.env`, ni el JSON de la credencial, ni tokens del panel.

Columna **«¿En el servidor nuevo?»**: *se repite* (hay que hacerlo otra vez), *viaja* (llega con la copia de `~/agroya-web.env`, con la base restaurada o con el volumen `agroya-web_agroya-storage-prod`, y solo se comprueba) o *no aplica*.

## v1.0.0 — 2026-12-16, servidor nuevo

**Release.** Tag `v1.0.0`, primero tras el reinicio de la numeración (nota del 2026-12-15, abajo). <POR COMPLETAR: commit de `master`, hora de publicación del borrador y resultado de Trivy>

**Nombre del repositorio en la identidad de la firma.** El certificado de `SHA256SUMS.sigstore.json` de `v1.0.0` tiene la identidad `https://github.com/Agrocom-SRL/AgroYa-web/.github/workflows/release.yml@refs/tags/v1.0.0`, con el nombre actual del repositorio (`AgroYa-web`). `desplegar` traía por defecto `REPO=Agrocom-SRL/agroya-web`, y `cosign verify-blob --certificate-identity` compara el texto exacto, así que con ese valor el despliegue habría salido con `5` («la firma de SHA256SUMS … no es de …»). En el servidor nuevo se fijó `REPO=Agrocom-SRL/AgroYa-web` en `/etc/agroya/desplegar.conf`. El valor por defecto del script, el ejemplo de configuración y las identidades de [`despliegue.md`](despliegue.md) se corrigieron al nombre exacto; la imagen sigue derivándose en minúsculas (`ghcr.io/agrocom-srl/agroya-web`).

| Paso | Qué | ¿En el servidor nuevo? |
|---|---|---|
| a | `REPO=Agrocom-SRL/AgroYa-web` en `/etc/agroya/desplegar.conf` | **Hecho** en el servidor nuevo; deja de hacer falta con un `desplegar` que ya traiga el valor corregido, pero no estorba |
| b | <POR COMPLETAR: resto de los pasos del despliegue> | <POR COMPLETAR> |

## Nota del 2026-12-15 — dominio `agroya.com.bo`, servidor nuevo y reinicio en v1.0.0

No es un despliegue. Decisión del dueño ([ADR 0084](../decisiones/0084-dominio-oficial-agroya-com-bo-servidor-nuevo-y-reinicio-de-version.md)):

- El dominio oficial de producción pasa a ser `https://agroya.com.bo`. Sustituye a `drones.agrocom.com.bo`, que figura en la entrada v2.2.0 de abajo: con él no se pudo habilitar el código de autenticación por WhatsApp. La entrada v2.2.0 no se modifica.
- Producción se muda a otro contenedor de Proxmox, al que el equipo llega por WireGuard. La lista de lo que debe tener está en [`puesta-en-marcha.md` § Mudanza al servidor nuevo](puesta-en-marcha.md#mudanza-al-servidor-nuevo). Verificado hoy: el DNS de `agroya.com.bo` está en Cloudflare y su registro A apunta a Hostinger (`82.112.247.17`); está pendiente cambiarlo.
- Se borran los tags y releases `v1.6.0` a `v2.2.1` y la numeración se reinicia en `v1.0.0`. Los `v2.x` de esta página son los de entonces y no se renumeran. La próxima entrada será la de `v1.0.0` en el servidor nuevo. Orden y riesgos: [`despliegue.md` § Reinicio de la numeración](despliegue.md#reinicio-de-la-numeración-en-v100-2026-12-15).
- En las entradas de abajo, la columna «¿En el servidor nuevo?» se lee con el dominio nuevo: donde un paso use el host público, es `agroya.com.bo`.

## v2.2.0 — 2026-12-11, servidor actual (LXC 119 «Drones»)

**Release.** Tag `v2.2.0` sobre `master` `7eb40cb4c7`, creado por el dueño el 2026-12-11; `release.yml` en verde; borrador publicado el 2026-12-11 a las 16:02 UTC (paso c). Borrador con el informe de Trivy: 4 CRITICAL y 268 HIGH, todas sin versión con arreglo (0 arreglables). La versión que corría antes era `v2.1.0` ([`puesta-en-marcha.md`](puesta-en-marcha.md), «Verificado en el servidor el 2026-12-11»).

**Decisiones del dueño para este despliegue:**

- Las migraciones destructivas de v2.2.0 ([`despliegue.md`, trampa 5](despliegue.md#checklist-pre-release-y-trampas-conocidas)) se aprobaron el 2026-12-10, con su pérdida de datos.
- **Sin respaldo manual adicional**, a diferencia de lo que pide la trampa 5: se usa el respaldo previo verificado que hace `desplegar` (paso 12 de la [secuencia](despliegue.md#secuencia-en-el-servidor)), que exige el volcado no vacío y terminado en `-- Dump completed` y aborta con salida `8` si falla, sin tocar la app.
- `drones.agrocom.com.bo` es el dominio de producción; el Cloudflare Tunnel que se usó fue solo para pruebas internas de la oficina ([`puesta-en-marcha.md` § 5](puesta-en-marcha.md#5-exposición-a-internet)).

Comandos en la consola del servidor, como `root`, salvo que se indique otra cosa.

| Paso | Qué | ¿En el servidor nuevo? |
|---|---|---|
| a | **Hecho.** Variables nuevas en `~/agroya-web.env`, antes de publicar | **Viaja** con la copia de `~/agroya-web.env` (misma `APP_KEY`, [`puesta-en-marcha.md` § 3](puesta-en-marcha.md#3-el-env-de-producción)); se comprueba que estén |
| b | **Hecho.** Credencial FCM de `agroya-b37c8` en el volumen, por consola en pedazos; clave rotada por exposición | **Viaja** si se copia el volumen de `storage`; si no, **se repite** ([`puesta-en-marcha.md` § 4.1](puesta-en-marcha.md#41-copiarla-por-la-consola-de-proxmox-xtermjs-en-pedazos--vía-recomendada)); la rotación no |
| c | **Hecho.** Publicar el borrador `v2.2.0` (16:02 UTC) | **No aplica**: el nuevo arranca con `--version` del tag que corra en ese momento |
| d | Verificar el despliegue | **Se repite** completo ([`puesta-en-marcha.md` § 8](puesta-en-marcha.md#8-verificación-final)) |
| e | `CatalogoSeeder` a mano | **No aplica**: en un traslado no se siembra, se restaura la base |
| f | Configuración en el panel (WhatsApp, correo, Maps) y webhook de Meta | **Viaja** con la base (`plt_configuraciones`, cifrada con `APP_KEY`); el webhook de Meta no cambia si el dominio sigue siendo el mismo; se comprueba |
| g | Proxy con TLS: subida de 60 MB o más | **Se repite**: el proxy del servidor nuevo se configura de cero |

### a. Variables nuevas en `~/agroya-web.env`

**Hecho el 2026-12-11.**

Se editan en `/home/agroya-despliegue/agroya-web.env` y **no** en el `.env` de la versión vigente: `desplegar` copia ese archivo a `versiones/v2.2.0/.env` al desplegar ([`despliegue.md`, trampa 4](despliegue.md#checklist-pre-release-y-trampas-conocidas)). Por eso no hizo falta recrear el contenedor.

- [x] Comprobado antes de editar: `agroya-web.env` existía, dueño `agroya-despliegue`, permisos `600`, e igual a `trabajo/.env` de `v2.1.0` (comandos de [`puesta-en-marcha.md` § 3](puesta-en-marcha.md#3-el-env-de-producción), «Paso manual, una vez»). Con eso se cerró ese `<POR COMPLETAR>`.

- [x] Respaldo del archivo y función para fijar variables sin abrir el editor ni mostrar valores (agrega la línea si falta, la reemplaza si existe):

  ```bash
  E=/home/agroya-despliegue/agroya-web.env
  cp -p $E $E.antes-v2.2.0
  fijar() { if grep -q "^$1=" "$E"; then sed -i "s|^$1=.*|$1=$2|" "$E"; else printf '%s=%s\n' "$1" "$2" >> "$E"; fi; }
  fijar FIREBASE_PROJECT_ID agroya-b37c8
  fijar FIREBASE_CREDENTIALS storage/app/firebase/agroya-firebase-credenciales.json
  fijar LOG_STACK daily
  fijar LOG_DAILY_DAYS 14
  ls -l $E                      # sigue con dueño agroya-despliegue y permisos 600 (sed -i los conserva)
  ```

  Fuentes de los valores: [`puesta-en-marcha.md` § 3](puesta-en-marcha.md#3-el-env-de-producción) (filas `FIREBASE_*`, `LOG_STACK` y `LOG_DAILY_DAYS`) y [§ 4.4](puesta-en-marcha.md#44-variables).

- [x] Verificación **sin mostrar valores** (solo número de línea y nombre):

  ```bash
  grep -nE '^(FIREBASE_[A-Z_]+|LOG_STACK|LOG_DAILY_DAYS|APP_URL)=' $E | cut -d= -f1
  ```

  Tienen que aparecer `FIREBASE_PROJECT_ID`, `FIREBASE_CREDENTIALS`, `LOG_STACK`, `LOG_DAILY_DAYS` y `APP_URL`, una vez cada una. **Trampa:** un patrón como `^(FIREBASE_|LOG_STACK)=` no encuentra nada, porque exige el `=` justo después de `FIREBASE_`; hace falta `FIREBASE_[A-Z_]+`.

**¿Se repite en el servidor nuevo?** No: **viaja** con la copia de `~/agroya-web.env`. Se comprueba con el mismo `grep … | cut` y con `cut -d= -f1 $E | grep -v '^#' | sort` comparado contra el viejo. Si alguna faltara, se usa la misma función `fijar`.

### b. Credencial FCM del proyecto `agroya-b37c8`

**Hecho el 2026-12-11, con incidente.**

**Lo planificado falló.** Se intentó la variante «de una vez» (pegar todo el base64 en un heredoc). La consola del servidor es solo la de Proxmox (xterm.js/noVNC/SPICE, **sin SSH**): xterm.js cortó el pegado largo (unos 2,7 KB), salió `base64: invalid input` y el hash no coincidía. Además, copiar el comando siguiente desde la guía reemplazaba el portapapeles. Esa vía quedó como no recomendada ([`puesta-en-marcha.md` § 4.3](puesta-en-marcha.md#43-pegar-todo-el-base64-de-una-vez--no-recomendada-con-xtermjs)).

**Incidente: clave expuesta y rotada.** Al pedir ayuda se pegó la salida del servidor (con contenido de la credencial) en un chat. Se rotó la clave el mismo día ([`puesta-en-marcha.md` § 4.6](puesta-en-marcha.md#46-rotar-la-clave-si-se-expuso)):

- [x] Clave nueva: consola de Firebase > Configuración del proyecto > Cuentas de servicio > Generar nueva clave privada.
- [x] Clave vieja borrada: Google Cloud > IAM y administración > Cuentas de servicio > `firebase-adminsdk-fbsvc` > Claves.
- **Regla desde entonces:** nunca se pega base64 ni JSON de la credencial en chats ni tickets; solo hashes, conteos de líneas y resultados.

**Lo que funcionó**, con la clave nueva: [`puesta-en-marcha.md` § 4.1](puesta-en-marcha.md#41-copiarla-por-la-consola-de-proxmox-xtermjs-en-pedazos--vía-recomendada), pasos 1 a 7, resumidos:

- [x] Mac: `shasum -a 256 "$F"`; `D=$(mktemp -d); base64 -i "$F" | fold -w 76 | split -l 10 - "$D/p"` → pedazos `paa pab pac pad pae`.
- [x] Servidor, pegado **antes** de copiar pedazos: `umask 077; T=/root/fcm-tmp; mkdir -p $T; cat > $T/fcm.b64`.
- [x] Cada pedazo con `pbcopy < "$D/paa"` (…`pae`), pegado en xterm.js + Enter; al final Enter y `Ctrl+D`.
- [x] Verificación: `wc -l` dio **42** líneas, `sha256sum` **igual** al de la Mac y `jq -e` devolvió `true`.
- [x] Instalación con la línea única del paso 6 (`docker cp` + `chown` + `chmod` + `sha256sum` + `ls -l` + `shred`): mismo hash, `-rw------- www-data www-data` y `LISTO`. La carpeta `storage/app/firebase` ya existía en el volumen.
- [x] Mac: `rm -rf "$D"; pbcopy < /dev/null`; JSON al gestor de contraseñas y borrado de Downloads.

**¿Se repite en el servidor nuevo?** **Viaja** si se copia el volumen de `storage` (el procedimiento de copia sigue `<POR COMPLETAR>` en [`puesta-en-marcha.md` § 7](puesta-en-marcha.md#7-respaldos-y-restauración)); se comprueba con [§ 4.5](puesta-en-marcha.md#45-comprobación). Si no se copia, **se repite** § 4.1 completo con el JSON del gestor de contraseñas, **incluido** el `install -d` del paso 6 (en un volumen nuevo la carpeta no existe). Si hubiera SSH al host Proxmox, § 4.2. La rotación **no** se repite.

### c. Publicar el borrador `v2.2.0`

**Hecho el 2026-12-11.**

[`despliegue.md` § Aprobar un despliegue](despliegue.md#aprobar-un-despliegue-publicar-el-release). Después de los pasos a y b.

- [x] Tag `v2.2.0` creado por el dueño el 2026-12-11; `release.yml` en verde.
- [x] Borrador revisado (`trivy.txt`, `imagen.txt`, `docker-compose.prod.yml`, `SHA256SUMS`, `SHA256SUMS.sigstore.json`) y **publicado el 2026-12-11 a las 16:02 UTC**, como *latest* y sin *pre-release*. Equivale a:

  ```bash
  gh release edit v2.2.0 --repo Agrocom-SRL/agroya-web --draft=false --latest
  ```

- [x] **Sin respaldo manual adicional**, por decisión del dueño: solo el respaldo previo que hace `desplegar` (paso 12 de la [secuencia](despliegue.md#secuencia-en-el-servidor)).
- `agroya-desplegar.timer` lo despliega en el siguiente ciclo (cada 5 minutos). El respaldo previo, la migración con la app detenida y el arranque con `/up` los hace `desplegar`.

**¿Se repite en el servidor nuevo?** No: no se crea tag ni se publica nada. El primer despliegue se hace con el mismo tag que corre en el viejo: `sudo -u agroya-despliegue -H /opt/agroya/despliegue/desplegar --version vX.Y.Z` ([`despliegue.md` § Uso a mano](despliegue.md#uso-a-mano)).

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
- [ ] **WhatsApp**: identificador del número, token de acceso, nombre e idioma de la plantilla de autenticación en Configuración > Integraciones (ADR 0082). El webhook de Meta ya no se usa: la verificación inversa del ADR 0071 se retiró.

**En el servidor nuevo:** los valores viajan en la base (`plt_configuraciones`), cifrados con `APP_KEY`; con la misma `APP_KEY` no se cargan de nuevo ([`puesta-en-marcha.md` § 3](puesta-en-marcha.md#3-el-env-de-producción)). Se envía otra vez el correo de prueba.

### g. Proxy con TLS: límite de subida

Requisitos de [`puesta-en-marcha.md` § 5](puesta-en-marcha.md#5-exposición-a-internet) y [`despliegue.md` § Uso a mano](despliegue.md#uso-a-mano), «Límite de subida»:

- [ ] Tope de cuerpo de **60 MB** o más (`client_max_body_size 60m` si es nginx), igual al de `docker/nginx.conf`.
- [ ] Timeouts de lectura y envío de **120 s** o más.
- [ ] `/app` y `/apps` con `Upgrade` y `Connection` propagados para el socket.

Proxy usado en el servidor actual: `<POR COMPLETAR: dónde termina el TLS de drones.agrocom.com.bo en el LXC 119>`. El Cloudflare Tunnel de pruebas de la oficina no es la vía de producción.

**En el servidor nuevo:** se repite completo en el proxy que se elija.
