# Documentos legales públicos: términos y privacidad

**Agrocom · Vigente** · Decisión: ADR 0046 (cuentas y verificación), ADR 0040 (ubicación y contacto) · Política hermana de `seguimiento_y_privacidad.md` y `verificacion_proveedores.md`

Las tiendas de aplicaciones y las apps necesitan dos páginas web públicas que puedan enlazar: los **términos y condiciones del servicio** y la **política de privacidad** de AgroYa. Esta política describe cómo se publican, cómo se versionan y cómo se actualizan.

## Páginas

| Documento | Ruta | Nombre de ruta |
|---|---|---|
| Términos y condiciones del servicio | `GET /terminos` | `legal.terminos` |
| Política de privacidad | `GET /privacidad` | `legal.privacidad` |

- Son públicas: no piden sesión, y quien ya inició sesión también puede abrirlas.
- Usan la plantilla única del sitio público (`templates/sitio-layout`, estilos en `resources/css/sitio.css`, solo con tokens): misma cabecera, pie y tema que el inicio, soporte y eliminar cuenta.
- El pie de la página de ingreso enlaza a las dos, y cada página enlaza a la otra.
- Cada documento termina con la sección «Contacto y datos del titular», armada con `config/legal.php`; lo que no está configurado se omite, sin marcas visibles.
- El texto vive en `lang/es/legal.php` (ADR 0013), con la misma redacción de tuteo del resto del sistema. Las vistas no llevan texto en duro.

## Producto y titular

El producto se llama **AgroYa** y el titular es **Agrocom**. AgroYa es un servicio que **conecta** a clientes con quienes prestan la fumigación (operadores), al estilo de un marketplace: Agrocom es el nexo y el registro del estado y del resultado, y no fumiga ni presta el servicio operativo. Los textos nunca dicen lo contrario. El sitio del servicio es `https://app.agroya.com.bo` y el de la empresa, `https://agrocom.com.bo`.

## Versión, vigencia y datos del titular

Todo vive en un solo lugar, `config/legal.php`:

- `documentos.terminos` y `documentos.privacidad`, cada uno con `version` (`AAAA-N`) y `vigente_desde` (fecha ISO). Cada documento tiene su propia versión: actualizar uno no cambia la del otro. Valores del respaldo: términos `2026-18` y privacidad `2026-16`, desde el 2026-12-29. Esto es el respaldo transitorio (ver nota de `config/legal.php`); la versión que de verdad se publica y se muestra en `/terminos` y `/privacidad` es la última fila publicada en `leg_versiones` (ADR 0099 punto 7, editor de Panel › Organización › Legal).
- Los plazos que el texto cita: `conservacion_verificacion_meses` (12), `conservacion_verificacion_dias_sin_antecedentes` (90), `eliminacion_gracia_dias` (7), `eliminacion_plazo_dias` (30), `respaldos_dias` (30), `conservacion_servicio_meses` (12) y `conservacion_emergencia_dias` (90). Deben coincidir con los de `eliminacion_de_cuenta.md`; si uno cambia allá, cambia aquí y sube la versión.
- `urls.terminos` y `urls.privacidad` (`LEGAL_TERMINOS_URL`, `LEGAL_PRIVACIDAD_URL`): la dirección https pública de cada página, la que las apps abren. Sin valor, se usa la ruta `legal.terminos` o `legal.privacidad` de este servidor.
- `edad_minima` (18): la edad para usar las apps, que el registro pide declarar.
- `producto`, `titular`, `sitio`, `sitio_empresa` y `direccion`, con sus valores vigentes por defecto.
- Datos que todavía no están definidos y entran por entorno, con valor nulo: `empresa.razon_social` (`LEGAL_RAZON_SOCIAL`), `empresa.nit` (`LEGAL_NIT`), `empresa.representante` (`LEGAL_REPRESENTANTE`), `empresa.jurisdiccion` (`LEGAL_JURISDICCION`), `contacto.correo` (`LEGAL_CONTACTO_CORREO`), `contacto.telefono` (`LEGAL_CONTACTO_TELEFONO`), `contacto.whatsapp` (`LEGAL_CONTACTO_WHATSAPP`) y `redes.facebook`, `redes.instagram`, `redes.tiktok` y `redes.youtube` (`LEGAL_RED_*`). La vista omite lo nulo y los textos que dependen de un dato (la jurisdicción) solo aparecen cuando existe.

La versión es una constante del código y no una variable de entorno: cambiarla es cambiar un texto legal y pasa por un PR.

## Aceptación y mayoría de edad en el registro

