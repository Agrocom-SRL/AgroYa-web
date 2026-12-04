# Reglas de rama y environment (pasos en la web)

Estos ajustes requieren permiso de administrador del repositorio, que la automatización no tiene. El dueño los activa una vez en `https://github.com/agrocom-developer/agrocom-api`.

## 1. Ruleset para `develop` y `master`

1. **Settings** > **Rules** > **Rulesets** > **New ruleset** > **New branch ruleset**.
2. **Ruleset name**: `ramas-integracion`. **Enforcement status**: `Active`.
3. **Bypass list**: `Repository admin`, con **For pull requests only**. Sirve para que el dueño fusione un PR propio que toca rutas críticas (nadie aprueba su propio PR); el auto-merge usa `GITHUB_TOKEN`, que no es admin y respeta todas las reglas.
4. **Target branches** > **Add target** > **Include by pattern**: `develop`, y de nuevo `master`.
5. En **Branch rules** marca:
   - **Restrict deletions**.
   - **Block force pushes**.
   - **Require a pull request before merging**, con **Required approvals** en `0` y **Require review from Code Owners** marcado. Un PR que no toca rutas de `.github/CODEOWNERS` se integra solo; uno que toca alguna (son exactamente las de `.github/rutas-criticas.txt`, ADR 0056) necesita la aprobación del dueño, que luego lo fusiona.
   - **Require status checks to pass**: **Add checks** > escribe `laravel-tests` y selecciónalo. Deja **Require branches to be up to date before merging** desactivado (cada PR se integra por squash y el auto-merge ya espera el check del SHA de cabecera).
6. **Create**.

Efecto: nadie, ni el dueño por descuido, puede borrar `develop`/`master`, reescribir su historia ni integrar un PR con `laravel-tests` en rojo. Los controles de seguridad (`seguridad / secretos`, `dependencias`, `pipeline`, `coherencia-adr`) no se marcan aparte: entran al agregador `laravel-tests`. CodeQL es informativo y no se marca. Un PR que toca rutas críticas no se integra sin el dueño aunque alguien modifique `auto-merge.yml` en ese mismo PR.

## 2. Code owners y fusión manual

`.github/CODEOWNERS` lista solo las rutas críticas, y la CI comprueba que coincide con `.github/rutas-criticas.txt` en los dos sentidos. Cuando un PR las toca:

1. `auto-merge.yml` no lo fusiona: le pone la etiqueta `requiere-fusion-manual` y un comentario con los archivos.
2. El dueño lee el diff, espera `laravel-tests` en verde, aprueba (si el autor es otra cuenta) y fusiona con **Squash and merge** hacia `develop` o **Create a merge commit** hacia `master`. Si el autor es él mismo, fusiona usando el bypass de admin del punto 1.

## 3. Environment `produccion-beta` con aprobación

1. **Settings** > **Environments** > `produccion-beta` (créalo si no existe).
2. **Required reviewers**: agrega a `agrocom-developer`. El despliegue queda en espera hasta que lo apruebes en la pestaña **Actions** del run.
3. **Deployment branches and tags** > **Selected branches and tags** > **Add deployment branch or tag rule** > tipo **Tag**, patrón `v*.*.*`. El retroceso por **Run workflow** también se hace sobre un tag.
4. **Secrets**: ninguno. La firma usa el OIDC del workflow y GHCR el `GITHUB_TOKEN`; si en el futuro hiciera falta un secreto de despliegue, va aquí y no en secretos de repositorio.

## 4. Paquete de GHCR

El primer `release.yml` crea el paquete `ghcr.io/agrocom-developer/agrocom-api`. Después, en **Packages** > `agrocom-api` > **Package settings**:

- **Manage Actions access**: el repositorio `agrocom-api` con rol **Write** (lo usa `release.yml` para publicar y `deploy.yml` para leer). Si el paquete se creó vinculado al repositorio, ya figura.
- **Visibility**: puede quedar privado; el runner descarga con el `GITHUB_TOKEN` del job.

## 5. Ajustes de Actions

**Settings** > **Actions** > **General**:

- **Fork pull request workflows from outside collaborators**: `Require approval for all outside collaborators`.
- **Workflow permissions**: `Read repository contents and packages permissions`. Cada workflow declara además sus permisos y cada job pide lo suyo. Marca **Allow GitHub Actions to create and approve pull requests** solo si Dependabot no puede abrir PR sin ella.
- **Actions permissions**: `Allow ... select actions` con `actions/*`, `github/codeql-action/*` y `shivammathur/setup-php` permitidos, y **Require actions to be pinned to a full-length commit SHA** marcado. Las herramientas (gitleaks, actionlint, cosign, Syft, Trivy) no son acciones: se descargan con checksum fijado.

## 6. Escaneo y alertas

**Settings** > **Advanced Security** (o **Code security**): activar **Dependabot alerts**, **Dependabot security updates**, **Secret scanning** y **Push protection**. Activar **Private vulnerability reporting** para que funcione el reporte descrito en `SECURITY.md`. En **Code scanning** no activar el *default setup* de CodeQL: el análisis lo hace `.github/workflows/codeql.yml`, y GitHub rechaza las dos configuraciones a la vez.

## Verificación

- Intentar `git push --force origin develop` debe ser rechazado.
- Un PR con `laravel-tests` en rojo no se integra.
- Un push de tag `vX.Y.Z` corre `release.yml` y deja el job `desplegar` en estado **Waiting** hasta la aprobación.
- Un PR que toca `.github/` queda con la etiqueta `requiere-fusion-manual` y sin fusionar aunque `laravel-tests` esté en verde.
