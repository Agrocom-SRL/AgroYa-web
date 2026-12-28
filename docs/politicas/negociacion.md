# Política de negociación de ofertas

**Agrocom SRL · Vigente** · Decisión: ADR 0030, ADR 0038, ADR 0045 (revisiones del 27/11/2026, con las solicitudes urgentes y el alcance por departamento), ADR 0047 (bloquear) · Especificación: `docs/especificacion/marketplace.md` §6 · Reglas exactas: `docs/especificacion/negociacion-contrato.md`

## Principios

- El precio lo acuerdan el cliente y el operador; Agrocom es el nexo y el registro.
- El cliente decide con información: precio, calificación y dron. La distancia no se calcula: se acuerda en la negociación.
- El **total** (hectáreas por precio por hectárea) lo calcula el servidor y nadie lo edita. Cada parte puede explicar su precio con una **justificación** corta (hasta 500 caracteres) que la contraparte ve: el cliente en su solicitud, cada autor en su oferta o contraoferta.
- El cliente ordena y filtra las ofertas que le llegan por precio, total, calificación, tipo de proveedor y capacidad del dron; no hay un directorio de operadores que recorrer.
- El operador decide con información: ve el estado de la propiedad y los lotes antes de ofertar.
- Nadie queda obligado por una oferta que no aceptó.

## Cómo se negocia

La negociación es **asíncrona**, como una bandeja de entrada y no como un chat en vivo: el cliente envía la solicitud a las 4 de la tarde, nadie responde en ese momento, un operador responde de noche y el cliente contesta al día siguiente. El sistema procesa y envía igual; cada quien responde cuando puede.

1. El cliente publica la solicitud con un precio por hectárea, el departamento y la provincia del terreno y, si quiere, requisitos como la capacidad mínima del dron. Queda abierta. El sistema avisa por oleadas a los proveedores que trabajan en ese departamento y la solicitud es visible para los operadores habilitados que le corresponde (ver «Alcance por departamento» y «Quién recibe el aviso»). No tiene vencimiento: sigue en el mercado hasta que se adjudica o el cliente la cancela.
2. Un operador acepta el precio o propone el suyo, con el dron que usará (el viaje y el costo, también si es de otro departamento, se acuerdan en la negociación). Esa es su **aceptación** (su primera oferta) y llega a la **bandeja de entrada** del cliente (ver «Bandeja, cupo y cola»). Abrir la pantalla de precios sin enviar nada no cambia nada. Que un operador acepte **no oculta** la solicitud a los demás: sigue ofertándose hasta que el cliente la marque «En acuerdo».
3. El cliente puede aceptar, contraofertar o rechazar cada aceptación. Si contraoferta, el operador puede aceptar, contraofertar o rechazar, y así por rondas. Hay una sola oferta vigente por negociación (una negociación es la de un operador con el cliente sobre esa solicitud).
4. El máximo de ofertas por negociación es 5; la última es definitiva y solo se acepta o se rechaza.
5. Cada oferta vence a las 72 horas desde que llega a la bandeja del cliente (parámetro, admite horas, días o semanas; la negociación es asíncrona y el cliente puede contestar al día siguiente). Una aceptación en cola no vence por tiempo. La solicitud no vence: puede esperar semanas hasta cerrar trato y solo la cancela el cliente (o se adjudica). Puede llevar una fecha deseada de fumigación, hasta un año adelante, y, si el cliente la declara urgente, una fecha límite (ver «Solicitudes urgentes»). Mientras nadie acepta, el cliente recibe un aviso periódico que le dice cuánto tiempo lleva sin respuesta y le ofrece modificarla o retirarla; a los operadores no se les avisa nada de eso.
6. Cuando una parte acepta la oferta vigente de la otra, la solicitud queda adjudicada con ese precio. Las demás negociaciones (también las que esperaban en la cola) se cierran y sus operadores reciben el aviso.

## Qué puede y qué no puede hacer cada parte

