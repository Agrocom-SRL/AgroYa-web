# ADR 0028 — Proveedores: propio, independiente y tercero

**Estado:** aceptada, revisable · **Fecha:** 2026-11-23 · **Decide:** el dueño (autonomía delegada) · **Aclarado por:** ADR 0045 (el proveedor propio compite en igualdad ante el cliente y en la adjudicación; solo tiene prioridad en el aviso y en el orden sugerido de ofertas)

> **Nota de retiro (26/11/2026):** el auxiliar se eliminó del sistema (rol, permisos `proveedores.auxiliar.*`, página del panel, endpoints `/api/proveedores/auxiliares`, documentos y calificación del auxiliar). Donde este ADR lo menciona, ya no aplica; las tablas `prv_auxiliares` y la columna `flo_equipos.auxiliar_id` siguen en el esquema, sin uso, hasta la reconsolidación de migraciones. Un reemplazo (integrantes del equipo del servicio) se define aparte.

## Contexto

Quien ejecuta el servicio puede ser personal de Agrocom, un operador con su propio dron o una empresa que tiene varios drones y operadores. El sistema debe tratarlos con las mismas reglas de operación y distinguirlos solo donde importa: la etiqueta visible y la verificación.

## Decisión

1. **Proveedor** (`prv_proveedores`) es la entidad que presta el servicio y recibe ofertas. Tiene un `tipo`: `propio` (Agrocom), `independiente` (un operador que es su propio proveedor) o `tercero` (empresa o dueño de drones con operadores a su cargo).
2. Los operadores y auxiliares pertenecen a un proveedor. Un operador registra a su auxiliar y un administrador lo aprueba.
3. El proveedor `propio` (Agrocom) compite en igualdad con los demás: ofrece, contraoferta y se califica igual. No hay prioridad de asignación (ADR 0030).
4. Las apps `operador` y `auxiliar` funcionan sin conexión en el lote. Publicar, ofertar, contraofertar, aceptar, rechazar y retirar una oferta requieren red: es la **excepción documentada** al principio offline, porque la adjudicación es un acuerdo entre dos partes que tiene que resolverse de forma atómica en el servidor. Todo lo registrado en el lote (inicio, avance, cierre, mensajes y fotos) sigue siendo offline, con `uuid_cliente`, outbox, idempotencia y evidencias comprimidas.
5. Cada registro de ejecución lo escribe un solo rol: el avance, el operador; cada mensaje, su autor; cada foto, quien la sube.

## Alternativas descartadas

- Un modelo distinto por tipo de proveedor: triplica las pantallas y las reglas sin diferencia funcional.
- Negociación offline con resolución posterior: dos proveedores podrían creer que tienen el mismo trabajo.

## Consecuencias

Las políticas de verificación, calificación y cancelación se escriben una vez para todos los tipos.

## Nota (2026-12-29, ADR 0117)

Solo hay cuentas de cliente y de operador: ya no se suman operadores a un proveedor. Los que existen siguen. Detalle en el [ADR 0117](0117-solo-cuentas-de-cliente-y-de-operador.md).
