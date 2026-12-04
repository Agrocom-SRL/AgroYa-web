# ADR 0056 — Seguridad del pipeline: controles en CI, cadena fijada, artefactos firmados, respaldo y gobierno

**Fecha:** 2026-12-03 · **Estado:** aceptada · **Decide:** el dueño · **Modifica:** ADR 0017 (el servidor ya no construye la imagen: despliega un digest firmado) · **Fuente:** la evaluación DevSecOps del dueño sobre otro repositorio de la empresa (Qr-access), con la misma infraestructura (Proxmox, MariaDB 10.11 compartida, runner propio): sus ocho brechas (OWASP Top 10 CI/CD, NIST SSDF, SLSA, NIST SP 800-53) se aplican aquí para no repetirlas.

## Contexto

El pipeline de este repositorio lo mantiene una sola persona con agentes de IA como implementadores. Integra por auto-merge cuando `laravel-tests` está en verde y despliega en el contenedor 119 con un runner propio. Las brechas de Qr-access son decisiones de configuración y de proceso, no defectos del código, y casi todas existían aquí: el job `seguridad` no bloqueaba, no había detección de secretos, el servidor construía la imagen en cada despliegue (sin registro, digest, SBOM ni firma), el respaldo era solo el previo a migrar, cualquier PR con el check en verde se fusionaba solo (también uno que cambia los workflows) y nada comprobaba que los ADR describieran el pipeline real.

Como no hay un segundo revisor, la separación de funciones (AC-5) se da entre el dueño y los automatismos: ningún cambio en una ruta crítica se integra sin su gesto explícito, y el resto conserva la fusión automática.

## Decisión

### Brechas, controles y estado

| # | Brecha (Qr-access) | Control aquí | Archivos | Estado |
|---|---|---|---|---|
| 1 | Controles de seguridad no instalados | Workflow `seguridad.yml`, llamado desde `ci.yml` y en el agregador `laravel-tests`: gitleaks (versión y SHA-256 fijados), `composer audit` y `npm audit` de producción bloqueantes desde severidad alta, los de desarrollo informativos. Escaneo semanal (lunes) con issue si falla. CodeQL (`actions`, `javascript-typescript`) informativo | `.github/workflows/seguridad.yml`, `ci.yml`, `codeql.yml`, `.gitleaks.toml` | Cubierta |
| 2 | Cadena de la CI sin fijar | Toda acción por hash de commit con la versión en comentario; toda herramienta descargada por versión exacta y `sha256sum --check`; imágenes base de producción por etiqueta y digest; Dependabot para `github-actions`, `composer`, `npm`, `docker` y `docker-compose`, con espera de 5 a 7 días ante versiones nuevas. El job `pipeline` falla si aparece una acción por etiqueta, una descarga sin checksum o una imagen sin digest, y corre `actionlint` | `.github/scripts/verificar-pipeline`, `.github/dependabot.yml`, `Dockerfile.prod`, `docker/mariadb/Dockerfile` | Cubierta |
| 3 | Imágenes sin registro ni SBOM | `release.yml` (tag `vX.Y.Z`, runner de GitHub) construye la imagen una vez, la publica en GHCR, la escanea con Trivy, genera el SBOM SPDX con Syft y firma el digest con cosign keyless (OIDC del workflow; `id-token: write` solo en ese job). `deploy.yml` no construye: verifica la firma contra la identidad `release.yml@refs/tags/<tag>`, descarga por digest y migra | `.github/workflows/release.yml`, `deploy.yml`, `docker-compose.prod.yml` | Cubierta |
| 4 | Artefactos del release ausentes | El GitHub Release lleva `imagen.txt` (referencia por digest), `sbom.spdx.json`, el informe de Trivy, `SHA256SUMS` y su firma (`SHA256SUMS.sigstore.json`); el SBOM va además como atestación firmada en el registro. Este repositorio no produce binarios móviles | `.github/workflows/release.yml` | Cubierta |
| 5 | Respaldo manual | Respaldo cada 6 h con `mariadb-dump --single-transaction --routines --triggers`, comprimido y cifrado con `age` (clave pública en el repo, privada fuera del servidor), copia externa con `rclone`, retención 4 recientes + 7 diarios + 4 semanales y nada de más de 30 días; prueba de restauración mensual que mide el tiempo. RPO 6 h, RTO 2 h | `deploy/servidor/`, `docs/seguridad/respaldos.md` | Parcial: falta elegir el destino externo, generar la clave e instalar el timer en el servidor |
| 6 | Permisos implícitos, sin revisión | `permissions` en cada workflow con lectura por defecto y cada job pide lo suyo; ningún `pull_request_target`; runner propio solo en `deploy.yml`, con guarda de repositorio y solo sobre tags. Un PR que toca una ruta crítica no se fusiona solo: `auto-merge.yml` lo etiqueta `requiere-fusion-manual` y el dueño fusiona. CODEOWNERS declara las mismas rutas para que «Require review from Code Owners» lo haga cumplir en el servidor | `.github/rutas-criticas.txt`, `.github/CODEOWNERS`, `.github/workflows/*.yml` | Cubierta en el repo; el ruleset lo activa el dueño en la web |
| 7 | ADR desalineados | `.github/afirmaciones-adr.tsv` lista, por ADR, afirmaciones comprobables; el job `coherencia-adr` falla si una vigente no se cumple, si un ADR con pendientes no dice «Parcial» o si una pendiente ya se cumple. El ADR 0047 queda «Parcial» (punto 12) | `.github/afirmaciones-adr.tsv`, `.github/scripts/verificar-afirmaciones-adr` | Cubierta |
| 8 | Firmware sin OTA | No aplica: este repositorio no tiene firmware | — | No aplica |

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
| Trivy | Imagen de producción, en el release | Bloquea una vulnerabilidad **crítica con corrección publicada** (riesgo alto, ruido bajo: se resuelve actualizando la imagen base o el paquete). Altas y críticas sin corrección van al informe del release. Si bloquea, la imagen queda en GHCR sin firma y `deploy.yml` la rechaza |

