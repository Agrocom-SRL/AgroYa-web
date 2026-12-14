# Seguridad del repositorio y de la API

Este directorio describe los controles de seguridad vigentes. La política de reporte está en [`SECURITY.md`](../../SECURITY.md).

| Documento | Contenido |
|---|---|
| [`rulesets.md`](rulesets.md) | Reglas de rama, de tags y de releases que el dueño activa en la web de GitHub |
| [`ci-cd.md`](ci-cd.md) | Workflows, controles de seguridad del CI, permisos, acciones y herramientas fijadas, Dependabot, lista de rutas críticas (vacía), sin runner propio |
| [`puesta-en-marcha.md`](puesta-en-marcha.md) | Runbook en orden para levantar producción desde cero o al cambiar de hosting: requisitos, `.env` completo, credencial de Firebase, exposición a internet (dominio `drones.agrocom.com.bo`), traslado, mudanza al servidor nuevo y verificación final |
| [`bitacora-despliegues.md`](bitacora-despliegues.md) | Registro de cada despliegue real a producción con sus pasos manuales y si se repiten en el servidor nuevo; guía para la mudanza |
| [`despliegue.md`](despliegue.md) | Despliegue por consulta de releases firmados, instalación en el contenedor 119, respaldo previo a migrar, base de datos, rollback y respaldos de cuentas eliminadas |
| [`respaldos.md`](respaldos.md) | Respaldo programado cifrado (RPO 6 h, RTO 2 h), instalación en el servidor y prueba mensual de restauración |
| [`autenticacion.md`](autenticacion.md) | Tipos de cuenta, verificación de identidad, eliminación de cuenta, límite de intentos del login y vigencia de los tokens |
| [`correo.md`](correo.md) | Servidor de correo configurable desde el panel, contraseña de aplicación, correo de prueba y recuperación del acceso del panel |

## Hechos de contexto

- El repositorio es público en GitHub. Nada que viva en él es secreto: las credenciales viven en `~/agroya-web.env` del usuario del despliegue en el contenedor 119; la firma de las imágenes usa el OIDC de GitHub Actions y la clave privada de los respaldos vive fuera del servidor.
- El dueño es una cuenta personal, por lo que el auto-merge usa `GITHUB_TOKEN`. No hay revisión humana obligatoria en los PR: la lista de rutas críticas está vacía por decisión del dueño (ADR 0056); el release lo publica el dueño.
- No hay runner propio: GitHub no tiene acceso a producción. El contenedor 119 consulta el último release publicado y despliega solo lo que firmó `release.yml`; publicar el borrador es la aprobación.