| Parte | Puede | No puede |
|---|---|---|
| Cliente | Cambiar el precio propuesto mientras no está adjudicada; buscar también en otros departamentos (y volver a su departamento) mientras no está adjudicada; declarar la solicitud urgente con su fecha límite; elegir libremente; rechazar o cerrar una conversación sin motivo; marcar la solicitud «En acuerdo»; cancelar | Ver el precio de la oferta de un operador a otro; adjudicar a una oferta vencida; recibir más aceptaciones que el cupo a la vez; ver la cola |
| Operador | Ofertar sobre cualquier solicitud abierta que le sea visible; retirar su oferta vigente; apagar los avisos de solicitudes urgentes | Ofertar sin estar aprobado y sin un dron aprobado con fotos; ver los datos de contacto antes de adjudicar; ofertar de nuevo tras un rechazo del cliente en esa solicitud; ver su posición en la cola ni las ofertas de otros operadores |
| Encargado de una empresa | Ofertar por la empresa; delegar la oferta a operadores concretos (apagada por defecto); marcar a sus operadores como ocupados | Ofertar dos veces sobre la misma solicitud con la misma empresa |
| Operador de una empresa | Ver el mapa; ofertar solo si el encargado le delegó la oferta | Ofertar sin delegación |
| Administrador | Ver todas las negociaciones; cancelar una solicitud con motivo; avisar ahora a todos los elegibles del alcance autorizado, con motivo (queda en la bitácora) | Adjudicar por el cliente, cambiar un precio, editar la urgencia o las fechas del cliente ni ampliar el alcance por él (puede sugerírselo por teléfono) |

## Bloquear

Cualquiera de las dos partes puede **bloquear** a la otra desde el chat, la negociación o su perfil (política de mensajes en `seguimiento_y_privacidad.md`). En el mercado significa:

- **La negociación en curso se cierra** como si la parte la hubiera rechazado o cerrado, con el mismo aviso neutro: el bloqueado no sabe que fue un bloqueo. Si bloquea el cliente, se libera su lugar en la bandeja y pasan las siguientes de la cola; si bloquea el proveedor, su oferta vigente se retira y se libera igual.
- **Hacia adelante** el bloqueado no ve en el mapa las solicitudes de quien lo bloqueó, no recibe sus avisos de oleada y no puede ofertarlas; es simétrico: quien bloquea tampoco ve las del otro. Cuando bloquea el cliente se bloquea al proveedor de la oferta (la empresa entera); cuando bloquea un proveedor independiente o el encargado, vale para su proveedor; cuando bloquea un operador vinculado, solo para su cuenta.
- **Un servicio ya adjudicado sigue.** Bloquear no rompe el acuerdo: el operador lo finaliza, una de las partes lo rescinde (con penalización) o se abre un reclamo, y los datos de contacto ya entregados siguen en el detalle del servicio. Solo se cierra el chat.
- Lo ya hecho no se borra (servicios, calificaciones, reclamos) y desbloquear no reabre lo cerrado. Bloquear no es una sanción ni una penalidad.

## Sin penalidades automáticas

Rechazar, retirar o dejar vencer una oferta no tiene consecuencia. Lo que sí queda registrado y visible es la cancelación tras adjudicar (política de cancelación).

## Conducta

Los mensajes y las ofertas respetan a la contraparte. Pactar por fuera de la plataforma lo ya adjudicado no está prohibido, pero la calificación y el reclamo solo cubren lo registrado en ella. Un precio claramente fuera de lo razonable puede ocultarlo un administrador.

## Alcance por departamento

*Decisión del dueño (ADR 0045, punto L).* El mercado es como publicar un producto en Marketplace: la solicitud sigue vigente hasta que alguien la «compra». No hay zonas, regiones, radio ni distancia; el único filtro geográfico es el **departamento**, un catálogo oficial que nadie administra.

