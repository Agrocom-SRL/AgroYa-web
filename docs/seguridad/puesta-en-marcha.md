# Puesta en marcha del servidor de producción (runbook)

Esta página es el orden de ejecución para levantar producción desde cero, también al cambiar de hosting. No repite lo que ya explican [`despliegue.md`](despliegue.md) y [`respaldos.md`](respaldos.md): enlaza a la sección de cada paso y agrega lo que no está escrito en otro lado (el `.env` completo, la credencial de Firebase, la exposición a internet y el traslado de datos). Lo que se hizo en cada despliegue real, paso por paso, está en [`bitacora-despliegues.md`](bitacora-despliegues.md).

**Regla de esta página:** cada dato sale del repositorio y dice de dónde. Lo que el repositorio no decide figura como `<POR COMPLETAR: …>` y en la lista del final. No completes un `<POR COMPLETAR>` con un valor supuesto: pregúntalo al dueño y, si es una decisión, deja constancia en un ADR o en esta página por PR.

Hay dos niveles de máquina y no hay que confundirlos:

| Dónde | Qué es | Usuario | Rutas |
|---|---|---|---|
| **Servidor** (hoy el contenedor LXC 119 «Drones» del Proxmox `server1`, ADR 0017 §Contexto) | Corre Docker, los timers de systemd y los scripts de `deploy/servidor/` | `agroya-despliegue` (sin shell ni contraseña, grupo `docker`) | `/home/agroya-despliegue/agroya-web.env`, `~/agroya-despliegues/`, `~/agroya-backups/`, `/opt/agroya/`, `/etc/agroya/`, `/var/backups/agrocom/` |
| **Contenedor Docker `app`** (nombre `agroya-web`, proyecto compose `agroya-web`) | La imagen firmada: Nginx + PHP-FPM + Reverb + worker + planificador bajo `supervisord` | `www-data` (PHP-FPM y los programas de `supervisord`); `docker exec` entra como `root` | Código en `/var/www/html` (dentro de la imagen); `/var/www/html/storage` es el volumen `agroya-web_agroya-storage-prod` |

Fuentes de la tabla: `docker-compose.prod.yml` (líneas 34 a 47 y 88 a 90), `Dockerfile.prod` (69, 88 a 93), `docker/supervisord.conf` (31 a 66), [`despliegue.md`](despliegue.md) («Instalación en el contenedor 119» y «Secuencia en el servidor») y [`respaldos.md`](respaldos.md) («Cómo funciona»).

**Verificado en el servidor el 2026-12-11** (consola del LXC, hostname `Drones`, como `root`):

- La versión en uso se despliega desde `/home/agroya-despliegue/agroya-despliegues/trabajo`, enlace a `versiones/<tag>`.
- Existen `/home/agroya-despliegue/agroya-despliegues/versiones/v2.0.0/`, `v2.0.1/` y `v2.1.0/`, cada una con su `docker-compose.prod.yml`.
- El `.env` vigente está en `/home/agroya-despliegue/agroya-despliegues/versiones/v2.1.0/.env`, y solo en esa versión (es lo esperado: `desplegar` borra el `.env` de la versión que deja de usarse, líneas 392 a 397).
- Un solo contenedor corriendo, `agroya-web`, en estado `healthy`. Único montaje: el volumen `agroya-web_agroya-storage-prod` (en el servidor, `/var/lib/docker/volumes/agroya-web_agroya-storage-prod/_data`) sobre `/var/www/html/storage`.
- Proyecto de Firebase de producción: `agroya-b37c8` (coincide con el ADR 0059, «Contexto»).

## 0. Antes de empezar: qué cambió respecto del ADR 0017

