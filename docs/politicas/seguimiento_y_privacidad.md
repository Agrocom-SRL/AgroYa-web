# Política de mensajes y privacidad

**Agrocom SRL · Vigente** · Decisión: ADR 0040, ADR 0041, ADR 0045, ADR 0046, ADR 0047, ADR 0052, ADR 0104 · Especificación: `docs/especificacion/marketplace.md` §9.2

## Qué registra la plataforma del servicio

Quién acordó qué, a qué precio y cómo terminó: la oferta aceptada, la conversación, el cierre por el operador o la rescisión, las calificaciones y los reclamos. El operador puede subir, si quiere, fotos del avance con un comentario (ADR 0104). No hay otro seguimiento de la ejecución: la plataforma no recibe un porcentaje de avance, las hectáreas que el operador dice haber cubierto ni su ubicación (ADR 0052). Cómo trabaja, cuándo vuela y con qué condiciones lo acuerdan en persona el cliente y el operador.

## Qué ve el cliente

Los mensajes con el proveedor adjudicado y, tras adjudicar, el equipo del servicio con el teléfono del operador, y las fotos del avance que suba. No ve un porcentaje ni dónde está el operador.

## Quién ve qué

| Dato | Operador antes de ofertar | Operador adjudicado | Cliente | Otros operadores |
|---|---|---|---|---|
| Lotes, departamento, provincia y municipio, hectáreas, cultivo, accesos, observaciones, estado y fotos del terreno | Sí | Sí | Sí | Solo si la solicitud les es visible (política de negociación) |
| Nombre, teléfono, documento y dirección del cliente | No | Sí | Sí | No |
| Teléfono y documento del operador | — | — | Solo tras adjudicar | — |
| Equipo del servicio: el operador (marcado como tal) y los demás integrantes con su nombre y celular opcional | — | — | Solo tras adjudicar | — |
| Logo y nombre comercial del cliente | No | Sí | Sí | No |
| Selfie y documento de identidad de una persona | No | No | No | No |
| Ofertas de otros operadores | No | No | Sí | No |
| Mensajes | — | Sí | Sí | No |
| Fotos del avance del trabajo | — | Sí | Sí | No |
| Documentos del proveedor (cédula de identidad, licencia de conducir) | No | No | No | No |

La selfie y el documento de identidad de la verificación los ve solo quien revisa, con permiso propio; las demás partes ven únicamente la insignia «Verificado». Se conservan mientras exista la cuenta; después, 12 meses si hubo antecedentes o una baja administrativa y 90 días si la persona eliminó su cuenta sin antecedentes, y luego se eliminan; solo queda un registro mínimo antifraude sin imágenes ni nombre. Cada acceso y cada eliminación quedan registrados sin el contenido (ADR 0046 y 0047; `eliminacion_de_cuenta.md`). El teléfono y el correo de respaldo de una cuenta no los ve ninguna otra parte; el teléfono del proveedor lo ve el cliente solo después de adjudicar. Los integrantes del equipo son informativos y no tienen cuenta: los carga el proveedor, que responde por esos datos, y se borran con el equipo.

## Ubicación

- Se pide solo cuando la función la necesita, explicando el motivo antes del permiso del sistema.
- **La plataforma no recibe la posición del operador durante el servicio.** Desde el retiro de la ejecución (ADR 0052) el servidor no guarda ninguna ubicación del operador: las últimas posiciones que hubiera guardado se eliminaron con la tabla que las contenía.
- **En una emergencia o una incidencia (no implementado):** las apps no tienen botón SOS ni de auxilio y el servidor no guarda ninguna ubicación de emergencia (dueño, 2026-12-10); lo que sigue es un diseño que no rige. La posición que acompaña al botón SOS o a una incidencia se guarda únicamente porque la persona pulsó el botón o reportó, nunca de forma automática ni en segundo plano, con finalidad de seguridad. La ve soporte, no la contraparte, y se elimina **90 días después de cerrar la incidencia**. En el operador es la posición del dispositivo en ese momento; en el cliente, la ubicación del terreno del servicio, así que su app no pide permiso de ubicación. Está declarada en la política de privacidad y en las declaraciones de las tiendas (ADR 0047).
- El mapa de solicitudes no recibe la posición del operador ni calcula distancias.

## Mensajes

Texto y fotos comprimidas, entre el cliente y el proveedor adjudicado, desde la adjudicación hasta que cierra el plazo de calificación o el reclamo. Se prohíben insultos, amenazas, contenido sexual o violento, datos de terceros y pagos o acuerdos por fuera para estafar; un filtro básico rechaza las palabras y las direcciones web que un administrador configura.

- **Reportar.** Cada mensaje, la conversación y cada foto del chat se pueden reportar con un motivo y un detalle opcional. El reporte es un **reclamo de tipo conducta**. Al reportar, la persona acepta que soporte lea **solo lo reportado**: el mensaje y los 10 anteriores y 10 posteriores, o los últimos 50 si reporta la conversación. Esa lectura se abre con el reporte, se cierra con él y deja constancia (quién, cuándo y qué rango, sin el contenido). Sin un reclamo abierto, soporte no lee la conversación; con un reclamo de servicio abierto, puede leer el chat de esa solicitud, como antes. Primera respuesta en 24 horas hábiles.
- **Bloquear.** Cualquiera de las dos partes puede bloquear a la otra. El chat de esa solicitud se cierra para las dos y queda de solo lectura, sin decirle al bloqueado quién lo cerró. Un servicio ya adjudicado **sigue**: el acuerdo no se rompe por bloquear, y las partes lo finalizan, lo rescinden o abren un reclamo por la vía normal. Si estaban negociando, la conversación se cierra y se libera el lugar del cliente en su bandeja. Hacia adelante, el bloqueado no ve las solicitudes de quien lo bloqueó en el mapa, no recibe sus avisos y no puede ofertarlas. Se deshace desde «Cuentas bloqueadas», sin reabrir lo cerrado.
- **Qué puede resolver soporte.** Sin lugar, una advertencia, ocultar el contenido o suspender la cuenta, siempre con motivo y autor, y con la apelación de una vez en 7 días. El reportado no recibe el nombre ni el texto de quien reportó. Nada es automático: ninguna cuenta se restringe sola por un reporte o un bloqueo, y el panel avisa al administrador cuando una cuenta suma varios bloqueos.

## Fotos

Las del chat, comprimidas a menos de 300 KB antes de subir, y las del avance del trabajo, que sube el operador; las dos con un máximo por trabajo. Toda foto que sube una persona, salvo los documentos de identidad, se guarda sin la ubicación ni los demás metadatos del archivo (ADR 0107). No deben mostrar personas identificables ni viviendas de terceros más de lo necesario. Una foto indebida se puede reportar y la puede ocultar un administrador.

## Retención

Los mensajes, las fotos del chat y las del avance de un trabajo se conservan hasta 12 meses después de que cierra el plazo de reclamo y de calificación, y luego se eliminan; el precio, el monto final, la rescisión y las calificaciones agregadas quedan como registro del resultado. La ubicación del operador no se conserva; la de una emergencia o incidencia, 90 días tras su cierre. La eliminación de una cuenta anonimiza lo demás (`eliminacion_de_cuenta.md`).