- **Alcance base.** Una solicitud llega solo a proveedores habilitados que trabajan en su departamento: les avisa y la ven en su mapa. Cada proveedor declara en su cuenta los **departamentos donde trabaja** (uno o más; al menos uno). En una empresa los define el encargado y rigen para todos sus operadores.
- **Ampliación: solo la autoriza el cliente.** A veces un operador de otro departamento es la mejor opción (un pueblo cercano a la frontera puede quedar más cerca de un operador del departamento vecino). Si ninguno de los operadores disponibles le convence, el cliente elige **«Buscar también en otros departamentos»**, al publicar o después (por ejemplo, cuando la solicitud está «Esperando operador»). Desde ese momento la solicitud también se ofrece a los proveedores de los demás departamentos. Ni el sistema, ni la urgencia, ni un administrador la activan.
- **El operador no tiene que estar en ese departamento.** Recibe la solicitud con la indicación **«En otro departamento: <nombre>»** y, si le interesa, ofrece; el viaje y el costo se negocian como cualquier otro precio. Antes de adjudicar ve lo mismo que cualquier otro operador (lotes, hectáreas, cultivo, accesos, observaciones y fotos del terreno) y nada del cliente.
- **Reversible hasta que haya acuerdo.** El cliente puede volver a ofrecerla solo en su departamento. Deja de avisarse a otros departamentos y la solicitud sale de su mapa, salvo de quienes ya tienen una negociación en ella: esas conversaciones no se cierran (el cliente las rechaza si quiere). Un aviso que alguien ya recibió se queda en su lista, y al abrirlo le dice que la solicitud ya no está disponible.
- **La súper ola no abre sola a otros departamentos.** Cubre a todos los elegibles *dentro* del alcance autorizado: los del departamento o, si el cliente amplió, los de todos.
- **Sugerencia al cliente.** Cuando la solicitud queda «Esperando operador» sin aceptaciones, la app le sugiere **buscar también en otros departamentos**, junto con subir el precio y ampliar la fecha (solo si hay proveedores habilitados en otros departamentos; nunca se dice cuántos ni quiénes).

## Quién recibe el aviso

- No hay zonas ni límite de distancia. La solicitud lleva su departamento y su provincia; llega a los proveedores que trabajan en ese departamento (y a los de otros si el cliente amplió, ver «Alcance por departamento»), y cada operador decide si quiere ir; la distancia se acuerda en la negociación.
- **Primera ola.** Al publicar, el sistema avisa a los proveedores que cumplen **todos** los filtros: los del sistema (aprobado con equipo apto, disponible, calificación), los del cliente (como la capacidad mínima del dron), los del alcance (el proveedor trabaja en el departamento de la solicitud, o el cliente la amplió) y los del proveedor, que él ajusta en su app (hectáreas mínimas, tipos de aplicación que no quiere y si recibe solicitudes urgentes). La lista de filtros puede crecer. Los propios de Agrocom entran desde la primera ola.
- **Anillos.** Pasado un tiempo sin que nadie acepte ni contraoferte, se relanza la ola saltando a quienes ya la recibieron: se relaja un filtro (primero la calificación mínima, luego el requisito de dron del cliente) y se avisa solo a los nuevos que cumplen. Nadie recibe dos veces el mismo aviso dentro de un ciclo.
- **Súper ola.** Cuando ya no quedan filtros por relajar, la solicitud se avisa a todos los elegibles del alcance autorizado y se abre a todos ellos en el mapa. Nunca se avisa a quien está `ocupado` o `en_trabajo`, ni se relajan los filtros que el proveedor puso ni el departamento.
- **Esperando operador.** Si nadie acepta, la solicitud queda «Esperando operador» (nombre confirmado por el dueño). El sistema no la desactiva ni la vence. El cliente puede ajustar sus parámetros, buscar también en otros departamentos y volver a lanzar la ola, o retirarla. Si no lo hace a mano, el sistema la relanza según el horario que el cliente eligió: al menos 2 días por semana, a lo más una vez por día, a la hora que prefiera. Cada relanzamiento vuelve a avisar desde el primer anillo. Las olas y los relanzamientos siguen mientras el cliente no marque la solicitud «En acuerdo»: una aceptación no las detiene. A los operadores con quienes el cliente conversa, o que ya aceptaron, o a los que el cliente rechazó, no se les vuelve a avisar esa solicitud.
- **Solicitudes urgentes.** Si la solicitud es urgente, el reparto cambia (ver «Solicitudes urgentes»): los avisos salen con más frecuencia y la escalera se acelera.
- **Disponibilidad.** Cada cuenta de proveedor tiene un interruptor «Disponible», «Ocupado» o «En trabajo»; quien no está disponible no recibe avisos y, si envía una oferta, esta espera en la cola hasta que vuelva a «Disponible»; puede seguir viendo el mapa. Un operador de una empresa tiene el suyo y el encargado de la empresa puede marcarlo ocupado. Al volver a «Disponible» no recibe avisos atrasados.
- **Avisos sin push.** Mientras no haya notificaciones push, los avisos se ven dentro de la app (campana y lista) y el tiempo entre olas es más largo; el modelo es el mismo.
- **Proveedor aún no aprobado.** No ve el mapa ni ofrece. Ve solo cuántas solicitudes abiertas le corresponderían por su alcance, que puede filtrar por departamento, sin lotes, clientes ni ubicación detallada.
- Quien tiene un dron que no cumple lo que pidió el cliente puede ofertar: la oferta se marca y el cliente decide.
- Nadie tiene prioridad al adjudicar. La prioridad es solo en el aviso y en el orden sugerido de las ofertas (propios de Agrocom primero, luego calificación); el cliente elige y puede ordenar como quiera.