Un aviso nuevo sobre una dependencia de producción bloquea también PR ajenos a esa dependencia: es deliberado, la corrección es el PR de Dependabot o una actualización. Si no hay versión corregida, la excepción se declara con `config.audit.ignore` de `composer.json` (o una entrada equivalente para npm) con el identificador del aviso y su motivo en el PR, y se retira cuando haya corrección.

### Cadena del artefacto

1. El dueño pushea `vX.Y.Z` sobre un commit de `master` (`release.yml` rechaza un tag fuera de `master`).
2. `imagen`: construye `Dockerfile.prod` para `linux/amd64`, publica `ghcr.io/agrocom-developer/agrocom-api:vX.Y.Z` y toma el digest del registro. Desde ahí todo apunta al digest. Escanea, genera el SBOM, firma la imagen, adjunta el SBOM como atestación y verifica la firma como lo hará el servidor.
3. `publicar`: crea el GitHub Release (si no existe) y sube los archivos.
4. `desplegar` → `deploy.yml` en el runner del contenedor 119, con el environment `produccion-beta` (aprobación del dueño, solo tags `v*.*.*`): valida el digest, verifica la firma (`--certificate-identity https://github.com/agrocom-developer/agrocom-api/.github/workflows/release.yml@refs/tags/vX.Y.Z`, emisor `https://token.actions.githubusercontent.com`), descarga por digest, comprueba la conexión con la base, respalda, detiene la app, migra, levanta la app con `AGROCOM_IMAGEN=<repo>@<digest>`, espera `/up` y registra el digest en `~/agrocom-despliegues/` (`actual`, `anterior`, `historial.log`).

Las credenciales de GHCR del runner son el `GITHUB_TOKEN` del job (`packages: read`) en un `DOCKER_CONFIG` temporal que se borra al terminar. **Retroceso**: `deploy.yml` por `workflow_dispatch` sobre el tag anterior con su digest (de `imagen.txt` de su release o de `historial.log`); la firma se verifica igual. Si la migración dejó el esquema incompatible, se restaura antes el respaldo previo (docs/seguridad/despliegue.md).

### Rutas críticas

