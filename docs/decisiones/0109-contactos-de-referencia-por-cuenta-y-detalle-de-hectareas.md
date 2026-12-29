# ADR 0109 — Contactos de referencia por cuenta y detalle de las hectáreas

**Estado:** Aceptada, revisable · **Fecha:** 2026-12-29 · **Decide:** el dueño · **Sustituye:** ADR 0043 (contactos de referencia del cliente)

## Contexto

Es gente de campo. Muchos tienen dos números (uno con WhatsApp cuyo chip se perdió y otro solo para llamadas) o un ayudante que contesta, tanto del lado del cliente como del operador. Los contactos del ADR 0043 existían solo para el cliente, con cargo y principal, y la solicitud elegía uno.

## Decisión

1. **Contactos por cuenta**, iguales para cliente y operador: tabla `sec_contactos_referencia` (módulo Seguridad), solo `nombre` y `telefono` (E.164). De cero a cinco por cuenta; ninguna está obligada a tener uno.
2. **API única** `GET/POST /api/cuenta/contactos`, `PUT/DELETE /api/cuenta/contactos/{id}`. El sexto responde `limite_de_contactos`; un número repetido dentro de la cuenta, `contacto_repetido`. El número no es único entre cuentas ni se compara con el teléfono de ninguna.
3. **Visibilidad.** La otra parte los ve solo después de adjudicar, junto al teléfono principal: `contactos_del_operador` en el listado y el detalle de la solicitud del cliente, y `contactos_de_referencia` en los servicios del proveedor. Nunca en el mercado, las ofertas ni el chat. El panel los lista en las fichas de cliente y de operador.
4. **Se retiran** el cargo, el principal, `contacto_id` y `contacto` de la solicitud, `contactos` de `GET /api/clientes/mi`, `cargo` y `empresa` del contacto del servicio y las rutas `/api/clientes/mi/contactos`. Sin capa de compatibilidad (ADR 0099, principio 5): las apps cambian en un PR gemelo.
5. **Migración.** Las filas existentes pasan a la cuenta del cliente, con su baja lógica; un número repetido dentro de la cuenta queda dado de baja, y una cuenta con más de cinco los conserva (no puede agregar más). La tabla `sol_cliente_contactos` se elimina; no hay vuelta atrás.
6. **Datos de terceros.** El nombre y el número son de otra persona: se entregan solo como dice el punto 3 y se borran físicamente, con la bitácora redactada, al eliminar la cuenta (ADR 0047).
7. **Detalle de las hectáreas.** La solicitud suma `detalle_hectareas` (texto opcional, máximo 500), que el cliente escribe al publicar y edita antes de adjudicar (cambio menor: no cierra ofertas). El operador lo ve en el mercado, el detalle y el trabajo; se copia al republicar y se borra al eliminar la cuenta.

8. **Plazo de visibilidad (decisión del dueño, 2026-12-29).** La otra parte deja de ver los contactos de referencia 30 días después de terminar o rescindir el trabajo (`config/solicitudes.php`, `contactos_de_referencia.visibles_dias`), en las dos direcciones: la lista llega vacía, con la misma forma. El teléfono principal no cambia, los contactos no se borran de la cuenta de su dueño y el panel los sigue mostrando a la oficina. Cuenta la fecha real de cierre o rescisión; si falta, la que anota el historial, y sin ninguna se ocultan. Con un reclamo abierto siguen visibles y los 30 días corren desde que se resuelve o retira.

## Alternativas descartadas

- **Extender `sol_cliente_contactos` con una columna de proveedor**: dos dueños posibles en una tabla y la regla repartida entre dos módulos.
- **Seguir eligiendo un contacto por solicitud**: obliga a una decisión más; la otra parte recibe todos y elige a cuál llamar.
