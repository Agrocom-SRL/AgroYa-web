# ADR 0056 — Seguridad del pipeline: controles en CI, cadena fijada, artefactos firmados, respaldo y gobierno

**Fecha:** 2026-12-03 · **Estado:** aceptada · **Decide:** el dueño · **Modifica:** ADR 0017 (el servidor ya no construye la imagen: despliega un digest firmado) y **sustituye** su punto 2 (ya no hay runner propio: el servidor consulta los releases firmados; riesgo SEC-5) · **Fuente:** la evaluación DevSecOps del dueño sobre otro repositorio de la empresa (Qr-access), con la misma infraestructura (Proxmox, MariaDB 10.11 compartida, runner propio): sus ocho brechas (OWASP Top 10 CI/CD, NIST SSDF, SLSA, NIST SP 800-53) se aplican aquí para no repetirlas.

## Contexto

El pipeline de este repositorio lo mantiene una sola persona con agentes de IA como implementadores. Integra por auto-merge cuando `laravel-tests` está en verde y despliega en el contenedor 119, que al empezar tenía un runner propio de GitHub Actions. Las brechas de Qr-access son decisiones de configuración y de proceso, no defectos del código, y casi todas existían aquí: el job `seguridad` no bloqueaba, no había detección de secretos, el servidor construía la imagen en cada despliegue (sin registro, digest, SBOM ni firma), el respaldo era solo el previo a migrar, cualquier PR con el check en verde se fusionaba solo (también uno que cambia los workflows) y nada comprobaba que los ADR describieran el pipeline real.

Como no hay un segundo revisor, la separación de funciones (AC-5) se da entre el dueño y los automatismos: ningún cambio en una ruta crítica se integra sin su gesto explícito, y el resto conserva la fusión automática.

## Decisión

### Brechas, controles y estado

