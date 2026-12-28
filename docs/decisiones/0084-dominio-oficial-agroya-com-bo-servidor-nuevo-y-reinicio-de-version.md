# ADR 0084 — Dominio oficial `agroya.com.bo`, servidor nuevo por WireGuard y reinicio de la numeración en v1.0.0

**Estado:** Aceptada · **Fecha:** 2026-12-15 · **Decide:** el dueño · **Relacionada con:** ADR 0017 (despliegue en el LXC 119; modificado aquí en el servidor y en el dominio), ADR 0056 (releases firmados y despliegue por consulta; sin cambios), ADR 0055 (MariaDB en otro contenedor), ADR 0082 (código de verificación por WhatsApp). **Sustituye** la decisión del 2026-12-11, registrada en `docs/seguridad/puesta-en-marcha.md` § 5 y en la bitácora de despliegues (v2.2.0), que fijaba `drones.agrocom.com.bo` como dominio de producción. En el repositorio `AgroYa` lo acompaña un ADR propio que referencia a este.

> **Enmienda (2026-12-22, el dueño):** producción se sirve en **`https://app.agroya.com.bo`**: panel, API, socket y páginas legales. Donde este ADR fija `agroya.com.bo` como host de la aplicación (`APP_URL`, `CORS_ALLOWED_ORIGINS`, `REVERB_ALLOWED_ORIGINS`, `LEGAL_SITIO`, `API_BASE_URL`, `REVERB_HOST`) se lee `app.agroya.com.bo`. El dominio raíz es otro sitio. El resto de la decisión no cambia.

## Contexto

- El 2026-12-11 el dueño fijó `drones.agrocom.com.bo` como dominio de producción (panel, API y socket). Con ese dominio no se pudo habilitar el código de autenticación por WhatsApp (ADR 0082), que es el único ingreso de las apps.
- `agroya.com.bo` es el dominio propio del producto. Verificado el 2026-12-15: su DNS está en Cloudflare y el registro A apunta a un hosting compartido de Hostinger (`82.112.247.17`), no a un servidor de esta aplicación.
- Producción se muda a otro servidor físico, al que el equipo llega por una VPN WireGuard. Según el dueño es equivalente al actual: un contenedor de Proxmox, con la MariaDB en otro contenedor, y el mismo despliegue por timer que consulta los releases firmados.
- El repositorio tiene los tags `v1.6.0`, `v2.0.0`, `v2.0.1`, `v2.1.0`, `v2.2.0` y `v2.2.1`, y releases publicados de `v2.0.0` a `v2.2.1` (`v1.6.0` no tiene release). Todos corresponden a la beta en el dominio anterior.

## Decisión

1. **El dominio oficial de producción es `https://agroya.com.bo`**: panel, API y socket en el mismo host, sin subdominio `api.`. `APP_URL=https://agroya.com.bo`, `REVERB_ALLOWED_ORIGINS=agroya.com.bo` y el valor por defecto de `LEGAL_SITIO` es `https://agroya.com.bo`. El sitio de la empresa (`LEGAL_SITIO_EMPRESA`, `https://agrocom.com.bo`) no cambia. Las apps usan `API_BASE_URL=https://agroya.com.bo`, `REVERB_HOST=agroya.com.bo` y `REVERB_PORT=443`.
2. **Producción se muda al servidor nuevo**, un contenedor de Proxmox al que el equipo accede por WireGuard, con la MariaDB en otro contenedor. El mecanismo de despliegue no cambia (ADR 0056): timer cada 5 minutos, release publicado, firma verificada, imagen por digest. La configuración que debe tener está en `docs/seguridad/puesta-en-marcha.md` § «Mudanza al servidor nuevo». Las claves y la configuración de la VPN no se guardan en el repositorio.
3. **Siguen sin definir** y no se suponen: la IP del servidor, su sistema operativo, si la MariaDB es la actual u otra, dónde termina el TLS de `agroya.com.bo` y cómo entra el tráfico público a un servidor que se alcanza por VPN. Figuran como `<POR COMPLETAR>` en el runbook. El registro A en Cloudflare está pendiente de cambiar.
4. **La numeración de versiones se reinicia en `v1.0.0`**, por ser el primer release en el dominio oficial. Se borran los tags `v1.6.0` a `v2.2.1` y los releases `v2.0.0` a `v2.2.1`. Lo hace el dueño (cuenta admin), no un agente ni un workflow. El historial de commits no se toca.
5. **No se reescribe la historia de los documentos.** Las entradas de la bitácora y los ADR anteriores conservan los números `v2.x` y el dominio anterior tal como ocurrieron, con una nota fechada que remite a este ADR.