Las apps leen lo vigente de `GET /api/legal/vigentes` (público, sin token): por documento, `version`, `vigente_desde` y `url`, más `edad_minima` y el `contacto` de soporte. La app muestra las casillas de mayoría de edad y de aceptación antes de crear la cuenta. El autorregistro (`POST /api/clientes/registro` y `POST /api/proveedores/registro`) recibe:

- `email`: el correo de respaldo, adonde llega el código para recuperar el acceso o cambiar el teléfono.
- `mayor_de_edad`, `acepta_terminos_version` y `acepta_privacidad_version`: la casilla del registro es la aceptación única (ADR 0108). El servidor guarda la versión que la app mostró (o la vigente si no la envía) y no rechaza el registro por eso. `mayor_de_edad` se recibe y no se guarda.

Quedan dos filas en `sec_aceptaciones` (documento, versión, fecha y app), sin el identificador del dispositivo. Una cuenta que creó la oficina las guarda en su primer ingreso con `POST /api/cuenta/aceptaciones`: hasta entonces la sesión trae `legal_pendiente` y el servidor responde `403 aceptacion_pendiente` al publicar, negociar, escribir o subir fotos y documentos. Al eliminar la cuenta las filas se borran.

## Cómo se actualiza un documento

Los documentos se van actualizando versión a versión.

1. Se cambia el texto en `lang/es/legal.php`. Donde ya hay una versión publicada manda `leg_versiones`: hace falta además publicarla desde Panel › Organización › Legal, o con una migración que cambie solo las frases afectadas de la vigente (como `2027_02_17_100000_sincroniza_documentos_legales_con_las_apps`).
2. Si el cambio es de fondo (cambia lo que se recoge, para qué, quién lo ve, cuánto se conserva, o las obligaciones de las partes), se sube la versión del documento en `config/legal.php` (`2026-6` pasa a `2026-7`; al cambiar de año, `2027-1`) y se pone la fecha en que empieza a regir en `vigente_desde`. Una corrección de ortografía o de redacción que no cambia el sentido no sube la versión.
3. Se actualiza la política del repo que respalda el cambio (la tabla de abajo dice cuál) en el mismo PR. El texto legal no dice nada que una política o un ADR no diga.
4. Los cambios se publican en la propia página con su versión y fecha; no se envían avisos. Subir la versión no obliga a nadie a aceptar de nuevo: cada cuenta acepta una sola vez (ADR 0108). Una página inicial pública para clientes, con formularios de contacto, está prevista y todavía no existe; cuando exista, enlazará a estos documentos y se agregará como medio de aviso.
5. Un abogado puede revisar y afinar el texto en cualquier momento; cada ajuste es una versión nueva.

## De dónde sale cada afirmación