`.github/rutas-criticas.txt` es la lista: workflows y configuración del pipeline (`.github/`, `.gitleaks.toml`), guardarraíles de los agentes (`.claude/hooks/`, `.claude/settings.json`), migraciones, contenedores y despliegue (`docker-compose*.yml`, `Dockerfile*`, `.dockerignore`, `docker/`, `deploy/`), las compuertas de la CI en `bin/` (`verify`, `tests-afectados`, `correr-pruebas`, `probar-esquema-mariadb`) y autenticación y cuentas (`app/Dominios/Seguridad/`, `config/auth.php`, `config/sanctum.php`, `bootstrap/app.php`). `auto-merge.yml` la lee de la rama **base**, así que un PR no puede sacarse a sí mismo de la lista. Como el propio `auto-merge.yml` del PR es el que corre, un PR que lo modifique podría saltarse esa revisión; por eso la garantía real es del servidor: CODEOWNERS contiene exactamente esas rutas (lo comprueba la CI en los dos sentidos) y el ruleset de `develop` y `master` exige la aprobación de code owners. Los PR de Dependabot ya no se fusionan solos (su token es de solo lectura) y los fusiona el dueño.

### Costo en tiempo (estimado, a medir)

| Control | Dónde | Tiempo | Ruta afectada |
|---|---|---|---|
| gitleaks del PR | `seguridad.yml` (vía `ci.yml`) | 0,5 a 1 min | Check requerido, en paralelo con los jobs de Laravel |
| Auditorías de dependencias | ídem | 0,5 a 1,5 min | ídem |
| `pipeline` y `coherencia-adr` | ídem | menos de 1 min | ídem |
| CodeQL | `codeql.yml` | 3 a 8 min | Ninguna (informativo) |
| Construir y publicar la imagen | `release.yml` | 5 a 8 min | Solo tags; deja de ocurrir en el servidor |
| Trivy, SBOM y firma | `release.yml` | 2 a 4 min | Solo tags |
| Verificar y descargar por digest | `deploy.yml` | 0,5 a 1 min | Solo tags; reemplaza el build en el servidor |

Los jobs nuevos del check requerido corren en paralelo con `laravel-calidad` y las pruebas, que tardan más; el criterio es que la mediana de `laravel-tests` no suba más de 10 % y que del tag a producción (sin contar la espera de aprobación) no pase de 25 minutos. Si un control lo excede, pasa del PR al escaneo semanal.

## Alternativas descartadas

- **Seguridad informativa para siempre** (como estaba el job `seguridad`). Un control que nunca bloquea se termina ignorando; se bloquea solo donde el ruido es bajo.
- **Construir en el servidor y firmar ahí.** Pondría una clave de firma de larga duración en el contenedor que convive con servicios de terceros, y la imagen anterior seguiría sin identidad para volver atrás.
- **`aquasecurity/trivy-action` y otras acciones de terceros para las herramientas.** Cada acción es código ajeno con el token del job; los binarios oficiales con checksum fijado dan lo mismo con menos superficie.
- **`pull_request_target` para leer la lista de rutas críticas con permisos de la base.** Abre la puerta a ejecutar código del PR con secretos y token de escritura; la lista se lee por API desde la rama base y el servidor lo hace cumplir con CODEOWNERS.
- **Respaldo desde GitHub Actions.** La base compartida no es accesible desde fuera y no debe serlo; el respaldo es un timer del propio contenedor 119.

## Consecuencias

- Producción corre un digest firmado y verificado, con SBOM, y volver a una versión exacta es repetir el despliegue con su digest.
- Los PR que tocan rutas críticas (también los de agentes sobre `app/Dominios/Seguridad/`) esperan al dueño; el resto se integra solo como antes.
- Un aviso alto o crítico nuevo en una dependencia de producción detiene todas las integraciones hasta actualizar o declarar la excepción.
- El dueño mantiene fuera del repo la clave privada de `age` (perderla deja los respaldos ilegibles) y el destino externo; ningún secreto nuevo vive en GitHub: la firma usa OIDC y GHCR el `GITHUB_TOKEN`.
- Configuración que hace el dueño en la web y en el servidor: `docs/seguridad/rulesets.md` y `docs/seguridad/respaldos.md`.
