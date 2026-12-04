# CI/CD

El porqué de cada control y su estado están en el [ADR 0056](../decisiones/0056-seguridad-del-pipeline.md).

## Workflows

| Workflow | Disparo | Runner | Qué hace |
|---|---|---|---|
| `ci.yml` | PR a `develop`/`master`, noche, a mano | GitHub | Calidad, esquema MariaDB, pruebas y `seguridad.yml`; el agregador `laravel-tests` es el check requerido |
| `seguridad.yml` | Desde `ci.yml`, lunes, a mano | GitHub | Secretos, dependencias, cadena del pipeline y coherencia de los ADR |
| `codeql.yml` | PR, lunes, a mano | GitHub | CodeQL de los workflows y del JavaScript del panel (informativo) |
| `auto-merge.yml` | PR | GitHub | Fusiona cuando `laravel-tests` está en verde, salvo rutas críticas |
| `release.yml` | Tag `vX.Y.Z` en `master` | GitHub | Construye, escanea, describe (SBOM) y firma la imagen; publica el GitHub Release; llama a `deploy.yml` |
| `deploy.yml` | Desde `release.yml`, o a mano sobre un tag (retroceso) | Self-hosted, contenedor 119 | Verifica la firma, descarga por digest, respalda, migra y levanta ([`despliegue.md`](despliegue.md)) |

## Controles de seguridad

Corren en cada PR dentro del check requerido `laravel-tests`, en paralelo con las pruebas:

- **`secretos`**: gitleaks (versión y SHA-256 del binario fijados) sobre los commits del PR; de noche, cada lunes y a mano, sobre todo el historial. `.gitleaks.toml` parte de las reglas por defecto y exceptúa solo valores ficticios concretos de `tests/`.
- **`dependencias`**: `composer audit --locked --no-dev` falla con avisos `high` o `critical` (un aviso todavía sin severidad sale como advertencia); `npm audit --omit=dev --audit-level=high --package-lock-only` falla igual. Las auditorías con dependencias de desarrollo son informativas.
- **`pipeline`**: `.github/scripts/verificar-pipeline` y `actionlint` (con shellcheck). Falla si una acción se referencia por etiqueta, si un workflow no declara `permissions`, si alguno usa `pull_request_target`, si `self-hosted` aparece fuera de `deploy.yml` o sin su guarda de repositorio, si `id-token: write` aparece fuera de `release.yml`, si una descarga no se verifica con `sha256sum --check`, si una imagen de `Dockerfile.prod` o de `docker-compose.prod.yml` no va por digest, si el compose de producción construye algo o si CODEOWNERS y `.github/rutas-criticas.txt` difieren.
- **`coherencia-adr`**: `.github/scripts/verificar-afirmaciones-adr` contra `.github/afirmaciones-adr.tsv`.

Un fallo semanal abre o actualiza un issue con la etiqueta `seguridad-semanal`.

## Permisos

Cada workflow declara `permissions: contents: read` (o menos) a nivel de workflow y cada job pide solo lo que usa: `auto-merge` escritura de contenidos, PR e issues; `release / imagen` `packages: write` e `id-token: write`; `release / publicar` `contents: write`; `deploy` `packages: read`. Ningún workflow usa `pull_request_target`, de modo que el código de un fork nunca corre con permisos de escritura ni con secretos. Los `actions/checkout` usan `persist-credentials: false`; `auto-merge` no hace checkout.

## Acciones y herramientas fijadas

Toda acción externa se referencia por el SHA del commit de una versión concreta, con la versión en un comentario:

```yaml
- uses: actions/checkout@fbc6f3992d24b796d5a048ff273f7fcc4a7b6c09 # v5.1.0
```

El hash se obtiene con `gh api repos/<dueño>/<repo>/git/ref/tags/<tag>`; si el objeto es de tipo `tag` (etiqueta anotada), se resuelve con `gh api repos/<dueño>/<repo>/git/tags/<sha>` hasta el commit. Las herramientas (gitleaks, actionlint, cosign, Syft, Trivy) se descargan de su release oficial por versión exacta y se verifican con `sha256sum --check` antes de ejecutarlas; el SHA-256 sale del archivo de checksums de esa release. Las imágenes base van con etiqueta y digest.

## Dependabot

`.github/dependabot.yml` revisa `composer`, `npm`, `github-actions` (incluida la acción compuesta de `.github/actions/`), `docker` y `docker-compose` cada lunes, apunta a `develop`, agrupa las actualizaciones menores y de parche, usa el prefijo de commit `actualiza` y espera de 5 a 7 días antes de proponer una versión recién publicada (las de seguridad no esperan). Sus PR corren con token de solo lectura: el dueño los fusiona. Una herramienta descargada (versión y SHA-256 en el workflow) se actualiza a mano.

## Rutas críticas

`.github/rutas-criticas.txt` lista las rutas que no se fusionan solas: pipeline, guardarraíles de los agentes, migraciones, contenedores y despliegue, compuertas de la CI en `bin/` y autenticación. `auto-merge.yml` la lee de la rama base; si el PR toca alguna, lo etiqueta `requiere-fusion-manual` y no lo fusiona. `.github/CODEOWNERS` tiene las mismas rutas para que el ruleset lo haga cumplir ([`rulesets.md`](rulesets.md)).

## Runner self-hosted

El runner del contenedor 119 solo ejecuta `deploy.yml`:

- Llega por `release.yml` (push de un tag `v*.*.*`, que un fork no puede hacer) o por `workflow_dispatch` de alguien con escritura; el job exige que la referencia sea un tag.
- El job tiene la guarda `if: github.repository == 'agrocom-developer/agrocom-api'`.
- Los workflows que corren en PR usan runners de GitHub.
- Ningún workflow usa `pull_request_target`.
- Los valores de contexto controlables por quien crea el tag o lanza el workflow (`github.ref_name`, el digest) entran a los scripts por variable de entorno, nunca interpolados en el cuerpo del script, y el digest se valida con una expresión regular antes de usarse.
