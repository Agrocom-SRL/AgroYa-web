# AgroYa-web — API y administración de AgroYa

**AgroYa** es un marketplace de fumigación con drones donde el precio se negocia. **Agrocom SRL** es la empresa titular y detrás del producto. Este repositorio es el servidor: la API REST, el motor del marketplace y el panel web de administración.

## 1. Qué es AgroYa

Un cliente que necesita fumigar un cultivo publica una **solicitud** sobre su propiedad con un **precio por hectárea**. Los proveedores (operadores propios de Agrocom, operadores independientes y dueños de drones) la ven en un mapa y aceptan el precio o contraofertan con su dron. El cliente compara, negocia por rondas y elige una oferta; al aceptarla, la solicitud queda adjudicada y se abren el contacto y el chat. Al terminar, cada parte califica a la otra. Los drones cumplen el papel del vehículo.

| Parte | Dónde actúa | Qué hace |
|---|---|---|
| **Cliente** | App móvil `cliente` | Registra propiedades, publica solicitudes, compara y elige ofertas, conversa, marca «Trabajo terminado» o rescinde, y califica |
| **Operador y proveedor** | App móvil `operador` | Ve el mapa de solicitudes abiertas, ofrece, contraoferta, consulta sus trabajos adjudicados, conversa, rescinde y califica |
| **Administrador y soporte** | Panel web | Aprueba cuentas y drones, modera calificaciones, atiende reclamos y tickets, configura parámetros y mira métricas |

Qué hace la plataforma: conecta a las partes, valida las cuentas, registra el acuerdo del precio, el estado y el resultado, y avisa de los cambios. Qué no hace: **no cobra ni procesa pagos, no calcula comisión** y no registra lo que ocurre en el lote, que las partes acuerdan en persona. Al terminar muestra el monto acordado (hectáreas solicitadas por precio acordado) como monto a pagar fuera de la app. Cada app admite un solo tipo de cuenta y la cuenta opera en el mercado solo cuando un administrador la aprueba.

## 2. Los dos repositorios

