# ADR 0051 — El cliente ve las reseñas que le dejan los proveedores

**Estado:** aceptada, revisable · **Fecha:** 2026-11-30 · **Decide:** el dueño · **Sustituye:** ADR 0031 punto 2 (la calificación del proveedor al cliente es privada) y su alternativa descartada «Calificación pública del cliente» en lo que toca al propio cliente.

## Contexto

El ADR 0031 dejó privada la calificación que el proveedor da al cliente: servía solo a moderación y soporte, y el cliente veía de sí mismo únicamente cifras (promedio, conteo y reparto por estrellas). En la app del cliente eso deja una pantalla de calificaciones sin contenido: el cliente sabe que tiene un 3,8 pero no por qué, y no puede corregir lo que los operadores le señalan (accesos difíciles, una solicitud poco clara, demoras en el lote). El dueño decidió el 30/11/2026: «en las calificaciones del cliente, mejor si mostramos los comentarios de los operadores».

## Decisión

1. **El cliente ve cada calificación que recibe**, con su puntaje, sus etiquetas (si el proveedor marcó alguna), su comentario (si escribió uno) y su fecha, las más recientes primero.
2. **El autor aparece solo por su nombre visible**: el del operador que la escribió o, si la escribió el titular, la razón social del proveedor. El cliente ya conoce a esa parte: solo se califica un servicio adjudicado y completado, y desde la adjudicación ve al equipo del servicio. Nunca se entregan el teléfono, el correo ni el documento del autor.
3. **La moderación vale igual en los dos sentidos.** Las calificaciones ocultas por moderación no se muestran al cliente, como no se muestran al proveedor; una reportada sigue visible mientras un administrador decide.
4. **Sigue siendo una reseña entre las dos partes.** La calificación del cliente no se publica a otros proveedores ni a terceros: lo que otros proveedores ven del cliente sigue siendo nada (la reputación del cliente alimenta alertas del panel y los avisos de la política de calificación).
5. El contrato: `GET /api/clientes/mi/calificaciones` agrega `resenas` (de a 20, con `page`, `pagina`, `paginas` y `total`), cada una con `id`, `solicitud_id`, `autor.nombre`, `estrellas`, `etiquetas`, `comentario` y `creada_en`, los mismos nombres de campo que `Calificacion`, que es lo que ve el proveedor de las suyas.
6. El proveedor sabe al calificar que el cliente leerá su reseña: la app del operador y los términos lo dicen (términos y privacidad versión 2026-3).

## Lo que se cuida

- **Represalias.** Saber quién escribió una reseña abre la puerta a responder con otra. La calificación del cliente al proveedor y la del proveedor al cliente se escriben dentro del mismo plazo de 7 días y no se editan; una represalia tras un reclamo es causa de moderación (política de calificación).
- **Datos personales.** El nombre visible es el mismo que el cliente ya ve en la oferta y en el equipo del servicio. Un comentario con insultos o datos personales se reporta y se oculta, y deja de verse.
- **Cuenta eliminada.** Al eliminar su cuenta el autor, el comentario se borra y el autor deja de ser identificable (ADR 0047); la reseña queda con su puntaje y sus etiquetas.

## Alternativas descartadas

- **Mostrar solo cifras (lo vigente hasta ahora).** No le dice al cliente qué mejorar.
- **Mostrar comentarios anónimos.** El cliente identifica al autor por la fecha y el servicio, así que el anonimato sería aparente, y un comentario sin autor se lee peor y se responde peor.
- **Mostrar la reputación del cliente a otros proveedores.** Expone a personas sin beneficio claro (ADR 0031) y no lo pidió el dueño.

## Consecuencias

Detalle operativo en `docs/politicas/calificacion.md`. Las apps reutilizan el mismo mapeo de las calificaciones recibidas para el cliente y para el proveedor. Las reseñas que se escribieron antes de esta decisión, cuando eran privadas, se muestran también: hoy beta tiene solo datos de prueba (invariante 15); con datos reales, un cambio de este tipo exigiría ocultar lo escrito antes.
