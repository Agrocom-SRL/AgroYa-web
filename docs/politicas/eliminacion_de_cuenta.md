# Política de eliminación de cuenta y retención de datos

**Agrocom SRL · Vigente, pendiente de revisión legal** · Decisión: ADR 0047 (con su enmienda del 2026-12-09), ADR 0046 · Especificación: `docs/especificacion/marketplace.md` §4.10 y §10 · Requisitos de las tiendas: `tiendas-y-privacidad.md` §1.5 y §1.6

Cualquier persona puede eliminar su cuenta de cliente o de proveedor, desde la app o desde una página web. Eliminar no es congelar: los datos personales se anonimizan o se borran. Solo se conserva lo que Agrocom necesita para el registro del resultado de los servicios y para defenderse en un reclamo, cada cosa con su plazo, y esa lista está aquí y en la política de privacidad.

## Cómo se pide

| Vía | Quién | Cómo se confirma |
|---|---|---|
| En la app (Perfil, Privacidad y datos, «Eliminar mi cuenta») | Quien puede entrar | Un código de 6 dígitos que llega al correo de la cuenta (ADR 0089) |
| Web `/eliminar-cuenta` | Quien no puede entrar a la app | Teléfono, usuario o correo y la app (cliente o operador), más el código por el canal que elija; la respuesta es siempre la misma exista o no la cuenta |
| Oficina | Quien perdió el acceso a su correo | Un administrador compara la selfie y el documento y registra la solicitud con su nombre y motivo |

Cada cuenta se elimina por separado: eliminar la de cliente no elimina la de proveedor de la misma persona.

## Cuándo no se puede

La app y la web explican el motivo y la salida:

- Tienes un trabajo en marcha: el cliente espera a que el operador lo marque como terminado o lo rescinde (ADR 0102); el operador lo marca como terminado cuando acaba, o los rescinde todos de una sola vez con «Dar de baja todos mis trabajos» (ADR 0099 §D).
- Tienes un reclamo abierto: si lo abriste tú, retíralo; si lo abrió la contraparte, espera a que se resuelva.
- Eres el encargado de una empresa con operadores vinculados: pide a un administrador el cambio de encargado. **Pendiente de decisión (anotado el 2026-12-21):** el dueño retiró «Liberar a mis operadores» (ya no hay empresas con varios operadores vinculados, ADR 0101 enmendado); falta decidir si este impedimento del modelo anterior se quita de la política y del código, o si sigue vigente para algún caso.
- **Pendiente de decisión, no implementado en el código (anotado el 2026-12-21):** «Tienes una incidencia grave o de emergencia abierta» y «Tu app tiene registros del lote sin sincronizar». Se mantienen en esta política como lo que el dueño decidió en algún momento, pero hoy no bloquean la eliminación: ningún `ParticipanteDeEliminacion` los comprueba.

Un servicio ya finalizado no lo impide; si la contraparte abre un reclamo, la eliminación espera a que se resuelva. Las cuentas que aún no fueron aprobadas se eliminan sin condiciones.

## Qué pasa al pedirla

1. Se cierran tus sesiones. Tus **solicitudes abiertas se cancelan** y tus **ofertas vigentes se retiran**; quienes tenían una conversación contigo reciben el aviso de siempre y el cupo del cliente se libera. Eso no se deshace.
2. Tienes **7 días** para arrepentirte: entras a la app, ves el aviso y eliges «Conservar mi cuenta». En ese periodo la cuenta no opera.
3. Pasado ese tiempo la eliminación se ejecuta y recibes un correo de confirmación. El plazo máximo desde tu pedido es de 30 días.

## Qué se elimina y qué se conserva

