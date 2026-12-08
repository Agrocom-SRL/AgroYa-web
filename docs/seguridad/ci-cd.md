# CI/CD

El porqué de cada control y su estado están en el [ADR 0056](../decisiones/0056-seguridad-del-pipeline.md).

## Workflows

| Workflow | Disparo | Runner | Qué hace |
|---|---|---|---|
| `ci.yml` | PR a `develop`/`master`, noche, a mano | GitHub | Calidad, esquema MariaDB, pruebas y `seguridad.yml`; el agregador `laravel-tests` es el check requerido |
| `seguridad.yml` | Desde `ci.yml`, lunes, a mano | GitHub | Secretos, dependencias, cadena del pipeline y coherencia de los ADR |
| `codeql.yml` | PR, lunes, a mano | GitHub | CodeQL de los workflows y del JavaScript del panel (informativo) |
| `auto-merge.yml` | PR | GitHub | Fusiona cuando `laravel-tests` está en verde, sin excepción por ruta |
| `release.yml` | Tag `vX.Y.Z` en `master` | GitHub | Construye, escanea, describe (SBOM) y firma la imagen; crea el GitHub Release en borrador con los archivos del servidor y su `SHA256SUMS` firmado |

Ningún workflow despliega. Publicar el borrador es la aprobación: el contenedor 119 consulta el último release publicado, verifica las firmas y despliega por digest (`deploy/servidor/desplegar`, [`despliegue.md`](despliegue.md)).

## Controles de seguridad

Corren en cada PR dentro del check requerido `laravel-tests`, en paralelo con las pruebas:

- **`secretos`**: gitleaks (versión y SHA-256 del binario fijados) sobre los commits del PR; de noche, cada lunes y a mano, sobre todo el historial. `.gitleaks.toml` parte de las reglas por defecto y exceptúa solo valores ficticios concretos de `tests/`.
- **`dependencias`**: `composer audit --locked --no-dev` falla con avisos `high` o `critical` (un aviso todavía sin severidad sale como advertencia); `npm audit --omit=dev --audit-level=high --package-lock-only` falla igual. Las auditorías con dependencias de desarrollo son informativas.
- **`pipeline`**: `.github/scripts/verificar-pipeline` y `actionlint` (con shellcheck). Falla si una acción se referencia por etiqueta, si un workflow no declara `permissions`, si alguno usa `pull_request_target`, si algún workflow pide un runner `self-hosted`, si `id-token: write` aparece fuera de `release.yml`, si una descarga no se verifica con `sha256sum --check`, si una imagen de `Dockerfile.prod` o de `docker-compose.prod.yml` no va por digest, si el compose de producción construye algo o si CODEOWNERS y `.github/rutas-criticas.txt` difieren.
- **`coherencia-adr`**: `.github/scripts/verificar-afirmaciones-adr` contra `.github/afirmaciones-adr.tsv`.

Un fallo semanal abre o actualiza un issue con la etiqueta `seguridad-semanal`.

## Permisos

Cada workflow declara `permissions: contents: read` (o menos) a nivel de workflow y cada job pide solo lo que usa: `auto-merge` escritura de contenidos, PR e issues; `release / imagen` `packages: write` e `id-token: write`; `release / publicar` `contents: write`. Ningún workflow usa `pull_request_target`, de modo que el código de un fork nunca corre con permisos de escritura ni con secretos. Los `actions/checkout` usan `persist-credentials: false`; `auto-merge` no hace checkout.

## Acciones y herramientas fijadas

Toda acción externa se referencia por el SHA del commit de una versión concreta, con la versión en un comentario:

```yaml
- uses: actions/checkout@fbc6f3992d24b796d5a048ff273f7fcc4a7b6c09 # v5.1.0
```

El hash se obtiene con `gh api repos/<dueño>/<repo>/git/ref/tags/<tag>`; si el objeto es de tipo `tag` (etiqueta anotada), se resuelve con `gh api repos/<dueño>/<repo>/git/tags/<sha>` hasta el commit. Las herramientas (gitleaks, actionlint, cosign, Syft, Trivy) se descargan de su release oficial por versión exacta y se verifican con `sha256sum --check` antes de ejecutarlas; el SHA-256 sale del archivo de checksums de esa release. Las imágenes base van con etiqueta y digest.

## Dependabot

`.github/dependabot.yml` revisa `composer`, `npm`, `github-actions` (incluida la acción compuesta de `.github/actions/`), `docker` y `docker-compose` cada lunes, apunta a `develop`, agrupa las actualizaciones menores y de parche, usa el prefijo de commit `actualiza` y espera de 5 a 7 días antes de proponer una versión recién publicada (las de seguridad no esperan). Sus PR corren con token de solo lectura: el dueño los fusiona. Una herramienta descargada (versión y SHA-256 en el workflow) se actualiza a mano.

## Rutas críticas

`.github/rutas-criticas.txt` está vacía por decisión del dueño (2026-12-08): ningún PR se retiene por ruta y todo PR con `laravel-tests` en verde se fusiona solo, incluso si toca el pipeline, los hooks o `deploy/`. El mecanismo sigue: `auto-merge.yml` lee la lista de la rama base y, si tuviera rutas, etiquetaría `requiere-fusion-manual` a los PR que las toquen; `.github/CODEOWNERS` debe coincidir con la lista (lo comprueba `verificar-pipeline`). Riesgo aceptado y mitigaciones en la enmienda del ADR 0056.

## Sin runner propio

Ningún workflow corre en un runner propio (ADR 0056, riesgo SEC-5): un runner dentro del servidor de producción ejecuta lo que GitHub le mande con los permisos de su usuario, que en el contenedor 119 equivalen a `root` por el grupo `docker`. GitHub no tiene acceso a producción; el servidor consulta y despliega solo releases firmados.

- `verificar-pipeline` falla si un workflow pide `self-hosted`.
- Los workflows corren en runners de GitHub y ninguno usa `pull_request_target`.
- La única entrada del servidor son los archivos del release, y no usa ninguno sin verificar antes la firma de `SHA256SUMS` contra la identidad `release.yml@refs/tags/<tag>` de este repositorio.
- Los valores de contexto controlables por quien crea el tag (`github.ref_name`) entran a los scripts de `release.yml` por variable de entorno, nunca interpolados en el cuerpo del script.