| Repositorio | Qué contiene |
|---|---|
| [`AgroYa-web`](https://github.com/Agrocom-SRL/AgroYa-web) (este) | API REST y motor del marketplace con la máquina de estados de la solicitud, panel web de administración, contrato de API `docs/api/openapi.yaml`, avisos y notificaciones push (FCM) y tiempo real con Reverb |
| [`AgroYa`](https://github.com/Agrocom-SRL/AgroYa) | Apps móviles en Flutter, una sola base de código con dos flavors: `cliente` («AgroYa») y `operador` («AgroYa Operador»). Ambas son en línea y consumen el contrato de este repo |

El servidor decide las reglas (estados, rondas, vigencias, montos, penalización, aprobaciones); las apps muestran lo que el servidor entrega y envían la respuesta. El contrato de API vive aquí y las apps lo consumen sin editarlo.

## 3. Funciones por módulo

Cada módulo de `app/Dominios/` escribe solo sus tablas y se comunica con los demás por contratos y eventos.

| Módulo | Función |
|---|---|
| `Solicitudes` | Clientes, propiedades (terrenos), cultivos y contactos de referencia; crear, publicar, cancelar y finalizar solicitudes; máquina de estados de la solicitud; consulta de los servicios del proveedor y vista previa de la consecuencia de rescindir |
| `Negociacion` | Motor de ofertas: rondas, una oferta vigente por negociación, adjudicación atómica, bandeja con cupo y cola, mapa de solicitudes abiertas, filtros del proveedor, mensajería del servicio, preferencias de aviso y anuncio de cambios en vivo |
| `Proveedores` | Registro de proveedores y operadores, aprobación, disponibilidad, documentos con revisión y vencimientos, y reputación |
| `Flota` | Drones: registro, fotos obligatorias, equipos y aprobación del dron |
| `Calificaciones` | Calificación mutua, moderación, reputación, penalización escalonada por rescisión, reincidencia y restricciones de cuenta |
| `Reclamos` | Apertura, mensajes, toma, resolución, apelación y retiro de reclamos |
| `Soporte` | Tickets de soporte con mensajes y capturas privadas: abrir, tomar, responder, cerrar y reabrir |
| `Notificaciones` | Avisos dentro de la app (campana y lista), reglas por evento, destinatarios, dispositivos y envío push con FCM |
| `Seguridad` | Cuentas, inicio de sesión del panel y tokens de dispositivo, recuperación de acceso, verificación del canal, roles y permisos del panel, bitácora de auditoría, eliminación de cuenta y datos de la empresa |
| `Metricas` | Tablero de mercado del panel: oferta, calidad, ingreso y proveedores |
| `Compartido` | Piezas transversales: configuración del sistema, exigencia de cuenta aprobada, medios (imágenes optimizadas), paginación por cursor y proveedor de mapa |
| `Personal` | Personas, bases y equipos de trabajo (modelo anterior, en retiro) |
| `Operaciones`, `Mantenimiento`, `Mezclas` | Módulos legados del modelo anterior de operación en campo; ninguna ruta de la API los escribe y se retiran en una tarea aparte (`docs/gestion/estado-api.md`) |

### Panel web de administración

AdminLTE y Blade con componentes en Atomic Design y tema por tokens CSS. Secciones: tablero y métricas, solicitudes, clientes, proveedores y operadores, documentos, drones y flota, cultivos, calificaciones y sanciones, reclamos, soporte, avisos y notificaciones, usuarios y roles con permisos, bitácora de auditoría, configuración, datos de la organización, búsqueda global y perfil y preferencias del usuario.

## 4. Arquitectura y entorno

- **Stack**: PHP 8.3, Laravel 13, MariaDB 10.11, Sanctum para los tokens de dispositivo, Reverb para el tiempo real y FCM para el push.
- **Monolito modular**: un módulo por dominio bajo `app/Dominios/`, con `Contratos/`, `Aplicacion/`, `Dominio/` e `Infraestructura/`. Dominio en español, infraestructura en inglés. Toda transición de estado pasa por la máquina de estados del módulo.
- **Tiempo real**: el socket solo avisa «algo cambió» y la API decide. Canales privados autorizados en cada suscripción: [`docs/api/sincronizacion-en-vivo.md`](docs/api/sincronizacion-en-vivo.md).
- **Entorno local**: `docker compose up -d` levanta PHP, MariaDB (`docker/mariadb`, la versión de producción) y Mailpit. `.env.example` es la plantilla; ningún `.env` real se versiona ([`docs/gestion/entornos.md`](docs/gestion/entornos.md)).
- **Demo para las apps**: `bin/demo up` levanta la API con datos de ejemplo en `0.0.0.0:8000` ([`docs/gestion/demo-local.md`](docs/gestion/demo-local.md)).
- **Contrato de API**: `composer openapi` regenera `docs/api/openapi.yaml` desde el código; nunca se edita a mano. Las pruebas de `tests/Unit/Contrato` comprueban que cada ruta esté en el contrato y que los ejemplos de `docs/api/ejemplos/` cumplan sus esquemas.

### Verificación por impacto

`./bin/verify` corre solo lo afectado por el diff contra `origin/develop`: Pint sobre lo tocado, Larastan y las pruebas que elige `bin/tests-afectados`, más un humo mínimo (arquitectura de módulos y contrato de API). `bin/tests-afectados --listar` muestra la selección antes de ejecutarla. `./bin/verify --todo` corre todo y es para un release o para reproducir una falla nocturna. En CI, un PR a `develop` corre lo afectado; la suite completa corre en el PR a `master`, con la etiqueta `full-ci` y de noche. Detalle en [`docs/gestion/ci-por-impacto.md`](docs/gestion/ci-por-impacto.md).

### Flujo de entrega

GitFlow simplificado: `master`, `develop`, `feature/*`, `fix/*` y `bugfix/*`. Todo cambio entra por PR contra `develop`, con commits en español e imperativo. El check requerido `laravel-tests` incluye los controles de seguridad (secretos, dependencias y cadena del pipeline) y, con CI verde, el PR se fusiona solo. El release a `master` y la publicación del release firmado son del dueño. Ver [`CONTRIBUTING.md`](CONTRIBUTING.md) y [`docs/decisiones/0056-seguridad-del-pipeline.md`](docs/decisiones/0056-seguridad-del-pipeline.md).

## 5. Documentación

- [`docs/README.md`](docs/README.md): mapa de la documentación y orden de lectura.
- [`docs/especificacion/marketplace.md`](docs/especificacion/marketplace.md): fuente de verdad funcional y técnica.
- [`docs/decisiones/`](docs/decisiones/): los porqués, como ADR.
- [`docs/politicas/`](docs/politicas/): negociación, precio y pago, cancelación, calificación, verificación, privacidad, seguridad, reclamos, soporte y documentos legales.
- [`docs/glosario.md`](docs/glosario.md): vocabulario del negocio.
- [`docs/gestion/estado-api.md`](docs/gestion/estado-api.md): qué está hecho en la API y qué falta.
- [`CLAUDE.md`](CLAUDE.md): invariantes no negociables para los agentes de IA; sus subagentes viven en [`.claude/agents/`](.claude/agents/).

## Créditos

Desarrollado por **Miguel Angel Escobar Lazcano** ([github.com/Angello-27](https://github.com/Angello-27), [M.escobar_27@outlook.com](mailto:M.escobar_27@outlook.com)).

Titular del producto: **Agrocom SRL**.