## Qué puede romper el reinicio en v1.0.0 (revisado el 2026-12-15)

Revisión de `.github/workflows/release.yml`, `deploy/servidor/desplegar`, `docs/seguridad/rulesets.md`, `docs/seguridad/despliegue.md` y consulta de solo lectura a GitHub y GHCR.

| Punto | Resultado |
|---|---|
| `desplegar` y una versión «menor» | **No bloquea.** El script no ordena versiones: compara el tag objetivo con `actual-tag` solo por igualdad, y el objetivo sale de `--version`, de `fijada` o de `GET /releases/latest`. `v1.0.0` después de `v2.2.1` es un tag distinto y se despliega. |
| Estado en el servidor (`actual-tag`, `fijada`, `fallido`, `versiones/`) | En el servidor nuevo `~/agroya-despliegues/` nace vacío: nada choca. En el **servidor actual** sí importa: sin fijación, el timer desplegaría `v1.0.0` solo en cuanto se publique; con `fijada` en un `v2.x`, falla cada 5 minutos con salida `4` (release inexistente) y dispara `agroya-desplegar-fallo.service`. Hay que detener `agroya-desplegar.timer` en el servidor actual **antes** de borrar los releases. `versiones/v2.*` y los `pre-v2.*.sql` no estorban: son carpetas y archivos con otro nombre y rotan solos. |
| Rollback | Borrados los releases, `desplegar --version v2.x` deja de funcionar (no hay archivos que descargar ni verificar). Después del reinicio no hay vuelta a un `v2.x` por el mecanismo normal; la vuelta atrás es otro release `v1.0.x`. |
| «Último release» de GitHub | `desplegar` sigue `releases/latest`. Si `v1.0.0` se publicara con algún `v2.x` todavía publicado, GitHub podría seguir dando el `v2.x` como último. Por eso los releases viejos se borran **antes** de publicar `v1.0.0`, y se publica con `--latest`. Entre el borrado y la publicación, `releases/latest` responde 404 y el script sale con 0 («nada que desplegar»). |
| Imagen en GHCR | El paquete `ghcr.io/agrocom-srl/agroya-web` tiene los tags `v2.0.0`, `v2.0.1`, `v2.1.0`, `v2.2.0` y `v2.2.1`, con sus firmas. **No hay `v1.0.0` ni ningún `v1.x`**: no hay colisión. Las imágenes `v2.x` pueden quedar (nada las referencia sin su release) o las borra el dueño desde el paquete. Aunque existiera una etiqueta igual, el servidor despliega por digest y exige la firma de `release.yml@refs/tags/<tag>` sobre ese digest. |
| Firma (cosign) | La identidad es `…/release.yml@refs/tags/v1.0.0`. Nunca se firmó nada con esa identidad (la firma empezó en `v2.0.0`), así que no queda una firma anterior válida para ese tag. |
| Ruleset de tags | `rulesets.md` § 3 describe el ruleset `tags-de-version` (crear, actualizar y borrar `v*` solo para admin). Consultado por la API el 2026-12-15, el repositorio tiene **un solo ruleset**, `protected-branches`, de ramas (`master`, `develop`): **no hay ruleset de tags activo**. Nada impide borrar los tags; tampoco nada los protege. Si el dueño lo activa, borra los tags con la cuenta admin (bypass) y lo deja activo para `v1.0.0`. |
| Inmutabilidad de releases | `GET /repos/…/immutable-releases` responde `enabled: false` y los cinco releases tienen `immutable: false`: se pueden borrar y sus tags no quedan reservados. **Orden obligado:** primero borrar tags y releases viejos, después (si se quiere) activar la inmutabilidad. Activarla antes puede impedir reutilizar un nombre de tag; se confirma en la documentación vigente de GitHub antes de activarla. |
| `release.yml` | No depende de tags anteriores. Exige que el commit del tag esté en `master`. `--generate-notes` sin tag previo arma las notas con toda la historia; se revisan y se recortan en el borrador. |
| `APP_VERSION` y otros números | No hay versión en `composer.json` ni en `package.json`, ni changelog (`.gitattributes` nombra un `CHANGELOG.md` que no existe). `APP_VERSION` es opcional, solo pinta el pie del panel y `desplegar` no la escribe: si `~/agroya-web.env` la tiene con un `v2.x` puesto a mano, se cambia a `v1.0.0` o se vacía. |
| Documentos | Las referencias a `v2.x` en `docs/seguridad/` son historia y se quedan. `docs/gestion/plan_homogeneizacion_panel.md` nombra un «tag `v1.0.0`» anterior, que ya no existe: desde el reinicio, `v1.0.0` es el primer release en `agroya.com.bo`. |
| Código | **Ningún cambio de código es necesario** para que `v1.0.0` funcione. |
| Migración que vacía la beta | `2027_01_13_100100_vacia_los_datos_de_la_beta` corre una vez por base. Si `v1.0.0` la incluye y la base del servidor nuevo es un volcado en el que todavía no corrió, borra los datos al desplegar (`docs/seguridad/despliegue.md`, «Vaciado único de la beta»). |