| # | Brecha (Qr-access) | Control aquí | Archivos | Estado |
|---|---|---|---|---|
| 1 | Controles de seguridad no instalados | Workflow `seguridad.yml`, llamado desde `ci.yml` y en el agregador `laravel-tests`: gitleaks (versión y SHA-256 fijados), `composer audit` y `npm audit` de producción bloqueantes desde severidad alta, los de desarrollo informativos. Escaneo semanal (lunes) con issue si falla. CodeQL (`actions`, `javascript-typescript`) informativo | `.github/workflows/seguridad.yml`, `ci.yml`, `codeql.yml`, `.gitleaks.toml` | Cubierta |
| 2 | Cadena de la CI sin fijar | Toda acción por hash de commit con la versión en comentario; toda herramienta descargada por versión exacta y `sha256sum --check`; imágenes base de producción por etiqueta y digest; Dependabot para `github-actions`, `composer`, `npm`, `docker` y `docker-compose`, con espera de 5 a 7 días ante versiones nuevas. El job `pipeline` falla si aparece una acción por etiqueta, una descarga sin checksum o una imagen sin digest, y corre `actionlint` | `.github/scripts/verificar-pipeline`, `.github/dependabot.yml`, `Dockerfile.prod`, `docker/mariadb/Dockerfile` | Cubierta |
| 3 | Imágenes sin registro ni SBOM | `release.yml` (tag `vX.Y.Z`, runner de GitHub) construye la imagen una vez, la publica en GHCR, la escanea con Trivy, genera el SBOM SPDX con Syft y firma el digest con cosign keyless (OIDC del workflow; `id-token: write` solo en ese job). El servidor no construye: `deploy/servidor/desplegar` verifica la firma contra la identidad `release.yml@refs/tags/<tag>`, descarga por digest y migra | `.github/workflows/release.yml`, `deploy/servidor/desplegar`, `docker-compose.prod.yml` | Cubierta |
| 4 | Artefactos del release ausentes | El GitHub Release lleva `imagen.txt` (referencia por digest), `sbom.spdx.json`, el informe de Trivy, `docker-compose.prod.yml` y los archivos de `deploy/servidor/`, `SHA256SUMS` de todos ellos y su firma (`SHA256SUMS.sigstore.json`): el servidor no usa ningún archivo sin firma; el SBOM va además como atestación firmada en el registro. Este repositorio no produce binarios móviles | `.github/workflows/release.yml` | Cubierta |
| 5 | Respaldo manual | Respaldo cada 6 h con `mariadb-dump --single-transaction --routines --triggers`, comprimido y cifrado con `age` (clave pública en el repo, privada fuera del servidor), copia externa con `rclone`, retención 4 recientes + 7 diarios + 4 semanales y nada de más de 30 días; prueba de restauración mensual que mide el tiempo. RPO 6 h, RTO 2 h | `deploy/servidor/`, `docs/seguridad/respaldos.md` | Parcial: falta elegir el destino externo, generar la clave e instalar el timer en el servidor |
| 6 | Permisos implícitos, sin revisión | `permissions` en cada workflow con lectura por defecto y cada job pide lo suyo; ningún `pull_request_target`; ningún runner propio (SEC-5). La lista de rutas críticas (`.github/rutas-criticas.txt`) existe pero está vacía (enmienda 2026-12-08, segunda): ningún PR se retiene por ruta. Si tuviera rutas, `auto-merge.yml` etiquetaría `requiere-fusion-manual` y CODEOWNERS las declararía para que «Require review from Code Owners» lo haga cumplir | `.github/rutas-criticas.txt`, `.github/CODEOWNERS`, `.github/workflows/*.yml` | Cubierta en el repo; el ruleset lo activa el dueño en la web |
| 7 | ADR desalineados | `.github/afirmaciones-adr.tsv` lista, por ADR, afirmaciones comprobables; el job `coherencia-adr` falla si una vigente no se cumple, si un ADR con pendientes no dice «Parcial» o si una pendiente ya se cumple. El ADR 0047 queda «Parcial» (punto 12) | `.github/afirmaciones-adr.tsv`, `.github/scripts/verificar-afirmaciones-adr` | Cubierta |
| 8 | Firmware sin OTA | No aplica: este repositorio no tiene firmware | — | No aplica |
| SEC-5 | Ejecutor propio dentro del servidor de producción | Sin runner propio. Modelo *pull*: el contenedor 119 consulta el último release publicado, verifica la firma de `SHA256SUMS` y de la imagen y despliega por digest. Publicar el borrador del release es la aprobación. `verificar-pipeline` falla si un workflow pide `self-hosted` | `deploy/servidor/desplegar`, `agroya-desplegar.service`, `.timer`, `.github/scripts/verificar-pipeline` | Cubierta en el repo; retirar el runner del 119 e instalar el timer lo hace el dueño (`docs/seguridad/despliegue.md`) |

### Política de bloqueo

| Control | Alcance | Modo |
|---|---|---|
| gitleaks | Commits del PR; todo el historial de noche, cada lunes y a mano | Bloqueante |
| `composer audit --no-dev` | Dependencias PHP de producción | Bloqueante en `high` y `critical`; un aviso sin severidad asignada sale como advertencia y se revisa a mano |
| `npm audit --omit=dev` | Dependencias npm de producción | Bloqueante en `high` y `critical` |
| `composer audit` y `npm audit` completos | Herramientas de desarrollo y build | Informativo, revisado en el escaneo semanal |
| Cadena fijada, permisos, `actionlint` | Workflows, Dockerfile y compose de producción | Bloqueante |
| Coherencia de los ADR | `afirmaciones-adr.tsv` | Bloqueante |
| CodeQL | Workflows y JavaScript del panel | Informativo; pasa a bloqueante en severidad alta cuando sus reglas estén ajustadas. El repositorio es público, así que no requiere GitHub Advanced Security. PHP no está entre sus lenguajes: lo cubre Larastan |
| Trivy | Imagen de producción, en el release | Bloquea una vulnerabilidad **crítica con corrección publicada** (riesgo alto, ruido bajo: se resuelve actualizando la imagen base o el paquete). Altas y críticas sin corrección van al informe del release. Si bloquea, la imagen queda en GHCR sin firma, no hay release y el servidor la rechazaría |