## Bandeja, cupo y cola

- **Bandeja.** Cada aceptación llega a la bandeja de entrada del cliente («Tienes 2 aceptaciones nuevas»). El cliente la abre, y puede aceptar, contraofertar o rechazar.
- **Cupo.** **No implementado hoy:** el código no limita cuántos operadores conversan a la vez ni tiene cola, y los textos públicos ya no lo prometen (ADR 0076). Lo que sigue es el diseño original, no lo que hace el servidor. El cliente conversa con hasta 3 operadores a la vez por solicitud (parámetro; nadie conversa con más de 4). Si aceptan más operadores, los excedentes esperan **en cola** sin avisarle al cliente. La cola se ordena por prioridad: primero los operadores propios de Agrocom, luego los mejor calificados y luego por orden de llegada. La prioridad solo decide qué aceptación ve antes el cliente; no da ventaja al adjudicar.
- **Liberación.** Cuando el cliente rechaza o cierra una conversación (o el operador retira su oferta, o esta vence), pasan a su bandeja las siguientes de la cola, hasta completar el cupo. Antes de pasar a cada una se revisa que el operador siga disponible (que no esté «Ocupado» ni «En trabajo») y que la solicitud siga vigente; a quien no está disponible se le salta sin descartarlo. Al cliente nunca le llegan más aceptaciones que el cupo: tiene que rechazar o cerrar una para recibir nuevas.
- **Lo que ve el operador.** Solo lo suyo: «Tu oferta está en cola» o «El cliente la está viendo» o «En conversación». Nunca su posición en la cola, cuántos esperan, quiénes son ni los precios de otros.
- **Lo que ve el cliente.** Solo lo que está en su bandeja o en conversación. Nunca la cola ni cuántos esperan.

## Solicitud «En acuerdo»

