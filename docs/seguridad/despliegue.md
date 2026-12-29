# Despliegue a producción beta

Para levantar el servidor desde cero o cambiar de hosting, el orden de ejecución está en [`puesta-en-marcha.md`](puesta-en-marcha.md); esta página es el detalle de cada paso del despliegue.

GitHub no tiene ningún acceso a producción: no hay runner propio, ni SSH, ni secretos de despliegue (ADR 0056, riesgo SEC-5). El contenedor 119 **consulta** cada 5 minutos el último release publicado de este repositorio y despliega solo lo que viene firmado por `release.yml`.

1. El dueño pushea un tag `vX.Y.Z` sobre un commit de `master`.
2. `.github/workflows/release.yml`, en un runner de GitHub, construye la imagen una sola vez, la publica en GHCR, la escanea con Trivy, genera su SBOM y la firma con cosign keyless. Crea el GitHub Release **en borrador** con `imagen.txt` (la referencia por digest), el SBOM, el informe de Trivy, `docker-compose.prod.yml`, los archivos de `deploy/servidor/`, la lista `SHA256SUMS` de todos ellos y su firma `SHA256SUMS.sigstore.json`.
3. **Publicar el borrador es la aprobación del despliegue.** Mientras es borrador, el servidor no lo ve.
4. `agroya-desplegar.timer` corre `deploy/servidor/desplegar` como el usuario dedicado `agroya-despliegue`. Si el último release publicado es distinto del desplegado, verifica las firmas y despliega. Uno a la vez (`flock`).

## Aprobar un despliegue (publicar el release)

1. Esperar a que `release.yml` termine en verde. El resumen del run dice «Release vX.Y.Z creado en borrador».
2. En GitHub, **Releases** > el borrador `vX.Y.Z` > **Edit**. Revisar las notas, el informe `trivy.txt` y que estén `imagen.txt`, `docker-compose.prod.yml`, `SHA256SUMS` y `SHA256SUMS.sigstore.json`.
3. Dejar marcado **Set as the latest release** y sin marcar **Set as a pre-release** (un prerelease no se despliega solo). **Publish release**.
   Desde la terminal: `gh release edit vX.Y.Z --repo Agrocom-SRL/agroya-web --draft=false --latest`.
4. En 5 a 6 minutos el servidor lo despliega. Se sigue en el contenedor 119 con `journalctl -u agroya-desplegar -f`.

Para no desplegar una versión, se deja en borrador o se borra el borrador. Un release publicado no se edita: con **Release immutability** activo ([`rulesets.md`](rulesets.md)), GitHub impide cambiar sus archivos, y `release.yml` se niega a reemplazarlos.

## Checklist pre-release y trampas conocidas

Lecciones del release v2.2.0 (2026-12-11). Se revisan **antes** de abrir el PR `develop` → `master` y antes de publicar el borrador.

### Checklist pre-release