Un aviso nuevo sobre una dependencia de producción bloquea también PR ajenos a esa dependencia: es deliberado, la corrección es el PR de Dependabot o una actualización. Si no hay versión corregida, la excepción se declara con `config.audit.ignore` de `composer.json` (o una entrada equivalente para npm) con el identificador del aviso y su motivo en el PR, y se retira cuando haya corrección.

### Cadena del artefacto

1. El dueño pushea `vX.Y.Z` sobre un commit de `master` (`release.yml` rechaza un tag fuera de `master`; el ruleset de tags deja crear `v*` solo al administrador).
2. `imagen`: construye `Dockerfile.prod` para `linux/amd64`, publica `ghcr.io/agrocom-srl/agroya-web:vX.Y.Z` y toma el digest del registro. Desde ahí todo apunta al digest. Escanea, genera el SBOM, firma la imagen, adjunta el SBOM como atestación y verifica la firma como lo hará el servidor. Arma la lista `SHA256SUMS` de todos los archivos del release (incluidos `docker-compose.prod.yml` y `deploy/servidor/`) y la firma con `cosign sign-blob`.
3. `publicar`: crea el GitHub Release **en borrador** y sube los archivos. Si el release ya está publicado, no lo toca.
4. **Aprobación**: el dueño publica el borrador.
5. **Despliegue**: `agroya-desplegar.timer` (cada 5 minutos) corre `deploy/servidor/desplegar` en el contenedor 119 como un usuario dedicado: consulta el último release publicado (API pública, sin token), y si es nuevo descarga sus archivos, verifica `SHA256SUMS` con `cosign verify-blob` (`--certificate-identity https://github.com/Agrocom-SRL/agroya-web/.github/workflows/release.yml@refs/tags/vX.Y.Z`, emisor `https://token.actions.githubusercontent.com`), comprueba cada archivo con `sha256sum --check`, verifica la imagen con `cosign verify` y la misma identidad, comprueba la conexión con la base, respalda, detiene la app, migra, la levanta con `AGROYA_IMAGEN=<repo>@<digest>`, espera `/up` y registra el despliegue en `~/agroya-despliegues/` (`actual`, `anterior`, `actual-tag`, `historial.log`). Una versión que falla al migrar o al levantar no se reintenta sola.

El paquete de GHCR es público, como el repositorio: el servidor no guarda credenciales de GitHub. **Retroceso**: `desplegar --version <tag anterior>` en el servidor, que verifica la firma igual y deja la versión **fijada** para que el timer no vuelva a subir (`--liberar` la suelta). Si la migración dejó el esquema incompatible, se restaura antes el respaldo previo (`docs/seguridad/despliegue.md`).

### Riesgo SEC-5: ejecutor propio dentro del servidor de producción

La monografía DevSecOps del dueño clasifica como riesgo SEC-5 el «ejecutor propio dentro del servidor de producción», que es lo que fijaba el punto 2 del ADR 0017. Las razones por las que aquí se elimina, y no solo se acota:

- **El runner ejecuta lo que GitHub le mande.** Su usuario está en el grupo `docker`, que en el contenedor 119 equivale a `root`. Quien logre que un job llegue a ese runner (una cuenta o un token con escritura comprometidos, un workflow modificado, un disparador mal configurado) ejecuta código arbitrario en producción. La guarda de repositorio, el environment con aprobación y los tags reducían la probabilidad, pero cada uno es configuración que puede cambiar en un PR o en la web.
- **Es una credencial viva y un proceso de terceros.** El runner mantiene una sesión con GitHub, se actualiza solo desde GitHub y convive, a nivel de host Proxmox, con servicios de otros clientes (ADR 0017, punto 1).
- **En el modelo *pull* la dirección de la confianza se invierte.** El servidor no recibe órdenes: lee datos públicos (un release) y no usa nada que no pase la verificación de firma contra una identidad fija. Lo peor que puede hacer una cuenta con escritura es publicar un borrador que `release.yml` ya firmó sobre un tag de `master`: exactamente lo que se quería desplegar. Ningún secreto de producción ni acceso de entrada vive en GitHub.