| Dato | Qué pasa |
|---|---|
| Nombre, usuario, teléfono, correo, contraseña, foto de perfil, logo, tokens y avisos | Se anonimizan o se borran; el teléfono y el correo quedan libres, salvo en una cuenta vetada (ADR 0116) |
| Datos de empresa personales, contactos de referencia, documentos y fotos del dron, integrantes del equipo, terrenos sin servicio vigente | Se borran |
| Mensajes y fotos que enviaste al chat | Se borra el texto y se borran las fotos (también de la nube); los de la otra parte siguen en su historial hasta que vence la retención del servicio |
| Fotos del avance que subiste (ADR 0104) | Se borran, con sus archivos. Eliminar la cuenta del cliente no borra las que subió el operador: siguen hasta que vence la retención del servicio |
| Texto de tus reclamos | Se borra el detalle de los reclamos que abriste y tus mensajes en ellos; el reclamo, su monto y su resolución se conservan |
| Calificaciones que diste y recibiste | Se conservan el puntaje y las etiquetas sin tu nombre; el comentario se borra, también de la bitácora |
| Penalización por rescindir (ADR 0052) | Se conserva, porque cuenta en el promedio de quien rescindió; el motivo que escribiste se reemplaza por un texto neutro, también en la solicitud y en su historial. La de «Dar de baja todos mis trabajos» (causa «baja de la cuenta», ADR 0099 §D) es distinta: nace provisional, queda firme si conservas la cuenta dentro de los 7 días de gracia y se descarta si la eliminación se ejecuta |
| Servicios, ofertas, precio acordado, cierre o rescisión y reclamos cerrados | Se conservan como registro del resultado; apareces como «Cuenta eliminada». En los servicios de un cliente se borran la ubicación de la propiedad, las fotos del terreno, los accesos, las observaciones y el municipio |
| Tickets de soporte (ADR 0057) | Se borran las capturas y tu texto (asunto, detalle y mensajes) se reemplaza por el aviso de borrado; se conservan la categoría, los estados, las fechas y las respuestas de soporte |
| Selfie y documento de identidad | Se borran, con sus archivos, al ejecutar la eliminación |
| Tu persona: documento, nombres y apellidos | Se anonimizan al ejecutar la eliminación. Si tienes otra cuenta viva (la de cliente y la de proveedor son de la misma persona), se conservan hasta que eliminas también esa; la cuenta eliminada se desliga de ella y puedes volver a registrarte en esa app |
| Nota libre de una oferta | No se borra: queda en el historial de la negociación, que forma parte del registro del resultado. No escribas ahí datos personales |
| Ticket enviado desde la página web (sin sesión), aunque use el mismo correo | No pertenece a la cuenta y no se borra con ella: su nombre, correo y celular se borran a los 12 meses de cerrado |
| Avisos que ya recibieron otras personas o los administradores | Tu nombre se reemplaza por «Cuenta eliminada», también en su copia de la bitácora |
| Verificaciones de celular o correo | Se borran el correo y el celular |
| Registro antifraude | No existe: no se guarda ningún código ni dato de tu documento |
| Bitácora de auditoría | Al ejecutar la eliminación se redactan los valores personales (nombre, documento, contacto y texto libre) de tus registros y de lo que escribiste; se conserva quién hizo qué y cuándo |
| Aceptación de términos y privacidad (versión, fecha y app) | Se borra con la cuenta (ADR 0108) |
| Logs de la aplicación | Rotan cada día y se borran a los 14 días |
| Respaldos | Rotan en 30 días |

Lo conservado no se usa para otro fin, no se vende ni se comparte, y lo ve solo quien tiene permiso, dejando constancia de cada acceso.

## Retención del servicio

Los mensajes y las fotos del chat de un servicio, las fotos de su avance y el texto de sus reclamos se borran **12 meses** (`retencion.servicio_meses`) después de la última de estas fechas: el cierre del servicio (finalizado, calificado o cancelado) más el plazo para abrir un reclamo (30 días), o el fin del plazo de apelación del último reclamo. Mientras haya un reclamo abierto no se borra nada. El precio, el monto final, las hectáreas, las calificaciones y los avisos de sistema del chat quedan como registro del resultado. Lo hace la tarea diaria `servicios:purgar-retencion`.

## Quién lee el chat

El chat es de las dos partes. El personal de Agrocom solo puede leerlo desde el panel mientras haya, sobre ese servicio, un reclamo abierto o un ticket de soporte sin cerrar, y con el permiso de seguimiento. Cada lectura queda en la bitácora (quién, cuándo, qué servicio y por qué reclamo o ticket), sin el contenido. Las fotos del chat no se ven en el panel.

## Si vuelves

Una persona que eliminó su cuenta puede registrarse de nuevo y empieza de cero: ni la reputación ni los servicios anteriores se recuperan.

## Auditoría y parámetros

Cada paso deja un evento sin datos personales; cada purga por retención deja uno con los conteos. Parámetros: `eliminacion.gracia_dias` (7), `eliminacion.plazo_dias` (30), `retencion.servicio_meses` (12), `LOG_DAILY_DAYS` (14) y `respaldos.retencion_dias` (30).

## Por qué el borrado lógico y los respaldos de retiro no sirven

Una fila con el nombre y el teléfono marcada como borrada sigue siendo el dato, y un esquema `respaldo_*` es otra copia del dato. Por eso los datos personales de una cuenta eliminada se anonimizan en el lugar o se borran físicamente (excepción a los invariantes 8 y 15 de `CLAUDE.md`, ADR 0047), y los respaldos de la base y de los archivos rotan en 30 días. Una restauración reaplica las eliminaciones ejecutadas desde un registro que vive fuera de la base.

## Cuentas vetadas (ADR 0116)

Cuando un administrador veta una cuenta, se guarda durante **5 años** una huella (HMAC-SHA256 con la clave de la aplicación) de su celular, correo y documento, para que no vuelva a registrarse; no se guardan los valores. Al cumplirse el plazo la huella se borra sola, salvo que un administrador renueve el veto con motivo. Eliminar la cuenta no borra esa huella. Es la única excepción a «no existe registro antifraude».

## Eliminación hecha por la oficina sobre una cuenta inactiva (ADR 0116)

Solo se puede tras un año (365 días) sin actividad; sin ninguna, desde el registro. Anonimiza lo mismo que el pedido propio, sin los 7 días de arrepentimiento, y no impide registrarse de nuevo.
