# ADR 0099 — Sincronía web ↔ apps: el servidor decide, el panel ve todo y las oleadas se miden

**Estado:** Aceptada · **Fecha:** 2026-12-18 · **Decide:** el dueño · **Enmienda:** ADR 0045 (oleadas y filtros del operador), ADR 0047 (impedimentos para eliminar la cuenta), ADR 0072 (preferencias de aviso), ADR 0077 (aceptación de los documentos legales) · **Relacionada con:** ADR 0058 (penalizaciones escalonadas), ADR 0068 (alarma de nueva solicitud), ADR 0096 (reorganización del panel y matriz apps ↔ panel).

## Contexto

Casi todo lo corregido en la jornada del 2026-12-18 fue desalineación entre la web, la API y las dos apps, no función nueva. El dueño identifica siete causas:

1. No hay inventario que cruce app, API y panel.
2. Las apps tienen reglas fijas: categorías de ticket, tipos de documento, interruptores de notificación, etiquetas de «propio».
3. El contenido legal y el contacto viven en código y en `.env`, no en el panel.
4. Las dos apps tienen flujos asimétricos.
5. Los módulos están acoplados: Clientes depende de Proveedores para los documentos.
6. El contrato no tiene versión mínima: la app instalada no sabe cuándo debe actualizarse, y los cambios de contrato (PR #625 y #624) llegan sin que la web y las apps salgan juntas.
7. No hay un tren de entregas probado en teléfono.

### Estado actual verificado

- **Oleadas.** El ADR 0045 y `docs/especificacion/marketplace.md` las describen, pero no están implementadas. `DestinatariosDeNuevaSolicitud` y `AvisarNuevaSolicitud` avisan de una sola vez a todos los elegibles. No existen `neg_oleadas`, `neg_oleada_pasos` ni `neg_oleada_avisos`. En `config/negociacion.php` solo está `oleadas.calificaciones_minimas_para_contar`. Lo único registrado es `ntf_notificaciones` (`created_at`, `leida_en`): no hay oleada ni paso, ni entrega del push, ni «visto», ni «omitida».
- **Operador.** No tiene «departamentos donde trabaja», solo `departamentos_excluidos` en `neg_preferencias.filtros`, y la app no tiene control para editarlo. Las regiones (macrorregiones) de la pantalla de avisos de la app no se envían al servidor. La marca «En otro departamento» no existe en la app.
- **Horario de silencio.** Vive solo en el teléfono (`shared_preferences`). La alarma de nueva solicitud no lo respeta y el servidor no lo conoce. `config/app.php` está en UTC; la zona de negocio `America/La_Paz` solo está en `config/penalizaciones.php`.
- **«Omitir» en la alarma.** Es solo local. No hay endpoint para omitir ni métrica de respuesta a avisos.
- **Notificaciones.** Hay tres capas sin coordinar, y ninguna se ve en el panel:
  - `ntf_preferencias_avisos`: interruptor general y categorías, solo push.
  - `neg_preferencias`: `ofertas` y `mensajes` descartan el aviso entero; `avance` y `calificaciones` no tienen efecto.
  - Lo local del teléfono: horarios y canales.
- **Eliminar la cuenta.** Hay tres impedimentos en el código (`servicio_en_curso`, `reclamo_abierto`, `operadores_vinculados`) y la pantalla de bloqueo de la app no ofrece acciones. No hay acción masiva. Rescindir penaliza por tramo (0 a 3, ADR 0058). Liberar operadores no tiene endpoint de API. `docs/politicas/eliminacion_de_cuenta.md` declara dos impedimentos que el código no tiene: «incidencia grave o de emergencia abierta» y «registros del lote sin sincronizar».
- **Legal.** Términos, privacidad, eliminación de cuenta y preguntas frecuentes viven en `lang/es/legal.php`, `lang/es/sitio.php` y `config/legal.php`, y no se pueden editar. El contacto de la app sale de `.env` (`LEGAL_CONTACTO_*`) y el de la web, de Panel › Organización. La aceptación ocurre en el paso 1 del registro del cliente y en el paso 3 del operador. Los textos legales dicen «licencia o pasaporte», aunque hoy solo se pide la cédula.
- **Panel › Métricas.** Tiene período de 7, 30 o 90 días, embudo, solicitudes por departamento y estado, tiempos hasta adjudicar, rondas, tabla de proveedores y calidad. No tiene hora del día, solicitudes sin ofertas, calificaciones por departamento ni nada sobre avisos.

## Decisión

### A. Principios

1. **El servidor decide y entrega los catálogos**: categorías de ticket, tipos de documento, motivos, requisitos y categorías de aviso. Las apps no tienen listas fijas: las leen de la API.
2. **Todo dato que nace en una app tiene una vista en el panel**, o figura como excepción declarada en la matriz del ADR 0096. Una prueba de CI lo vigila.
3. **Contenido legal, soporte y contacto se editan desde el panel**, con versiones, y los consumen la web pública y las apps.
4. **Los flujos compartidos son iguales en las dos apps** y viven en `nucleo` de la app: registro con aceptación previa, estado de la cuenta, verificación y eliminación.
5. **Versión mínima.** El servidor informa una versión mínima y una recomendada por app y por plataforma. Bajo la mínima, la app se bloquea con una pantalla «Actualiza AgroYa» que lleva a la tienda, y la API responde `426`; bajo la recomendada, la app muestra un aviso que se puede cerrar. No hay forma vieja del contrato que conservar: el producto está en beta y nada está lanzado, así que los cambios de contrato se aplican directos, con la web y las dos apps en PR gemelos.
   **Nota (2026-12-28):** la app que no envía las cabeceras de versión (1.0.1 y anteriores) también se puede bloquear, con un interruptor apagado por defecto ([ADR 0106](0106-bloqueo-de-las-apps-que-no-dicen-su-version.md)).
6. **Tren de release.** La web y las apps salen juntas, con prueba en teléfono antes de `master`.
7. **Las apps nunca muestran Agrocom ni «propio».** La prioridad de los proveedores propios existe solo en el servidor y en el panel.

### B. Oleadas y avisos

- **Escalera del ADR 0045, implementada.** Primero se avisa a los propios y a los mejor calificados del departamento de la solicitud; después, por anillos cada T minutos (T más corto si la solicitud es urgente), sin salir del departamento salvo que el cliente amplíe; al final, a todos los elegibles.
- **Registro de cada aviso**, con operador, ciclo, paso, `avisado_en`, `entregado_en`, `visto_en`, `respondido_en` y resultado (`ofertó`, `omitió`, `en_visto`).
- **Departamentos donde trabajo.** Los elige el operador en la app y reemplazan a las macrorregiones en los avisos. Las macrorregiones quedan solo como filtro del mapa. La solicitud muestra siempre su departamento, y «En otro departamento» cuando llega por una ampliación.
- **Horario de silencio en el servidor**, en hora de La Paz. Al operador en silencio no se le avisa; recibe el aviso al salir del silencio si la solicitud sigue abierta. Ese tiempo no cuenta para «en visto». La alarma de la app también respeta el horario.
- **«Omitir»** se registra en el servidor con un endpoint nuevo.
- **«En visto»** es un aviso sin ofertar ni omitir en 24 horas, sin contar el tiempo en silencio, «Ocupado» o «En trabajo».
- **Penalización por no responder: solo baja la prioridad.** Con una tasa de respuesta menor al 50 % en 30 días, el operador pasa a oleadas más tardías. No toca las estrellas ni la reputación pública. El cliente no la ve; el operador ve su propia tasa en «Mi cuenta». Se recupera respondiendo. Los umbrales viven en la configuración de la plataforma.
- **Panel › Mercado › Avisos** (nuevo): alcance de cada oleada por departamento, solicitudes por hora del día (La Paz), tiempo desde el aviso hasta la primera oferta, solicitudes sin respuesta, tasa de respuesta por operador y calificaciones por departamento. La ficha del operador muestra sus departamentos, horario, filtros y tasa.

| Capa | Qué cambia |
|---|---|
| API | Tablas de oleadas, pasos y avisos; motor de escalera con T por configuración; endpoint para omitir; marcas de entrega y visto; departamentos donde trabaja y horario de silencio en las preferencias del operador; tasa de respuesta en «Mi cuenta» del operador; el departamento y la marca de ampliación en cada solicitud. |
| App cliente | Sin cambios visibles en este capítulo. |
| App operador | Control «Departamentos donde trabajo»; macrorregiones solo en el filtro del mapa; departamento y «En otro departamento» en la solicitud; «Omitir» llama al servidor; horario de silencio leído y guardado en el servidor, y respetado por la alarma; acuse de entrega y visto; tasa propia en «Mi cuenta». |
| Panel | Mercado › Avisos; en la ficha del operador, departamentos, horario, filtros y tasa; umbrales en Configuración. |

### C. Notificaciones

- **Una sola pantalla de avisos en cada app**, servida por `GET/PUT /api/preferencias/avisos`: interruptor general y categorías.
- Se retiran los booleanos `ofertas`, `mensajes`, `avance` y `calificaciones` de `neg_preferencias` y de `/api/notificaciones/preferencias`, directo y sin periodo de compatibilidad (principio 5).
- La pantalla del operador «Solicitudes que quiero recibir» tiene solo filtros que el servidor respeta: recibir, hectáreas mínimas, departamentos donde trabajo y tipos de aplicación.
- El horario de silencio pasa al servidor (capítulo B).
- El tema y el idioma de la app se guardan en `sec_usuario_preferencias`.
- **Punto 5 bis (enmienda, decisión del dueño, noche del 2026-12-21).** Los canales del aviso (sonido y vibración) también son de la cuenta, no del teléfono: se guardan junto con el tema y el idioma en `sec_usuario_preferencias` y se leen y escriben por `GET/PUT /api/preferencias/app`. El push de cada aviso respeta el canal que la cuenta guardó (`ArmarPush`, vía `CanalesDeAvisoDeCuenta`), **salvo la alarma de nueva solicitud**: esa siempre suena y vibra, sin importar lo que la cuenta haya guardado (ADR 0068 puntos 4 y 6, donde la única preferencia prevista para silenciarla es un interruptor dedicado que todavía no existe). Un fallo al leer el canal de la cuenta nunca frena el reparto del push a los demás destinatarios: se reporta y se usa el valor por defecto (los dos encendidos). Corrige las citas «ADR 0099 punto 5» del PR #705 (ADR 0099 punto 5, el tema y el idioma en `sec_usuario_preferencias`), que debían apuntar aquí.
- Panel › ficha de cada cuenta › «Notificaciones», en modo lectura.
- El cliente tiene por ahora solo categorías.

| Capa | Qué cambia |
|---|---|
| API | `GET/PUT /api/preferencias/avisos` como única fuente; retiro directo de los cuatro booleanos; tema, idioma y canales del aviso (sonido, vibración) en `sec_usuario_preferencias`, expuestos por `GET/PUT /api/preferencias/app` (punto 5 bis); la alarma de nueva solicitud ignora el canal de la cuenta. |
| App cliente | Una pantalla: interruptor general y categorías leídas del servidor; tema e idioma guardados en el servidor. |
| App operador | Lo mismo, más «Solicitudes que quiero recibir» con los cuatro filtros que el servidor respeta. |
| Panel | Sección «Notificaciones» de solo lectura en la ficha de cada cuenta. |

### D. Eliminar la cuenta

- **La pantalla de bloqueo es una lista de pendientes, cada uno con su acción:**
  - «Dar de baja todos mis trabajos»: con un motivo común; la app muestra antes la consecuencia sumada; el servidor procesa en una sola operación, todo o nada, y avisa a cada contraparte.
  - Retirar los reclamos que abrió la persona. Si los abrió la contraparte, se espera su resolución.
  - ~~«Liberar a mis operadores», con un endpoint nuevo.~~ **Retirado (decisión del dueño, 2026-12-21, enmienda al ADR 0101):** la unidad es la cuenta de operador y ya no hay empresas con varios operadores vinculados, así que este endpoint no se implementa. El impediment `operadores_vinculados` que queda en el código es del modelo anterior (`Proveedores\EliminacionDeProveedor`); su acción en la pantalla de bloqueo es «pide a un administrador el cambio de encargado» (ya existente en la política), no un endpoint de autoservicio.
- **Penalización provisional.** La penalización de esa baja se registra como provisional con la causa «baja de la cuenta». Queda firme solo si la persona conserva la cuenta; si la eliminación se ejecuta, se descarta.
- **La solicitud del cliente vuelve sola al mercado** (se republica) cuando el operador da de baja el trabajo, y el cliente recibe un aviso.
- **Se corrige la política** `docs/politicas/eliminacion_de_cuenta.md`: los impedimentos «incidencia grave o de emergencia abierta» y «registros del lote sin sincronizar» no existen en el código y se quitan de la política o se anotan como pendientes (ver «Pendiente por decidir»).

| Capa | Qué cambia |
|---|---|
| API | Baja masiva atómica con motivo común y vista previa de la consecuencia sumada; penalización provisional con causa «baja de la cuenta» que se confirma o se descarta; republicación automática con aviso al cliente; retiro de reclamos propios; endpoint para liberar operadores; cada impedimento con su acción. |
| App cliente | Lista de pendientes con acciones; confirmación con la consecuencia sumada. |
| App operador | Lo mismo, más «Liberar a mis operadores» para el encargado. |
| Panel | Las penalizaciones provisionales y su causa en Sanciones y en la ficha; la sección «Eliminación de cuenta» de la ficha (ADR 0096) muestra los pendientes. |

### E. Legal y páginas públicas

- **Pantalla previa común de aceptación** de términos y privacidad antes de empezar el registro, igual en las dos apps.
- **Documentos legales versionados con editor en el panel**: términos, privacidad, eliminación de cuenta, preguntas frecuentes y soporte. La web pública y las apps leen la versión vigente.
- **Contacto único** desde Panel › Organización; se retira `LEGAL_CONTACTO_*` del `.env`.
- Se corrige «licencia o pasaporte» en los textos legales: se pide solo la cédula.

| Capa | Qué cambia |
|---|---|
| API | Tabla de documentos legales versionados; endpoint de la versión vigente y del contacto; las aceptaciones referencian la versión. |
| App cliente | Pantalla previa de aceptación antes del registro; textos y contacto leídos del servidor. |
| App operador | La misma pantalla previa (deja de aceptarse en el paso 3); textos y contacto leídos del servidor. |
| Panel | Editor con versiones de los documentos legales y de soporte; contacto en Organización; la web pública lee la versión vigente. |

### F. Orden de entrega

Cada punto es una o más tareas con su PR; ninguno empieza antes que el que lo sostiene.

1. **Versión mínima.** Base de todo lo demás.
2. **Registro de avisos, «Omitir», departamentos donde trabajo y horario en el servidor.** Se mide antes de castigar. Depende de 1.
3. **Oleadas reales.** Depende de 2.
4. **Penalización por prioridad y Panel › Mercado › Avisos.** Depende de 2 y 3, y de la decisión sobre la escala de la tasa (pendiente 1).
5. **Notificaciones unificadas.** Depende de 1; el horario de silencio llega en 2.
6. **Eliminar la cuenta con «Dar de baja todos mis trabajos».** Depende de 1.
7. **Legal editable y aceptación previa.** Depende de 1.
8. **Fases pendientes del ADR 0096 (F2a a F8).** La F6 recibe las secciones de este ADR (Notificaciones, tasa, pendientes de eliminación).

## Pendiente por decidir

1. Cómo baja la prioridad un operador con tasa baja: a qué oleada pasa y si el escalón es fijo o proporcional a la tasa. El ADR fija solo el umbral inicial (50 % en 30 días) y que es configurable.
2. Cómo se arma cada anillo dentro del departamento. T es corto porque hay pocos operadores y son de temporada; su valor inicial es 5 minutos en una solicitud normal y 2 minutos en una urgente, configurable desde el panel.
3. Los filtros propios del cliente en la pantalla de avisos.
4. Si los impedimentos «incidencia grave o de emergencia abierta» y «registros del lote sin sincronizar» se quitan de la política o se implementan.
5. La prueba de CI que vigila el principio 2: su forma y dónde vive la matriz que lee.
6. Si el tiempo «en visto» se mide también al operador que no tiene ningún dispositivo con push.

## Consecuencias

- Las apps dejan de tener listas fijas: un catálogo nuevo se publica en el servidor y aparece sin una versión nueva de la app.
- Los cambios de contrato de este ADR se aplican directos, sin forma vieja que conservar, con la web y las dos apps en PR gemelos; la versión mínima bloquea la app que quedó atrás.
- La penalización por no responder no altera la reputación pública: el promedio de estrellas sigue siendo el de las calificaciones y las penalizaciones por rescisión.
- El panel pasa a ver lo que hoy solo vive en el teléfono (horario, filtros, preferencias) y lo que hoy no se registra (entrega, visto y resultado de cada aviso).
- `docs/especificacion/marketplace.md`, `docs/politicas/eliminacion_de_cuenta.md` y los textos legales se actualizan junto con el capítulo que los toca.