Cuando la conversación con un operador llega a un punto sólido, el cliente puede marcar la solicitud como **«En acuerdo»**. Desde ese momento ya no se avisa a más operadores, la solicitud sale del mapa de quienes no están en conversación y las aceptaciones que esperaban en la cola quedan quietas. El cliente sigue negociando con quienes ya tiene. Puede **volver a buscar** cuando quiera, y si la última conversación se cae sin acuerdo, la solicitud vuelve sola a buscar operador y se le avisa. Aceptar la oferta vigente de la contraparte adjudica la solicitud como siempre. Un operador que reaparece disponible días después puede aceptar mientras la solicitud no esté en acuerdo: entra a la cola o a la bandeja según el cupo.

## Solicitudes urgentes

*Decisión del dueño (ADR 0045, punto K). Es un primer modelo: «con la práctica entraremos a más detalle», así que lo fino es revisable.*

Una solicitud es **urgente** cuando el cliente necesita el servicio antes de una fecha porque está pisando una ventana agronómica que se pierde: una siembra, una cosecha, una plaga, el clima.

- **La declara el cliente; el sistema no la marca solo.** El cliente activa «Es urgente», pone una **fecha límite** (obligatoria) y, si quiere, un motivo (plaga, siembra, cosecha, clima u otro). La app solo le sugiere marcarla cuando la fecha que pidió está a menos de 2 días. La fecha límite está dentro de un tope (14 días por defecto) y no es la fecha deseada: la deseada es una preferencia; la límite es el día después del cual ya no sirve el servicio.
- **Qué ve y recibe el operador.** La insignia «Urgente · faltan N días», las urgentes primero en su lista y en el mapa, un filtro «solo urgentes» y avisos más frecuentes y de mayor prioridad. En los ajustes de avisos tiene «Recibir solicitudes urgentes»; si lo apaga no recibe esos avisos, y ese filtro es suyo: nunca se relaja, ni en la súper ola. Las urgentes siguen en su mapa aunque apague los avisos.
- **Avisos más frecuentes.** Las olas de una urgente salen cada 15 minutos en lugar de cada 60, la escalera llega antes a la súper ola y, mientras la urgencia está vigente, el relanzamiento por defecto es diario, a lo más una vez por día. Nadie recibe dos veces el mismo aviso dentro de un ciclo. Si el cliente fijó su propio horario para esa solicitud, rige el suyo. Una urgente **no amplía sola el alcance**: sigue siendo del departamento hasta que el cliente decida buscar también en otros; solo que la sugerencia de hacerlo le aparece antes.
- **Sin recargo.** La urgencia no lleva recargo ni cambia el precio: el precio lo negocian las partes. El cliente puede subir el que propuso. Si pasan varias olas sin que nadie acepte, la app le sugiere buscar también en otros departamentos, subir el precio, ampliar la fecha o quitar el requisito de dron; decide él.
- **Cuando pasa la fecha límite sin trato**, la solicitud no se cancela ni vence: dejan de salir olas, se le avisa al cliente («Pasó tu fecha límite») y queda «Esperando operador» hasta que actualice la fecha, quite la urgencia o la cancele. Los operadores con quienes ya conversa siguen igual.
- **El administrador.** Ve una tarjeta «Urgentes sin aceptación» con las que faltan menos de 48 horas y puede **avisar ahora a todos** los elegibles del alcance autorizado: una acción manual, con motivo y registrada en la bitácora, que abre un ciclo propio. Nunca avisa a quien está ocupado o en trabajo, ni salta los filtros del proveedor, ni amplía el alcance a otros departamentos (eso solo lo hace el cliente). El administrador no cambia el precio ni las fechas del cliente.

## Una empresa ofrece por su encargado

En una empresa con operadores, la oferta la envía el encargado. Puede delegarla a operadores concretos (opción apagada por defecto). Un operador sin delegación ve el mapa pero no ofrece. Los avisos de nuevas solicitudes llegan al encargado y a los operadores con delegación.

## Precios

No hay precio de referencia: el precio lo ponen el cliente y el proveedor. Una solicitud urgente tampoco lleva recargo: la urgencia no cambia el precio. El sistema solo rechaza un precio por encima de un máximo de sanidad, para evitar errores de digitación.