- [ ] **Historia común entre `master` y `develop`** (trampa 2): si el PR de release sale `CONFLICTING`, se resuelve con el procedimiento de abajo, nunca editando `master`.
- [ ] **Variables nuevas del `.env`** (trampa 4): cada variable que agrega el release ya está en `/home/agroya-despliegue/agroya-web.env`, no solo en el `.env` de la versión vigente.
- [ ] **Migraciones destructivas** (trampa 5): el PR de release las lista una por una, el dueño aprobó la pérdida de datos o se rescataron, y se hizo un respaldo manual.
- [ ] **Versión mínima de las apps**: si el release retira versiones viejas, se sigue [«Retirar versiones viejas de las apps»](#retirar-versiones-viejas-de-las-apps) **después** de que la nueva esté en las dos tiendas, nunca antes.
- [ ] **Seeders** (trampa 6): se anota en el PR qué seeders hay que correr a mano después de desplegar.
- [ ] **Tag**: lo crea el dueño con la cuenta admin (trampa 3).
- [ ] **Rutas y datos del servidor** (trampa 8): todo comando del PR o de las notas sale de este runbook o de [`puesta-en-marcha.md`](puesta-en-marcha.md), o se verificó en el servidor.

- **ADR 0115 (solo personas):** respalda la base y verifica el respaldo **antes** de desplegar. Deja terminar la cola antes de migrar (`php artisan down`, `php artisan queue:work --stop-when-empty`): no se borra ningún trabajo pendiente. Las migraciones `2027_02_24_*` borran empresa, razón social y documento fiscal de los usuarios y no se deshacen. Después corre `php artisan clientes:revisar-nombres` y `php artisan proveedores:revisar-terceros`.

### Trampas conocidas

1. **PR de release `BLOCKED` sin ningún check.** El PR `develop` → `master` tiene como head `develop`. Cuando el auto-merge fusiona otro PR en `develop`, ese push lo hace el `GITHUB_TOKEN` (`.github/workflows/auto-merge.yml`: `GH_TOKEN: ${{ github.token }}` y `gh pr merge $MERGE_STRATEGY $DELETE_FLAG "$PR_URL"`), y GitHub no dispara workflows por pushes hechos con el `GITHUB_TOKEN`. El PR queda con el head nuevo y sin checks, bloqueado para siempre. Remedio: `gh pr close N && gh pr reopen N` (el `reopened` sí dispara los workflows).
2. **`master` y `develop` sin historia común.** El auto-merge fusiona hacia `master` con `--merge` justamente para conservar la cadena (comentario en `auto-merge.yml`), pero un release fusionado a `master` por squash (a mano, desde la web) deja las dos ramas sin ancestro común: el siguiente PR de release sale `CONFLICTING` aunque `master` no tenga nada propio. Procedimiento:
   1. Comprobar que el árbol de `master` es idéntico al de algún commit de `develop`:

      ```bash
      git fetch origin
      git log --format='%H %T' origin/develop | grep "$(git rev-parse 'origin/master^{tree}')"
      ```

   2. **Si aparece**, `master` no tiene nada propio: desde `develop`, en una rama `release/vX.Y.Z`, `git merge -s ours origin/master` (registra la historia de `master` sin tomar nada de su contenido), push, y abrir el PR de release **desde esa rama** hacia `master`.
   3. **Si no aparece**, `master` tiene un hotfix: se integra primero a `develop` (PR a `develop`) y se vuelve a empezar.
3. **Tags `vX.Y.Z` protegidos.** El ruleset `tags-de-version` ([`rulesets.md` § 3](rulesets.md#3-tags-de-versión-y-releases)) solo deja crear o borrar tags `v*` al rol admin. La cuenta `Angello-27` no es admin; la admin es `agrocom-developer` (`gh auth switch -u agrocom-developer`). Los agentes no pueden crear ni borrar tags (los bloquean el hook y el clasificador): el comando `git tag`/`git push origin vX.Y.Z` lo ejecuta el dueño.
4. **El `.env` que vale es `/home/agroya-despliegue/agroya-web.env`** (`ENV_ARCHIVO` en `deploy/servidor/desplegar`, línea 46). En cada despliegue se copia a `versiones/vX.Y.Z/.env` y el `.env` de la versión anterior se borra ([`puesta-en-marcha.md` § 3](puesta-en-marcha.md#3-el-env-de-producción)). Editar solo el `.env` de la versión vigente (o `trabajo/.env`) se pierde en el próximo despliegue. Toda variable nueva se agrega en `agroya-web.env` **antes** de publicar el Release.
5. **Migraciones destructivas.** El invariante 15 de `CLAUDE.md` pide mover a tablas `respaldo_*` los datos que dejan de usarse en vez de hacer `DROP`. v2.2.0 trajo migraciones que no lo cumplieron:
   - `2027_01_08_100000_elimina_fecha_nacimiento`: `dropColumn('fecha_nacimiento')` (invoca la excepción permanente de datos personales, ADR 0047).
   - `2027_01_09_100000_unifica_datos_fiscales_en_datos_empresa`: `Schema::drop('sec_datos_fiscales')` y borra columnas; se pierden `domicilio_fiscal`, `actividad_economica` y `leyenda_pie`.
   - `2027_01_10_100000_retira_proveedor_preferido_de_mapas`: `DELETE` de `mapas.proveedor_preferido` en `plt_configuraciones`.

   Regla: toda migración con `DROP` de columna o tabla o `DELETE` de configuración (`grep -nE 'dropColumn|Schema::drop|->delete\(' database/migrations/<nuevas>`) se lista explícitamente en el PR de release; el dueño aprueba la pérdida de datos o se rescatan antes, y se hace un **respaldo manual** además del previo de `desplegar` (paso 12), por ejemplo con el servicio `cliente`/`respaldo` de [§ Uso a mano](#uso-a-mano) o `sudo systemctl start agroya-respaldo.service` ([`respaldos.md`](respaldos.md)).
6. **`desplegar` solo corre `migrate`.** Los seeders (por ejemplo `CatalogoSeeder` para permisos y menús) no se corren solos: tras desplegar, `docker exec agroya-web php artisan db:seed --class=<Seeder> --force`.
7. **Credencial FCM.** Vive en el volumen `agroya-web_agroya-storage-prod` (`storage/app/firebase/agroya-firebase-credenciales.json`, dueño `www-data`, `600`); detalle en [`puesta-en-marcha.md` § 4](puesta-en-marcha.md#4-credencial-de-firebase-cuenta-de-servicio). Al cambiar de proyecto Firebase se reemplaza ese archivo y se cambia `FIREBASE_PROJECT_ID` en `agroya-web.env` (trampa 4).
8. **No inventar rutas de producción.** Todo dato del servidor (rutas, usuarios, nombres de contenedor o volumen) sale de este runbook o de [`puesta-en-marcha.md`](puesta-en-marcha.md), o se verifica en el servidor antes de escribirlo en un PR, unas notas o una instrucción al dueño.

## Secuencia en el servidor

`deploy/servidor/desplegar`, en orden. Cualquier fallo antes del paso 13 deja la app como estaba.

1. **Candado**: `flock` sobre `~/agroya-despliegues/.candado`; si otro despliegue corre, sale con `75`.
2. **cosign**: el binario `/usr/local/bin/cosign` tiene que tener el SHA-256 de la v3.1.6 fijada (la misma de `release.yml`) e informar esa versión.
3. **Qué versión**: `--version vX.Y.Z` si se pidió; si no, la **fijación** (`~/agroya-despliegues/fijada`), y si no hay fijación, el último release publicado (`GET /repos/Agrocom-SRL/agroya-web/releases/latest`, sin token: el repositorio es público). Si coincide con `~/agroya-despliegues/actual-tag`, sale `0` sin hacer nada. Sin ningún release publicado, sale `0` con «sin release firmado publicado». Un borrador nunca se despliega; un prerelease, solo con `--version`.
4. **Descarga** de `SHA256SUMS`, `SHA256SUMS.sigstore.json`, `imagen.txt` y `docker-compose.prod.yml` a un directorio temporal, solo por HTTPS.
5. **Firma de la lista**: `cosign verify-blob` con identidad `https://github.com/Agrocom-SRL/AgroYa-web/.github/workflows/release.yml@refs/tags/<tag>` y emisor `https://token.actions.githubusercontent.com`. Un archivo firmado por otro workflow, otra rama, otro tag u otro repositorio se rechaza (salida `5`). La comparación distingue mayúsculas: `REPO` debe ser el nombre actual exacto del repositorio (`Agrocom-SRL/AgroYa-web`), que es el que GitHub pone en el certificado.
6. **Archivos**: cada archivo que se usa tiene que figurar en `SHA256SUMS` y pasar `sha256sum --check --strict`. Avisa si el `desplegar` instalado difiere del de ese release (ver «Actualizar los scripts del servidor»).
7. **Imagen**: `imagen.txt` tiene que ser `ghcr.io/agrocom-srl/agroya-web@sha256:<64 hex>`, y `cosign verify` de esa referencia con la misma identidad y el repositorio. La imagen se firma después de pasar el escaneo.
8. **`.env`**: se exige `~/agroya-web.env` con `DB_CONNECTION=mariadb`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD`. Con `--simular`, el script termina aquí: dice qué haría y no toca nada.
9. **Versión**: con `--version`, se escribe la fijación. Se copian los archivos verificados a `~/agroya-despliegues/versiones/<tag>/` y el `.env` (permisos `600`). Todos los `docker compose` usan ese directorio y el proyecto `agroya-web`, siempre el mismo: el volumen es `agroya-web_agroya-storage-prod` y el contenedor `agroya-web`.
10. **Descarga por digest** de la imagen de la app y de las herramientas (`cliente`, `respaldo`: `mariadb:10.11.13` fijada por digest). Falla con `6`.
11. **Conexión**: el servicio `cliente` consulta `VERSION()` y `CURRENT_USER()` con el usuario de la app. Falla con `7`.
12. **Respaldo previo**: el servicio `respaldo` corre `mariadb-dump --single-transaction --routines --triggers` hacia `~/agroya-backups/pre-<tag>-<fecha>.sql` (`600` en un directorio `700`; la clave entra por `MYSQL_PWD` desde el `.env`). Se exige que no esté vacío y termine en `-- Dump completed`. Se conservan los 14 más recientes y ninguno de más de 30 días (`respaldos.retencion_dias`). Es un respaldo en claro y local para deshacer una migración; el que protege contra la pérdida del servidor es el programado y cifrado ([`respaldos.md`](respaldos.md)). Falla con `8`.
13. Se detiene `app`.
14. `php artisan migrate --force` en un contenedor de un solo uso de la imagen nueva, y la verificación de que no quedan migraciones pendientes. MariaDB no envuelve el DDL en transacciones: una migración que falla a mitad deja aplicado lo anterior; por eso la app está detenida mientras se migra y el respaldo del paso 12 es la vuelta atrás. **Si la migración falla, la app queda detenida**, la salida es `9` y la versión queda en `~/agroya-despliegues/fallido`.
15. Se levanta `app` con el digest verificado y se espera `/up` (60 s). Si no responde, salida `10` y la versión queda en `fallido`.
16. **Registro** en `~/agroya-despliegues/`: `actual` (la imagen que corre), `anterior` y `anterior-tag` (la que corría), `actual-tag`, `trabajo` (enlace a la versión en uso, la única que conserva el `.env`) e `historial.log` (fecha, tag, digest y commit de cada despliegue exitoso). Se guardan los archivos firmados de las últimas 10 versiones.

Nunca se usa `docker compose down -v`. El script escribe en la salida estándar (journald) y no imprime secretos: el token opcional va por un archivo de cabeceras y la clave de la base solo por `MYSQL_PWD`.

| Salida | Causa |
|---|---|
| `0` | Desplegado, o nada que hacer (ya desplegado, sin release publicado, prerelease) |
| `2` | Uso incorrecto |
| `3` | Requisitos o configuración: falta un comando, el `.env` o una variable, o cosign no es el fijado |
| `4` | GitHub no respondió, no hay release publicado para esa versión o le falta un archivo |
| `5` | Firma o checksums inválidos: no se tocó nada |
| `6` | No se pudo descargar una imagen |
| `7` | Sin conexión con la base |
| `8` | El respaldo previo falló |
| `9` | La migración falló: la app está detenida |
| `10` | La app no respondió a `/up` |
| `11` | `docker compose` no pudo detener o levantar la app |
| `12` | Esa versión ya falló antes (`fallido`): el timer no la reintenta sola |
| `75` | Otro despliegue en curso |

Con cualquier salida distinta de `0`, la unidad queda en `failed` (`systemctl --failed`) y `agroya-desplegar-fallo.service` agrega una línea a `~/agroya-despliegues/fallos.log`. El detalle está en `journalctl -u agroya-desplegar`.

### Versión fallida

Tras un fallo en la migración, en `/up` o al levantar la app, el timer no vuelve a intentar esa versión cada 5 minutos (cada intento sería otro respaldo y otra caída): sale con `12` hasta que alguien decida.

- Reintentar la misma versión: `desplegar --version vX.Y.Z` (queda fijada; luego `--liberar`).
- Volver a la anterior: ver «Rollback».
- Publicar una versión corregida: el timer la toma sola, porque es otra versión.

## Instalación en el contenedor 119 (una vez)

Todo como `root` en la consola del contenedor 119. El usuario dedicado es `agroya-despliegue`; el respaldo programado ([`respaldos.md`](respaldos.md)) usa el mismo usuario.

### 1. Retirar el runner de GitHub

Si el contenedor tiene el runner self-hosted de la configuración anterior:

1. En GitHub, **Settings** > **Actions** > **Runners** > el runner del 119 > **Remove**. La pantalla muestra el token de eliminación (vale una hora).
2. En el contenedor, desde la carpeta donde se instaló (por ejemplo `/home/<usuario-runner>/actions-runner`):

   ```bash
   cd /home/<usuario-runner>/actions-runner
   sudo ./svc.sh stop
   sudo ./svc.sh uninstall
   sudo -u <usuario-runner> ./config.sh remove --token <TOKEN_DE_ELIMINACION>
   ```

3. Comprobar que **Settings** > **Actions** > **Runners** queda vacío y que `systemctl list-units 'actions.runner.*'` no muestra nada. Después se puede borrar la carpeta `actions-runner`.
4. Si el usuario del runner tenía `~/agroya-web.env`, `~/agroya-despliegues/` o `~/agroya-backups/`, se mueven al usuario nuevo en el paso 3.

### 2. Paquetes y cosign

Docker Engine con el plugin de Compose ya instalado (https://docs.docker.com/engine/install/). Además:

```bash
apt-get install -y curl jq ca-certificates util-linux     # util-linux trae flock

COSIGN_VERSION=3.1.6
COSIGN_SHA256=318a99ade4156a0c4113aa983b46c0a0830fa7896a096c63121ee47b610a94c6
curl -fsSL -o /tmp/cosign "https://github.com/sigstore/cosign/releases/download/v${COSIGN_VERSION}/cosign-linux-amd64"
echo "${COSIGN_SHA256}  /tmp/cosign" | sha256sum --check --strict
install -m 755 -o root -g root /tmp/cosign /usr/local/bin/cosign
rm /tmp/cosign
cosign version | grep GitVersion                          # GitVersion:    v3.1.6
```

Versión y SHA-256 son los de `release.yml` y los valores por defecto de `desplegar`. Para actualizar cosign se cambian en los dos archivos por PR y se repite este bloque.

### 3. Usuario dedicado, `.env` y carpetas

```bash
U=agroya-despliegue
useradd --system --user-group --create-home --home-dir /home/$U --shell /usr/sbin/nologin $U
usermod -aG docker $U

# .env real de producción (plantilla: docs/seguridad/produccion-variables.ejemplo).
# Si ya existía en el usuario del runner, se mueve:
mv /home/<usuario-runner>/agroya-web.env /home/$U/agroya-web.env
# (y, si existen, /home/<usuario-runner>/agroya-despliegues y /home/<usuario-runner>/agroya-backups)
chown -R $U:$U /home/$U
chmod 600 /home/$U/agroya-web.env
```

Pertenecer al grupo `docker` equivale a ser `root` dentro del contenedor 119: el usuario no tiene shell de entrada ni contraseña, y solo lo usan los timers y el uso a mano de esta página.

### 4. Primer release

Antes, si el repo acaba de transferirse a `Agrocom-SRL`, se revisan en la organización Actions, el paquete de GHCR y la visibilidad ([`rulesets.md`](rulesets.md), al inicio).

1. Pushear `vX.Y.Z` sobre `master` y esperar `release.yml`.
2. Publicar el borrador («Aprobar un despliegue»).
3. Comprobar que el paquete de GHCR es público ([`rulesets.md`](rulesets.md), «Paquete de GHCR»): `docker pull ghcr.io/agrocom-srl/agroya-web:vX.Y.Z` desde una máquina sin `docker login`.

### 5. Descargar y verificar los archivos del servidor

Del mismo release publicado, verificados igual que los verifica el script:

```bash
TAG=vX.Y.Z
D=$(mktemp -d) && cd "$D"
for f in SHA256SUMS SHA256SUMS.sigstore.json desplegar desplegar.conf.ejemplo \
         agroya-desplegar.service agroya-desplegar.timer agroya-desplegar-fallo.service; do
  curl -fsSLO --proto '=https' "https://github.com/Agrocom-SRL/agroya-web/releases/download/$TAG/$f"
done
cosign verify-blob SHA256SUMS --bundle SHA256SUMS.sigstore.json \
  --certificate-identity "https://github.com/Agrocom-SRL/AgroYa-web/.github/workflows/release.yml@refs/tags/$TAG" \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com          # Verified OK
sha256sum --check --strict --ignore-missing SHA256SUMS                           # cada archivo: OK
```

Si cualquiera de los dos comandos falla, no se instala nada.

### 6. Instalar el script y las unidades

En la misma carpeta:

```bash
U=agroya-despliegue; H=/home/$U
install -d -m 755 /opt/agroya/despliegue /etc/agroya
install -m 755 -o root -g root desplegar /opt/agroya/despliegue/desplegar
sed "s|@USUARIO@|$U|g" desplegar.conf.ejemplo > /etc/agroya/desplegar.conf
chmod 644 /etc/agroya/desplegar.conf
for u in agroya-desplegar.service agroya-desplegar-fallo.service; do
  sed "s|@USUARIO@|$U|g; s|@HOME@|$H|g" "$u" > "/etc/systemd/system/$u"
done
install -m 644 agroya-desplegar.timer /etc/systemd/system/
systemctl daemon-reload
```

El script y su configuración son de `root`: el usuario del despliegue no puede modificarlos.

### 7. Simular y activar

```bash
sudo -u agroya-despliegue -H /opt/agroya/despliegue/desplegar --simular
# «firma de SHA256SUMS verificada», «firma de la imagen verificada», «[simulación] desplegaría vX.Y.Z ...»
systemctl enable --now agroya-desplegar.timer
systemctl list-timers agroya-desplegar.timer
journalctl -u agroya-desplegar -f                      # el primer ciclo despliega vX.Y.Z
```

Tras el primer despliegue, sembrar el catálogo una vez:

```bash
cd /home/agroya-despliegue/agroya-despliegues/trabajo
sudo -u agroya-despliegue -H env AGROYA_IMAGEN="$(cat /home/agroya-despliegue/agroya-despliegues/actual)" \
  docker compose -p agroya-web -f docker-compose.prod.yml run --rm app php artisan db:seed --force
```

`db:seed` siembra el catálogo (roles, permisos, menú) pero ninguna cuenta: `DatabaseSeeder` solo carga la cuenta de arranque (`AdminPlataformaSeeder`, usuario `admin`) en `local`/`staging`, nunca en producción. La primera cuenta de administrador del panel se crea una sola vez con `agroya:crear-admin`, mismo patrón que arriba pero con `-it` (sin `-T`) porque el comando pide la contraseña de forma interactiva y oculta, dos veces — nunca por opción ni argumento:

```bash
cd /home/agroya-despliegue/agroya-despliegues/trabajo
sudo -u agroya-despliegue -H env AGROYA_IMAGEN="$(cat /home/agroya-despliegue/agroya-despliegues/actual)" \
  docker compose -p agroya-web -f docker-compose.prod.yml run --rm -it app php artisan agroya:crear-admin \
    --usuario=admin --nombre="Nombre Apellido" --correo=admin@agrocom.bo
```

Si ya existe una cuenta de administrador activa, el comando se niega (no es una puerta trasera para crear otra sin pasar por el panel); `--otro` lo permite explícitamente.

### Token opcional

El repositorio y el paquete son públicos: el script no necesita credenciales. Solo si el paquete de GHCR quedara privado, o si la API limitara las consultas sin token (60 por hora por IP; el timer hace 12 como máximo), se crea un token de **solo lectura** (*fine-grained* con Contents: read sobre este repositorio; para un paquete privado, uno clásico con solo `read:packages`), se guarda en `/home/agroya-despliegue/.config/agroya/gh-token` (dueño `agroya-despliegue`, permisos `600`) y se descomenta `GH_TOKEN_ARCHIVO` en `/etc/agroya/desplegar.conf`. Las credenciales de GHCR van a un `DOCKER_CONFIG` temporal que se borra al terminar.

## Actualizar los scripts del servidor

El timer no se actualiza a sí mismo: `/opt/agroya/despliegue/desplegar` y las unidades son de `root`. Cuando un release cambia `deploy/servidor/` (el journal dice «AVISO: el desplegar instalado no es el de vX.Y.Z»), se repiten los pasos 5 y 6 con ese tag. Lo mismo vale para el respaldo programado ([`respaldos.md`](respaldos.md)).

## Uso a mano

Siempre como el usuario del despliegue:

```bash
D="sudo -u agroya-despliegue -H /opt/agroya/despliegue/desplegar"
$D --simular                # qué haría ahora, sin tocar nada
$D --version v1.4.2         # desplegar esa versión y fijarla
$D --liberar                # quitar la fijación: el timer vuelve a seguir el último release
```

Para usar `docker compose` sobre la versión en uso, desde su directorio:

```bash
cd /home/agroya-despliegue/agroya-despliegues/trabajo
C="sudo -u agroya-despliegue -H env AGROYA_IMAGEN=$(cat /home/agroya-despliegue/agroya-despliegues/actual) docker compose -p agroya-web -f docker-compose.prod.yml"
$C logs -f app
```

**Límite de subida.** Un documento o una foto de identidad puede pesar hasta **50 MB por archivo** (`proveedores.documento_max_kb`, ADR 0070); cada petición lleva un solo archivo. El tope de la petición lo fija `docker/nginx.conf` (`client_max_body_size 60m`, igual al `post_max_size` de `docker/uploads.ini`, que además fija `upload_max_filesize 50M` y `memory_limit 768M`); sin él nginx responde 413 en 1 MB antes de llegar a Laravel. Si se sube el límite de Laravel (`PROVEEDORES_DOCUMENTO_MAX_KB`), subir también PHP y nginx. **Si hay un proxy delante del contenedor** (el del dominio público: nginx, Cloudflare, el balanceador del Proxmox), revisar que su propio tope de cuerpo sea **60 MB o más** (`client_max_body_size 60m` en nginx; Cloudflare gratis corta en 100 MB, no hace falta cambiarlo) y que sus timeouts de lectura y envío sean de 120 s o más: una subida de 50 MB desde datos móviles tarda; si el proxy corta antes, la app ve el mismo 413 o un corte de conexión.

**Imagick, HEIC y PDF.** La imagen (`Dockerfile.prod`) trae `imagick` con `libheif` (HEIC y HEIF), `libavif` y Ghostscript (miniatura de la primera página de un PDF), con la política restrictiva de `docker/imagemagick-policy.xml` (ADR 0070). Las miniaturas y el tamaño medio se generan en la cola `medios`, que el planificador vacía cada minuto. Comprobación tras desplegar, dentro del contenedor:

```bash
$C exec app php -r 'echo implode(",", array_intersect(Imagick::queryFormats(), ["HEIC","HEIF","AVIF","PDF","WEBP","GIF"])), PHP_EOL;'
# HEIC,HEIF,AVIF,PDF,WEBP,GIF  -> si falta alguno, ese formato se guarda pero sin vista previa
```

Si Imagick o un formato faltan, no hay error para el usuario: el archivo se guarda, la ficha muestra el ícono con abrir y descargar, y el log tiene el aviso `medios.sin_imagick`. Para completar lo ya subido después de arreglarlo: `php artisan medios:regenerar --en-cola`.

## Quitar la ubicación de las fotos anteriores (una vez)

Desde el ADR 0107 las fotos nuevas se guardan sin ubicación. Las anteriores (dron, terreno, avance, chat, soporte y perfil) se limpian a mano con `medios:quitar-ubicacion`, cuando el dueño lo decida. No está programado y no toca los documentos de identidad. `$C` es el de «Uso a mano». Siempre con `-u www-data`: como root, la app no podría borrar después las fotos que escriba el comando.

1. **Contar.** No escribe nada; muestra cuántas llevan ubicación, por tipo:

   ```bash
   $C exec -u www-data app php artisan medios:quitar-ubicacion
   ```

2. **Respaldar los archivos.** El respaldo programado solo cubre la base ([`respaldos.md`](respaldos.md)): sin este paso, un original borrado no se recupera. Comprobar antes el espacio libre con `df -h`:

   ```bash
   umask 077
   $C exec -T app tar -C /var/www/html/storage/app -czf - . > ~/fotos-antes-de-limpiar.tgz
   gzip -t ~/fotos-antes-de-limpiar.tgz && tar -tzf ~/fotos-antes-de-limpiar.tgz | wc -l
   ```

   La copia incluye documentos de identidad: queda en el servidor, legible solo por su usuario. Si `MEDIOS_DISCO` no es un disco local, el respaldo se hace en ese almacenamiento.

3. **Respaldar la base** en el mismo momento: `sudo systemctl start agroya-respaldo.service`.

4. **Limpiar una muestra** y revisar esas fotos en el panel:

   ```bash
   $C exec -u www-data app php artisan medios:quitar-ubicacion --aplicar --tipo=dron --limite=5
   ```

5. **Limpiar el resto** con `--aplicar`. Si se corta, se repite el mismo comando: retoma donde quedó y borra los originales que hubieran quedado.

6. **Volver a contar** con el paso 1: «Con ubicación» y «Originales sobrantes» deben quedar en 0. «Con error» son fotos que el servidor no pudo leer; conservan su original y se resuelven a mano por su id.

7. **Borrar el respaldo de archivos** cuando todo esté revisado, y a más tardar a los 30 días: lleva las ubicaciones que se quitaron.

## Base de datos

La base es la MariaDB 10.11 del contenedor Proxmox dedicado (ADR 0055), compartida con otros sistemas; no está en `docker-compose.prod.yml`. La base y su usuario se llaman `agroya`, el nombre del sistema. La app llega a ella por la red privada con las variables del `.env` (plantilla en [`produccion-variables.ejemplo`](produccion-variables.ejemplo)). Checklist, una sola vez, en el servidor de la base y como administrador:

- **Base propia** con el charset y la collation del servidor:

  ```sql
  CREATE DATABASE agroya CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
  ```

- **Usuario dedicado**, solo desde la IP del contenedor 119, con permisos solo sobre su base (nunca root ni `%`):

  ```sql
  CREATE USER 'agroya'@'<IP_DEL_CT_119>' IDENTIFIED BY '<CLAVE_GENERADA>';
  GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES,
        CREATE VIEW, SHOW VIEW, TRIGGER, LOCK TABLES, CREATE TEMPORARY TABLES
     ON agroya.* TO 'agroya'@'<IP_DEL_CT_119>';
  ```

  `CREATE VIEW`/`SHOW VIEW` los piden las vistas de métricas y `TRIGGER` los triggers de integridad; `SHOW VIEW`, `TRIGGER` y `LOCK TABLES` también los usa `mariadb-dump`. La clave se genera en el servidor (`openssl rand -hex 24`) y se escribe solo en `~/agroya-web.env` del usuario del despliegue.
- **Binlog**: si el servidor tiene el binlog activo, crear triggers sin `SUPER` exige `log_bin_trust_function_creators = 1` en su configuración.
- **Red**: `bind-address` en la IP privada del servidor de base (no `0.0.0.0` ni una pública), y el firewall del contenedor de la base solo deja entrar al 3306 desde las IP de los sistemas que lo usan, entre ellas la del contenedor 119.
- **Servidor**: `character_set_server = utf8mb4`, `collation_server = utf8mb4_general_ci`, `lower_case_table_names = 0`, motor InnoDB y `innodb_default_row_format = dynamic`. Desarrollo y CI levantan la misma versión con la misma configuración (`docker/mariadb/`).
- **TLS**: el tráfico va por la red privada de Proxmox. Para cifrarlo, el servidor publica un certificado, el usuario se crea con `REQUIRE SSL`, `MYSQL_ATTR_SSL_CA` apunta a la CA en el `.env` y los servicios `cliente` y `respaldo` agregan `--ssl`.
- **Comprobación** desde el contenedor 119 (el despliegue la hace en cada versión, en el paso 11): `$C --profile herramientas run --rm -T cliente -e "SELECT VERSION(), CURRENT_USER()"`, con `$C` como en «Uso a mano».

### Vaciado único de la beta (2026-12-15)

El primer despliegue que incluya la migración `2027_01_13_100100_vacia_los_datos_de_la_beta` **borra una sola vez todos los datos de cuentas y de negocio** (cuentas de las apps y del panel, clientes, proveedores, operadores, drones, terrenos, solicitudes, ofertas, chat, operaciones, notificaciones, documentos, tokens, verificaciones, bitácora, colas). Lo decidió el dueño para pasar la beta a pruebas con datos reales. Conserva el esquema, el catálogo (roles, permisos, menú, categorías de insumo, departamentos, provincias, cultivos, productos), `plt_configuraciones`, los datos de la organización y del sitio (`sec_datos_empresa`, `sec_datos_sitio`) y `dis_versiones_apk`; vuelve a sembrar el proveedor propio (Agrocom, sin drones) y crea la única cuenta del panel, `admin` con contraseña `0000` y rol `administrador`. Hay que cambiar esa contraseña en el primer ingreso.

- Corre con el `migrate --force` de siempre; una vez registrada en `migrations` no vuelve a correr. No se puede deshacer con `migrate:rollback`.
- El despliegue deja antes su respaldo en `~/agroya-backups/pre-<versión>-<fecha>.sql`. **Si se quiere conservar algo, respaldar la base aparte antes de publicar ese release** (los `pre-*.sql` se rotan: 14 copias, 30 días).
- Los archivos subidos de las cuentas borradas no se tocan: quedan huérfanos en el disco de la app. No hay un borrado automático porque en el mismo disco viven el logo de la organización y los APK publicados, que se conservan. Para limpiarlos a mano, tras comprobar el despliegue, listar primero las carpetas desde el contenedor 119 (`$C exec app ls storage/app/private storage/app/public`, o el bucket si el `.env` usa R2) y borrar solo las de documentos, fotos y adjuntos de cuentas.

## Reinicio de la numeración en v1.0.0 (2026-12-15)

Decisión del dueño ([ADR 0084](../decisiones/0084-dominio-oficial-agroya-com-bo-servidor-nuevo-y-reinicio-de-version.md)): se borran los tags `v1.6.0` a `v2.2.1` y sus releases, y el primer release en `agroya.com.bo` es `v1.0.0`. Lo ejecuta el dueño con la cuenta admin. El ADR tiene la revisión completa; lo operativo:

- `desplegar` no ordena versiones: compara el tag objetivo con `~/agroya-despliegues/actual-tag` por igualdad. Un `v1.0.0` después de un `v2.2.1` se despliega como cualquier tag nuevo. No hubo que cambiar código.
- **En el servidor actual, detener el timer antes de borrar nada**: `systemctl disable --now agroya-desplegar.timer`. Si no, sin fijación desplegaría `v1.0.0` por su cuenta en cuanto se publique, y con `~/agroya-despliegues/fijada` en un `v2.x` fallaría cada 5 minutos con salida `4`.
- **Orden**: (1) lo que forma `v1.0.0` ya está en `master`; (2) timer detenido en el servidor actual; (3) borrar los releases `v2.0.0` a `v2.2.1` y después los tags `v1.6.0` a `v2.2.1` del remoto y de cada clon; (4) pushear `v1.0.0` sobre `master`; (5) publicar el borrador con `--latest`. Los releases viejos se borran antes de publicar `v1.0.0` para que `releases/latest` no siga dando un `v2.x`.
- Borrados los releases, `desplegar --version v2.x` ya no funciona: no hay rollback a esas versiones.
- GHCR conserva las imágenes `v2.0.0` a `v2.2.1`; no hay ninguna `v1.x`, así que `v1.0.0` no choca. Borrarlas es opcional.
- Estado en GitHub consultado el 2026-12-15: no hay ruleset de tags activo (solo el de ramas `protected-branches`) y la inmutabilidad de releases está desactivada, a diferencia de lo que pide [`rulesets.md` § 3](rulesets.md#3-tags-de-versión-y-releases). Nada impide el borrado. Si se activan, que sea **después** de borrar los tags viejos.
- `APP_VERSION` en `~/agroya-web.env`, si está puesta a mano con un `v2.x`, se cambia o se vacía.

## Rollback

1. **Código**: desplegar la versión anterior y fijarla, para que el timer no vuelva a subir:

   ```bash
   cat /home/agroya-despliegue/agroya-despliegues/anterior-tag        # o historial.log
   sudo -u agroya-despliegue -H /opt/agroya/despliegue/desplegar --version vX.Y.Z
   ```

   La firma de esa versión se verifica igual y no se reconstruye nada: es la misma imagen que corrió antes. Solo los tags con release publicado por `release.yml` tienen imagen firmada. Cuando haya una versión corregida publicada, `desplegar --liberar` y el timer la toma.
2. **Datos**, solo si la migración dejó el esquema o los datos incompatibles con la versión anterior. **Antes** del paso 1, con `$C` como en «Uso a mano», se detiene la app y se carga el respaldo previo con el cliente `mariadb`:

   ```bash
   $C stop app
   $C --profile herramientas run --rm -T cliente < /home/agroya-despliegue/agroya-backups/<archivo>.sql
   ```

   El volcado borra y recrea cada tabla, vista y trigger que contiene, pero no borra las tablas que una migración posterior haya creado. Si la migración fallida creó tablas, el administrador de la base vacía la base (`DROP DATABASE agroya; CREATE DATABASE agroya CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;`) antes de cargar el respaldo. Restaurar el respaldo descarta lo escrito en la base después de ese momento.
3. Confirmar `/up` y una consulta autenticada de `GET /api/auth/sesion`.

## Prueba periódica

La restauración mensual del respaldo programado, con el tiempo medido, está en [`respaldos.md`](respaldos.md#prueba-mensual-de-restauración).

## Respaldos y cuentas eliminadas

Un respaldo contiene los datos de las cuentas que existían cuando se hizo, también los de una cuenta que la persona eliminó después. Para que la eliminación sea real (ADR 0047):

- **Rotación.** Ningún respaldo de la base ni de los archivos privados vive más de **30 días** (`respaldos.retencion_dias`); la política de privacidad dice esa cifra. El respaldo previo al despliegue se borra con el mismo plazo aunque no se llegue a 14.
- **Registro de eliminaciones fuera de la base (pendiente, ADR 0047).** Cada día que `EjecutarEliminacionesDeCuenta` ejecuta una eliminación, agrega una línea (id de cuenta y fecha, sin datos personales) a un archivo del servidor que no forma parte del respaldo ni se restaura con él (`~/agroya-backups/eliminaciones-ejecutadas.log`, permisos `600`).
- **Restaurar reaplica las eliminaciones.** Después de cargar el respaldo, y antes de abrir el servicio, se vuelve a ejecutar la anonimización de cada cuenta del registro que reaparezca con datos. Sin ese paso, una restauración revive a una cuenta eliminada. Pendiente: ni el registro ni `bin/reaplicar-eliminaciones` existen todavía (ADR 0047, «Parcial»).
- **Archivos.** El almacenamiento de objetos de las evidencias no conserva versiones de lo borrado más allá de los 30 días (sin versionado, o con una regla de ciclo de vida que elimine las versiones antiguas).
- **Prueba periódica.** La restauración mensual de esta página comprueba también que una cuenta eliminada después del respaldo queda anonimizada tras `bin/reaplicar-eliminaciones`.

## Retención: planificador y logs (ADR 0047, enmienda del 2026-12-09)

La política de privacidad promete plazos que solo se cumplen si corren las tareas diarias de `routes/console.php` y si el log rota:

- **Planificador.** La imagen corre `php artisan schedule:work` como programa de `supervisord` (`scheduler`): ejecuta cada día `cuentas:ejecutar-eliminaciones` y `servicios:purgar-retencion` (chat y texto de reclamos a los 12 meses del cierre del servicio), además de las tareas de negociación. Se comprueba con `docker exec agroya-web supervisorctl status scheduler` y `docker exec agroya-web php artisan schedule:list`. Si el servidor tuviera además un cron con `schedule:run`, se quita: las tareas no se duplican (`withoutOverlapping`, `onOneServer`), pero sobra. (`cuentas:purgar-constancias` se retiró el 2026-12-22 junto con la aceptación de términos por cuenta.)
- **Logs.** En `~/agroya-web.env` (y en la copia de la versión en uso): `LOG_STACK=daily` y `LOG_DAILY_DAYS=14`; si había `LOG_STACK=single`, se reemplaza. El log pasa a `storage/logs/laravel-AAAA-MM-DD.log` y se borra a los 14 días. El `storage/logs/laravel.log` anterior, que no rota, se borra a mano una vez: `docker exec agroya-web rm -f /var/www/html/storage/logs/laravel.log`.

## Retirar versiones viejas de las apps

Bloquea las apps anteriores a la 1.0.2 ([ADR 0106](../decisiones/0106-bloqueo-de-las-apps-que-no-dicen-su-version.md)). Son cinco variables del `.env`; no hace falta otro release del servidor si el vigente ya trae el ADR 0106.

| Variable | Valor |
|---|---|
| `APPS_CLIENTE_ANDROID_MINIMA` | `1.0.2` |
| `APPS_CLIENTE_IOS_MINIMA` | `1.0.2` |
| `APPS_OPERADOR_ANDROID_MINIMA` | `1.0.2` |
| `APPS_OPERADOR_IOS_MINIMA` | `1.0.2` |
| `APPS_BLOQUEAR_SIN_CABECERAS` | `true` |

- La **1.0.1 y anteriores** no dicen su versión: solo las bloquea el interruptor, no la mínima.
- La **1.0.2 y posteriores** la dicen: las gobierna la mínima. Con `1.0.2` siguen funcionando. Para retirar también la 1.0.2 se pone el número de la versión siguiente, solo cuando esté en esa tienda.
- El interruptor vale para las dos apps y las dos plataformas a la vez: sin cabeceras no se sabe cuál es.

**Antes de encender**, con un teléfono de cada plataforma y una cuenta que no sea del equipo:

1. En Google Play, buscar AgroYa cliente y AgroYa operador e instalar o actualizar. La versión instalada es la 1.0.2 o una posterior.
2. Lo mismo en App Store con las dos apps.
3. Si falta una sola de las cuatro, no se enciende: esas personas quedarían sin app. Una versión en revisión, en prueba interna o cerrada, en TestFlight o con publicación escalonada menor al 100 % no cuenta como disponible para todos.

**Encender**, en el contenedor 119:

1. Editar `/home/agroya-despliegue/agroya-web.env` y poner las cinco variables de la tabla.
2. Poner las mismas cinco en `/home/agroya-despliegue/agroya-despliegues/trabajo/.env`.
3. Con `$C` como en [«Uso a mano»](#uso-a-mano), recrear el contenedor (un `restart` no relee el `.env`):

   ```bash
   $C up -d app
   ```

4. Comprobar. La primera responde `426`; la segunda `401` (pasa la compuerta y pide sesión); la tercera `200`:

   ```bash
   U=https://app.agroya.com.bo
   curl -s -o /dev/null -w '%{http_code}\n' -H 'Accept: application/json' $U/api/auth/sesion
   curl -s -o /dev/null -w '%{http_code}\n' -H 'Accept: application/json' -H 'X-App: cliente' -H 'X-App-Plataforma: android' -H 'X-App-Version: 1.0.2' $U/api/auth/sesion
   curl -s -o /dev/null -w '%{http_code}\n' "$U/api/apps/version?app=cliente&plataforma=android"
   ```

5. Abrir la app nueva en un teléfono y entrar.

**Apagar.** `APPS_BLOQUEAR_SIN_CABECERAS=false` en los dos archivos y otra vez `$C up -d app`. La 1.0.1 vuelve a funcionar en el acto; no se pierde ningún dato. Las mínimas pueden quedarse.

**Qué ve la persona.** La 1.0.1 no conoce el `426`: muestra un error general («No pudimos completar la operación. Vuelve a intentarlo en un momento.»), no el aviso de actualizar. Conviene avisar antes por otro medio.

## Cuentas demo para la revisión de las tiendas

Las tiendas piden credenciales de una cuenta ya aprobada de cada app (`docs/politicas/tiendas-y-privacidad.md` §1.10). Se crean una vez, en el contenedor 119 y contra producción, con `$C` como en «Uso a mano»:

```bash
$C exec app php artisan agroya:cuentas-demo \
  --telefono-cliente=<TELEFONO_CLIENTE> --telefono-operador=<TELEFONO_OPERADOR> \
  --correo-cliente=<CORREO_CLIENTE> --correo-operador=<CORREO_OPERADOR>
```

- Crea una cuenta de cliente (persona) y una de proveedor independiente (app operador), con los mismos casos de uso que el alta del panel, y las aprueba con la verificación marcada como «verificada por la oficina»: archivos marcador en lugar de selfie y documento (ADR 0046, punto 19) y ese motivo en el historial de aprobación. El proveedor queda disponible, con un dron aprobado (fotos marcador) y su equipo; el cliente, con un terreno en Santa Cruz (Warnes) y una solicitud abierta para que el operador tenga qué ofertar. El autor de todo es el primer administrador activo del panel (`--admin=<usuario>` elige otro); sin administrador, el comando no crea nada.
- Las cuentas son visibles como cualquier otra: entran a los avisos y a las métricas.
- El usuario es `demo.cliente.<teléfono>` y `demo.operador.<teléfono>`; el login acepta también el teléfono. Las contraseñas se generan al azar y se muestran **una sola vez** en la tabla final: no quedan en logs, bitácora ni archivos.
- Si falta un dato, lo pregunta; con `--no-interaction` falla y nombra lo que falta. Todo corre en una transacción: si algo falla, no queda nada.
- Correrlo otra vez no duplica nada (las cuentas se reconocen por teléfono y tipo, y no se crea otra solicitud si ya hay una abierta). `--restablecer-clave` genera contraseñas nuevas para las cuentas existentes y cierra sus sesiones; nunca toca una cuenta cuyo usuario no empiece con `demo.`.

**Al terminar la revisión de las tiendas**, rota las contraseñas con `--restablecer-clave` o da de baja las dos cuentas desde el panel. Una cuenta demo con contraseña conocida y aprobada es una puerta abierta al mercado real.

## Datos de demostración para pruebas manuales

Para una demo o una prueba manual completa del marketplace (no solo las dos cuentas que pide la
tienda) hay dos cuentas de cliente y dos de proveedor independiente, con terrenos, solicitudes en
distintos puntos del ciclo y un chat de negociación — todo por los mismos casos de uso del dominio
(`Negociar`, `Mensajeria`, nunca un `estado = ...` a mano):

```bash
$C exec app php artisan agroya:demo --clave=<CLAVE>
```

- Crea `cliente1`, `cliente2` (tipo cliente) y `operador1`, `operador2` (proveedores independientes,
  con operador, dron y equipo), sin ningún prefijo en el usuario, todas aprobadas y verificadas
  «por la oficina» igual que `agroya:cuentas-demo`. La persona de cada cuenta tiene un documento
  `DEMO-...`: así se reconoce qué es dato de demostración
  (invariante 16: cliente y operador son personas distintas, nunca se negocia contra uno mismo).
- `cliente1` tiene tres solicitudes: una abierta sin ofertas, otra abierta con una contraoferta de
  `operador1` y una oferta sin contestar de `operador2` (`con_ofertas`, sin resolver), y una tercera
  adjudicada a `operador1` con un chat de tres mensajes de prueba entre cliente y proveedor (más el
  mensaje de sistema que la negociación agrega sola al adjudicar).
- La clave común la pone `--clave` (igual que `agroya:cuentas-demo`, nunca queda en logs, bitácora
  ni se imprime). `--admin=<usuario>` elige el autor si hay más de un administrador.
- Correrlo otra vez no duplica nada (cada terreno, solicitud, oferta y mensaje nace con un UUID
  determinístico, invariante 1). `--restablecer-clave` cambia la contraseña de las cuatro cuentas y
  revoca sus tokens de dispositivo; nunca toca una cuenta real que ya use uno de esos cuatro nombres
  de usuario. Todo corre en una transacción: si algo falla, no queda ninguna cuenta ni archivo.

## Tiempo real (Reverb)

El socket de sincronización ([ADR 0061](../decisiones/0061-sincronizacion-en-vivo-con-reverb.md), contrato en [`docs/api/sincronizacion-en-vivo.md`](../api/sincronizacion-en-vivo.md)) corre en el mismo contenedor que la API.

**Variables en `.env`** (plantilla en `.env.example`):

| Variable | Valor en producción |
|---|---|
| `BROADCAST_CONNECTION` | `reverb` (`null` lo apaga) |
| `REVERB_APP_ID`, `REVERB_APP_KEY` | identificadores; la clave es pública |
| `REVERB_APP_SECRET` | secreto, sin valor por defecto |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | dónde publica PHP (`127.0.0.1`, `8080`, `http` si es dentro del contenedor) |
| `REVERB_SERVER_HOST`, `REVERB_SERVER_PORT` | dónde escucha `reverb:start` (`0.0.0.0`, `8080`) |
| `REVERB_ALLOWED_ORIGINS` | hosts permitidos sin esquema, separados por comas (el dominio de la API; admite `*.dominio`) |
| `REVERB_MAX_CONNECTIONS` | `500` al inicio |
| `QUEUE_CONNECTION` | `database` |

El secreto se genera una vez y no se sube al repo: `openssl rand -hex 24`.

**Proxy externo.** La ruta `/app` (y `/apps`) del dominio se reenvía al puerto de Reverb con `Upgrade` y `Connection` propagados (`proxy_http_version 1.1`, `proxy_set_header Upgrade $http_upgrade`, `proxy_set_header Connection "upgrade"`), `Host` original y `proxy_read_timeout` de **120 s o más** (Reverb envía ping cada 60 s). Los clientes entran por `wss` en el 443; el puerto 8080 no se expone.

**Supervisor.** Dos programas permanentes: `reverb` (`php artisan reverb:start`) y el worker `envivo` (`php artisan queue:work --queue=envivo,default --tries=3`). Tras un despliegue se reinician ambos (`reverb:restart`, `queue:restart`).

**Verificar.** Con `websocat` o `wscat`, enviando un `Origin` permitido:

```bash
websocat -H "Origin: https://<dominio>" "wss://<dominio>/app/<REVERB_APP_KEY>"
# responde: {"event":"pusher:connection_established", ...}
```

Sin `Origin` (o con uno no listado) la conexión se rechaza: es lo esperado. La autorización se prueba con `POST /api/broadcasting/auth` y un token de dispositivo.

**Si cae.** Revisar `supervisorctl status`, los logs de `reverb` y del worker, que el puerto 8080 escuche y que el proxy tenga `Upgrade` y el timeout. Mientras no esté, la API funciona igual y las apps vuelven a su consulta de 30 s. Si la tabla `jobs` crece, el worker `envivo` está detenido.

**Desactivar.** `BROADCAST_CONNECTION=null` en el `.env` y reiniciar los programas: la API deja de publicar y las apps usan solo la consulta periódica.

## Vaciar la base de datos de prueba

`agroya:limpiar-base` deja solo lo que el panel necesita para seguir funcionando (el o los
administradores, los roles, los permisos, los menús, los catálogos, la configuración, los datos de
empresa y del sitio público, los documentos legales con sus versiones y las cuentas de revisión de
las tiendas) y borra todo lo demás: cuentas de app, personas, clientes,
proveedores, operadores, drones, terrenos, solicitudes, ofertas, mensajes, notificaciones, tokens,
la bitácora de esos datos, sus archivos en disco y, por la misma regla, el modelo operativo
anterior (sesiones, trabajos, personal, mezclas) que el invariante 15 de `CLAUDE.md` da por
retirado mientras beta no tenga datos reales.

```bash
$C exec app php artisan agroya:limpiar-base --simular   # solo lista, no toca nada
$C exec app php artisan agroya:limpiar-base              # pide escribir el nombre de la base y borra
```

- **Es una excepción explícita y documentada a los invariantes 8 (soft delete) y 15
  (`respaldo_*` en vez de `DROP`) de `CLAUDE.md`**, vigente solo porque beta todavía no tiene datos
  reales; el docblock de `app/Console/Commands/LimpiarBaseCommand.php` detalla por qué.
- Pide confirmación escribiendo el nombre exacto de la base de datos; con `--no-interaction` se
  niega a correr. `--simular` muestra qué tablas y cuántas filas se borrarían sin tocar nada.
- El borrado es físico (no pasa por ningún modelo ni por soft delete) y respeta las claves foráneas
  reales del esquema calculando el orden correcto (los hijos antes que los padres a los que
  apuntan): no desactiva `FOREIGN_KEY_CHECKS`.
- Si el proveedor propio de Agrocom se borró con los demás, se recupera resembrando los catálogos
  (idempotente): `php artisan db:seed --class="Database\Seeders\Catalogo\CatalogoSeeder"`.

**Nunca lo corras contra producción sin confirmar primero el nombre de la base que vas a vaciar**:
no hay respaldo de lo que este comando borra, porque es justamente el reseteo de datos de prueba
que la excepción del invariante 15 permite mientras no haya datos reales.

## Clave de las cuentas vetadas (ADR 0116)

Las huellas de los celulares, correos y documentos vetados se calculan con una clave derivada de `VETOS_CLAVE` (variable **nueva y opcional**) o, si no está, de `APP_KEY`. Sin las claves con las que se calcularon, los vetos dejan de reconocerse y no se pueden recalcular.

- Lo recomendado en producción es definir `VETOS_CLAVE` (32 bytes aleatorios) una sola vez, guardarla con los demás secretos y no rotarla. Los vetos hechos antes, con `APP_KEY`, siguen valiendo.
- Al rotar `APP_KEY`, la clave anterior va en `APP_PREVIOUS_KEYS`.
- Si `VETOS_CLAVE` se cambia, los vetos hechos con la anterior dejan de reconocerse.