Lo que cuesta: hasta 5 minutos entre publicar y desplegar; el log del despliegue queda en el journal del servidor y no en la pestaña Actions; y los scripts del servidor se reinstalan a mano, verificados, cuando cambian.

### Rutas críticas

`.github/rutas-criticas.txt` es el mecanismo; hoy está vacía (ver la segunda enmienda). Con la lista anterior eran: workflows y configuración del pipeline (`.github/`, `.gitleaks.toml`), guardarraíles de los agentes (`.claude/hooks/`, `.claude/settings.json`) y despliegue (`deploy/`). `auto-merge.yml` la lee de la rama **base**, así que un PR no puede sacarse a sí mismo de la lista. Como el propio `auto-merge.yml` del PR es el que corre, un PR que lo modifique podría saltarse esa revisión; por eso la garantía real es del servidor: CODEOWNERS contiene exactamente esas rutas (lo comprueba la CI en los dos sentidos) y el ruleset de `develop` y `master` exige la aprobación de code owners. Los PR de Dependabot ya no se fusionan solos (su token es de solo lectura) y los fusiona el dueño.

### Costo en tiempo (estimado, a medir)

| Control | Dónde | Tiempo | Ruta afectada |
|---|---|---|---|
| gitleaks del PR | `seguridad.yml` (vía `ci.yml`) | 0,5 a 1 min | Check requerido, en paralelo con los jobs de Laravel |
| Auditorías de dependencias | ídem | 0,5 a 1,5 min | ídem |
| `pipeline` y `coherencia-adr` | ídem | menos de 1 min | ídem |
| CodeQL | `codeql.yml` | 3 a 8 min | Ninguna (informativo) |
| Construir y publicar la imagen | `release.yml` | 5 a 8 min | Solo tags; deja de ocurrir en el servidor |
| Trivy, SBOM y firma | `release.yml` | 2 a 4 min | Solo tags |
| Verificar y descargar por digest | `deploy/servidor/desplegar` | 0,5 a 1 min, más hasta 5 min de espera del timer tras publicar | Solo releases publicados; reemplaza el build en el servidor |

Los jobs nuevos del check requerido corren en paralelo con `laravel-calidad` y las pruebas, que tardan más; el criterio es que la mediana de `laravel-tests` no suba más de 10 % y que del tag a producción (sin contar la espera hasta publicar el release) no pase de 25 minutos. Si un control lo excede, pasa del PR al escaneo semanal.

## Alternativas descartadas

- **Seguridad informativa para siempre** (como estaba el job `seguridad`). Un control que nunca bloquea se termina ignorando; se bloquea solo donde el ruido es bajo.
- **Construir en el servidor y firmar ahí.** Pondría una clave de firma de larga duración en el contenedor que convive con servicios de terceros, y la imagen anterior seguiría sin identidad para volver atrás.
- **`aquasecurity/trivy-action` y otras acciones de terceros para las herramientas.** Cada acción es código ajeno con el token del job; los binarios oficiales con checksum fijado dan lo mismo con menos superficie.
- **`pull_request_target` para leer la lista de rutas críticas con permisos de la base.** Abre la puerta a ejecutar código del PR con secretos y token de escritura; la lista se lee por API desde la rama base y el servidor lo hace cumplir con CODEOWNERS.
- **Mantener el runner propio con environment de aprobación** (lo que había). Ver «Riesgo SEC-5»: acota quién dispara, pero deja un ejecutor de órdenes externas dentro de producción.
- **Runner de GitHub que entra por SSH o webhook entrante al servidor.** Exige abrir un puerto de entrada y guardar en GitHub una credencial de producción; es lo que el ADR 0017 ya descartó.
- **Herramientas de *pull* de terceros (Watchtower y similares).** Siguen una etiqueta del registro sin verificar firma ni identidad y no migran la base; el script propio es corto, se revisa en el repo y hace la secuencia completa: firma, respaldo, migración y salud.
- **Respaldo desde GitHub Actions.** La base compartida no es accesible desde fuera y no debe serlo; el respaldo es un timer del propio contenedor 119.

