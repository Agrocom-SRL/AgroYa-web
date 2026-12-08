# Reglas de rama, tags y releases (pasos en la web)

Estos ajustes requieren permiso de administrador del repositorio, que la automatización no tiene. El dueño los activa una vez en `https://github.com/Agrocom-SRL/agroya-web`.

El repositorio vive en la organización `Agrocom-SRL`. Tras la transferencia, en la organización se revisa: que Actions esté permitido (Settings > Actions > General de la organización y del repo), que el paquete `ghcr.io/agrocom-srl/agroya-web` quede vinculado al repo y en público (punto 4), y que el repo siga público, porque en el plan Free los rulesets, CODEOWNERS obligatorio y CodeQL dependen de eso. `.github/CODEOWNERS` nombra a la cuenta `@agrocom-developer`: tiene que conservar permiso de escritura en el repo, o se cambia por un equipo de la organización.

## 1. Ruleset para `develop` y `master`

1. **Settings** > **Rules** > **Rulesets** > **New ruleset** > **New branch ruleset**.
2. **Ruleset name**: `ramas-integracion`. **Enforcement status**: `Active`.
3. **Bypass list**: `Repository admin`, con **For pull requests only**. Sirve para que el dueño fusione a mano si hace falta; el auto-merge usa `GITHUB_TOKEN`, que no es admin y respeta todas las reglas.
4. **Target branches** > **Add target** > **Include by pattern**: `develop`, y de nuevo `master`.
5. En **Branch rules** marca:
   - **Restrict deletions**.
   - **Block force pushes**.
   - **Require a pull request before merging**, con **Required approvals** en `0` y **Require review from Code Owners** marcado. `.github/CODEOWNERS` no tiene entradas (la lista de `.github/rutas-criticas.txt` está vacía por decisión del dueño, ADR 0056), así que ningún PR necesita aprobación y todos se integran solos con `laravel-tests` en verde. Si se vuelven a declarar rutas, esta regla las hace cumplir en el servidor.
   - **Require status checks to pass**: **Add checks** > escribe `laravel-tests` y selecciónalo. Deja **Require branches to be up to date before merging** desactivado (cada PR se integra por squash y el auto-merge ya espera el check del SHA de cabecera).
6. **Create**.

Efecto: nadie, ni el dueño por descuido, puede borrar `develop`/`master`, reescribir su historia ni integrar un PR con `laravel-tests` en rojo. Los controles de seguridad (`seguridad / secretos`, `dependencias`, `pipeline`, `coherencia-adr`) no se marcan aparte: entran al agregador `laravel-tests`. CodeQL es informativo y no se marca. Con la lista de rutas críticas vacía, un PR que modifica el pipeline se integra sin revisión humana; lo acotan `laravel-tests`, gitleaks y la revisión del release (ADR 0056, enmienda).

## 2. Code owners y fusión manual (hoy sin rutas)

`.github/CODEOWNERS` lista solo las rutas críticas, y la CI comprueba que coincide con `.github/rutas-criticas.txt` en los dos sentidos. Ambas están vacías hoy. Si se agregan rutas, cuando un PR las toca:

1. `auto-merge.yml` no lo fusiona: le pone la etiqueta `requiere-fusion-manual` y un comentario con los archivos.
2. El dueño lee el diff, espera `laravel-tests` en verde, aprueba (si el autor es otra cuenta) y fusiona con **Squash and merge** hacia `develop` o **Create a merge commit** hacia `master`. Si el autor es él mismo, fusiona usando el bypass de admin del punto 1.

## 3. Tags de versión y releases

Publicar un release es la aprobación del despliegue y el servidor solo acepta lo que `release.yml` firmó en un tag `vX.Y.Z` sobre `master` ([`despliegue.md`](despliegue.md)). Para que solo el dueño pueda crear esos tags y nadie pueda cambiar un release ya publicado:

1. **Settings** > **Rules** > **Rulesets** > **New ruleset** > **New tag ruleset**. **Ruleset name**: `tags-de-version`. **Enforcement status**: `Active`.
2. **Bypass list**: `Repository admin` (siempre).
3. **Target tags** > **Include by pattern**: `v*`.
4. Marca **Restrict creations**, **Restrict updates**, **Restrict deletions** y **Block force pushes**. **Create**.
5. **Settings** > **General** > **Releases**: marca **Enable release immutability**. Un release publicado ya no puede cambiar sus archivos ni mover su tag.

Cualquier cuenta con escritura puede publicar un borrador; con este ruleset, ese borrador solo puede venir de un tag que creó el dueño.

Si existe el environment `produccion-beta` de la configuración anterior, ya no lo usa ningún workflow: **Settings** > **Environments** > `produccion-beta` > **Delete environment**.

## 4. Paquete de GHCR y runners

El primer `release.yml` crea el paquete `ghcr.io/agrocom-srl/agroya-web`. Después, en **Packages** > `agroya-web` > **Package settings**:

- **Manage Actions access**: el repositorio `agroya-web` con rol **Write** (lo usa `release.yml` para publicar). Si el paquete se creó vinculado al repositorio, ya figura.
- En una organización, **Change visibility** > **Public** aparece trabado («Setting is disabled by organization administrators») hasta habilitarlo primero a nivel de organización: [github.com/organizations/Agrocom-SRL/settings/packages](https://github.com/organizations/Agrocom-SRL/settings/packages) > **Package creation** > marca **Public** > **Save**. Recién después la opción del paquete deja de estar trabada.
- **Danger Zone** > **Change visibility** > **Public** (recomendado). El servidor descarga la imagen sin credenciales; la integridad no depende de la visibilidad sino de la firma, que el servidor verifica. Si queda privado, el servidor necesita el token de solo lectura de [`despliegue.md`](despliegue.md#token-opcional).

**Settings** > **Actions** > **Runners** tiene que estar vacío: ningún workflow usa runners propios y `verificar-pipeline` falla si alguno lo pide. Retirar el runner del contenedor 119: [`despliegue.md`](despliegue.md#1-retirar-el-runner-de-github).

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
- Un push de tag `vX.Y.Z` corre `release.yml` y deja el release **en borrador**; el servidor no despliega hasta que se publica.
- Crear un tag `v*` con una cuenta que no es admin es rechazado.
- Editar los archivos de un release publicado es rechazado.
- Un PR que toca `.github/` se fusiona solo con `laravel-tests` en verde (lista de rutas críticas vacía).