| Tema del texto | Respaldo |
|---|---|
| Qué es Agrocom, nexo y registro, operadores con vínculo directo con Agrocom | `negociacion.md`, `marketplace.md`, ADR 0028 |
| Dos apps, un tipo de cuenta por app, sin conversión, una persona con a lo sumo una cuenta de cada tipo | ADR 0046 §1 y §3 |
| Verificación: selfie con cámara y documento (CI o pasaporte), cada cuenta sube lo suyo, aprobación previa para operar | ADR 0046 §3, §4 |
| Operador: fotos y datos del dron, no ve el mapa ni oferta sin aprobación, declaración de mayoría de edad con una casilla (ADR 0075) | `verificacion_proveedores.md`, ADR 0042, ADR 0046 §3 |
| Sin autocontratación ni autocalificación | ADR 0046 §3 punto 10 |
| Negociación: precio por hectárea, rondas, máximo de ofertas, vigencia de 24 horas, adjudicación, precio congelado, nadie queda obligado | `negociacion.md`, `precio_y_pago.md` |
| Negociar requiere red | `CLAUDE.md` de `agroya` (excepción documentada de la negociación con red) |
| Sin cobro en la app, pago fuera, monto estimado y final | `precio_y_pago.md`, ADR 0034 |
| Durante el servicio: inicio, fotos, avance, cierre, qué ve el cliente, condiciones acordadas en el lote | `seguimiento_y_privacidad.md`, `seguridad.md`, ADR 0040 |
| Incidencias, botón de auxilio, emergencias | `seguridad.md` |
| Cancelaciones | `cancelacion.md` |
| Calificaciones y moderación | `calificacion.md` |
| Conducta, fotos, mensajes | `seguimiento_y_privacidad.md`, `negociacion.md` |
| Reclamos: plazos, proceso, resultados, apelación, seguro | `reclamos.md` |
| Suspensión, baja, apelación, alertas sin restricción automática | `verificacion_proveedores.md`, `calificacion.md`, `cancelacion.md`, ADR 0046 §4 punto 12 |
| Datos que se recogen | ADR 0042, ADR 0043, ADR 0046, `seguimiento_y_privacidad.md`, `verificacion_proveedores.md` |
| Quién ve qué y cuándo; el personal lee el chat solo con un reclamo abierto o un ticket de soporte sin cerrar sobre el trabajo, y cada lectura queda en la bitácora (acción `leido`) | `seguimiento_y_privacidad.md` (tabla «Quién ve qué»), ADR 0040 punto 6, ADR 0042 punto 4, ADR 0046 §4, `LeerChatComoPersonal`, ADR 0047 (enmienda del 2026-12-09, punto 8) |
| Ubicación (privacidad 2026-5): la del teléfono se lee solo al tocar «Usar mi ubicación», para mostrar dónde estás y centrar el mapa; no se envía al servidor ni la guarda la app; el servidor guarda solo el punto de la propiedad que marca el cliente; no hay ubicación del operador ni botón de auxilio | `lib/nucleo/permisos/ubicacion_puntual.dart` de `agroya`, ADR 0052, `docs/tiendas/google-play.md` de `agroya` (§3.9) |
| Conservación de mensajes y fotos: chat, fotos y texto de reclamos borrados 12 meses después del cierre del trabajo y del plazo de reclamo, nunca con un reclamo abierto (privacidad 2026-4, enmienda del ADR 0047 del 2026-12-09); calificación inmutable, sin reescribir lo confirmado | `PurgarRetencionDeServicios`, `config/retencion.php`, `seguimiento_y_privacidad.md`, `calificacion.md`, invariantes 2 y 8 |
| Protección: acceso restringido, URL firmada, borrado de la copia local de la selfie | ADR 0026, ADR 0046 §4 punto 16 |
| Cuenta falsa con documento ajeno: la oficina compara y elimina | ADR 0046 §3 punto 9 |
| Contenido de usuarios, reportar y bloquear, filtro y moderación | `seguimiento_y_privacidad.md`, ADR 0047 (puntos 15 a 19) |
| Eliminación de cuenta, gracia, plazos, qué se borra y qué se conserva (privacidad 2026-4: lo que hacen hoy los participantes de la eliminación, `app/Dominios/*/Aplicacion/Eliminacion*.php` y `AnonimizarCuentaDeSeguridad`) | `eliminacion_de_cuenta.md`, ADR 0047 |
| Tras eliminar la cuenta: selfie y documento borrados y persona anonimizada al ejecutar (sin registro antifraude), comentario de las calificaciones borrado, bitácora redactada, logs de 14 días, respaldos de 30 días | `eliminacion_de_cuenta.md`, ADR 0047 (enmienda del 2026-12-09), `AnonimizarCuentaDeSeguridad`, `EliminacionDeCalificaciones`, `RedactarBitacora`, `config/logging.php` |
| Ubicación de emergencia (90 días tras cerrar la incidencia) | `seguridad.md`, `seguimiento_y_privacidad.md`, ADR 0047 |
| Edad mínima de 18 años | `tiendas-y-privacidad.md` (1.8) |
| Sin costo por ahora; precios con aviso previo | `precio_y_pago.md`, ADR 0048 (exploratorio) |
| Contraseñas y códigos con hash, token revocable de 30 días, límites de intentos, HTTPS | `docs/seguridad/autenticacion.md` |
| Proveedores (correo SMTP, almacenamiento S3/R2, Google Maps, Firebase Cloud Messaging) | `docs/seguridad/autenticacion.md`, ADR 0009, ADR 0059, `config/fcm.php`, `tiendas-y-privacidad.md` (1.3, 1.12), `docs/tiendas/google-play.md` de `agroya` (§3.9) |
| Orden «Recomendado» de las ofertas y otras formas de ordenar (menor precio, mejor calificación, más reciente); los términos dicen que cuenta la calificación y otros criterios del servicio; no hay cupo de conversaciones | ADR 0076, `negociacion.md`, `ofertasOrden*` de la app |
| Cuenta «en espera», aprobación con documentos pendientes, recordatorios, reemplazo de un documento vigente | ADR 0066, ADR 0073 |
| Verificación del teléfono por WhatsApp y Meta como proveedor de envío (términos 2026-7, privacidad 2026-8): el servidor envía un código de 6 dígitos por WhatsApp al celular de la persona, y para entregarlo su número y el mensaje con el código pasan por Meta; el celular verificado identifica la cuenta y las cuentas nuevas se registran sin usuario ni contraseña, que el texto menciona solo «si tu cuenta los tiene»; nombre y apellido quedan en el teléfono hasta verificar el código, y antes solo se guarda la verificación en curso (teléfono y huella del código), que se borra a las 24 horas de vencida | ADR 0082 (reemplaza al ADR 0071). El retiro del usuario y la contraseña del texto llega con la etapa 3. **ADR 0086 (2026-12-16) retiró WhatsApp:** el código sale por SMS o correo; el texto de términos y privacidad que nombra WhatsApp y Meta se actualiza aparte, por decisión del dueño. **ADR 0089 retiró también el SMS, y el 2026-12-21 el dueño descartó SMS y WhatsApp definitivamente:** el código sale solo por correo (fila siguiente) |
| Código de acceso solo por correo (términos 2026-9, privacidad 2026-10): se entra y se registra con el correo verificado por un código de un solo uso; el celular se pide como dato de contacto, sin verificar; sin SMS ni Firebase Authentication (Firebase Cloud Messaging sigue para las notificaciones push); si se pierde el correo, la oficina verifica la identidad y carga uno nuevo | ADR 0089 (reemplaza en lo que es SMS a los ADR 0086 y 0087) |
| Preferencias de notificaciones por categoría, guardadas en el servidor (privacidad 2026-7) | ADR 0072 |
| Permisos de la alarma del operador en Android: pantalla completa, mostrar sobre otras apps y batería (privacidad 2026-7) | `android/app/src/operador/AndroidManifest.xml` de la app |
| Editar y volver a publicar una solicitud; plazo del operador para reclamar (30 días) | ADR 0064, ADR 0065, `config/reclamos.php` |
| Acceso y portabilidad: proceso manual por soporte o correo, respuesta en 30 días | ADR 0076, `derechos_de_datos.md` |
| Toda cuenta de campo es «operador»; ninguna página pública ni documento legal dice ya «proveedor» para nombrar a quien presta el servicio (términos y privacidad `2026-11`) | ADR 0101, decisión del dueño del 2026-12-22 |
| Solo hay dos tipos de cuenta (cliente y operador); el operador responde por su dron o sus drones, sin categorías adicionales; la aprobación revisa identidad y las fotos y los datos del dron, no documentos de habilitación profesional ni de seguro (términos y privacidad `2026-12`) | ADR 0101, decisión del dueño del 2026-12-22, `RequisitosDocumentales`, `FotosObligatorias` |
| «Trabajo terminado» lo marca el operador, no el cliente; desde ese momento el chat queda solo para leer y corren los plazos para calificar y reclamar (términos `2026-13`) | ADR 0102, decisión del dueño del 2026-12-28 |
| Fotos del avance (quién las sube, quién las ve, cuánto se conservan, sin la ubicación de la foto), cierre por el administrador, «Trabajo en marcha», aprobación con documentos o fotos del dron pendientes, mapa visible sin aprobación, cédula por los dos lados, y cultivo y obstáculos en la solicitud (términos `2026-14`, privacidad `2026-13`) | ADR 0094, 0098, 0102, 0103 y 0104, `GestionarAvancesDelTrabajo`, `EliminacionDeAvances`, `PurgarRetencionDeServicios`, decisión del dueño del 2026-12-28 |
| Sin re-aceptación ni constancia guardada, la propiedad la ven los operadores registrados, incluso los que siguen en revisión, colindantes sensibles en las observaciones de la solicitud, regla de conducta también para las fotos del avance, chat abierto mientras haya un reclamo (términos `2026-15`, privacidad `2026-14`) | Enmienda del 2026-12-22 al ADR 0077, ADR 0094, ADR 0102 punto 7, `Mensajeria::soloLectura`, `tiendas-y-privacidad.md` (1.9), decisión del dueño del 2026-12-28 |
| Aceptación única: al registrarse o en el primer ingreso si otra persona creó la cuenta; versión, fecha y app guardadas mientras exista la cuenta (términos `2026-16`, privacidad `2026-15`) | ADR 0108, decisión del dueño del 2026-12-28, `ExigirAceptacionLegal` |
| Cada trabajo se rige por la versión publicada el día en que se adjudicó, salvo que la nueva sea más favorable (términos `2026-17`) | Decisión del dueño del 2026-12-28; `sol_solicitudes_servicio.adjudicada_en` y `leg_versiones.publicada_en` (ver «Cambios de versión y aceptación hoy») |
| Solo cuentas de cliente y de operador; quien acepta un trabajo lo hace; el orden de avisos y de «Recomendado» se explica por la calificación y otros criterios del servicio, y se dice que hay operadores que trabajan para Agrocom; la plataforma puede retirar una oferta cuando el operador ya no está disponible, sin decir el motivo; veto de 5 años renovable, eliminación por la oficina tras un año sin actividad, contactos de referencia, elección del dron e indicador interno de la cuenta (términos y privacidad, versión de `2027_03_06_100000`) | Decisión del dueño del 2026-12-29, que aprobó el texto |
| Derechos del usuario y canal de contacto | `tiendas-y-privacidad.md` (2.3, T15) y la decisión del dueño del 27/11/2026 |
| Responsabilidades entre las partes | `seguridad.md`, `reclamos.md`, `tiendas-y-privacidad.md` (1.4 y 1.9) |