## Orden de ejecución del reinicio (dueño, cuenta admin)

1. Fusionar a `master` lo que formará `v1.0.0` (PR de release `develop` → `master`).
2. En el servidor actual (LXC 119): `systemctl disable --now agroya-desplegar.timer`.
3. Borrar los cinco releases (`v2.0.0` a `v2.2.1`) y después los seis tags (`v1.6.0` a `v2.2.1`) del remoto; borrar también los tags locales en cada clon (`git fetch --prune --prune-tags`), para que nadie los vuelva a subir.
4. Opcional: borrar las versiones `v2.x` del paquete de GHCR; revisar el ruleset de tags y la inmutabilidad (`rulesets.md` § 3).
5. Con el servidor nuevo listo (runbook, puntos 1 a 13), pushear `v1.0.0` sobre `master`, esperar `release.yml`, revisar el borrador y publicarlo con `--latest`.
6. En el servidor nuevo: instalar scripts y unidades desde el release `v1.0.0`, `desplegar --simular` y activar el timer (`despliegue.md` §§ 5 a 7).
7. Entrada nueva en `docs/seguridad/bitacora-despliegues.md` para `v1.0.0`.

## Consecuencias

- Las apps tienen que compilarse con el host nuevo; un binario con `drones.agrocom.com.bo` deja de funcionar cuando ese host se apague. El PR de la app no entra a `develop` antes que este.
- Los términos y la política de privacidad muestran `agroya.com.bo` como sitio del servicio (salvo que la empresa cargue otra URL pública en el panel o `LEGAL_SITIO` diga otra cosa).
- Mientras el registro A apunte a Hostinger, `https://agroya.com.bo` no sirve esta aplicación.
- Queda por decidir qué pasa con el LXC 119 y con `drones.agrocom.com.bo` después de la mudanza (apagado, redirección o baja).
- Se pierde la vuelta atrás a los `v2.x` y sus notas de release; el historial de commits y la bitácora los conservan.
