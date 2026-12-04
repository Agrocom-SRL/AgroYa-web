# Seguridad del repositorio y de la API

Este directorio describe los controles de seguridad vigentes. La política de reporte está en [`SECURITY.md`](../../SECURITY.md).

| Documento | Contenido |
|---|---|
| [`rulesets.md`](rulesets.md) | Reglas de rama y del environment que el dueño activa en la web de GitHub |
| [`ci-cd.md`](ci-cd.md) | Workflows, controles de seguridad del CI, permisos, acciones y herramientas fijadas, Dependabot, rutas críticas, runner propio |
| [`despliegue.md`](despliegue.md) | Despliegue por digest firmado, respaldo previo a migrar, base de datos, rollback y respaldos de cuentas eliminadas |
| [`respaldos.md`](respaldos.md) | Respaldo programado cifrado (RPO 6 h, RTO 2 h), instalación en el servidor y prueba mensual de restauración |
| [`autenticacion.md`](autenticacion.md) | Tipos de cuenta, verificación de identidad, eliminación de cuenta, límite de intentos del login y vigencia de los tokens |
| [`correo.md`](correo.md) | Servidor de correo configurable desde el panel, contraseña de aplicación, correo de prueba y recuperación del acceso del panel |

## Hechos de contexto

- El repositorio es público en GitHub. Nada que viva en él es secreto: las credenciales viven en `~/agrocom-api.env` del runner; la firma de las imágenes usa el OIDC de GitHub Actions y la clave privada de los respaldos vive fuera del servidor.
- El dueño es una cuenta personal, por lo que el auto-merge usa `GITHUB_TOKEN`. La única revisión obligatoria es la del dueño en las rutas críticas (ADR 0056).
- El runner self-hosted solo ejecuta el workflow de despliegue, sobre un tag, y no construye imágenes.
