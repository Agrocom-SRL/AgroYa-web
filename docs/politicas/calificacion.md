# Política de calificación

**Agrocom SRL · Vigente** · Decisión: ADR 0031, ADR 0051 y ADR 0052 · Especificación: `docs/especificacion/marketplace.md` §4.7, §8.3

## Quién califica a quién

- El **cliente** califica al proveedor y al operador al terminar un servicio `finalizada`, durante 7 días; al hacerlo, la solicitud pasa a `calificada`.
- El **proveedor** califica al cliente al terminar el servicio, durante el mismo plazo de 7 días.
- Un servicio **rescindido** (`cancelada` con rescisión) se califica en los dos sentidos durante los mismos 7 días, contados desde la rescisión; el proveedor no necesita que el cliente haya calificado primero. Una cancelación común no se califica.
- El **cliente** ve cómo lo califican: su promedio, el conteo, cuántas calificaciones tiene de cada cantidad de estrellas y cada reseña que recibe, con su puntaje, sus etiquetas, su comentario, su fecha y el nombre visible de quien la escribió (el operador o, si la escribió el titular, el proveedor). Ya conoce a esa parte: solo se califica un servicio adjudicado y completado.
- De quien escribió la reseña, el cliente ve solo el nombre: nunca su teléfono, su correo ni su documento.
- El proveedor ve las calificaciones que recibe; el administrador modera.
- Ninguna parte ve las calificaciones de otros clientes ni de otros proveedores, salvo el promedio, los servicios y la tasa de cancelación del proveedor en cada oferta.

## Contenido

1. Estrellas de 1 a 5.
2. Etiquetas de un catálogo cerrado: puntualidad, cobertura pareja, comunicación, cuidado del entorno, orden en el lote, acceso al lote, claridad del pedido.
3. Comentario opcional.

## Penalización por rescindir (ADR 0052)

Quien rescinde un servicio adjudicado o en ejecución recibe una penalización: un registro propio, aparte de las calificaciones, que cuenta como una calificación de 1 estrella en su promedio (una sola vez por solicitud). No se modera ni se edita, y no la escribe la contraparte. El proveedor y el cliente ven cuántas `rescisiones` suman.

## Moderación

El administrador oculta, con motivo y autor, calificaciones con insultos o datos personales, calificaciones por factores ajenos al proveedor (clima o demora del cliente), represalias tras un reclamo y calificaciones de cuentas sin servicio real. Ocultar no borra: la calificación conserva el registro, deja de contar para el promedio y deja de verse en la app de quien la recibió. Moderar se aplica igual a las que escribe el cliente y a las que escribe el proveedor.

## Promedio y umbrales

- Promedio de las últimas 100 calificaciones visibles; los umbrales solo aplican con al menos 10.
- Calificación bajo 4.0: alerta al administrador, que puede enviar una advertencia con plan de mejora de 30 días.
- Calificación bajo 3.7 tras el plazo, o bajo 3.3 en cualquier momento: alerta de revisión; solo un administrador puede restringir las ofertas, con aviso previo.
- Ninguna calificación restringe una cuenta de forma automática.
- El cliente ve en cada oferta la calificación, los servicios y la tasa de cancelación del proveedor.
- Un cliente con calificación promedio de proveedores bajo 3.5 recibe un aviso y, si persiste, se limita su publicación hasta una revisión.

## Defensa

Antes de restringir o suspender se avisa por escrito con las calificaciones que pesan. El proveedor puede apelar en 7 días con información nueva; un administrador distinto del que decidió revisa.

## Calificación inmutable

Una calificación no se edita. Se corrige con una moderación registrada.