Los términos y la privacidad describen lo que hacen las apps y el servidor de la versión con la que se publican. La regla que limita los trabajos que puede tomar un operador la ve el operador en su app; los textos públicos no la explican. Los plazos de conservación tras eliminar una cuenta y la regla de lectura del chat son los que implementa el PR de retención (rama `feature/retencion-y-lectura-chat`, enmienda del 2026-12-09 al ADR 0047): este texto depende de que ese PR entre antes. Donde todavía difiere de lo que prevén `seguimiento_y_privacidad.md` y `seguridad.md` (reportar y bloquear en el chat, ubicación de emergencia), el texto sigue al código; cuando se implemente lo previsto, se sube la versión.

Los textos de responsabilidad, derechos y plazos de respuesta (30 días) salen de la decisión del dueño del 27/11/2026 y de los requisitos de las tiendas descritos en `tiendas-y-privacidad.md`; los ajustes de código que esos textos suponen están en la tabla «términos → ajuste de código» de ese documento.

## Publicación del texto de 2027_03_06

`2027_03_06_100000_publica_los_documentos_de_solo_cliente_y_operador` publica, al desplegar, una versión nueva de los términos, la privacidad, «Eliminar tu cuenta» y las preguntas frecuentes, con la fecha de ese día como vigencia. El texto es la foto fija `database/datos/legal_2027_03_06.json`. Como reemplaza documentos enteros, no publica sobre lo editado en el panel: si el documento tiene alguna versión publicada por una persona, el texto queda como borrador para que un administrador lo publique; si ya había un borrador abierto, no lo toca. Los dos casos quedan en el log.