## Consecuencias

- Producción corre un digest firmado y verificado, con SBOM, y volver a una versión exacta es `desplegar --version` con su tag.
- GitHub no tiene ningún acceso a producción; publicar el release es el gesto de aprobación y nadie despliega sin él.
- Todo PR con `laravel-tests` en verde se integra solo, incluidos los que tocan el pipeline, los hooks y el despliegue.
- Un aviso alto o crítico nuevo en una dependencia de producción detiene todas las integraciones hasta actualizar o declarar la excepción.
- El dueño mantiene fuera del repo la clave privada de `age` (perderla deja los respaldos ilegibles) y el destino externo; ningún secreto vive en GitHub ni el servidor guarda credenciales de GitHub: la firma usa OIDC, `release.yml` publica en GHCR con el `GITHUB_TOKEN` y el servidor lee el release y el paquete públicos.
- Configuración que hace el dueño en la web y en el servidor (retirar el runner, ruleset de tags, releases inmutables, paquete público, instalar el timer): `docs/seguridad/rulesets.md`, `docs/seguridad/despliegue.md` y `docs/seguridad/respaldos.md`.

## Enmienda 2026-12-08: la lista queda en el pipeline y el despliegue (decisión revisable)

La lista de rutas críticas incluía migraciones, contenedores, las compuertas de `bin/` y la autenticación (`app/Dominios/Seguridad/`, `config/auth.php`, `config/sanctum.php`, `bootstrap/app.php`). El dueño decidió que la fusión manual solo se justifica donde un cambio puede debilitar el propio control (el pipeline y los hooks) o llegar a producción sin pasar por el release firmado (`deploy/`). Lo demás lo cubren `laravel-tests`, las pruebas de seguridad y el diff del PR, y la fusión manual retrasaba cambios ordinarios sin añadir una defensa que la CI no dé. Es revisable: si un incidente muestra que una ruta necesita de nuevo el gesto del dueño, se agrega a `.github/rutas-criticas.txt` y a `.github/CODEOWNERS` en el mismo PR.

## Enmienda 2026-12-08 (segunda): la lista queda vacía, todo PR en verde se fusiona solo (decisión revisable)

El dueño decidió: «es crucial el automerge sin mi autorización en cuanto a los PR». Los cambios se ejecutan de noche con agentes y ningún PR debe esperar a una persona, así que `.github/rutas-criticas.txt` y `.github/CODEOWNERS` quedan sin entradas y todo PR de `feature/*`, `fix/*` o `bugfix/*` contra `develop` con `laravel-tests` en verde se fusiona por squash, toque lo que toque. El mecanismo (lectura de la lista desde la base, etiqueta, `verificar-pipeline`) se conserva para reactivarlo.

**Riesgo aceptado:** un PR puede cambiar el pipeline, los hooks de los agentes o `deploy/` sin revisión humana, incluso debilitar un control en el mismo PR que corre con él. Lo mitigan: el check requerido `laravel-tests` (gitleaks, auditoría de dependencias, `verificar-pipeline`, coherencia de ADR, que siguen igual), la revisión del dueño al publicar el release (nada llega a producción sin release firmado y publicado a mano; el servidor solo despliega eso) y el historial de git para revertir. No cambian: acciones por hash, permisos declarados, sin runner propio, firma del release y el release a `master`.

Para volver atrás: agregar las rutas a `.github/rutas-criticas.txt` y `.github/CODEOWNERS` en el mismo PR.