El ADR 0017 describía un runner self-hosted de GitHub dentro del contenedor. **Ese punto está sustituido por el ADR 0056 (riesgo SEC-5):** no hay runner propio ni ningún workflow con acceso al servidor. El servidor **consulta** cada 5 minutos el último release publicado, verifica las firmas con cosign y despliega por digest. Si el servidor viejo todavía tiene el runner, se retira como dice [`despliegue.md` § 1. Retirar el runner de GitHub](despliegue.md#1-retirar-el-runner-de-github); en un hosting nuevo no se instala.

## 1. Requisitos del servidor

1. **Un contenedor o máquina dedicado al proyecto**, sin alcance sobre el host ni sobre otros servicios (ADR 0017 §1). En el hosting actual es el LXC 119; el servidor nuevo es equivalente, otro contenedor de Proxmox (dato del dueño, 2026-12-15): `<POR COMPLETAR: Proxmox que lo aloja, número y nombre del contenedor>`.
2. **Sistema operativo** con `apt` y systemd (los pasos de `despliegue.md` usan `apt-get`, `useradd`, `systemctl`). Distribución y versión: `<POR COMPLETAR: distribución y versión del sistema operativo>`. Arquitectura **amd64**: el cosign fijado es `cosign-linux-amd64` ([`despliegue.md` § 2](despliegue.md#2-paquetes-y-cosign)).
3. **Docker Engine con el plugin de Compose** (instalación oficial; ADR 0017 §2 lo deja como paso manual del dueño). Si es un LXC de Proxmox, Docker dentro del LXC necesita las opciones de anidamiento del contenedor: `<POR COMPLETAR: opciones del LXC (nesting, keyctl, privilegiado o no) que usa el 119>`; el repositorio no las registra.
4. **Paquetes**: `curl jq ca-certificates util-linux` y cosign v3.1.6 con su SHA-256 ([`despliegue.md` § 2](despliegue.md#2-paquetes-y-cosign)); `age` y `rclone` para el respaldo ([`respaldos.md` § Instalación](respaldos.md#instalación-una-vez-en-el-contenedor-119)).
5. **Usuario dedicado** `agroya-despliegue`, de sistema, sin shell, en el grupo `docker` ([`despliegue.md` § 3](despliegue.md#3-usuario-dedicado-env-y-carpetas)). Su casa, `/home/agroya-despliegue`, es el «directorio de trabajo» del proyecto: no hay checkout del repositorio en el servidor (el `docker-compose.prod.yml` viaja en el release firmado).
6. **Red saliente** a `api.github.com`, `github.com` (descarga de los archivos del release) y `ghcr.io` (imagen), y a Google para FCM (`oauth2.googleapis.com`, `fcm.googleapis.com`, ADR 0059 §1). **Red privada** hacia la MariaDB 10.11 (puerto 3306), que no está en el compose (ADR 0055). **Red entrante**: solo el puerto 80 del contenedor `app` hacia el proxy con TLS (paso 5).
7. **La base**: MariaDB 10.11 en otro contenedor, base y usuario `agroya`, usuario creado solo para la IP del servidor ([`despliegue.md` § Base de datos](despliegue.md#base-de-datos)). IP del servidor de base: `<POR COMPLETAR: IP privada de la MariaDB>`. IP del servidor de la app (va en el `GRANT`): `<POR COMPLETAR: IP privada del servidor de la app>`. Si el hosting nuevo no trae MariaDB compartida: `<POR COMPLETAR: dónde corre la base en el hosting nuevo>`.

## 2. Cómo llega el código y la imagen (CD completo)

1. **Release de código.** Los cambios entran a `develop` por PR y se fusionan solos con CI verde. Cuando un conjunto está listo, el dueño abre el PR de `develop` a `master` y lo fusiona: es el único PR que recibe `master` y la suite completa corre en él (`CONTRIBUTING.md` líneas 7, 8, 34 y 49).
2. **Tag.** El dueño pushea un tag `vX.Y.Z` sobre un commit de `master`, sin sufijo de prerelease (`.github/workflows/release.yml`, línea 20: `tags: ['v[0-9]+.[0-9]+.[0-9]+']`; ADR 0017 §4). Las reglas de tags y releases inmutables están en [`rulesets.md`](rulesets.md).
3. **`release.yml`**, en runners de GitHub (`ubuntu-24.04`), dos jobs (cabecera del workflow, líneas 3 a 17):
   - `imagen`: comprueba que el tag está en `master`, construye la imagen con `Dockerfile.prod` una sola vez, la publica en `ghcr.io/agrocom-srl/agroya-web`, la escanea con **Trivy**, genera el SBOM SPDX con **Syft** y firma el digest con **cosign keyless** (OIDC del workflow, sin clave guardada). Si Trivy bloquea, la imagen queda sin firma y no hay release.
   - `publicar`: crea el GitHub Release **en borrador** con `imagen.txt` (el digest), el SBOM, el informe de Trivy, `docker-compose.prod.yml`, los archivos de `deploy/servidor/`, `SHA256SUMS` y su firma `SHA256SUMS.sigstore.json`.
3. El dueño **publica** el borrador ([`despliegue.md` § Aprobar un despliegue](despliegue.md#aprobar-un-despliegue-publicar-el-release)).
4. **En el servidor no hay runner.** `agroya-desplegar.timer` corre `/opt/agroya/despliegue/desplegar` como `agroya-despliegue`: verifica firmas, copia los archivos a `~/agroya-despliegues/versiones/<tag>/` junto con el `.env`, respalda la base, migra y levanta `app` ([`despliegue.md` § Secuencia en el servidor](despliegue.md#secuencia-en-el-servidor)). `~/agroya-despliegues/trabajo` apunta a la versión en uso y `~/agroya-despliegues/actual` guarda el digest que corre.
5. Dentro del contenedor `app` el código está en `/var/www/html` (no montado: viene en la imagen) y solo `storage/` es persistente (`docker-compose.prod.yml`, líneas 44 a 47).

Instalación de los scripts y unidades, una vez: [`despliegue.md` §§ 4 a 7](despliegue.md#4-primer-release). El repositorio y el paquete de GHCR son públicos; un token solo hace falta si dejaran de serlo ([`despliegue.md` § Token opcional](despliegue.md#token-opcional)).

## 3. El `.env` de producción

**Dónde vive.** `/home/agroya-despliegue/agroya-web.env`, dueño `agroya-despliegue`, permisos `600` (`deploy/servidor/desplegar`, línea 46; [`despliegue.md` § 3](despliegue.md#3-usuario-dedicado-env-y-carpetas)). Lo crea a mano quien instala el servidor; nunca va a git ni a GitHub. En cada despliegue el script lo copia como `.env` de la versión (`desplegar`, líneas 315 y 316) y compose lo entrega al contenedor como variables de entorno (`env_file`, `docker-compose.prod.yml` línea 42-43). **Dentro del contenedor no hay archivo `.env`** (`.dockerignore` lo excluye): Laravel lee el entorno del proceso.

**Cómo pasa el `.env` de una versión a la siguiente.** No lo traslada `release.yml`: ningún workflow toca el servidor ni conoce el `.env`. Lo hace `desplegar` en cada versión nueva: copia **`~/agroya-web.env`** (no el `.env` de la versión anterior) a `versiones/<tag>/.env` (líneas 315 y 316) y, cuando la versión nueva queda en uso, borra el `.env` de la anterior (líneas 392 a 397). Por eso:

- **La fuente es `~/agroya-web.env`.** Una variable que solo se cambió en `trabajo/.env` (o en `versiones/v2.1.0/.env`) se pierde en el próximo despliegue.
- Si `~/agroya-web.env` no existe, el próximo despliegue falla con salida `3` y no toca nada (líneas 278 y 279).
- **Toda variable nueva de un release se agrega en `~/agroya-web.env` antes de publicar el Release** ([`despliegue.md` § Checklist pre-release y trampas conocidas](despliegue.md#checklist-pre-release-y-trampas-conocidas), trampa 4).
- **Paso manual, una vez, en el servidor actual:** comprobar que `~/agroya-web.env` existe y es igual al `.env` vigente; si no existe, crearlo a partir de él:

  ```bash
  H=/home/agroya-despliegue
  ls -l $H/agroya-web.env
  diff $H/agroya-web.env $H/agroya-despliegues/trabajo/.env && echo iguales
  # si no existe o difiere y el vigente es el correcto:
  install -m 600 -o agroya-despliegue -g agroya-despliegue $H/agroya-despliegues/trabajo/.env $H/agroya-web.env
  ```

  **Confirmado el 2026-12-11** en el servidor actual: `agroya-web.env` existía (dueño `agroya-despliegue`, permisos `600`) y era igual a `trabajo/.env` de `v2.1.0` ([bitácora v2.2.0, paso a](bitacora-despliegues.md#a-variables-nuevas-en-agroya-webenv)). En el servidor nuevo se crea con la copia de este archivo.

**Cambiar una variable.** Editar `~/agroya-web.env` no toca la versión que corre. Se edita también `~/agroya-despliegues/trabajo/.env` (o se copia encima) y se recrea el contenedor con `$C up -d app`, con `$C` como en [`despliegue.md` § Uso a mano](despliegue.md#uso-a-mano). Un `restart` no relee el `env_file`.

**Plantillas.** [`produccion-variables.ejemplo`](produccion-variables.ejemplo) (base, Reverb y logs) y `.env.example` (todo lo demás).

| Variable | Valor en producción | Obligatoria | Fuente |
|---|---|---|---|
| `DB_CONNECTION` | `mariadb` | Sí, el despliegue falla sin ella (salida `3`) | `desplegar` 280-283 |
| `DB_HOST` | `<POR COMPLETAR: IP privada de la MariaDB>` | Sí (salida `3`) | `produccion-variables.ejemplo` 8 |
| `DB_PORT` | `3306` | Sí (salida `3`) | `produccion-variables.ejemplo` 9 |
| `DB_DATABASE`, `DB_USERNAME` | `agroya`, `agroya` | Sí (salida `3`) | `produccion-variables.ejemplo` 10-11 |
| `DB_PASSWORD` | `openssl rand -hex 24`, generada en el servidor | Sí (salida `3`) | `produccion-variables.ejemplo` 12 |
| `MYSQL_ATTR_SSL_CA` | vacío, salvo que la base exija TLS | No | `produccion-variables.ejemplo` 14 |
| `APP_KEY` | `base64:` de 32 bytes, generada una vez (`php artisan key:generate --show` en un `run --rm` de la imagen) | Sí: sin ella Laravel no cifra sesiones ni lee `plt_configuraciones` (ADR 0016 §4) | `config/app.php` 113 |
| `APP_ENV` | `production` (`AdminPlataformaSeeder` no corre fuera de `local`/`staging`) | Sí | `database/seeders/DatabaseSeeder.php` 28; [`despliegue.md`](despliegue.md) § 7 |
| `APP_DEBUG` | `false` | Sí | [`entornos.md`](../gestion/entornos.md) línea 23 |
| `APP_URL` | `https://app.agroya.com.bo` (dominio oficial de producción, decisión del dueño del 2026-12-15, ADR 0084; paso 5) | Sí | `.env.example` 10 |
| `APP_VERSION` | el tag desplegado, opcional (pie del panel) | No | `.env.example` 5-6 |
| `LOG_STACK`, `LOG_DAILY_DAYS` | `daily`, `14` | Sí (lo promete la política de privacidad) | `produccion-variables.ejemplo` 30-31 |
| `LOG_LEVEL` | `<POR COMPLETAR: nivel de log en producción>` (`.env.example` trae `debug`, que es de desarrollo) | No | `.env.example` |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | `database`, `database`, `database` | Sí, el worker `queue-envivo` lee la tabla `jobs` | `.env.example`; [`despliegue.md` § Tiempo real](despliegue.md#tiempo-real-reverb) |
| `BROADCAST_CONNECTION` | `reverb` (`null` lo apaga) | Si es `reverb`, el despliegue exige las tres siguientes | `desplegar` 285-288 |
| `REVERB_APP_ID` | `agroya` | Con Reverb | `produccion-variables.ejemplo` 18 |
| `REVERB_APP_KEY` | `<POR COMPLETAR: clave pública de Reverb>`; la misma que configuran las apps | Con Reverb | `produccion-variables.ejemplo` 19 |
| `REVERB_APP_SECRET` | `openssl rand -hex 24` | Con Reverb | `produccion-variables.ejemplo` 20 |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | `127.0.0.1`, `8080`, `http` (PHP publica dentro del contenedor) | Con Reverb | `.env.example`; `docker/supervisord.conf` 32 |
| `REVERB_SERVER_HOST`, `REVERB_SERVER_PORT` | `0.0.0.0`, `8080` (el programa de `supervisord` fuerza `--host=127.0.0.1 --port=8080`) | Con Reverb | `produccion-variables.ejemplo` 24-25; `docker/supervisord.conf` 32 |
| `REVERB_ALLOWED_ORIGINS` | el host público de la API, sin esquema: `app.agroya.com.bo` (paso 5) | Con Reverb; vacío rechaza todo | `produccion-variables.ejemplo` 26 |
| `REVERB_MAX_CONNECTIONS` | `500` | No | `produccion-variables.ejemplo` 27 |
| `CORS_ALLOWED_ORIGINS` | `https://app.agroya.com.bo`, con esquema (ADR 0085); vacía toma el origen de `APP_URL`. Nunca `*` | No: vacía ya restringe al origen de `APP_URL` | `config/cors.php`; `produccion-variables.ejemplo`, al final |
| `FIREBASE_CREDENTIALS` | `storage/app/firebase/agroya-firebase-credenciales.json` (paso 4) o el JSON en una línea | Para que haya push; vacía o sin archivo, el push queda apagado y la API sigue | `.env.example` 140-141; ADR 0059 §2 |
| `FIREBASE_PROJECT_ID` | `agroya-b37c8`, explícito (vacío toma el `project_id` de la credencial; se fija para que no dependa del archivo, [`bitacora-despliegues.md`](bitacora-despliegues.md) v2.2.0) | No | `.env.example` 143; ADR 0059 §Contexto |
| `MAIL_*` | respaldo: el servidor de correo se configura en el panel (`plt_configuraciones`, grupo `correo`) | No | [`correo.md`](correo.md) |
| `LEGAL_TERMINOS_URL`, `LEGAL_PRIVACIDAD_URL`, `LEGAL_SITIO`, `LEGAL_CONTACTO_*` | `<POR COMPLETAR: URL de términos, de privacidad y datos de contacto>`; `LEGAL_SITIO` vale `https://agroya.com.bo` por defecto (ADR 0084) | Antes de publicar en las tiendas | `config/legal.php` 46-47, 89, 111-113; `politicas/tiendas-y-privacidad.md` «Antes de publicar en las tiendas» |
| Acceso de las apps (ADR 0089) | El código de acceso llega **solo por correo**; Firebase no interviene en el acceso. Firebase sigue solo para el push (FCM, `FIREBASE_CREDENTIALS` y `FIREBASE_PROJECT_ID`), que funciona en el plan gratuito. Lo que sí es obligatorio es el servidor de correo (SMTP, panel > Configuración > Correo): sin él nadie se registra ni entra | Sí (SMTP) | [`correo.md`](correo.md), ADR 0089 |
| `VERIFICACION_CELULAR_ACTIVO` | `true`: interruptor del registro y la entrada con código por correo; en `false` esas rutas responden `503 canal_no_disponible` | Sí | `.env.example`, `config/verificacion.php` |
| `APPS_CLIENTE_ANDROID_MINIMA`, `APPS_CLIENTE_IOS_MINIMA`, `APPS_OPERADOR_ANDROID_MINIMA`, `APPS_OPERADOR_IOS_MINIMA`, `APPS_BLOQUEAR_SIN_CABECERAS` | vacías (valen `1.0.0`) y `false`; se cambian según [`despliegue.md` § Retirar versiones viejas de las apps](despliegue.md#retirar-versiones-viejas-de-las-apps) | No | `config/apps.php`; ADR 0106 |
| `VERIFICACION_TELEFONO_OBLIGATORIA` | `false` | No | `.env.example` |
| `R2_*`, `SENTRY_LARAVEL_DSN` | `<POR COMPLETAR: si producción usa R2 y Sentry>` | No (`FILESYSTEM_DISK=local` por defecto) | `.env.example` |

`APP_KEY` es tan crítica como la clave de la base: cifra cada `valor` de `plt_configuraciones` ([`correo.md`](correo.md), «Todo `valor` de `plt_configuraciones` va cifrado en reposo con `APP_KEY`»). **Al cambiar de hosting se lleva la misma `APP_KEY`**; con otra, las claves guardadas desde el panel (correo, mapas) no se pueden leer y hay que cargarlas de nuevo. Guarda una copia de `~/agroya-web.env` fuera del servidor: `<POR COMPLETAR: dónde guarda el dueño la copia del .env (gestor de contraseñas u otro)>`.

**Lista completa de variables, sin valores** (los nombres de `.env.example` más `LEGAL_TERMINOS_URL`, `LEGAL_PRIVACIDAD_URL` y `LEGAL_SITIO` de `config/legal.php`). Sirve para comparar el `.env` del servidor viejo con el nuevo; las que no estén toman el valor por defecto de `config/`.

```
# Aplicación
APP_NAME APP_VERSION APP_ENV APP_KEY APP_DEBUG APP_URL CORS_ALLOWED_ORIGINS APP_LOCALE APP_FALLBACK_LOCALE APP_FAKER_LOCALE
APP_MAINTENANCE_DRIVER BCRYPT_ROUNDS
# Logs
LOG_CHANNEL LOG_STACK LOG_DAILY_DAYS LOG_DEPRECATIONS_CHANNEL LOG_LEVEL
# Base de datos
DB_CONNECTION DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD MYSQL_ATTR_SSL_CA DB_TABLE_PREFIX
# Sesión y tokens
SESSION_DRIVER SESSION_LIFETIME SESSION_ENCRYPT SESSION_PATH SESSION_DOMAIN SANCTUM_TOKEN_PREFIX SANCTUM_EXPIRATION
# Socket en vivo (Reverb), cola y caché
BROADCAST_CONNECTION REVERB_APP_ID REVERB_APP_KEY REVERB_APP_SECRET REVERB_HOST REVERB_PORT REVERB_SCHEME
REVERB_SERVER_HOST REVERB_SERVER_PORT REVERB_ALLOWED_ORIGINS REVERB_MAX_CONNECTIONS QUEUE_CONNECTION CACHE_STORE
# Archivos
FILESYSTEM_DISK R2_ACCESS_KEY_ID R2_SECRET_ACCESS_KEY R2_BUCKET R2_ENDPOINT R2_URL
# Correo (respaldo del que se configura en el panel)
MAIL_MAILER MAIL_SCHEME MAIL_HOST MAIL_PORT MAIL_USERNAME MAIL_PASSWORD MAIL_FROM_ADDRESS MAIL_FROM_NAME
# Legal
LEGAL_CONTACTO_CORREO LEGAL_CONTACTO_TELEFONO LEGAL_CONTACTO_WHATSAPP LEGAL_TERMINOS_URL LEGAL_PRIVACIDAD_URL LEGAL_SITIO
# Push (FCM)
FIREBASE_CREDENTIALS FIREBASE_PROJECT_ID
# Código de verificación, solo por correo (ADR 0089)
VERIFICACION_SMS_ADAPTADOR
VERIFICACION_TELEFONO_OBLIGATORIA
# Versiones de las apps (ADR 0106)
APPS_CLIENTE_ANDROID_MINIMA APPS_CLIENTE_IOS_MINIMA APPS_OPERADOR_ANDROID_MINIMA APPS_OPERADOR_IOS_MINIMA
APPS_BLOQUEAR_SIN_CABECERAS
# Otras
L5_SWAGGER_GENERATE_ALWAYS OPERACIONES_TOLERANCIA_SOLAPE_HECTAREAS SENTRY_LARAVEL_DSN VITE_APP_NAME
```

Para compararlas sin mostrar valores: `cut -d= -f1 ~/agroya-web.env | grep -v '^#' | sort`.

## 4. Credencial de Firebase (cuenta de servicio)

**Dónde tiene que quedar.** `FIREBASE_CREDENTIALS` admite una ruta absoluta o relativa a `base_path()` (`app/Dominios/Notificaciones/Infraestructura/Fcm/CredencialFcm.php`, líneas 53 a 58), y `base_path()` en el contenedor es `/var/www/html` (`Dockerfile.prod` 69). Con el valor documentado, el archivo es:

```
/var/www/html/storage/app/firebase/agroya-firebase-credenciales.json
```

`/var/www/html/storage` es el volumen nombrado `agroya-web_agroya-storage-prod` (`docker-compose.prod.yml` 47), así que el archivo **sobrevive a los despliegues** sin tocar la imagen ni el compose. No va en el servidor fuera del volumen: el contenedor no lo vería, porque `storage/` es lo único montado.

**Cambiar de proyecto Firebase.** Se reemplaza este archivo en el volumen (mismos permisos) y se cambia `FIREBASE_PROJECT_ID` en `~/agroya-web.env` (paso 3), no en el `.env` de la versión ([`despliegue.md`, trampa 7](despliegue.md#checklist-pre-release-y-trampas-conocidas)).

**Permisos.** `600` (ADR 0059, «Lo que se cuida»), dueño `www-data`: lo leen PHP-FPM, el worker y el planificador, que corren como `www-data` (`docker/supervisord.conf` 34, 46, 59). Carpeta `firebase/` en `700`, mismo dueño.

**Regla de seguridad.** El base64 y el JSON de la credencial **nunca** se pegan en un chat, un ticket, un correo ni un documento: base64 no cifra, quien lo lee tiene la clave privada. Para pedir ayuda se comparten solo hashes (`sha256sum`), conteos de líneas (`wc -l`) y resultados (`true`, `LISTO`, mensajes de error). Si la clave se expuso, se rota (4.6). Así pasó el 2026-12-11 ([bitácora v2.2.0, paso b](bitacora-despliegues.md#b-credencial-fcm-del-proyecto-agroya-b37c8)).

### 4.1 Copiarla por la consola de Proxmox (xterm.js), en pedazos — vía recomendada

Es la vía que funcionó el 2026-12-11 en el servidor actual, donde la única consola es la web de Proxmox (xterm.js, noVNC o SPICE) y **no hay SSH**. Por qué en pedazos:

- xterm.js **corta los pegados largos** (alrededor de 2,7 KB). Pegar todo el base64 de una vez dejó el archivo incompleto: `base64: invalid input` y un hash distinto.
- Copiar el comando siguiente desde esta guía **reemplaza el portapapeles**. Por eso el comando del servidor se pega **antes** de empezar a copiar pedazos, y los pedazos se copian desde la terminal de la Mac con `pbcopy`.

Necesitas dos ventanas abiertas a la vez: una **terminal de la Mac** (no la cierres hasta el final: ahí vive la variable `$D` con los pedazos) y la **consola del servidor** en el navegador, como `root`.

**Paso 1. Descargar la clave (Mac).** Consola de Firebase > proyecto `agroya-b37c8` > ⚙ Configuración del proyecto > **Cuentas de servicio** > **Generar nueva clave privada**. Se descarga un `.json` (normalmente en `~/Downloads`).

**Paso 2. Preparar los pedazos (terminal de la Mac).** Cambia la ruta de la primera línea por la del JSON descargado y pega las tres líneas:

```bash
F=/ruta/al/json-descargado.json
shasum -a 256 "$F"        # anota el hash (64 caracteres)
D=$(mktemp -d); base64 -i "$F" | fold -w 76 | split -l 10 - "$D/p"; ls "$D"; cat "$D"/p* | wc -l
```

`ls` muestra los pedazos en orden (`paa pab pac pad pae`; pueden ser más o menos) y `wc -l` el total de líneas (el 2026-12-11 fueron 42). Anota los dos.

**Paso 3. Dejar el servidor esperando (consola del servidor).** Copia y pega **este** comando y pulsa Enter, **antes** de copiar ningún pedazo:

```bash
umask 077; T=/root/fcm-tmp; mkdir -p $T; cat > $T/fcm.b64
```

La consola queda esperando, **sin prompt**. Es lo esperado: todo lo que pegues ahora va al archivo. No escribas nada más.

**Paso 4. Pasar los pedazos, uno por uno y en orden.** Para cada pedazo, empezando por `paa`:

1. En la terminal de la Mac: `pbcopy < "$D/paa"` (después `pab`, `pac`… con el nombre que mostró `ls`).
2. En la consola del servidor: pegar (clic derecho > **Paste**, o `Ctrl+Shift+V`) y pulsar **Enter**.

Tras el último pedazo: un **Enter** más y después **`Ctrl+D`**. Vuelve el prompt.

**Paso 5. Verificar (consola del servidor).**

```bash
wc -l $T/fcm.b64; base64 -d $T/fcm.b64 > $T/fcm.json && sha256sum $T/fcm.json && jq -e '.type=="service_account" and .project_id=="agroya-b37c8"' $T/fcm.json
```

Tiene que mostrar, en este orden: el mismo número de líneas que anotaste en el paso 2, **el mismo hash** que en el paso 2 y `true`. Si algo no coincide (o sale `base64: invalid input`): compara `wc -l` con el de la Mac para ver si faltó o se repitió un pedazo, y **repite desde el paso 3** (el `cat >` sobrescribe el archivo). No sigas al paso 6 sin hash igual y `true`.

**Paso 6. Instalar en el volumen (consola del servidor).** Solo si es un servidor nuevo y la carpeta todavía no existe en el volumen, antes:

```bash
docker exec agroya-web install -d -m 700 -o www-data -g www-data /var/www/html/storage/app/firebase
```

Después, siempre, en una sola línea:

```bash
docker cp $T/fcm.json agroya-web:/var/www/html/storage/app/firebase/agroya-firebase-credenciales.json && docker exec agroya-web chown -R www-data:www-data storage/app/firebase && docker exec agroya-web chmod 700 storage/app/firebase && docker exec agroya-web chmod 600 storage/app/firebase/agroya-firebase-credenciales.json && docker exec agroya-web sha256sum storage/app/firebase/agroya-firebase-credenciales.json && docker exec agroya-web ls -l storage/app/firebase && shred -u $T/* && rmdir $T && echo LISTO
```

Salida esperada: el **mismo hash** del paso 2, una línea `-rw------- … www-data www-data … agroya-firebase-credenciales.json` y `LISTO`. Si no sale `LISTO`, el último comando que falló es el que está antes del error; los archivos temporales siguen en `/root/fcm-tmp` hasta que se borren con `shred -u /root/fcm-tmp/* && rmdir /root/fcm-tmp`.

**Paso 7. Limpiar la Mac (terminal de la Mac).**

```bash
rm -rf "$D"; pbcopy < /dev/null
```

Guarda el JSON en el gestor de contraseñas y bórralo de `~/Downloads` (y de la papelera).

**Paso 8.** Variables (4.4) y comprobación (4.5).

### 4.2 Con SSH al host Proxmox (si existiera)

**En el servidor actual no hay SSH**: se usa 4.1. Si el servidor nuevo es un LXC de Proxmox y hay SSH al host, se evita el pegado:

```bash
# Mac
scp /ruta/al/json-descargado.json root@<host-proxmox>:/root/fcm.json
# host Proxmox (<id> = número del LXC)
pct exec <id> -- sh -c 'umask 077; mkdir -p /root/fcm-tmp'
pct push <id> /root/fcm.json /root/fcm-tmp/fcm.json --perms 600
shred -u /root/fcm.json
```

Después, dentro del LXC, `T=/root/fcm-tmp` y los pasos 5 (sin el `wc -l` ni el `base64 -d`: `sha256sum $T/fcm.json && jq -e '.type=="service_account" and .project_id=="agroya-b37c8"' $T/fcm.json`), 6 y 7 de 4.1. Si hay SSH directo al servidor de la app, basta `scp` a `/root/fcm-tmp/fcm.json` y los mismos pasos.

### 4.3 Pegar todo el base64 de una vez — no recomendada con xterm.js

Era el procedimiento documentado hasta el 2026-12-11 y **falló** con la consola de Proxmox (pegado cortado, `base64: invalid input`, hash distinto). Solo sirve en una terminal que no corte pegados largos (SSH desde una terminal normal). Se deja como referencia:

```bash
# Mac
shasum -a 256 agroya-firebase-credenciales.json
base64 -i agroya-firebase-credenciales.json | fold -w 76   # copiar todas las líneas
# servidor, root
docker exec -i agroya-web sh -c 'umask 077 && mkdir -p storage/app/firebase && base64 -d > storage/app/firebase/agroya-firebase-credenciales.json' <<'FIN'
<pega aquí las líneas de base64>
FIN
docker exec agroya-web sha256sum storage/app/firebase/agroya-firebase-credenciales.json   # igual al de la Mac
docker exec agroya-web chown -R www-data:www-data storage/app/firebase
docker exec agroya-web chmod 700 storage/app/firebase
docker exec agroya-web chmod 600 storage/app/firebase/agroya-firebase-credenciales.json
```

### 4.4 Variables

En `~/agroya-web.env` (y, si la versión ya corre, también en `~/agroya-despliegues/trabajo/.env`): `FIREBASE_CREDENTIALS=storage/app/firebase/agroya-firebase-credenciales.json` y `FIREBASE_PROJECT_ID=agroya-b37c8`; después `$C up -d app` (paso 3). La forma de editarlas sin abrir el archivo ni mostrar valores está en la [bitácora v2.2.0, paso a](bitacora-despliegues.md#a-variables-nuevas-en-agroya-webenv).

**Alternativa a 4.4: el JSON en la variable.** `CredencialFcm` acepta el propio JSON si el valor empieza con `{` (línea 29). Se compacta en una línea con `jq -c . agroya-firebase-credenciales.json` y se escribe en el `.env` entre comillas simples (`FIREBASE_CREDENTIALS='{"type":"service_account",...}'`), pegado con el mismo método base64 en pedazos de 4.1 para no romper los `\n` de `private_key`. Desventaja: el secreto queda también en cada copia del `.env` y en `docker inspect agroya-web`. Se prefiere el archivo.

### 4.5 Comprobación

Como `www-data`, para probar también los permisos:

```bash
docker exec -u www-data agroya-web php artisan tinker --execute='echo get_class(app(App\Dominios\Notificaciones\Contratos\EnviadorDePush::class)), PHP_EOL;'
# App\Dominios\Notificaciones\Infraestructura\Fcm\EnviadorDePushFcm   -> push activo
# ...\EnviadorDePushNulo -> sin credencial o ilegible; el log dice «FIREBASE_CREDENTIALS apunta a un archivo que no existe»
```

Una credencial mal formada no tumba la API: se reporta en el log y el push queda apagado (ADR 0059 §2).

### 4.6 Rotar la clave si se expuso

Si el base64 o el JSON se pegó en un chat, ticket o cualquier lugar fuera del servidor y del gestor de contraseñas:

1. Consola de Firebase > Configuración del proyecto > **Cuentas de servicio** > **Generar nueva clave privada** (descarga el JSON nuevo).
2. Instalar el JSON nuevo con 4.1 (sobrescribe el archivo; mismos permisos) y correr la comprobación de 4.5.
3. Borrar la clave vieja: Google Cloud Console, proyecto `agroya-b37c8` > **IAM y administración** > **Cuentas de servicio** > `firebase-adminsdk-fbsvc@…` > pestaña **Claves** > borrar la clave cuyo ID **no** es el `private_key_id` del JSON nuevo (`jq -r .private_key_id` sobre el JSON nuevo, en la Mac).
4. Borrar el mensaje expuesto donde se pueda.

## 5. Exposición a internet

Lo que dice el repositorio:

- El contenedor `app` publica solo el puerto **80** del servidor (`docker-compose.prod.yml` 37-38), sin TLS. Dentro, Nginx sirve la app y reenvía `/app` y `/apps` a Reverb en `127.0.0.1:8080` (`docker/nginx.conf` 33-34); el 8080 nunca se expone.
- ADR 0017 §5: la beta del equipo se sirve por IP y puerto, sin dominio ni HTTPS. **Su revisión del 27/11/2026** dice que eso no vale para publicar: las tiendas exigen HTTPS, y dominio, certificado y páginas públicas son trabajo del dueño antes del primer envío. Nginx Proxy Manager del Proxmox es «una vía» para el certificado, no una decisión tomada.
- **Vigente (dueño, 2026-12-22):** producción responde en `https://app.agroya.com.bo` (panel, API y socket). `agroya.com.bo` es otro sitio y responde 404 en las rutas de la aplicación. Donde los puntos siguientes hablen de mover el dominio raíz, son la decisión anterior.
- El dominio del servicio es `https://app.agroya.com.bo` ([`politicas/legal.md`](../politicas/legal.md) línea 22; `.env.example` 10; `config/legal.php` 89). El sitio de la empresa sigue siendo `https://agrocom.com.bo` (`config/legal.php` 90).
- **Decisión del dueño (2026-12-15, [ADR 0084](../decisiones/0084-dominio-oficial-agroya-com-bo-servidor-nuevo-y-reinicio-de-version.md)): `agroya.com.bo` es el dominio oficial de producción**: panel, API y socket en el mismo host, sin subdominio `api.`. Sustituye a `drones.agrocom.com.bo`, que fue el dominio de producción entre el 2026-12-11 y el 2026-12-15 y con el que no se pudo habilitar el código de autenticación por WhatsApp. Las apps usan `API_BASE_URL=https://agroya.com.bo`, **sin sufijo**: la app arma cada ruta con el prefijo `/api/`, toma `API_BASE_URL` tal cual y deriva de él el `Origin` del socket (repositorio `AgroYa`: `lib/nucleo/entorno/api_base_url.dart` y `lib/nucleo/entorno/config_reverb.dart`), con `REVERB_HOST=agroya.com.bo` y `REVERB_PORT=443`. El cambio en ese repositorio (`config/env.produccion.json.example`, `docs/seguridad/configurar-tiendas.md`) va en su propio PR.
- **DNS (verificado el 2026-12-15):** la zona `agroya.com.bo` está en Cloudflare y su registro A apunta hoy a un hosting compartido de Hostinger (`82.112.247.17`), **no** al servidor nuevo. Hasta que se cambie, `https://agroya.com.bo` no llega a esta aplicación.
- **Acceso del equipo al servidor nuevo:** por una VPN WireGuard. Cómo entra el tráfico público (el servidor no se alcanza desde internet sin la VPN) está sin definir: ver los pendientes de abajo.
- **El Cloudflare Tunnel que se usó fue temporal**, solo para pruebas internas de la oficina. **No es la vía de producción** y no se replica en el servidor nuevo.
- **Producción se muda a otro servidor** (otro contenedor de Proxmox, equivalente al actual; sus datos siguen sin definir al 2026-12-15): ver [Mudanza al servidor nuevo](#mudanza-al-servidor-nuevo).
- La app exige `API_BASE_URL` con `https://` en producción, y el socket entra por `wss` en el 443 ([`despliegue.md` § Tiempo real](despliegue.md#tiempo-real-reverb), «Proxy externo»).
- Laravel confía en cualquier proxy (`bootstrap/app.php` 32, `trustProxies(at: '*')`), así que respeta `X-Forwarded-Proto` del proxy con TLS.

**Pendiente explícito (sin decisión en el repositorio):**

- `<POR COMPLETAR: dónde termina el TLS de agroya.com.bo en el servidor nuevo (Nginx Proxy Manager del Proxmox, proxy propio, Cloudflare u otro; el Cloudflare Tunnel de pruebas de la oficina no cuenta)>`.
- `<POR COMPLETAR: cómo llega el tráfico público al servidor nuevo, que el equipo alcanza por WireGuard (IP pública o NAT hacia su IP privada, u otra vía)>`.
- `<POR COMPLETAR: registro DNS de agroya.com.bo en Cloudflare: a qué IP apunta y si va con el proxy de Cloudflare o solo DNS>`. Hoy apunta a Hostinger (`82.112.247.17`). Con el proxy de Cloudflare activo hay que comprobar, en la documentación vigente de Cloudflare y con la prueba del paso 8, que su tope de subida y su tiempo máximo de respuesta no quedan por debajo de los 60 MB y 120 s de abajo, y que deja pasar el socket.
- Qué hay hoy en el hosting de Hostinger bajo `agroya.com.bo` (sitio o correo) y qué pasa con eso al mover el registro: `<POR COMPLETAR: contenido actual de agroya.com.bo en Hostinger y su destino>`.

Lo que el proxy con TLS tiene que cumplir, sea cual sea ([`despliegue.md`](despliegue.md), «Límite de subida» y «Proxy externo»): reenviar 443 al puerto 80 del servidor; tope de cuerpo de **60 MB** o más; timeouts de lectura y envío de **120 s** o más; en `/app` y `/apps`, `Upgrade` y `Connection` propagados, `proxy_http_version 1.1`, `Host` original y `proxy_read_timeout` de 120 s o más; redirección de HTTP a HTTPS y HSTS (`politicas/tiendas-y-privacidad.md`).

## 6. Migraciones, seeders, caches y procesos

- **Migraciones**: las corre `desplegar` en cada versión (`php artisan migrate --force` con la app detenida y respaldo previo; paso 14 de la secuencia). No se corren a mano.
- **Seeders**: una sola vez, tras el primer despliegue, `db:seed --force` (catálogo, roles, permisos, menú), y la primera cuenta del panel con `agroya:crear-admin` ([`despliegue.md` § 7](despliegue.md#7-simular-y-activar)). `plt_configuraciones` no se siembra con datos de producción: sus valores se cargan desde el panel (correo, mapas; ADR 0016). En un traslado de hosting **no** se siembra: se restaura la base (paso 7). `desplegar` solo corre `migrate`: si un release trae cambios de seeders (por ejemplo `CatalogoSeeder` para permisos y menús), se corren a mano tras desplegar con `docker exec agroya-web php artisan db:seed --class=<Seeder> --force` ([`despliegue.md`, trampa 6](despliegue.md#checklist-pre-release-y-trampas-conocidas)).
- **Caches**: `desplegar` no corre `config:cache` ni `optimize`, y el repositorio no lo exige; la imagen solo trae el autoloader optimizado (`Dockerfile.prod` 86). Como cada despliegue es una imagen nueva, no queda caché vieja de configuración. Si se agrega una caché a mano y luego se cambia el `.env`, se limpia con `$C exec app php artisan optimize:clear`. `<POR COMPLETAR: si el dueño quiere config:cache/route:cache en producción; hoy no está decidido>`.
- **Procesos dentro de `app`** (`docker/supervisord.conf`): `php-fpm`, `nginx`, `reverb`, `queue-envivo` (`queue:work --queue=envivo,default`) y `scheduler` (`schedule:work`). No hace falta cron en el servidor; si existe uno con `schedule:run`, se quita ([`despliegue.md` § Retención](despliegue.md#retención-planificador-y-logs-adr-0047-enmienda-del-2026-12-09)). Estado: `docker exec agroya-web supervisorctl status`.
- **`public/storage`**: el ADR 0026 dice que es un symlink versionado hacia `/var/www/html/storage/app/public`, pero hoy no está en el repositorio. `<POR COMPLETAR: si el disco public (logo de empresa, ADR 0019) necesita storage:link en producción y cómo se mantiene con cada imagen nueva>`.

## 7. Respaldos y restauración

- **Previo a cada despliegue**: en claro, local, en `~/agroya-backups/`, 14 como máximo y 30 días ([`despliegue.md` § Secuencia](despliegue.md#secuencia-en-el-servidor), paso 12).
- **Programado**: cada 6 h, cifrado con `age`, en `/var/backups/agrocom/` y replicado con `rclone` fuera del servidor; RPO 6 h, RTO 2 h; prueba de restauración mensual ([`respaldos.md`](respaldos.md)). Destino externo: `<POR COMPLETAR: remoto de rclone configurado>`. Clave privada `age`: fuera del servidor, `<POR COMPLETAR: dónde guarda el dueño respaldo.key y su segunda copia>`.
- **`plt_configuraciones`** viaja dentro del volcado de la base (es una tabla más), pero sus valores están cifrados con `APP_KEY`: un respaldo restaurado con otra `APP_KEY` pierde esas claves (paso 3).
- **Archivos subidos** (documentos, selfies, fotos, credencial de Firebase) viven en el volumen `agroya-web_agroya-storage-prod`, **no** en el respaldo de la base. El repositorio no tiene respaldo programado ni procedimiento de traslado de ese volumen: `<POR COMPLETAR: cómo se respalda y se traslada el volumen de storage al cambiar de hosting>`. Si se copia, la copia también rota a los 30 días (ADR 0047).

## Mudanza al servidor nuevo

**Decisión vigente** (dueño, 2026-12-15, [ADR 0084](../decisiones/0084-dominio-oficial-agroya-com-bo-servidor-nuevo-y-reinicio-de-version.md)): producción deja el LXC 119 «Drones» y pasa a otro servidor físico, al que el equipo llega por una **VPN WireGuard**. El dominio **cambia**: de `drones.agrocom.com.bo` a **`https://agroya.com.bo`** (panel, API y socket en el mismo host; paso 5). La numeración de versiones se reinicia: el primer release del servidor nuevo es **`v1.0.0`** ([`despliegue.md` § Reinicio de la numeración](despliegue.md#reinicio-de-la-numeración-en-v100-2026-12-15)).

Nota del 2026-12-15: esta sección decía desde el 2026-12-11 que la mudanza estaba planificada y que «el dominio no cambia: `drones.agrocom.com.bo`». Eso quedó sustituido por el ADR 0084.

**Lo que se sabe del servidor nuevo** (dato del dueño, 2026-12-15): es equivalente al actual, un contenedor de Proxmox con la MariaDB en otro contenedor de Proxmox, y el despliegue es casi el mismo (timer que consulta los releases firmados). **Lo que no se sabe** y no se supone: `<POR COMPLETAR: IP del servidor nuevo>`, `<POR COMPLETAR: distribución y versión del sistema operativo>`, `<POR COMPLETAR: dónde termina el TLS>`, `<POR COMPLETAR: cómo entra el tráfico público a un servidor que se alcanza por WireGuard>`. El registro A de `agroya.com.bo` está en Cloudflare y apunta hoy a Hostinger (`82.112.247.17`): está **pendiente cambiarlo**.

La guía para montarlo es esta página, en el orden de los pasos 1 a 8, más la [bitácora de despliegues](bitacora-despliegues.md): registra cada paso manual que se hizo en el servidor actual (variables agregadas al `.env`, credencial FCM, seeders, configuración del panel, proxy) y, para cada uno, si se repite en el servidor nuevo o viaja con la copia del `.env`, la base y el volumen. Antes de montar el nuevo se revisan todas sus entradas, no solo la última.

### Configuración del servidor nuevo para `agroya.com.bo`, en orden

Columna «Respecto del actual»: **igual** (mismo procedimiento que en el LXC 119), **cambia** (valor o paso distinto por el dominio o por el servidor) o **nuevo** (no existía).

| # | Qué debe tener | Detalle y fuente | Respecto del actual |
|---|---|---|---|
| 1 | **Acceso por WireGuard** | El equipo entra al servidor por la VPN. Claves y configuración fuera del repositorio. `<POR COMPLETAR: quién administra la VPN y por qué vía se entra al contenedor (SSH por la VPN o consola de Proxmox)>` | Nuevo |
| 2 | **Contenedor LXC de Proxmox dedicado**, amd64, con systemd y `apt` | Paso 1, puntos 1 a 3. `<POR COMPLETAR: Proxmox, número y nombre del contenedor, IP>`; `<POR COMPLETAR: distribución y versión>`; opciones del LXC para Docker `<POR COMPLETAR: nesting, keyctl, privilegiado o no>` | Igual en tipo; identificador, IP y sistema por completar |
| 3 | **Docker Engine con el plugin de Compose** | Paso 1, punto 3 (instalación oficial) | Igual |
| 4 | **Paquetes**: `curl jq ca-certificates util-linux`, cosign v3.1.6 con su SHA-256, `age` y `rclone` | [`despliegue.md` § 2](despliegue.md#2-paquetes-y-cosign); [`respaldos.md` § Instalación](respaldos.md#instalación-una-vez-en-el-contenedor-119) | Igual |
| 5 | **Sin runner de GitHub** | Paso 0: en un servidor nuevo no se instala | Igual (nada que retirar) |
| 6 | **Usuario `agroya-despliegue`** (de sistema, sin shell, grupo `docker`) y carpetas `~/agroya-despliegues/`, `~/agroya-backups/`, `/opt/agroya/`, `/etc/agroya/`, `/var/backups/agrocom/` | [`despliegue.md` § 3](despliegue.md#3-usuario-dedicado-env-y-carpetas) | Igual. `~/agroya-despliegues/` nace vacío: sin `actual-tag`, `fijada`, `fallido` ni `versiones/` de v2.x |
| 7 | **Red saliente** a `api.github.com`, `github.com`, `ghcr.io`, Google (FCM); **red privada** al 3306 de la MariaDB | Paso 1, punto 6; ADR 0082. Hay que comprobar que la salida a internet funciona con la VPN levantada: `<POR COMPLETAR: si el tráfico saliente del contenedor sale directo o por la VPN>` | Igual en destinos; la ruta de salida por completar |
| 8 | **MariaDB 10.11 en otro contenedor de Proxmox**: base y usuario `agroya`, con el usuario creado **para la IP del servidor nuevo** | [`despliegue.md` § Base de datos](despliegue.md#base-de-datos): mismo `CREATE USER`/`GRANT`, con la IP nueva en lugar de la del LXC 119. `<POR COMPLETAR: IP privada de la MariaDB>`; `<POR COMPLETAR: IP privada del servidor nuevo (va en el GRANT)>`; `<POR COMPLETAR: si es la misma MariaDB del servidor actual o una nueva>`. Si es la misma, se agrega el usuario para la IP nueva y, al terminar la mudanza, se retira el de la IP vieja | Cambia: la IP del `GRANT` |
| 9 | **Datos de la base** | `<POR COMPLETAR: si el servidor nuevo arranca con la base vacía o con el volcado de la actual>`. La beta se vació una vez el 2026-12-15 ([`despliegue.md`](despliegue.md#vaciado-único-de-la-beta-2026-12-15)). Vacía: `db:seed --force` y `agroya:crear-admin` tras el primer despliegue (paso 6). Con volcado: se restaura y **no** se siembra | Cambia según la decisión |
| 10 | **`/home/agroya-despliegue/agroya-web.env`**, dueño `agroya-despliegue`, permisos `600` | Paso 3. Se parte de la copia del `.env` actual (misma `APP_KEY` si se trae la base o el volumen) y se cambian las variables de la tabla de abajo | Cambia: ver tabla |
| 11 | **Volumen `agroya-web_agroya-storage-prod`** y credencial de Firebase | Paso 4 (credencial) y paso 7 (archivos subidos). `<POR COMPLETAR: si se copia el volumen del servidor actual>` | Se repite: la credencial se vuelve a copiar si no viaja el volumen |
| 12 | **Proxy con TLS para `agroya.com.bo`**: 443 hacia el puerto 80 del servidor, cuerpo de 60 MB o más, timeouts de 120 s o más, `Upgrade`/`Connection` en `/app` y `/apps`, HTTP a HTTPS y HSTS | Paso 5 y [bitácora v2.2.0](bitacora-despliegues.md) (lista del proxy). `<POR COMPLETAR: dónde termina el TLS y quién emite el certificado de agroya.com.bo>`; `<POR COMPLETAR: cómo llega el tráfico público al proxy>` | Cambia: host nuevo, certificado nuevo |
| 13 | **DNS en Cloudflare**: registro A (o el que corresponda) de `agroya.com.bo` hacia la entrada pública del servidor nuevo | Hoy apunta a Hostinger (`82.112.247.17`). `<POR COMPLETAR: IP de destino y si va con el proxy de Cloudflare o solo DNS>`. Se cambia **después** de que el servidor responda en local (`curl -f http://localhost/up`) y el proxy esté listo | Nuevo |
| 14 | **Scripts y unidades de despliegue**: `/opt/agroya/despliegue/desplegar`, `/etc/agroya/desplegar.conf`, `agroya-desplegar.service`, `.timer` y `agroya-desplegar-fallo.service`, tomados del release `v1.0.0` y verificados | [`despliegue.md` §§ 5 a 7](despliegue.md#5-descargar-y-verificar-los-archivos-del-servidor): `--simular` antes de activar el timer | Igual, con el tag `v1.0.0` |
| 15 | **Respaldos**: `respaldar-base`, `probar-restauracion`, `/etc/agroya/respaldo.conf`, `agroya-respaldo.timer` (cada 6 h, cifrado con `age`, réplica con `rclone`) y `agroya-prueba-restauracion.timer` (mensual) | [`respaldos.md`](respaldos.md). `<POR COMPLETAR: remoto de rclone>`; la clave privada `age` no se copia al servidor | Igual |
| 16 | **Configuración que vive en la base o en servicios externos y depende del dominio** | Panel: correo y mapas (`plt_configuraciones`; viajan con la base si se lleva la misma `APP_KEY`, si no se cargan de nuevo). Clave de Google Maps: si está restringida por referente HTTP, agregar `https://agroya.com.bo/*`. WhatsApp (Meta) no aplica: el dueño descartó SMS y WhatsApp el 2026-12-21 y el código sale solo por correo (ADR 0089). | Cambia |
| 17 | **Verificación final** | Paso 8 completo con `<host público>` = `agroya.com.bo` | Igual, con el host nuevo |

**Variables de `~/agroya-web.env` que cambian por el dominio o por el servidor** (el resto se copia tal cual; tabla completa en el paso 3):

| Variable | Valor en el servidor nuevo | Antes |
|---|---|---|
| `APP_URL` | `https://app.agroya.com.bo` | `https://drones.agrocom.com.bo` |
| `REVERB_ALLOWED_ORIGINS` | `app.agroya.com.bo` | `drones.agrocom.com.bo` |
| `CORS_ALLOWED_ORIGINS` | `https://app.agroya.com.bo` (nueva, ADR 0085) | no existía: CORS abierto a cualquier origen |
| `LEGAL_SITIO` | sin definir (el valor por defecto ya es `https://app.agroya.com.bo`), o ese mismo valor | sin definir o `https://drones.agrocom.com.bo` |
| `LEGAL_TERMINOS_URL`, `LEGAL_PRIVACIDAD_URL` | si están definidas, con el host nuevo: `https://agroya.com.bo/terminos` y `https://agroya.com.bo/privacidad`; `<POR COMPLETAR: si se definen o se dejan por defecto>` | con el host anterior, si estaban definidas |
| `LEGAL_CONTACTO_*` | `<POR COMPLETAR: datos de contacto legales>` (no dependen del dominio salvo que el correo use `@agroya.com.bo`) | igual |
| `DB_HOST` | `<POR COMPLETAR: IP privada de la MariaDB>` | IP de la MariaDB actual |
| `DB_PASSWORD` | la del usuario `agroya` creado para la IP nueva | la actual |
| `APP_VERSION` | vacía o `v1.0.0` (opcional, pie del panel; `desplegar` no la escribe) | vacía o un `v2.x` puesto a mano |
| `APP_KEY` | **la misma** si se trae la base o el volumen; nueva solo si todo arranca vacío | — |
| `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `FIREBASE_*` | sin cambio por el dominio (la `REVERB_APP_KEY` tiene que ser la de las apps) | igual |

En las apps (repositorio `AgroYa`, PR aparte): `API_BASE_URL=https://agroya.com.bo`, `REVERB_HOST=agroya.com.bo`, `REVERB_PORT=443`.

### Orden del traslado

(1) servidor nuevo con los puntos 1 a 12 de la lista; (2) si se trasladan datos: detener la app vieja (`$C stop app`) para que no haya escrituras, volcado final de la base y carga en la base nueva ([`despliegue.md` § Rollback](despliegue.md#rollback), «Datos») y copia del volumen de storage; (3) en el servidor actual, detener `agroya-desplegar.timer` **antes** de borrar los releases y de publicar `v1.0.0`, para que no despliegue `v1.0.0` por su cuenta ni falle cada 5 minutos ([`despliegue.md` § Reinicio de la numeración](despliegue.md#reinicio-de-la-numeración-en-v100-2026-12-15)); (4) release `v1.0.0` publicado y primer despliegue en el nuevo (punto 14); (5) seeders y administrador, o comprobación de los datos restaurados (punto 9); (6) credencial de Firebase si no vino con el volumen; (7) cambiar el DNS en Cloudflare (punto 13); (8) verificación (paso 8); (9) respaldo programado y timers en el nuevo, y apagarlos en el viejo.

## 8. Verificación final

Con `$C` como en [`despliegue.md` § Uso a mano](despliegue.md#uso-a-mano):

- [ ] `systemctl list-timers 'agroya-*'` muestra `agroya-desplegar.timer` y `agroya-respaldo.timer`; `systemctl --failed` vacío.
- [ ] `cat ~agroya-despliegue/agroya-despliegues/actual-tag` es el tag esperado y `journalctl -u agroya-desplegar` termina en «la app responde».
- [ ] Salud local: `curl -f http://localhost/up` en el servidor. Salud pública: `curl -fI https://<host público>/up` responde 200 por HTTPS y `http://` redirige.
- [ ] Base: `$C --profile herramientas run --rm -T cliente -e "SELECT VERSION(), CURRENT_USER()"` y `$C run --rm --no-deps -T app php artisan migrate:status --pending` sin pendientes.
- [ ] Procesos: `docker exec agroya-web supervisorctl status` con `php-fpm`, `nginx`, `reverb`, `queue-envivo` y `scheduler` en `RUNNING`; `docker exec agroya-web php artisan schedule:list`.
- [ ] Panel: ingresar con la cuenta de administrador; el correo de prueba de [`correo.md`](correo.md) llega.
- [ ] Push: la comprobación del paso 4 devuelve `EnviadorDePushFcm`. Prueba real: con dos teléfonos con las apps de producción, cada uno con su cuenta, mandar un mensaje de chat en un servicio adjudicado con la app del destinatario cerrada; llega un push del canal `mensajes` (ADR 0059 §5). Si no llega, el log de `app` tiene el motivo, sin el contenido de la credencial.
- [ ] Websocket: `websocat -H "Origin: https://<host público>" "wss://<host público>/app/<REVERB_APP_KEY>"` responde `pusher:connection_established` ([`despliegue.md` § Tiempo real](despliegue.md#tiempo-real-reverb), «Verificar»).
- [ ] Imagick: los formatos de [`despliegue.md` § Uso a mano](despliegue.md#uso-a-mano), «Imagick, HEIC y PDF».
- [ ] Respaldo: `sudo systemctl start agroya-respaldo.service` termina en «copiado a …» ([`respaldos.md`](respaldos.md)).
- [ ] `GET /api/legal/vigentes` devuelve las URL https de términos y privacidad.

## Preguntas abiertas para el dueño

Cada `<POR COMPLETAR>` de arriba, en una lista:

1. Servidor nuevo (contenedor de Proxmox, dato del 2026-12-15): Proxmox que lo aloja, número y nombre del contenedor, distribución y versión del sistema operativo.
2. Si es LXC de Proxmox: opciones del contenedor para Docker (nesting, keyctl, privilegiado o no).
3. IP privada del servidor de la app y de la MariaDB. (Dónde corre la base: resuelto el 2026-12-15, en otro contenedor de Proxmox, como hoy; falta saber si es la misma MariaDB del servidor actual o una nueva.)
4. Terminación del TLS (proxy) de `agroya.com.bo` en el servidor nuevo y cómo llega el tráfico público a un servidor que el equipo alcanza por WireGuard (IP pública, NAT u otra vía). (Host público y `API_BASE_URL`: `agroya.com.bo` desde el 2026-12-15, ADR 0084; antes, del 2026-12-11 al 2026-12-15, `drones.agrocom.com.bo`. DNS: en Cloudflare, resuelto.)
5. `REVERB_APP_KEY` vigente. (`REVERB_ALLOWED_ORIGINS`: `agroya.com.bo`, paso 3.)
6. `LOG_LEVEL` de producción; si se usan R2 y Sentry.
7. URL de términos y privacidad y datos de contacto legales.
8. Si se quiere `config:cache`/`route:cache` en producción, y cómo se resuelve `public/storage` (el ADR 0026 lo da por versionado y no lo está).
9. Destino externo de `rclone`, y dónde se guardan la clave `age`, la copia del `.env` y la `APP_KEY`.
10. Cómo se respalda y traslada el volumen `agroya-web_agroya-storage-prod`.
11. ~~Si `/home/agroya-despliegue/agroya-web.env` existe en el servidor actual y es igual a `versiones/v2.1.0/.env`.~~ Resuelto el 2026-12-11: existe, `600`, igual a `trabajo/.env` (paso 3).
12. Registro A de `agroya.com.bo` en Cloudflare: hoy apunta a Hostinger (`82.112.247.17`); a qué IP se cambia, si va con el proxy de Cloudflare o solo DNS, y qué se hace con lo que hoy sirve Hostinger en ese dominio.
13. Datos de la VPN WireGuard (quién la administra y quién tiene acceso). Las claves y el archivo de configuración no se escriben en el repositorio.
14. Qué pasa con el servidor actual (LXC 119) y con `drones.agrocom.com.bo` después de la mudanza: si se apaga, y si el dominio viejo redirige al nuevo o se da de baja.
15. Si la base del servidor nuevo arranca vacía o con el volcado de la actual ([Mudanza](#mudanza-al-servidor-nuevo), punto 9).