## Revisión

Los dos documentos salen sin aviso de borrador por decisión del dueño. Un abogado boliviano puede afinarlos (las preguntas están en la sección 3 de `tiendas-y-privacidad.md`); su revisión entra como una versión nueva.

## Pruebas

`tests/Unit/Seguridad/RegistroConConstanciasTest.php` verifica que el autorregistro exige el correo, que una versión vieja no bloquea el registro, y lo que entrega `GET /api/legal/vigentes`. `tests/Feature/Legal/PaginasLegalesTest.php` verifica que las dos rutas existen, responden sin sesión, muestran la versión y la vigencia, no llevan aviso de borrador ni marcas pendientes, resuelven todos los marcadores y omiten o muestran los datos de contacto según estén configurados. `ClavesDeIdiomaTest`, `RedaccionNeutraTest` y `TokensColorTest` cubren las claves de idioma, el tuteo y el uso de tokens.

## Cambios de versión y aceptación hoy

**Qué versión rige un trabajo:** la que estaba publicada el día en que se adjudicó, salvo que la nueva sea más favorable para la persona. No depende de la versión que aceptó cada cuenta. Se resuelve con `adjudicada_en` de la solicitud y la última fila de `leg_versiones` con `publicada_en` hasta ese día. Las versiones publicadas no se reescriben ni se borran al publicar otra, y `agroya:limpiar-base` las conserva; Panel › Organización › Legal lista el número y la fecha de cada una, pero no su texto: el de una versión anterior hoy solo se lee en la base.

Cuando un texto cambia, se publica la versión nueva con su fecha. No se vuelve a pedir la aceptación: cada cuenta acepta una sola vez, al registrarse en la app o en su primer ingreso si la creó la oficina (ADR 0108). El servidor guarda la versión, la fecha y la app mientras exista la cuenta.

Las tiendas no exigen volver a aceptar cada versión ni guardar la constancia por un plazo (`tiendas-y-privacidad.md` 1.9), y el dueño decidió el 2026-12-28 quitarlo de los textos.

Google sí exige aceptar los términos antes de crear contenido, sin poder saltarlo: lo cumplen la casilla del registro y la pantalla del primer ingreso, y el servidor lo hace cumplir. Las rutas están en `ExigirAceptacionLegal`; soporte y la eliminación de la cuenta quedan disponibles.
