# Especificación del marketplace de fumigación con drones

**Agrocom SRL · Documento oficial vigente · fuente de verdad funcional y técnica**

Agrocom es un marketplace de servicios de fumigación con drones. Un cliente publica una solicitud sobre su propiedad con un precio por hectárea; los operadores la ven en un mapa, aceptan el precio o contraofertan; el cliente compara las ofertas, elige una y negocia hasta acordar. Agrocom es el nexo entre las partes y el registro del estado y del resultado. Lo operativo en el lote (cómo se trabaja, cuándo se vuela, qué se mezcla) lo acuerdan en persona el cliente y el operador. El mercado es de oferta y demanda: el precio nace de la negociación.

Este documento define el producto. Las decisiones que lo sostienen están en `docs/decisiones/` (ADR 0027 a 0047), las reglas de operación en `docs/politicas/` y la lista exacta de recursos, estados y reglas para implementar en `docs/especificacion/negociacion-contrato.md`. Cuando un valor numérico figura aquí como «parámetro», vive en la configuración del sistema (ADR 0016) y un administrador puede ajustarlo sin desplegar.

## 1. Principios

1. **Solicitud por solicitud.** Toda relación comercial es una solicitud de servicio con su precio acordado.
2. **El precio se negocia.** El cliente propone un precio por hectárea; cada operador lo acepta o propone el suyo; el cliente elige. El cliente decide: ninguna tarifa se impone y ningún proveedor tiene prioridad sobre otro.
3. **Una oferta vigente por negociación.** En cada negociación hay a lo sumo una oferta vigente, y la última oferta aceptada por la contraparte es el acuerdo.
4. **Confianza verificable.** Cualquiera se registra y entra a la app, pero ningún cliente publica ni acepta ofertas, y ningún proveedor ofrece ni acepta, sin la aprobación de un administrador de su cuenta, que exige selfie y documento de identidad; ningún dron vuela sin aprobación y sin fotos (ADR 0032, ADR 0042, ADR 0046).
5. **Negociar y decidir requieren red.** Publicar, ofertar, contraofertar, aceptar, finalizar, rescindir y calificar exigen conexión. Lo que ocurre en el lote lo acuerdan las partes en persona: la API no recibe porcentaje de avance, hectáreas ni ubicación (ADR 0052); el operador puede subir fotos del avance (ADR 0104).
6. **Un solo rol escritor por registro.** Cada registro lo escribe un solo actor; las correcciones son registros nuevos con motivo y autor.
7. **Decimales exactos.** Hectáreas y montos se manejan como decimal exacto, nunca como punto flotante.
8. **Todo queda auditado.** Cada transición de estado deja una fila de historial con autor, motivo y momento (ADR 0007).
9. **Sin cobro en la aplicación.** La app muestra el precio acordado y el monto a pagar; el pago ocurre fuera de ella y la plataforma no lo registra (ADR 0034 y 0052).
10. **Datos de contacto solo tras adjudicar.** El cliente y el operador se ven los datos personales cuando la oferta se adjudica (ADR 0040).

## 2. Actores y roles

| Actor | Descripción | Superficie |
|---|---|---|
| **Cliente** | Persona o empresa que publica la solicitud, compara ofertas, elige, rescinde si hace falta, y califica. | App móvil `cliente` (online) y web |
| **Operador** | Opera el dron. Puede ser empleado de Agrocom, independiente o operador de un proveedor tercero. Ve el mapa de solicitudes abiertas, ofrece y consulta los servicios que le adjudicaron (`GET /proveedores/mi/servicios`). | App móvil `operador` (online) |
| **Proveedor** | Entidad que presta el servicio: Agrocom (propio), un operador independiente o una empresa o dueño de drones con sus operadores (tercero). | Web y app |
| **Dueño de dron** | Quien posee el dron. | Web y app |
| **Administrador** | Personal de Agrocom que ve todo el panel: verifica y aprueba clientes, proveedores, operadores y drones; atiende incidencias, emergencias y reclamos; modera calificaciones; configura parámetros; administra usuarios y roles. | Web (panel) |
| **Operador** | Quien opera el dron en campo: proveedor independiente u operador de una empresa; tiene su propia cuenta de proveedor. | App `operador` |

Hay tres tipos de cuenta (ADR 0046). La **cuenta de panel** es del personal de Agrocom, tiene un solo rol (el Administrador, que es el rol del sistema, u otro rol del panel que el administrador crea en /panel/roles) y las acciones se autorizan por los permisos de ese rol. La **cuenta de cliente** entra a la app `cliente` y la **cuenta de proveedor** a la app `operador`: cada app admite un solo tipo, cada cuenta entra con un código que llega a su correo (ADR 0089; correo y celular únicos por tipo de cuenta, el celular como contacto sin verificar; el registro no pide usuario ni contraseña, ADR 0086, que reemplaza al 0082) y tiene su propia verificación de identidad y su propia aprobación, y no hay conversión de una en otra ni selector de rol. Un cliente que quiere ser proveedor se registra de nuevo en la app del operador. Una persona real, identificada por su documento, tiene a lo sumo una cuenta de cliente y una de proveedor (§4.10). Una persona no ofrece sobre una solicitud propia, ni con su otra cuenta. Un administrador no modera lo que él mismo calificó.

## 3. Flujo de punta a punta

1. El cliente registra su **propiedad** y sus **lotes** en el mapa (geometría y hectáreas) una sola vez, con fotos del estado del terreno si quiere.
2. El cliente aprobado crea una **solicitud**: lotes a fumigar, hectáreas, cultivo, tipo de aplicación, producto, fecha deseada (que puede estar a semanas o meses), accesos, observaciones, requisitos opcionales (como la capacidad mínima del dron) y **precio por hectárea**, que pone él. Si pisa una ventana agronómica que se pierde (siembra, cosecha, plaga), puede declarar la solicitud **urgente** con una fecha límite (§6.16). La ubicación es el departamento y la provincia del terreno, que elige de un catálogo, más el municipio como texto. Por defecto la solicitud se ofrece a los proveedores que trabajan en ese departamento; si ninguno le convence, el cliente puede elegir «Buscar también en otros departamentos», al publicar o después (§6.17). Al publicarla queda `abierta`.
3. Los operadores aprobados ven la solicitud en el **mapa de solicitudes abiertas**, con filtros por departamento, hectáreas, precio, fecha y cultivo. No hay zonas: el único filtro geográfico es el departamento. El operador ve las solicitudes de los departamentos donde dice trabajar y, si el cliente las amplió, también las de otros departamentos, marcadas «En otro departamento»; decide si quiere ir y el viaje se acuerda en la negociación. Quien tiene activados los avisos los recibe por **oleadas** (§6.10): primero los proveedores propios de Agrocom y los mejor calificados que cumplen todos los filtros, luego, anillo por anillo, a más, y al final a todos los elegibles del alcance autorizado (la súper ola), sin avisar dos veces al mismo en un ciclo (ADR 0045). La negociación es **asíncrona**: los operadores responden cuando pueden y no hay un chat en vivo. Un proveedor aún no aprobado no ve el mapa: ve solo cuántas solicitudes abiertas hay (§6.14).
4. Antes de ofertar, el operador abre el detalle: ubicación de la propiedad (un punto), hectáreas, cultivo, accesos, observaciones y fotos del terreno. No ve datos de contacto del cliente.
5. El operador **acepta el precio propuesto** o **contraoferta** su precio por hectárea, indicando el dron con el que trabajará. Esa es su **aceptación** y llega a la **bandeja de entrada** del cliente (§6.11); ofertar no oculta la solicitud a los demás. Si nadie acepta, queda «Esperando operador» y el cliente la relanza o la cancela (§6.10).
6. El cliente compara las ofertas (precio por hectárea y total, calificación, dron), ordenadas por defecto con los proveedores propios primero y luego por calificación, y **acepta una**, **contraoferta** o **rechaza**. La negociación avanza por rondas: en cada una solo una parte tiene la oferta vigente (ADR 0030). Diseño previsto, aún no implementado (ADR 0076): el cliente conversa con hasta 3 operadores a la vez y las demás aceptaciones esperan en una cola que el cliente no ve (§6.11). Cuando la conversación llega a un punto sólido, el cliente marca la solicitud **«En acuerdo»** y ya no se avisa a más operadores.
7. Cuando una parte acepta la oferta vigente de la otra, la oferta se **adjudica**: la solicitud queda `adjudicada` con su precio acordado, las demás negociaciones se cierran y se abren los datos de contacto y el chat entre las dos partes.
8. Las partes acuerdan en persona cómo trabajan y conversan por el chat (ADR 0040). El operador puede subir fotos del avance (ADR 0104); la app no registra porcentaje, hectáreas ni ubicación: Agrocom registra quién acordó qué, a qué precio y cómo terminó (ADR 0052).
9. El **operador finaliza** el servicio («Trabajo terminado», ADR 0102). El sistema congela el monto final (hectáreas solicitadas por precio acordado) y se muestra a ambos como el monto a pagar, fuera de la app. La solicitud queda `finalizada`. Cualquiera de las dos partes puede en cambio **rescindir** el servicio adjudicado con motivo: la solicitud queda `cancelada` y quien rescinde recibe una penalización (ADR 0052).
10. El cliente califica al proveedor y la solicitud queda `calificada`; el proveedor califica al cliente, que ve esa reseña con el nombre visible del autor (ADR 0051). Cualquiera puede abrir un reclamo dentro de su plazo.

## 4. Modelo de datos

Convenciones: dominio en español, prefijo de tabla por módulo (ADR 0011), borrado lógico (ADR 0007), importes y hectáreas en `DECIMAL`. Cada módulo escribe solo sus tablas y se comunica con los demás por contratos y eventos (ADR 0003). Prefijos: `sol_` (clientes, propiedades y solicitudes), `prv_` (proveedores), `flo_` (flota), `neg_` (negociación), `seg_` (seguimiento: avance, mensajes y ubicación), `cal_` (calificaciones), `rcl_` (reclamos), `sop_` (tickets de soporte).

### 4.1 Clientes y propiedades

- **`sol_clientes`**: `id`, `usuario_id`, `tipo` (`persona` | `empresa`), `razon_social`, `documento_fiscal`, `telefono`, `nombre_comercial`, `logo_ref` (ambos opcionales; `razon_social` y `documento_fiscal`, el NIT, son opcionales cuando el cliente es una persona), `estado` (el ciclo de aprobación de §5.2: nace `pendiente`), `motivo_estado`, `calificacion_promedio` (decimal 3,2), `calificaciones_conteo`.
- **`sol_cliente_contactos`**: personas de referencia del cliente. `id`, `cliente_id`, `nombre`, `telefono`, `cargo` (nulo), `es_principal`, baja lógica. Una empresa tiene al menos un contacto vigente; hay un solo principal vigente (el primero que se crea; si se da de baja, lo releva el más antiguo). La solicitud guarda `contacto_id` (`sol_solicitudes_servicio`): el elegido al crearla o, si no elige, el principal de la empresa. Tras adjudicar, el proveedor recibe el nombre, el teléfono y el cargo de esa persona, y la razón social de la empresa; antes de adjudicar no ve ninguno (ADR 0043).
- **`sol_terrenos`**: la propiedad o lote del cliente. `id`, `uuid_cliente` (opcional, único: hace idempotente el registro desde la app), `cliente_id`, `nombre`, `geometria` (GeoJSON `Point`: la ubicación de la propiedad, un solo punto; no se dibujan lotes ni polígonos, ADR 0095. Un `Polygon`/`MultiPolygon` heredado se lee por su centro), `hectareas` (decimal 12,4), `cultivo`, `referencias_acceso`, `colindantes_sensibles` (texto: apiarios, cultivos orgánicos, viviendas), `limpieza` (`limpio`, `algunos_obstaculos` o `muchos_obstaculos`, catálogo de HU-73; no es lo mismo que `acceso_dificil`), `departamento_codigo` y `provincia_codigo` (del catálogo; obligatorios para publicar), `municipio` (texto libre), `estado_terreno` (texto breve: maleza, humedad, obstáculos, líneas eléctricas).
- **`sol_terreno_fotos`**: `id`, `terreno_id`, `archivo`, `hash`, `bytes`, `descripcion`. Imagen comprimida a menos de 300 KB, hasta 10 por terreno (`medios.limites.por_entidad.terreno_fotos`, ADR 0050), en el disco privado. Las sube el cliente dueño y las ve el operador en el detalle de la solicitud antes de ofertar, con una URL firmada de corta vida (15 minutos).
- **`sol_departamentos`** y **`sol_provincias`**: catálogo oficial de Bolivia (9 departamentos y 112 provincias, con el código del INE), de solo lectura y sin geometría. No es una zona administrable. Se publica en `GET /catalogos/ubicaciones`. El departamento es el único filtro geográfico (decide a quién llega la solicitud, §6.17); la provincia y el municipio informan al operador.
- No hay precio de referencia: los precios los ponen el cliente y el proveedor (ADR 0045).

### 4.2 Solicitud de servicio

**`sol_solicitudes_servicio`**

| Columna | Tipo | Nota |
|---|---|---|
| `id`, `uuid_cliente` | PK, uuid único | El `uuid_cliente` nace en el dispositivo y hace idempotente la creación |
| `cliente_id` | FK | |
| `terrenos` | relación | Uno o varios terrenos o lotes del mismo cliente (`sol_solicitud_terrenos`) |
| `tipo_aplicacion` | enum | `herbicida`, `insecticida`, `fungicida`, `fertilizante_foliar`, `desecante`, `otro` |
| `hectareas_solicitadas` | decimal 12,4 | No supera la suma de las hectáreas de los terrenos elegidos |
| `producto_indicado` | texto | Producto o caldo que el cliente o su agrónomo indican (marca, dosis). Si el cliente solo marca `productos`, el servidor lo arma con sus nombres |
| `tipo_insumo` | texto, nulo | `liquido` o `solido` (HU-79); obligatorio si hay `productos` |
| `productos` | JSON, nulo | Códigos del catálogo de productos de su tipo de insumo (`GET /catalogos/productos`): líquido = `insecticida`, `herbicida`, `fungicida`, `fertilizante`, `coadyuvante`, `antiespumante`; sólido = `fertilizante`, `semilla_pasto`. Uno fuera de ese catálogo responde 422 |
| `numero_aplicaciones` | entero, nulo | De 1 a `negociacion.aplicaciones_maximas` (3) |
| `limpieza` | texto | Condición del terreno congelada en la solicitud como la ubicación: la que envía el cliente o, si no, la del terreno al crearla; si aún falta, se copia del terreno al publicar |
| `aporta_producto` | enum | `cliente` o `proveedor` |
| `ventana_desde`, `ventana_hasta` | fecha | Fecha deseada, opcional; puede estar hasta `negociacion.anticipacion_maxima_dias` en el futuro. No vence la solicitud: esta sigue hasta que se adjudica o el cliente la cancela |
| `departamento_codigo`, `provincia_codigo`, `municipio` | texto | Se copian del terreno al publicar (con varios terrenos, deben compartir departamento) y no cambian si el terreno se corrige después; nulos en `borrador`. Departamento y provincia son códigos del INE y la provincia debe ser del departamento |
| `alcance`, `alcance_ampliado_en` | texto, fecha y hora | `departamento` (por defecto: se ofrece a los proveedores que trabajan en su departamento) o `ampliado` (el cliente autorizó ofrecerla también en otros departamentos; `alcance_ampliado_en` es nulo mientras no está ampliada). Lo cambia solo el cliente, mientras no esté adjudicada (§6.17) |
| `requisitos` | JSON | Requisitos del cliente por clave de criterio, p. ej. `dron_capacidad_min_l`; nulos si no pide ninguno |
| `urgente`, `fecha_limite`, `motivo_urgencia` | booleano, fecha, texto | La urgencia la declara el cliente; el sistema no la deduce. `fecha_limite` (día de Bolivia) es obligatoria si `urgente`, dentro de `negociacion.urgencia.dias_maximos` (14) desde hoy, y distinta de la fecha deseada: esta no puede ser posterior. `motivo_urgencia` es opcional (`plaga`, `siembra`, `cosecha`, `clima`, `otro`). Sin `urgente`, los otros dos son nulos (CHECK). Ver §6.16 |
| `observaciones` | texto | Accesos, horarios, restricciones |
| `precio_ha_propuesto` | decimal 14,4 | Moneda del sistema (parámetro, bolivianos) |
| `justificacion_precio` | texto (500), nulo | Por qué el cliente propone ese precio; lo escribe solo el cliente y lo ve el proveedor (ADR 0049) |
| `precio_ha_acordado`, `monto_estimado` | decimal | El estimado es hectáreas solicitadas por el precio vigente (propuesto o, tras adjudicar, acordado); lo calcula el servidor y es de solo lectura |
| `hectareas_ejecutadas`, `porcentaje_avance`, `monto_final` | decimal | Los fija el cierre por el cliente: hectáreas ejecutadas = solicitadas, avance en 100 y monto final = hectáreas por precio acordado (ADR 0052). Quedan como columnas para el serializador; el servidor ya no recibe avance |
| `rescindida_por`, `motivo_rescision`, `rescindida_en` | enum, texto, fecha | Quién rescindió el servicio (`cliente` o `proveedor`), con qué motivo y cuándo; nulos si no se rescindió (ADR 0052) |
| `estado` | enum | Ver §5.1 |
| `oferta_adjudicada_id`, `proveedor_id`, `equipo_id` | FK nulas | Se fijan al adjudicar |
| `motivo_cancelacion`, `cancelada_por` | nulos | |

**`sol_solicitud_cambios_estado`**: `solicitud_id`, `estado_anterior`, `estado_nuevo`, `actor_usuario_id`, `origen`, `motivo`, `creado_en`. Solo se inserta.

### 4.3 Proveedores y personas

- **`prv_proveedores`**: `id`, `usuario_titular_id`, `tipo` (`propio` | `independiente` | `tercero`), `razon_social`, `documento_fiscal` (NIT), `nombre_comercial` y `logo_ref` (opcionales), `disponibilidad` (`disponible` | `ocupado` | `en_trabajo`, la fija el titular a mano; los dos últimos no reciben avisos de nuevas solicitudes), `disponibilidad_cambiada_en`, `disponibilidad_cambiada_por`, `estado` (§5.2), `calificacion_promedio`, `calificaciones_conteo`, `tasa_cancelacion`, `aprobado_por`, `aprobado_en`. Agrocom existe como un proveedor de tipo `propio`; compite en igualdad con los demás.
- **`prv_proveedor_departamentos`**: `proveedor_id`, `departamento_codigo` (`UNIQUE` por par). Los «departamentos donde trabaja» del proveedor, al menos uno, del catálogo `sol_departamentos`; los define el titular (el encargado, en una empresa) y rigen para todos sus operadores (§6.17). Sin clave foránea entre módulos: se validan con el contrato `LecturaUbicaciones`.
- **`prv_operadores`**: `id`, `proveedor_id`, `usuario_id` (los nombres, el documento y el teléfono son los de su `sec_personas` y su cuenta), `disponibilidad` (el interruptor propio del operador de un proveedor tercero, con su fecha y autor del cambio; en un independiente rige el del proveedor), `puede_ofertar` (delegación de la oferta que da el encargado; apagada por defecto, con fecha y autor del cambio), `estado` (`pendiente` | `aprobado` | `suspendido` | `rechazado` | `baja`). Ya no tiene `licencia_numero`, `licencia_vence` ni `categoria_habilitacion` (ADR 0054 enmendado, ADR 0101): toda cuenta de campo es operador, sin categoría de habilitación ni licencia.
- **`ver_documentos`**: `id`, `sujeto_tipo` (`proveedor` | `operador`), `sujeto_id`, `tipo` (`selfie`, `cedula_anverso`, `cedula_reverso`: las tres obligatorias, fotos; ADR 0054), `archivo_ref`, `vence_en`, `estado` (`en_revision` | `aprobado` | `rechazado` | `vencido`), `revisado_por`, `motivo_rechazo`. Ruta de archivo según ADR 0026.

### 4.4 Flota

- **`flo_drones`** (`operador_proveedor_id` es el proveedor que pone a trabajar el dron, no el rol «operador» de las apps): `id`, `dueno_proveedor_id`, `operador_proveedor_id`, `marca`, `modelo`, `capacidad_tanque_l` (decimal) (sin número de serie, año ni ancho de pasada desde el ADR 0090), `ciclos_bateria` (entero; único dato de mantenimiento que se conserva), `estado` (`pendiente` | `aprobado` | `suspendido` | `rechazado` | `baja`), `origen` (`flota_agrocom` | `vendido_por_agrocom` | `externo`).
- **`flo_dron_fotos`**: `id`, `dron_id`, `archivo_ref`, `bytes`, `estado` (`en_revision` | `aprobada` | `rechazada`), `motivo_rechazo`. Las fotos no tienen tipo: el proveedor sube las que quiera y un dron necesita al menos una aprobada para aprobarse (ADR 0042 y 0091). El cliente ve las aprobadas.
- **`flo_equipos`**: `id`, `proveedor_id`, `operador_id`, `dron_id`, `vigente_desde`, `vigente_hasta`. Un equipo es la combinación operativa que ejecuta una solicitud. Un operador y un dron no pueden estar en dos equipos vigentes a la vez.

### 4.5 Negociación

- **`neg_ofertas`**: una fila por oferta de una negociación. `id`, `uuid_cliente`, `solicitud_id`, `proveedor_id`, `equipo_id`, `numero` (1, 2, 3… dentro de la negociación), `autor_rol` (`proveedor` | `cliente`), `autor_usuario_id`, `tipo` (`acepta_propuesta` | `contraoferta`), `precio_ha` (decimal 14,4), `mensaje` (hasta 280 caracteres; en la API, `nota`), `justificacion_precio` (hasta 500, nulo; la escribe solo el autor de la oferta, ADR 0049), `monto_estimado` (total que calcula el servidor), `es_definitiva` (bool), `estado` (§5.3), `vence_en`, `respondida_en`, `motivo`. La negociación es el conjunto de ofertas de un `(solicitud_id, proveedor_id)`; un índice único parcial garantiza una sola oferta `vigente` por negociación y otro una sola `aceptada` por solicitud.
- **`neg_negociaciones`**: una fila por negociación de un proveedor en una solicitud. `id`, `solicitud_id`, `proveedor_id`, `estado` (`en_cola` | `en_bandeja` | `en_conversacion` | `adjudicada` | `rechazada` | `retirada` | `vencida` | `cerrada`; §5.3), `casilla` (1 a `cupo_negociaciones` mientras ocupa un lugar de la bandeja; nula en cola y al cerrarse), `aceptada_en` (llegada, base del orden de la cola), `liberada_en`, `vista_en`, `aviso_entregado_en`, `cerrada_en`. Índice único parcial `(solicitud_id, proveedor_id)` entre las negociaciones activas (`en_cola`, `en_bandeja`, `en_conversacion`) y `UNIQUE (solicitud_id, casilla) WHERE casilla IS NOT NULL`: el cupo del cliente lo garantiza la base de datos. `neg_ofertas.negociacion_id` la referencia y `neg_ofertas.vence_en` es nulo mientras la oferta espera `en_cola`.
- **`neg_ofertas.incumple`**: lista de claves de requisito del cliente que el equipo de la oferta no cumple (p. ej. `dron_capacidad`); vacía si cumple todo. No bloquea la oferta: el cliente la ve marcada.
- **`neg_oleadas`**: una fila por solicitud con el estado del aviso por oleadas: `estado` (`activa` | `detenida` | `esperando` | `terminada`; `detenida` es la solicitud «En acuerdo» y `esperando` es «Esperando operador»), `ciclo`, `paso`, `proxima_en`, `abierta_a_todos_en` (cuando salió la súper ola; «todos» son los elegibles del alcance autorizado, no otros departamentos si el cliente no amplió), `detenida_en`, `perfil` (`normal` | `urgente`, fijado por ciclo; §6.16) y la programación del relanzamiento que elige el cliente: `relanzamiento_dias`, `relanzamiento_hora`, `proximo_relanzamiento_en`, `ultimo_relanzamiento_en`.
- **`neg_oleada_pasos`**: lo que ocurrió en cada paso de cada ciclo: `solicitud_id`, `ciclo`, `paso`, `ejecutado_en`, `cumplen`, `nuevos_avisados`, `origen` (`reloj`, `relanzamiento`, `cliente`, `ampliacion` o `admin`) y `parametros` (lo que usó el paso: perfil, intervalo, criterios relajados). Solo se inserta.
- **`neg_oleada_avisos`**: a qué proveedor se avisó, en qué ciclo y paso: `solicitud_id`, `proveedor_id`, `ciclo`, `paso`, `avisado_en`, `entregado_en` (nulo hasta que el aviso sale). `UNIQUE (solicitud_id, proveedor_id, ciclo)`: nunca se avisa dos veces al mismo proveedor en un ciclo. Solo se inserta.
- **`neg_cancelaciones`**: registro informativo de cancelaciones tras adjudicar: `solicitud_id`, `parte` (`cliente` | `proveedor`), `motivo`, `creado_en`. Alimenta la tasa de cancelación visible; no genera sanción automática (ADR 0033).

### 4.6 Chat, bloqueos e incidencias

De la ejecución la API guarda solo las fotos del avance, `sol_solicitud_avances` (ADR 0104); no guarda porcentaje, hectáreas ni ubicación (ADR 0052). Los registros que quedan llevan `uuid_cliente` para que reintentar una petición no duplique nada.

- **`seg_mensajes`**: `id`, `uuid_cliente`, `solicitud_id`, `autor_usuario_id`, `autor_rol` (`cliente` | `operador`), `texto` (hasta 1000 caracteres), `creado_en`, `leido_en` (nulo hasta que lo lee la contraparte), `oculto_por` (nulo; un administrador oculta un mensaje reportado, con motivo). Se conservan hasta `retencion.servicio_meses` (12) después de que cierra el plazo de reclamo y de calificación; al eliminar su cuenta el autor, el texto se borra y el autor pasa a «Cuenta eliminada» (ADR 0047).
- **`seg_bloqueos`** (ADR 0047): `id`, `bloqueador_usuario_id`, `bloqueado_usuario_id`, `bloqueado_proveedor_id` (nulo; la empresa o el independiente cuando bloquea el cliente), `solicitud_id` (donde ocurrió), `creado_en`, `deshecho_en`. Un bloqueo vigente por par. Cierra el chat de esa solicitud y la negociación en curso, y saca a la pareja del mapa, de los avisos y de las ofertas (criterio `sin_bloqueo`); no cancela un servicio adjudicado.
- **`seg_incidencias`**: `id`, `uuid_cliente`, `solicitud_id`, `reportada_por_usuario_id`, `tipo` (§9.3), `severidad` (`informativa` | `grave` | `emergencia`), `descripcion`, `ubicacion` (latitud, longitud, precisión y hora; solo si la persona pulsa el SOS o reporta, y se elimina 90 días después de cerrar la incidencia o su reclamo, ADR 0047), `ubicacion_purgada_en`, `estado` (`abierta` | `en_atencion` | `cerrada`).

### 4.7 Calificaciones

**`cal_calificaciones`**: `id`, `uuid_cliente`, `solicitud_id`, `autor_usuario_id`, `autor_rol` (`cliente` | `proveedor`), `sujeto_tipo` (`proveedor` | `operador` | `cliente`), `sujeto_id`, `estrellas` (entero 1 a 5), `etiquetas` (lista de un catálogo cerrado), `comentario`, `estado` (`visible` | `en_moderacion` | `oculta`), `moderada_por`, `motivo_moderacion`. Única por `(solicitud_id, autor_rol, sujeto_tipo, sujeto_id)`. La escribe un solo actor y nunca se edita: moderar cambia `estado`, no el contenido. El sujeto ve las que recibe, salvo las `oculta`: el proveedor las del cliente y el cliente las del proveedor, con solo el nombre visible del autor (ADR 0051).

### 4.8 Reclamos

- **`rcl_reclamos`**: `id`, `solicitud_id`, `tipo` (`servicio` | `conducta`; el de conducta nace al reportar un mensaje, la conversación o una foto, sin monto, ADR 0047), `objeto_tipo` y `objeto_id` (el mensaje, la conversación o la foto reportada; solo en `conducta`), `consentimiento_en` (el reportante acepta que soporte lea lo reportado), `abierta_por_rol` (`cliente` | `proveedor`), `motivo` (§8.3; en `conducta`: `acoso_o_insultos`, `amenazas`, `contenido_sexual_o_violento`, `datos_de_terceros`, `estafa_o_pago_fuera`, `suplantacion`, `otro`), `detalle`, `monto_en_reclamo`, `estado` (§5.5), `resolucion` (`a_favor_cliente` | `a_favor_proveedor` | `parcial` | `sin_lugar`; en `conducta`: `sin_lugar` | `advertencia` | `contenido_ocultado` | `cuenta_suspendida`), `monto_ajustado` (nuevo precio final tras la resolución), `resuelta_por`, `resuelta_en`.
- **`rcl_mensajes`**: `reclamo_id`, `autor_usuario_id`, `texto`, `creado_en`.

### 4.9 Transversales

- **`ntf_notificaciones`** (ADR 0025): un aviso por cuenta destinataria.
- **`ntf_preferencias`** y **`ntf_dispositivos`** (ADR 0041): preferencias por categoría, filtros de aviso del proveedor (`filtros`: hectáreas mínimas, tipos de aplicación que no quiere y si recibe solicitudes urgentes; los departamentos donde trabaja son del proveedor, no un filtro de aviso) y token de push por dispositivo. Un token está activo en una sola cuenta a la vez; el envío al sistema operativo va detrás de la interfaz `EnviadorDePush`, sin proveedor configurado todavía.
- **`sec_usuarios.foto_perfil_ref`**: foto de perfil de la cuenta (cliente, titular o operador), menos de 300 KB, en el disco privado. No es la selfie de verificación (§4.10).
- **`cfg_parametros`** (ADR 0016): parámetros de §11.
- **`sec_*`**: usuarios, roles y permisos (ADR 0004, ADR 0046), personas y verificaciones (§4.10).
- **`aud_bitacora`**: auditoría de cambios (ADR 0007).

### 4.10 Cuentas, personas y verificación (ADR 0046)

- **`sec_usuarios`**: la cuenta (credenciales, foto de perfil, estado). `email` (obligatorio en las cuentas de app, también en las altas de la oficina y en la del operador que registra el encargado de una empresa; referencia de autenticación: se entra con un código que llega a él, ADR 0089) con `email_verificado_en` (se marca al entrar o registrarse con el código), y `telefono` (E.164, obligatorio en las cuentas de app; dato de contacto sin verificar) con `telefono_verificado_en`, que queda nulo en las cuentas nuevas. `mayoria_declarada_en` guarda la fecha y hora en que la persona declaró «Soy mayor de 18 años» al registrarse desde la app; es nula en las cuentas que crea la oficina o el encargado. Índices únicos parciales `(telefono, tipo_cuenta)` y `(email, tipo_cuenta)` entre cuentas no eliminadas: no hay dos cuentas de cliente con el mismo correo o el mismo teléfono ni dos de proveedor, pero el mismo correo o teléfono sirve a una de cada tipo. `tipo_cuenta` vale `panel`, `cliente` o `proveedor`. `persona_id` apunta a `sec_personas` y es obligatorio en las cuentas de app. Las cuentas `panel` tienen un solo rol (`administrador` u `operador`) en `sec_usuario_roles`; las cuentas de app no tienen roles. Índice único parcial `(persona_id, tipo_cuenta)`: una persona tiene a lo sumo una cuenta de cliente y una de proveedor.
- **`sec_personas`**: la persona real, con `documento_tipo` (`ci` | `pasaporte` | `licencia_conducir`) y `documento_numero` (normalizado) **únicos**, `nombres`, `apellidos` (sin fecha de nacimiento: la mayoría de edad se declara con una casilla, ADR 0075); el teléfono es de la cuenta, no de la persona. Los mismos datos sirven a sus dos cuentas sin duplicarse. Registrarse con un teléfono o un documento que ya tiene una cuenta de ese tipo responde `409 cuenta_ya_registrada` sin crear nada; el registro en el otro tipo enlaza la misma persona sin sobrescribir sus datos y sin reutilizar la verificación.
- **`sec_verificaciones`**: una por cuenta (`usuario_id`). `estado` (`en_revision` | `aprobada` | `rechazada` | `reemplazada`), `selfie_ref`, `selfie_capturada_en`, `selfie_origen` (`camara` | `administrador`), `documento_ref`, `documento_origen` (`cuenta` | `administrador`), `es_marcador` (el administrador no adjuntó documento de la persona), `motivo_alta_administrador`, `revisado_por`, `revisado_en`, `motivo_rechazo`. El tipo y el número del documento son los de la persona. Una vigente por cuenta; reenviar crea otra fila. Los archivos van al disco privado (ADR 0026) y solo los sirve el panel con `seguridad.verificacion.ver`; cada acceso queda en la bitácora. Se conservan mientras exista la cuenta; después, 12 meses si hubo antecedentes o una baja administrativa y 90 días si la persona eliminó su cuenta sin antecedentes (las rechazadas o reemplazadas, 90 días); luego una tarea diaria elimina los archivos y deja la fila sin referencias (ADR 0046, punto 33; ADR 0047).
- **`sec_codigos_verificacion`**: código de 6 dígitos (hash) para el acceso, `verificar_correo` y `eliminar_cuenta` por el canal `correo`, el único (ADR 0089; `verificar_telefono`, `recuperar_acceso`, `cambiar_contrasena` y `cambiar_telefono` quedan en el enum por filas antiguas y nadie los emite), con `vence_en` (20 minutos), `intentos` y `usado_en`. Sale por la interfaz `EnviadorDeCodigo` con el SMTP del panel; sin SMTP, `503 canal_no_disponible`. No se escribe en logs ni en la bitácora; la fila guarda cuándo se pidió y cuándo se confirmó.
- **`sec_aceptaciones`**: la aceptación única de los términos y de la privacidad por cuenta (ADR 0108) (`usuario_id`, `documento` = `terminos` | `privacidad`, `version`, `aceptado_en`, `app` = `cliente` | `proveedor`, `uuid_dispositivo` sin uso); índice único parcial `(usuario_id, documento, version)`; solo se inserta y se borra al eliminar la cuenta (`eliminacion_de_cuenta.md`).
- **`sec_eliminaciones`** (ADR 0047): la solicitud de eliminar una cuenta. `usuario_id`, `tipo_cuenta`, `origen` (`app` | `web` | `oficina`), `estado` (`solicitada` | `pospuesta` | `cancelada` | `ejecutada`), `solicitada_en`, `ejecutar_desde` (la gracia es de 7 días), `ejecutada_en`, `cancelada_en`, `motivo_posposicion`, `con_antecedentes` y sus códigos, `retencion_hasta` y un `resumen` de conteos. Nunca guarda nombre, teléfono, correo ni documento. La tarea `EjecutarEliminacionesDeCuenta` anonimiza en el lugar (no pasa por `respaldo_*`).
- **`sec_registro_antifraude`** (ADR 0047): lo único que sobrevive a una eliminación: `huella` (HMAC del documento con una clave del servidor), `motivo`, `tipo_cuenta`, `registrado_en` y `vence_en` (12 meses sin antecedentes, 36 con ellos). Sin imágenes, nombre, teléfono ni correo. Al registrarse, una huella con un motivo distinto de `eliminacion_voluntaria` marca la cuenta «documento con antecedentes» para quien revisa; nada es automático.
- **`prv_vinculos_operador`**: el vínculo de un operador con una empresa (`estado`: `invitado` | `solicitado` | `activo` | `rechazado` | `liberado`), con quién lo inició y quién lo liberó; el operador tiene su cuenta propia y el encargado de la empresa (su titular) gestiona el vínculo (ADR 0046, puntos 34 a 38).
- **`flo_equipo_integrantes`**: `equipo_id`, `nombre`, `celular` (nulo), `orden`. Datos informativos de las personas que forman el equipo del servicio, sin cuenta ni página propia; el cliente los ve solo tras adjudicar, junto al operador (marcado como tal).
- **Perfil de la cuenta.** La cuenta `cliente` es la fila de `sol_clientes`; la cuenta `proveedor` es la fila de `prv_proveedores` (titular) o de `prv_operadores` (operador con cuenta propia de un tercero). El estado de la cuenta es el de esa fila.

## 5. Máquinas de estado

### 5.1 Solicitud de servicio

`borrador` → `abierta` → `con_ofertas` → `adjudicada` → `finalizada` → `calificada`. Más `cancelada` (también por rescisión), `en_reclamo` y `en_ejecucion`, que ya nadie alcanza (ADR 0052). Una solicitud sin adjudicar no vence sola.

| Estado | Significado | Transiciones (actor) |
|---|---|---|
| `borrador` | El cliente la arma. | `abierta` (cliente, al publicar), `cancelada` (cliente) |
| `abierta` | Publicada, visible en el mapa de los operadores que le corresponde (§6.12), sin aceptaciones en la bandeja del cliente. | `con_ofertas` (sistema, cuando una aceptación llega a la bandeja), `en_acuerdo` (cliente), `adjudicada` (cliente o operador al aceptar), `cancelada` (cliente) |
| `con_ofertas` | Hay al menos una aceptación en la bandeja o en conversación. Sigue ofertándose a los demás. | `abierta` (sistema, cuando no queda ninguna), `en_acuerdo` (cliente), `adjudicada`, `cancelada` (cliente) |
| `en_acuerdo` | El cliente la marcó firme: ya no se avisa a más operadores y la cola está congelada. Sigue conversando con quienes ya tiene (§6.11). | `abierta` o `con_ofertas` (cliente, «Volver a buscar», o sistema si cae la última conversación), `adjudicada`, `cancelada` (cliente) |
| `adjudicada` | Hay precio acordado y un equipo. Se abren contacto y chat. | `finalizada` (proveedor, al finalizar; el cliente, solo desde las apps 1.0.2), `cancelada` (cualquiera de las dos partes, solo por rescisión, o soporte desde el panel) |
| `en_ejecucion` | Sin uso: nadie marca el inicio desde que la ejecución salió de la API (ADR 0052). Queda en la máquina de estados para revisarlo; una solicitud que ya estaba en este estado se finaliza o se rescinde igual que una adjudicada. | `finalizada` (proveedor), `cancelada` (rescisión) |
| `finalizada` | Terminada por el operador; muestra el monto final a pagar. Se puede calificar y reclamar. | `calificada` (sistema, al calificar el cliente), `en_reclamo` (cliente o proveedor) |
| `calificada` | El cliente calificó al proveedor. | `en_reclamo` (dentro del plazo) |
| `en_reclamo` | Hay un reclamo abierto. | `finalizada` o `calificada` (la que tenía), `cancelada` (reembolso total) |
| `cancelada` | Terminal; guarda quién y por qué. | — |

La **etapa** que ve el cliente («Buscando operador», «Con aceptaciones», «Esperando operador» o «En acuerdo») se deduce del estado y de la oleada: `en_acuerdo` es un estado, y «Esperando operador» es una `abierta` cuya oleada espera su relanzamiento (§6.10 y §6.11). El detalle de reglas y guardas de cada transición está en `negociacion-contrato.md`.

### 5.2 Cliente, proveedor, operador y dron

La cuenta de cliente y la de proveedor tienen cada una su estado; el cliente nace `pendiente`, como el proveedor. Una cuenta `aprobada` exige su verificación de identidad `aprobada` (selfie con cámara y documento: CI, licencia de conducir o pasaporte; ADR 0046). Con la cuenta `pendiente`, `rechazada`, `suspendida` o en `baja` la persona entra y ve las pantallas de su app, pero el servidor rechaza con `403` (`cuenta_no_aprobada`) publicar, aceptar y contraofertar en el cliente, y ofertar, contraofertar y aceptar en el proveedor. El alta que hace un administrador desde el panel la puede aprobar el mismo administrador; nadie aprueba su propia cuenta. El proveedor que aún no está aprobado no ve el mapa, los lotes, los clientes ni ninguna ubicación: ve solo un contador de solicitudes abiertas, filtrable por departamento, para saber cuántos trabajos pierde (ADR 0045, punto 29; ADR 0046, punto 12).

`pendiente` → `aprobado` ⇄ `suspendido`; `pendiente` → `rechazado` (el solicitante puede reenviar); cualquiera → `baja`. Solo un administrador aprueba, suspende o da de baja. Un proveedor no ve el mapa de solicitudes abiertas ni ofrece mientras no esté `aprobado` y tenga al menos un equipo con operador y dron aprobados y documentos vigentes; hasta entonces ve solo cuántas solicitudes abiertas hay (§6.14). Un documento vencido suspende de forma automática al sujeto hasta que se cargue uno vigente. Un dron se aprueba solo con al menos una foto aprobada (ADR 0042 y 0091).

### 5.3 Oferta

`vigente` → `aceptada` | `reemplazada` | `rechazada` | `retirada` | `vencida` | `cerrada`.

- `aceptada`: la contraparte la aceptó; es el acuerdo y adjudica la solicitud.
- `reemplazada`: la contraparte respondió con una contraoferta.
- `rechazada`: la contraparte la rechazó; cierra la negociación.
- `retirada`: su autor la retiró.
- `vencida`: pasó su `vence_en` sin respuesta.
- `cerrada`: la solicitud se adjudicó a otra negociación o se canceló.

Una oferta en la cola está `vigente` y su `vence_en` es nulo hasta que llega a la bandeja. El estado de la negociación (en cola, en bandeja, en conversación y los cierres) está en `neg_negociaciones.estado`. Solo una oferta por solicitud llega a `aceptada`; la aceptación es atómica sobre la solicitud (bloqueo de fila) y el segundo intento recibe conflicto.

### 5.4 Cierre y rescisión

Tras adjudicar solo hay dos salidas (ADR 0052 y 0102). El operador **finaliza** (`POST /solicitudes/{id}/finalizar`, sin cuerpo): la solicitud pasa a `finalizada` con `hectareas_ejecutadas` igual a las solicitadas, `porcentaje_avance` en 100 y `monto_final` = hectáreas × precio acordado, y se abre el plazo de calificación. Cualquiera de las dos partes **rescinde** (`POST /solicitudes/{id}/rescindir` con `motivo`): la solicitud pasa a `cancelada` con `rescindida_por`, `motivo_rescision` y `rescindida_en`, se registra la penalización de quien rescinde y se avisa a la contraparte. `cancelar` y `cancelar-proveedor` responden 409 `usar_rescindir`. La API ya no recibe inicio, avance, fotos, ubicación ni cierre del operador.

### 5.5 Reclamo

`abierta` → `en_revision` → `resuelta`; `abierta` → `retirada` (por quien lo abrió). Un solo reclamo de servicio abierto por solicitud; el reclamo de conducta (`tipo = conducta`) sigue `abierta` → `en_revision` → `resuelta` y no cambia el estado de la solicitud.

### 5.6 Incidencia

`abierta` → `en_atencion` → `cerrada`. Una incidencia de severidad `emergencia` notifica a soporte en el acto.

## 6. Reglas de negociación

Detalle de la decisión en ADR 0030 y reglas exactas en `negociacion-contrato.md`. Resumen:

1. **Quién ofrece.** Un proveedor aprobado con un equipo apto puede ofrecer sobre cualquier solicitud `abierta` o `con_ofertas` que le sea visible (§6.12). En una empresa ofrece el encargado, que puede delegar la oferta a operadores concretos (apagada por defecto); un independiente ofrece por sí mismo. Ofrece aceptando el precio propuesto (`acepta_propuesta`) o con otro precio (`contraoferta`), y elige el equipo (dron) que usará.
2. **Una negociación por proveedor y solicitud.** Cada proveedor tiene su propia negociación con el cliente; las ofertas de otros proveedores no se ven entre sí (el operador solo ve cuántas negociaciones tiene el cliente en su bandeja o en conversación, nunca la cola).
3. **Rondas.** Las ofertas de una negociación se numeran 1, 2, 3… y alternan autor: la primera la hace el proveedor, la siguiente el cliente, y así. Quien recibe una oferta vigente puede aceptarla, contraofertar o rechazarla. Contraofertar reemplaza la oferta vigente. La negociación admite hasta `negociacion.max_ofertas_por_negociacion` ofertas (parámetro, 5 por defecto); la última se marca `definitiva` y solo se acepta o se rechaza.
4. **Adjudicación.** Cuando una parte acepta la oferta vigente de la otra, la oferta queda `aceptada`, la solicitud pasa a `adjudicada` con `precio_ha_acordado`, `proveedor_id` y `equipo_id`, y las demás ofertas vigentes de la solicitud pasan a `cerrada`.
5. **Vigencia.** Cada oferta vence a las `negociacion.vigencia_oferta_horas` (72 por defecto, admite horas, días o semanas) de llegar a la bandeja del cliente; en la cola no vence. La **solicitud no vence sola**: sigue en el mercado hasta que se adjudica o el cliente la cancela, aunque tarde semanas; no hay `vence_en`, estado `expirada` ni renovación. Puede llevar una fecha deseada hasta `negociacion.anticipacion_maxima_dias` (365) adelante. Mientras nadie acepta, el servidor avisa solo al cliente cada `negociacion.pendiente.recordatorio_dias` (7) cuánto lleva sin respuesta, con las opciones de modificarla o retirarla, y si pasa la fecha deseada le avisa y deja de relanzarla sola hasta que la actualice. En una solicitud urgente vigente manda la fecha límite, no la deseada (§6.16).
6. **Precio.** El precio por hectárea es un decimal positivo con un máximo de sanidad (parámetro). No hay precio de referencia: lo ponen el cliente y el proveedor. El **total** (hectáreas × precio) lo calcula el servidor, es de solo lectura para ambas partes y viaja en la solicitud y en cada oferta (`monto_estimado`). Cada parte puede explicar su precio con una **justificación** opcional de hasta 500 caracteres (`justificacion_precio`), visible para la contraparte: el cliente la escribe en su solicitud y cada autor en su oferta o contraoferta; nadie edita la de otro (ADR 0049).
7. **Sin penalidad automática.** Rechazar, retirar o dejar vencer una oferta no penaliza. Cancelar o rescindir tras adjudicar queda registrado y visible en la tasa de cancelación, y un administrador decide si actúa (ADR 0033).
8. **Visibilidad previa a ofertar.** El operador ve lotes, hectáreas, cultivo, accesos, observaciones y fotos del terreno. No ve nombre, teléfono ni documento del cliente hasta la adjudicación.
9. **Elección del cliente.** El comparador muestra, por oferta: precio por hectárea, total estimado, calificación y servicios del proveedor, modelo y fotos del dron, vigencia y, si el equipo no cumple un requisito del cliente, qué requisito. Orden recomendado por defecto: primero los proveedores propios de Agrocom, luego mayor calificación, luego menor precio; el cliente lo cambia a precio, calificación o más reciente, y puede filtrar por rango de precio por hectárea, total máximo, calificación mínima, tipo de proveedor y capacidad mínima del dron (ADR 0049). El orden solo sugiere: el cliente decide, y no hay distancia calculada, que se acuerda en la negociación.
10. **Avisos por oleadas** (ADR 0045). La solicitud es una ola y los proveedores son planetas en anillos de prioridad. Al publicar, el sistema arma la lista de proveedores que cumplen **todos** los filtros y los avisa (primera ola; los propios de Agrocom entran desde ahí). Los filtros son de tres orígenes: del sistema (proveedor aprobado con equipo apto, disponible, calificación mínima del paso), del cliente (requisitos como la capacidad mínima del dron) del alcance (`departamento`: el proveedor trabaja en el departamento de la solicitud, o el cliente la amplió; §6.17) y del proveedor (hectáreas mínimas, tipos de aplicación que no quiere y solicitudes urgentes, desde los ajustes de su app); la lista de filtros crece por un mecanismo extensible y no está cerrada. Cada `negociacion.oleadas.intervalo_minutos` (T; 60 mientras no haya push), si nadie ofertó, se quita o afloja un filtro relajable en el orden de la escalera (calificación mínima 4,50, luego 4,00, luego sin mínimo, y por último el requisito de dron) y se avisa solo a los proveedores que ahora cumplen y no habían sido avisados. El último paso es la **súper ola**: todos los elegibles del alcance autorizado, sin abrir la solicitud a otros departamentos por sí sola. Los filtros del proveedor, la disponibilidad, la aprobación y el departamento no se relajan: un proveedor `ocupado` o `en_trabajo` no recibe avisos. Nadie recibe dos veces el mismo aviso dentro de un ciclo. Las oleadas y los relanzamientos siguen aunque haya aceptaciones: solo los detiene el cliente al marcar la solicitud «En acuerdo» (§6.11). Si nadie acepta, la solicitud queda «Esperando operador»: el sistema no la desactiva ni la vence y le sugiere al cliente subir el precio o «Buscar también en otros departamentos» (§6.17); el cliente la relanza a mano (un ciclo nuevo desde el paso 0) o el sistema la relanza según el horario que él eligió (mínimo 2 días por semana, máximo un relanzamiento por día, a la hora que prefiera). Sin push, los avisos se ven en la lista de la app (campana).
11. **Bandeja, cupo, cola y «En acuerdo».** (ADR 0045, puntos 15 a 17 y 30 a 36.)
    - **Asíncrona.** La solicitud se envía y los proveedores responden cuando pueden; no hay chat en vivo. Ofertar no oculta la solicitud ni pausa las oleadas; abrir la pantalla de precios sin enviar nada no cambia nada.
    - **Bandeja y cupo.** Cada aceptación (la primera oferta de un proveedor) llega a la bandeja del cliente. El cliente conversa con hasta `negociacion.cupo_negociaciones` proveedores a la vez (3 por defecto). Si aceptan más, los excedentes esperan **en cola**, sin avisar al cliente ni mostrarle cuántos son. La cola se ordena por prioridad: propios de Agrocom, mayor calificación y orden de llegada (el precio no cuenta). Cuando el cliente rechaza o cierra una conversación, el proveedor retira o la oferta vence, pasan a la bandeja las siguientes de la cola hasta completar el cupo, tras revisar que cada proveedor siga disponible (no `ocupado` ni `en_trabajo`) y que la solicitud siga vigente. Al cliente nunca le llegan más aceptaciones que el cupo a la vez.
    - **Idempotencia.** Una aceptación se libera una sola vez y se avisa una sola vez: transición con comparación de estado, casilla única por solicitud, clave de aviso por negociación y reintento de avisos no entregados.
    - **Privacidad.** El proveedor ve «Tu oferta está en cola», «El cliente la está viendo» o «En conversación», nunca su posición, cuántos esperan ni datos de otros; el cliente nunca ve la cola.
    - **En acuerdo.** Con al menos una conversación abierta, el cliente marca la solicitud «En acuerdo» (estado `en_acuerdo`): ya no se avisa a más operadores, la solicitud sale del mapa salvo para quienes tienen una negociación en ella, la cola se congela y las conversaciones siguen. El cliente puede «Volver a buscar»; si cae la última conversación, vuelve sola a `abierta`. A quienes conversan con el cliente o ya rechazó no se les vuelve a avisar la solicitud. Quien reaparece disponible días después puede aceptar mientras no esté en acuerdo.
12. **Quién ve la solicitud.** Un proveedor habilitado la ve si tiene una negociación en ella (en cola, en bandeja o en conversación) o si el cliente no lo rechazó y, y la solicitud está dentro de su alcance (trabaja en el departamento de la solicitud, o el cliente la amplió) y, o bien ya se abrió a todos los elegibles del alcance (cuando sale la súper ola, el último paso de la escalera; desde entonces también mientras está «Esperando operador»), o bien una oleada lo alcanzó. Así los propios y los mejor calificados tienen la primera oportunidad y luego se abre al resto del alcance autorizado.
13. **Dron que no cumple.** Un equipo que no cumple un requisito del cliente puede ofertar: la oferta se marca y se le informa al cliente, que decide. No se bloquea.
14. **Proveedor aún no habilitado.** Una cuenta de proveedor cuyo proveedor está `pendiente`, o aprobado sin un equipo apto, no ve el mapa ni el detalle y no ofrece. Ve un **contador** (`GET /solicitudes-abiertas/contador`, con `departamento` opcional) con cuántas solicitudes abiertas le corresponderían por su alcance (las de los departamentos donde dice trabajar y las ampliadas), sin lotes, clientes ni ubicación detallada, para que sepa cuántos trabajos no puede ver todavía.
15. **Disponibilidad.** Cada cuenta de proveedor tiene su interruptor `disponible`, `ocupado` o `en_trabajo`; el titular y cada operador de una empresa tienen el suyo y el encargado puede marcar a sus operadores. Se avisa a una cuenta solo si su interruptor y el de su empresa están en `disponible`. Al volver a `disponible` no se le mandan avisos atrasados. Quien no está disponible sigue viendo el mapa y puede enviar una oferta, que espera en la cola hasta que vuelva a `disponible`.
16. **Solicitud urgente** (ADR 0045, punto K; primer modelo, el dueño dijo que «con la práctica entraremos a más detalle», así que lo fino es revisable).
    - **La declara el cliente**: interruptor `urgente` con `fecha_limite` obligatoria (dura, distinta de la fecha deseada, dentro de un tope de 14 días) y `motivo_urgencia` opcional. La app solo sugiere marcarla cuando la fecha deseada está a menos de 2 días; nunca la marca sola. La urgencia está vigente hasta el fin del día de la fecha límite y entonces pasa a vencida.
    - **Qué cambia para el operador**: insignia «Urgente · faltan N días»; el mapa ordena por relevancia (urgentes primero) y tiene el filtro `urgentes`; avisos más frecuentes y prioritarios; y su filtro «Recibir solicitudes urgentes» (clave `recibir_urgentes`), que nunca se relaja en las oleadas y gobierna solo los avisos.
    - **Oleadas de urgencia**: el ciclo tiene perfil `urgente` con T propio (`negociacion.urgencia.intervalo_minutos`, 15), escalera acelerada (`negociacion.urgencia.escalera`) y relanzamiento diario por defecto, respetando el máximo de un ciclo nuevo por día. Sin recargo: el precio lo negocian las partes; si pasan varias olas sin aceptación, el servidor sugiere al cliente buscar también en otros departamentos, subir el precio, ampliar la fecha o quitar el requisito de dron.
    - **Pasada la fecha límite sin trato**, la solicitud no se cancela ni vence: dejan de enviarse olas, se avisa al cliente («Pasó tu fecha límite») y queda «Esperando operador» hasta que actualice la fecha, quite la urgencia o la cancele.
    - **Administrador**: puede forzar una súper ola («Avisar ahora a todos»), con motivo y auditada en la bitácora; abre un ciclo propio, así que no avisa dos veces a la misma persona dentro de un ciclo, y respeta el alcance autorizado de la solicitud.
    - **Alcance**: la urgencia no amplía sola el alcance; solo adelanta la sugerencia «Buscar también en otros departamentos» (§6.17).
17. **Alcance por departamento** (ADR 0045, punto L). El mercado se parece a publicar un producto en Marketplace: la solicitud sigue vigente hasta que alguien la «compra», no hay zonas y el único filtro geográfico es el departamento.
    - **Alcance base.** Una solicitud llega solo a proveedores habilitados que trabajan en su departamento (criterio `departamento`, que la escalera nunca relaja). El proveedor declara en su cuenta «Departamentos donde trabaja» (selección múltiple del catálogo, al menos uno; los define el titular o, en una empresa, el encargado) con `PUT /proveedores/mi/departamentos`. Reemplaza al filtro de departamentos excluidos.
    - **Ampliación del cliente.** Si ninguno de los operadores disponibles le convence, el cliente puede elegir «Buscar también en otros departamentos» (`alcance = ampliado`), al publicar o después (`PUT /solicitudes/{id}/alcance`), típicamente cuando está «Esperando operador». Es una decisión solo suya: ni el sistema, ni la urgencia, ni el administrador la activan. Es reversible hasta que haya acuerdo; las negociaciones ya abiertas con operadores de otro departamento no se cierran.
    - **Qué ve el operador de otro departamento.** La solicitud con la indicación «En otro departamento: <nombre>» en el mapa, el detalle y el aviso. No necesita estar allí: el viaje y el costo se negocian. Ve lo mismo que cualquier otro antes de adjudicar y nada del cliente.
    - **Sugerencia.** Al quedar «Esperando operador» (y antes en una urgente), el servidor agrega `ampliar_alcance` a las sugerencias del cliente, junto con subir el precio y ampliar la fecha.
    - **Sin zonas.** Ni zonas, ni regiones, ni radio ni distancia: el departamento es un catálogo oficial de solo lectura. Ampliar significa «todos los demás departamentos».

## 7. Eventos de dominio

`SolicitudAbierta`, `AlcanceAmpliado`, `AlcanceRestringido`, `UrgenciaDeclarada`, `FechaLimitePasada`, `AvisoForzadoPorAdministrador`, `OfertaRecibida`, `AceptacionLiberada`, `SolicitudEnAcuerdo`, `ContraofertaRecibida`, `OfertaRechazada`, `OfertaRetirada`, `OfertaVencida`, `SolicitudAdjudicada`, `OfertaCerrada`, `EjecucionIniciada`, `AvanceRegistrado`, `EvidenciaSubida`, `SolicitudFinalizada`, `SolicitudCancelada`, `MensajeEnviado`, `ProveedorAprobado`, `ProveedorSuspendido`, `DocumentoPorVencer`, `DocumentoVencido`, `CalificacionRegistrada`, `CalificacionModerada`, `ReclamoAbierto`, `ReclamoResuelto`, `IncidenciaReportada`, `EmergenciaActivada`, `EliminacionSolicitada`, `CuentaEliminada`, `ReporteDeConductaAbierto`, `CuentaBloqueada`. Cada evento lo emite el módulo dueño del hecho; los demás reaccionan por oyentes (notificaciones, métricas, reputación).

## 8. Políticas de servicio (resumen)

El texto completo vive en `docs/politicas/`.

### 8.1 Cancelación

Gratuita y sin registro antes de adjudicar. Tras adjudicar ya no se cancela: se rescinde (§5.4). Rescindir suma una penalización de 1 estrella al promedio de quien rescinde, sin cobro ni sanción automática. Ver `cancelacion.md`.

### 8.2 Precio y pago

El precio por hectárea se negocia y queda congelado al adjudicar. Al finalizar el operador, el monto final es hectáreas solicitadas por precio acordado. La app no procesa cobros, no registra el pago ni calcula comisión; el pago se hace fuera de ella. Ver `precio_y_pago.md`.

### 4.11 Tickets de soporte

ADR 0057, política en `soporte.md`. Tablas `sop_tickets` (`usuario_id`, `tipo_cuenta`, `app`, `version_app`, `categoria`, `asunto`, `detalle`, `solicitud_id`, `estado`, `atendido_por`, `ultima_actividad_en`, `cerrado_en`, `cerrado_por_rol`), `sop_mensajes` (`autor_rol`: `cliente` | `proveedor` | `soporte`), `sop_adjuntos` (capturas, jpg/png/webp) y `sop_ticket_cambios_estado`. Categorías `reclamo`, `queja`, `sugerencia`, `consulta`, `problema_tecnico`; estados `abierto`, `en_atencion`, `respondido`, `cerrado`. Endpoints: `POST` y `GET /soporte/tickets`, `GET /soporte/tickets/{id}`, `POST /soporte/tickets/{id}/mensajes`, `/cerrar`, `/reabrir` y `GET /soporte/adjuntos/{id}/archivo`.

### 8.3 Calificación y reclamos

El cliente califica al proveedor y al operador de 1 a 5 estrellas con etiquetas; el proveedor califica al cliente, que ve esas reseñas con el nombre visible del autor (ADR 0051), y el administrador modera. Motivos de reclamo: cobertura incompleta, mala aplicación, daño a cultivos o terceros, producto distinto al pactado, no se presentó el equipo, hectáreas ejecutadas discutidas, precio final discutido, cobro pendiente, acceso negado. Sin fotos de avance en la app, las partes sustentan el reclamo con el chat y lo que aporten a soporte. Ver `calificacion.md` y `reclamos.md`.

## 9. Seguridad y confianza

### 9.1 Verificación

Verificación de identidad de cada cuenta (selfie con cámara y documento de identidad, que se piden de nuevo en cada cuenta y se conservan según la retención B: 12 meses con antecedentes o baja administrativa, 90 días tras una eliminación sin antecedentes), documentos obligatorios por sujeto, fotos del dron, revisión manual y vencimientos con aviso previo. Ver `verificacion_proveedores.md`.

### 9.2 Privacidad y visibilidad

Quién ve qué en cada estado está en `docs/politicas/seguimiento_y_privacidad.md`. La API no recibe ni guarda la ubicación del operador; la única ubicación que se guarda es la de una emergencia o incidencia, solo si la persona pulsa el SOS o reporta, y se elimina 90 días después de cerrarla (ADR 0047). La eliminación de una cuenta, qué se anonimiza y qué se conserva, está en `docs/politicas/eliminacion_de_cuenta.md`; reportar y bloquear en el chat, en `seguimiento_y_privacidad.md`.

### 9.3 Incidencias y emergencias

Tipos: `deriva_de_producto`, `dron_caido`, `lesion`, `fuga_o_derrame`, `intrusion_de_personas_o_animales`, `conflicto_con_cliente`, `conflicto_con_proveedor`, `falla_de_equipo`, `otro`. El botón de emergencia (SOS) está en las apps del operador y del cliente: avisa a soporte con la ubicación (la del dispositivo en el operador; la del terreno del servicio en el cliente, que no pide permiso de ubicación), abre una incidencia de severidad `emergencia` y muestra el número de emergencias locales. El SOS no sustituye llamar a los servicios de emergencia. Ver `seguridad.md`.

### 9.4 Desactivación

Documentos vencidos, fraude o incidencia grave probada suspenden al proveedor, con aviso previo, motivo y vía de apelación. Una calificación o una tasa de cancelación bajo el umbral genera una alerta al administrador, que decide. Ver `calificacion.md` y `verificacion_proveedores.md`.

### 9.5 Soporte

Canal por la app y por la web, con cola de casos por severidad. Una incidencia `emergencia` se atiende de inmediato; un reclamo recibe primera respuesta en 24 horas hábiles (parámetro).

## 10. Endpoints

Prefijo `/api`. Autenticación por token de dispositivo (`POST /auth/token`). El contrato publicado es `docs/api/openapi.yaml`, generado desde el código (ADR 0014). La lista completa con payloads, errores y reglas está en `negociacion-contrato.md`; los verbos de abajo definen la superficie.

### 10.0 Cuenta y verificación

Cada flavor usa estos endpoints con su tipo de cuenta (ADR 0046).

| Método y ruta | Función |
|---|---|
| `POST /verificacion-celular/iniciar`, `POST /verificacion-celular/confirmar` | Verifican el correo con un código, sin token (ADR 0089: solo correo); la confirmación entrega el `token_de_verificacion` que canjean el ingreso y el registro (ADR 0082) |
| `POST /sesion/por-celular`, `GET /auth/sesion` | Ingreso por dispositivo con el correo verificado (el token de `confirmar`), sin usuario ni contraseña y sin rol, con la app de origen (`app`); `404 sin_cuenta` si ese correo no tiene cuenta de esa app (el token no se gasta y sirve para registrarse). Devuelven `cuenta` (tipo, estado, teléfono y lo que falta para aprobarla), `persona`, `verificacion` y `legal_pendiente` |
| `POST /clientes/registro-por-celular`, `POST /proveedores/registro-por-celular` | Alta pública de la cuenta con el `token_de_verificacion` del correo, sin usuario ni contraseña (ADR 0089), los datos de la persona con el `telefono` obligatorio (contacto sin verificar), la declaración `mayor_de_edad` (`true`) y las versiones aceptadas `acepta_terminos_version` y `acepta_privacidad_version` (más `uuid_dispositivo`, obligatorio, y `nombre_dispositivo`, opcional); guarda la aceptación única en `sec_aceptaciones` (ADR 0108), con la versión vigente si la app no envía la suya. `409 cuenta_ya_registrada` si ese correo, teléfono o documento ya tiene una cuenta de ese tipo (no gasta el token); `422 token_de_verificacion_invalido` si el token no sirve |
| `POST /auth/renovar` | Renueva el token del dispositivo antes de que caduque (la app guarda la sesión en el dispositivo, sin bloqueo biométrico; ADR 0052 de la app) |
| `GET /cuenta/eliminacion`, `POST /cuenta/eliminacion`, `POST /cuenta/eliminacion/codigo`, `POST /cuenta/eliminacion/cancelar` | Estado y motivos que la impiden, código por correo, solicitud (con el código) y cancelación durante la gracia; `409 eliminacion_bloqueada` con los `motivos`; mientras está solicitada, la sesión responde `403 cuenta_en_eliminacion` salvo estas rutas, `GET /auth/sesion`, `POST /auth/renovar` y el cierre de sesión; `/sesion/por-celular`, `/auth/sesion` y `/auth/renovar` traen `eliminacion` (el objeto de `GET /cuenta/eliminacion` o `null`) (ADR 0047) |
| `GET /bloqueos`, `POST /bloqueos`, `DELETE /bloqueos/{id}` | Cuentas bloqueadas, bloquear a la otra parte de un chat o negociación y deshacerlo |
| `GET /legal/vigentes`, `POST /cuenta/aceptaciones` | Versiones, fechas de vigencia y direcciones de términos y privacidad, edad mínima y contacto de soporte (público, sin token); `POST /cuenta/aceptaciones`: aceptación única de la cuenta que creó otra persona, en su primer ingreso (ADR 0108); `422 version_legal_desactualizada` si la versión no es la vigente. Hasta aceptar, la sesión trae `legal_pendiente` y publicar o subir contenido responde `403 aceptacion_pendiente` |
| `GET /proveedores/mi/operadores`, `POST /proveedores/mi/operadores/invitaciones`, `POST /proveedores/mi/operadores/{id}/liberar` | El encargado de la empresa gestiona el vínculo de sus operadores |
| `GET /vinculos`, `POST /vinculos/solicitud`, `POST /vinculos/{id}/aceptar`, `POST /vinculos/{id}/rechazar` | El operador ve sus invitaciones, pide unirse con el código de la empresa y acepta o rechaza |
| `GET /verificacion` | Estado de la verificación de la cuenta, motivo si fue rechazada y lo que falta |
| `PUT /verificacion/selfie`, `PUT /verificacion/documento` | Sube la selfie (con la hora de captura de la cámara) y la imagen del documento declarado; la verificación queda `en_revision` |

### 10.1 Cliente

| Método y ruta | Función |
|---|---|
| `POST /clientes/registro` | Alta de cliente; una empresa envía `contactos` o queda con quien registra como contacto principal |
| `GET/POST /clientes/mi/contactos`, `PUT/DELETE /clientes/mi/contactos/{id}` | Contactos de referencia del cliente |
| `GET/POST/PUT /terrenos`, `POST /terrenos/{id}/fotos`, `DELETE /terrenos/{id}/fotos/{foto}` | Propiedad, lotes y fotos de su estado; `POST /terrenos` es idempotente por `uuid_cliente` cuando la app lo envía (un reintento responde 200 con el mismo terreno) |
| `GET /catalogos/ubicaciones` | Departamentos y provincias de Bolivia para ubicar el terreno (sin token) |
| `GET /catalogos/urgencia` | Tope de días de la fecha límite, umbral de sugerencia y motivos de urgencia (sin token) |
| `GET /catalogos/productos` | Productos por tipo de insumo, tope de aplicaciones y valores de la limpieza del terreno (sin token) |
| `GET /clientes/mi/calificaciones` | Cómo lo califican los proveedores: promedio, conteo y reparto por estrellas (de 5 a 1), y sus reseñas paginadas de a 20, las más recientes primero (`resenas`: autor con solo su nombre visible, estrellas, etiquetas, comentario y fecha; sin las ocultas por moderación, ADR 0051) |
| `PUT/DELETE /perfil/foto` | Foto de perfil de la cuenta |
| `POST /solicitudes`, `PUT /solicitudes/{id}` | Crea (idempotente por `uuid_cliente`, con `contacto_id` opcional) y edita el borrador |
| `GET /solicitudes`, `GET /solicitudes/{id}` | Lista y detalle con precio y monto final |
| `POST /solicitudes/{id}/publicar`, `/cancelar` | Abre la solicitud o la cancela (antes de adjudicar) |
| `GET`, `POST /solicitudes/{id}/avances`, `DELETE /solicitudes/{id}/avances/{avance}` | Fotos del avance: las sube y quita el operador, las ven las dos partes (ADR 0104) |
| `POST /solicitudes/{id}/finalizar`, `POST /solicitudes/{id}/rescindir` | El operador da por terminado un trabajo adjudicado (ADR 0102); cualquiera de las partes lo rescinde con motivo (ADR 0052) |
| `PUT /solicitudes/{id}/ajustes` | Cambia requisitos y fecha deseada mientras no hay aceptaciones en la bandeja ni en conversación; declara, cambia o quita la urgencia (`urgente`, `fecha_limite`, `motivo_urgencia`) mientras no está adjudicada |
| `POST /solicitudes/{id}/precio` | Cambia el precio propuesto mientras no está adjudicada |
| `PUT /solicitudes/{id}/alcance` | «Buscar también en otros departamentos»: amplía el alcance a los demás departamentos o lo vuelve a su departamento, mientras no está adjudicada |
| `POST /solicitudes/{id}/acuerdo`, `/acuerdo/reabrir` | Marca la solicitud «En acuerdo» (ya no se avisa a más operadores) o vuelve a buscar |
| `GET /bandeja`, `POST /ofertas/{id}/vista` | Aceptaciones nuevas en la bandeja del cliente (nunca la cola) y marca de vista |
| `POST /solicitudes/{id}/busqueda/relanzar`, `PUT /solicitudes/{id}/busqueda/programacion` | Vuelve a lanzar la ola de una solicitud «Esperando operador» y elige los días (mínimo 2 por semana) y la hora del relanzamiento automático |
| `GET /solicitudes/{id}/ofertas` | Comparador de ofertas con orden recomendado (`orden=recomendado\|precio\|calificacion\|reciente`) y filtros (`precio_ha_min`, `precio_ha_max`, `monto_max`, `calificacion_min`, `tipo_proveedor`, `capacidad_tanque_min`) |
| `POST /ofertas/{id}/aceptar`, `/contraofertar`, `/rechazar` | Respuesta del cliente a una oferta |
| `GET/POST /solicitudes/{id}/mensajes` | Chat con el operador adjudicado |
| `GET/POST /solicitudes/{id}/calificaciones` | A quién calificar y calificar al proveedor o al operador (7 días) |
| `POST /solicitudes/{id}/reclamos`, `GET /solicitudes/{id}/reclamo`, `GET /reclamos`, `GET /reclamos/{id}`, `POST /reclamos/{id}/mensajes`, `/retirar`, `/apelar` | Reclamo |
| `POST /incidencias`, `POST /emergencias` | Reporte y SOS |
| `POST /solicitudes/{id}/mensajes/{mensaje}/reportar`, `POST /solicitudes/{id}/chat/reportar` | Reportar un mensaje o la conversación; crea un reclamo de conducta (en línea, sin outbox) |

### 10.2 Proveedor

| Método y ruta | Función |
|---|---|
| `POST /proveedores/registro` | Alta con datos de la persona y del dron (queda `pendiente`) |
| `POST /proveedores/documentos` | Carga documentos |
| `GET /proveedores/operadores`; `GET/POST/PUT /proveedores/drones`, `/equipos`; `POST/GET/DELETE /proveedores/drones/{id}/fotos` | Personal y flota con fotos del dron. `POST /proveedores/operadores` se retiró (ADR 0101): responde siempre `410 ruta_retirada`, el operador es siempre la unidad y ya no se suman operadores a una empresa |
| `GET /solicitudes-abiertas`, `/solicitudes-abiertas/{id}` | Mapa con filtro por departamento y `urgentes`, orden por relevancia (urgentes primero) y detalle previo a ofertar (solo proveedor habilitado); cada solicitud trae `en_otro_departamento` |
| `GET /solicitudes-abiertas/contador` | Cuántas solicitudes abiertas le corresponden por su alcance, para el proveedor aún no habilitado; filtro opcional por departamento |
| `PUT /proveedores/mi/departamentos` | Los «departamentos donde trabaja» del proveedor (al menos uno del catálogo); el titular o, en una empresa, el encargado |
| `PUT /proveedores/mi/disponibilidad`, `PUT /proveedores/operadores/{id}/disponibilidad` | La cuenta se marca `disponible`, `ocupado` o `en_trabajo`; el encargado marca a un operador suyo |
| `PUT /proveedores/operadores/{id}/delegacion-oferta` | El encargado delega o retira la oferta de un operador suyo (apagada por defecto) |
| `POST /solicitudes/{id}/ofertas` | Aceptación: primera oferta de una negociación (acepta el precio o contraoferta); queda en cola o llega a la bandeja del cliente |
| `GET /ofertas`, `GET /ofertas/{id}` | Mis negociaciones, su estado (en cola, el cliente la está viendo, en conversación, cierres) y su historial |
| `POST /ofertas/{id}/aceptar`, `/contraofertar`, `/rechazar`, `/retirar` | Respuesta del proveedor |
| `GET /proveedores/mi/servicios` | Los servicios adjudicados a la cuenta (titular o operador del equipo) en `adjudicada`, `en_ejecucion`, `finalizada`, `calificada`, `en_reclamo` y `cancelada` por rescisión, con terreno, contacto del cliente y `puede_calificar_cliente`; sin paginación (decenas por proveedor), activos primero y luego el más reciente (ADR 0052) |
| `GET/POST /solicitudes/{id}/mensajes` | Chat con el cliente adjudicado |
| `POST /solicitudes/{id}/rescindir`, `POST /solicitudes/{id}/cancelar-proveedor` | Rescindir el servicio adjudicado; `cancelar-proveedor` solo responde 409 `usar_rescindir` |
| `PUT/DELETE /perfil/foto` | Foto de perfil de la cuenta |
| `PUT /proveedores/drones/{id}/principal` | El titular elige con cuál de sus drones aprobados oferta desde ahora; idempotente. Las ofertas y los trabajos conservan su dron. `409` con `dron_no_aprobado`, `dron_en_otro_equipo` u `operador_no_disponible` (ADR 0105) |
| `GET /proveedores/mi`, `GET /proveedores/drones` | El titular gestiona su proveedor y sus drones (`siguiente_paso` guía el registro: documentos, dron, fotos del dron, revisión); el operador los ve en solo lectura (el proveedor al que pertenece y los drones de sus equipos) |
| `GET/PUT /notificaciones/preferencias`, `POST/DELETE /dispositivos` | Preferencias de aviso, filtros de aviso del proveedor y token de push |
| `GET /reputacion`, `GET /calificaciones/recibidas`, `POST /calificaciones/{id}/reportar` | Reputación y calificaciones recibidas |
| `GET/POST /solicitudes/{id}/calificar-cliente` | Califica al cliente (7 días); el cliente la ve como reseña (ADR 0051) |
| Rutas de reclamo e incidencias | Las mismas del cliente; el lado lo decide el tipo de la cuenta |

### 10.3 Servicios del proveedor (operador)

La API ya no tiene sincronización del lote (`POST /sync`, `GET /sync/catalogo`, `POST /evidencias`): la ejecución salió de la API (ADR 0052). La app del operador lee sus servicios con una sola llamada.

| Método y ruta | Función |
|---|---|
| `GET /proveedores/mi/servicios` | `{"servicios": [...]}`: los servicios adjudicados al proveedor del que la cuenta es titular o a un equipo en el que es operador, en estado `adjudicada`, `en_ejecucion`, `finalizada`, `calificada`, `en_reclamo` o `cancelada` con `rescindida_por`. Cada ítem trae el terreno, el precio acordado, `monto_final` y la persona de contacto del cliente (solo porque ya está adjudicado a esa cuenta), más `rescindida_por`, `motivo_rescision`, `rescindida_en` y `puede_calificar_cliente` (el proveedor aún no calificó al cliente y el plazo de 7 días sigue abierto). Los activos van primero y luego el más reciente. Sin paginación: un proveedor lleva decenas de servicios, no miles, y la app los pide completos |

El resto de las acciones de la app del operador son llamadas en línea: ofertar, rescindir, chatear, calificar al cliente.

### 10.4 Administración y soporte

Son pantallas del panel (ADR 0008), no endpoints de la API de las apps. El riel tiene un acceso directo, Inicio (el tablero), y cinco módulos: Mercado, Proveedores, Atención, Seguridad y Sistema y cada pantalla se muestra solo si el rol activo tiene su permiso de listado (`.ver`); las acciones de cada una exigen su permiso propio.

El menú son 15 ítems, en este orden (el seeder `SecMenuSeeder` es su única fuente; una base ya sembrada lo recibe con `php artisan db:seed --class=SecMenuSeeder` o `bin/demo seed`):

| Módulo | Ítems, en orden |
|---|---|
| Inicio | acceso directo al tablero, sin ítems |
| Mercado | Métricas del mercado, Solicitudes, Calificaciones (las que reciben operadores y clientes) |
| Proveedores | Cuentas (`panel/proveedores`: personas y empresas que ofrecen el servicio), Operadores, Drones, Documentos |
| Atención | Clientes, Reclamos, Soporte |
| Seguridad | Usuarios, Permisos, Bitácora |
| Sistema | Organización, Avisos del sistema, Configuración |

Zonas no está en el menú: el mercado no usa zonas. El único filtro geográfico es el departamento, un catálogo oficial de solo lectura que no se administra desde el panel.

En una página que no pertenece a ningún ítem (búsqueda, perfil, Mis notificaciones), Inicio queda activo en el riel y su panel muestra un solo ítem, sin enlace, con el nombre de la página actual.

| Módulo | Pantalla | Qué hace |
|---|---|---|
| Inicio | `panel/dashboard` | Tablero: solicitudes por estado y por departamento, hectáreas abiertas a ofertas y la cola de lo que espera una decisión |
| Mercado | `panel/solicitudes` | Lista con filtros por estado y departamento; la ficha muestra cada negociación por proveedor con sus rondas y, con `solicitudes.solicitud.ver_seguimiento`, el chat (datos de las partes). Muestra las fotos del avance. Finaliza con motivo un trabajo que el operador no marcó (`solicitudes.solicitud.finalizar`, ADR 0104). Cancela con motivo (`solicitudes.solicitud.cancelar`) o cierra la negociación de un proveedor con motivo (`solicitudes.solicitud.intervenir`) mientras la solicitud sigue abierta a ofertas |
| Atención | `panel/clientes` | Ficha del cliente con su reputación, sus contactos y sus solicitudes; suspende y reactiva con motivo (`solicitudes.cliente.suspender`); alta a mano de persona o empresa con contactos (`solicitudes.cliente.crear`) |
| Proveedores | `panel/proveedores/crear`, `panel/operadores/crear`, `panel/drones-flota/crear` | Alta a mano de proveedor (independiente con su operador, o tercero), de un operador de un tercero y del dron de un proveedor, con `proveedores.proveedor.crear`, `proveedores.operador.crear` y `flota.dron.crear`; quedan `pendientes` y quien los cargó no los aprueba (ADR 0044) |
| Mercado | `panel/calificaciones` | Oculta o deja visible una calificación con causa y motivo |
| Atención | `panel/reclamos` | Reclamos: lo que un cliente o un proveedor reclama sobre un servicio ya prestado; se toma, se media y se resuelve. Va en Atención porque atender a quien usa la plataforma no es operar el mercado |
| Mercado | `panel/metricas` | Adjudicación, ofertas por solicitud, rondas por negociación, tiempos, calidad y volumen |
| Sistema | `panel/avisos` | Auditoría: lo que el sistema avisó a cada cuenta y si lo leyó; solo lectura (`notificaciones.aviso.ver`). Los avisos de la propia cuenta están en la campana |
| Proveedores | `panel/proveedores`, `panel/operadores` | Aprobar, rechazar, suspender y dar de baja, con motivo |
| Proveedores | `panel/documentos` | Revisión de documentos y descarga restringida |
| Proveedores | `panel/drones-flota` | Aprobación del dron y revisión de sus fotos (`verificacion.foto_dron.revisar`); no se aprueba sin al menos una foto aprobada (ADR 0091) |
| Sistema | organización y configuración | Ajustes de la plataforma que se tocan poco; la organización va primero, luego los avisos y al final la configuración |
| Seguridad | usuarios, permisos y bitácora | Roles del panel: `administrador` (todo) y los roles que el administrador crea (lo que marca su matriz) |

Solicitudes urgentes en el panel (ADR 0045, punto K): el tablero suma la tarjeta «Urgentes sin aceptación» (urgentes vigentes sin ninguna negociación en cola, bandeja ni conversación a las que faltan menos de `negociacion.urgencia.alerta_admin_horas`, 48); el listado de solicitudes suma el filtro «Urgentes» y la columna de fecha límite con cuenta regresiva (la insignia «Urgente» se conserva); la ficha suma la línea de tiempo de oleadas con los parámetros de urgencia usados y la acción «Avisar ahora a todos» (`solicitudes.solicitud.avisar_a_todos`, con motivo y bitácora; 409 `solicitud_en_acuerdo`, `aviso_manual_demasiado_pronto`); las métricas suman el tiempo hasta la primera aceptación de las urgentes frente a las normales. El administrador no edita la urgencia, el precio ni las fechas del cliente. La tabla de arriba sigue describiendo el menú; sus filas del tablero y de `panel/solicitudes` se actualizan con la fase de retiro de zonas.

Alcance por departamento en el panel (ADR 0045, punto L): el listado de solicitudes muestra el departamento y si la solicitud está ampliada («Ampliada a otros departamentos»), con filtro por departamento y por alcance; la ficha lo repite y su línea de tiempo de oleadas muestra la pasada de ampliación con su origen; los proveedores muestran los departamentos donde trabajan y el alta manual los pide. El administrador **no amplía por el cliente** (no hay acción para eso; puede sugerírselo por teléfono) y «Avisar ahora a todos» respeta el alcance autorizado. Los tableros y las métricas se agrupan por departamento.

Roles del panel (ADR 0046): el panel lo usa solo el personal de Agrocom y parte de un solo rol, Administrador (el rol 1, del sistema: ve todo), y el administrador crea, edita y elimina otros desde /panel/roles; cada rol ve las pantallas y acciones cuyos permisos le asigna el administrador en su matriz. El rol 1 no se elimina, renombra ni desactiva y su matriz no se edita; un rol con cuentas asignadas no se elimina (se reasignan antes); el sistema no se queda sin administrador activo. Este párrafo manda sobre la fila «Seguridad» de la tabla anterior y sobre «quien los cargó no los aprueba» de la fila de alta a mano: el administrador puede aprobar lo que registró, y «Ver como» solo sobre cuentas de panel. Las altas a mano pueden crear cuentas de app (cliente o proveedor, con la misma regla de una cuenta de cada tipo por persona) y aprobarlas, con la verificación marcada «cargado por administrador» (ADR 0046). La ficha del cliente y del proveedor muestra su verificación (selfie y documento, con `seguridad.verificacion.ver`), con aprobar y rechazar con motivo.

El administrador lee el chat y la ubicación solo para atender un reclamo o una intervención; no escribe en ellos. Con un reclamo de **conducta** el panel muestra solo lo reportado (el mensaje y 10 antes y después, o los últimos 50 de la conversación) mientras el reporte está abierto, y cada lectura deja un evento `chat.leido` sin contenido. El panel tiene la cola de reportes de conducta, la cola de solicitudes de eliminación de cuenta (estado, plazo, origen, y las solicitadas desde la oficina) y, en la ficha de una cuenta, cuántas cuentas la bloquearon (ADR 0047). Cerrar una negociación no es una sanción: no restringe ninguna cuenta (ADR 0033).

## 11. Parámetros configurables

Anticipación máxima de la fecha deseada y recordatorio de solicitud sin trato; parámetros de urgencia (`negociacion.urgencia.*`: tope de días de la fecha límite, umbral de sugerencia, intervalo y escalera acelerados, horario de relanzamiento, umbral de alerta del administrador, ciclos antes de sugerir ajustes, motivos) y separación mínima entre avisos manuales; vigencia de la oferta; cupo de negociaciones simultáneas del cliente (`cupo_negociaciones`, 3); intervalo (T), escalera, calificaciones mínimas y horario de relanzamiento por defecto de las oleadas; máximo de ofertas por negociación, precio máximo de sanidad por hectárea, moneda, tolerancia de hectáreas ejecutadas sobre las solicitadas, evidencias mínimas de cierre, intervalo y caducidad de la ubicación, plazos de reclamo y de calificación, umbral de calificación y de tasa de cancelación para alertar, anticipo de vencimiento de documentos, eliminación de cuenta (`eliminacion.gracia_dias`, 7; `eliminacion.plazo_dias`, 30), retención (`verificacion.retencion_meses_tras_baja`, 12; `verificacion.retencion_eliminacion_dias`, 90; `verificacion.retencion_rechazadas_dias`, 90; `antifraude.registro_meses_sin_antecedentes`, 12; `antifraude.registro_meses_con_antecedentes`, 36; `retencion.servicio_meses`, 12; `retencion.aceptaciones_meses`, 36; `incidencias.ubicacion_retencion_dias`, 90; `respaldos.retencion_dias`, 30) y moderación del chat (`moderacion.contexto_mensajes`, 10; `moderacion.mensajes_conversacion`, 50; `moderacion.bloqueos_alerta`, 3; lista del filtro de mensajes).

## 12. Notificaciones

Mecanismo del ADR 0025 con preferencias del ADR 0041: un aviso por cuenta destinataria al emitir el evento, in-app y push del sistema operativo según las preferencias de la cuenta.

| Evento | Destinatario | Se puede desactivar |
|---|---|---|
| `SolicitudAbierta`, por oleadas según los filtros (las urgentes, con más frecuencia y prioridad alta) | Operadores aprobados, disponibles y con el aviso activo que cumplen los filtros de cada paso (y `recibir_urgentes` si es urgente); sin push se ve en la lista de la app | Sí (`nuevas_solicitudes`; las urgentes también con `recibir_urgentes`) |
| Aceptación liberada a la bandeja (`aceptacion_en_bandeja`: «Tienes N aceptaciones nuevas»); no avisa mientras la aceptación espera en la cola | Cliente | Sí (`ofertas`) |
| `OfertaRecibida`, `ContraofertaRecibida` (en una conversación abierta) | La contraparte | Sí (`ofertas`) |
| Oferta liberada de la cola (`oferta_en_revision`: «El cliente ya está viendo tu oferta») | Proveedor que ofreció | Sí (`ofertas`) |
| Solicitud «En acuerdo» deshecha porque cayó la última conversación (`acuerdo_deshecho`) | Cliente | No |
| `SolicitudAdjudicada`, `OfertaCerrada` | Las partes de cada negociación | No |
| `SolicitudFinalizada` (el operador finalizó), `SolicitudRescindida` | La contraparte de quien actúa | No |
| `MensajeEnviado` | La contraparte | Sí (`mensajes`) |
| `SolicitudCancelada` | Las partes involucradas | No |
| Aviso de solicitud sin respuesta (cuánto lleva, con las opciones de modificarla o retirarla) y aviso de fecha deseada pasada | Cliente | No |
| Urgente sin aceptación tras un ciclo (`urgente_sin_aceptacion`: sugiere subir el precio, ampliar la fecha o quitar el requisito de dron) y fecha límite pasada (`fecha_limite_pasada`: «Pasó tu fecha límite») | Cliente | No |
| `ProveedorAprobado`, `ProveedorSuspendido`, `DocumentoPorVencer` | Proveedor | No |
| `EstadoDeAprobacionCambiado` de un cliente (aprobado, rechazado, suspendido) | Cliente | No |
| `VerificacionEnviada` (selfie y documento en revisión) | Administradores | No |
| `CalificacionRegistrada` | Proveedor | Sí (`calificaciones`) |
| `ReclamoAbierto`, `ReclamoResuelto` | Partes y soporte | No |
| `EmergenciaActivada` | Soporte (prioridad máxima) | No |

## 13. Superficies móviles y offline

| Flavor | Conexión | Qué guarda local |
|---|---|---|
| `cliente` | Online primero, sin outbox | Solo caché de lectura |
| `operador` | Online: el mapa, las ofertas, sus servicios y el chat | Solo caché de lectura |

La API no tiene cola de sincronización ni registros del lote (ADR 0052). Toda acción exige red: publicar, ofertar, contraofertar, aceptar, rechazar, retirar, finalizar, rescindir y calificar. Los registros que crea una app llevan `uuid_cliente` para que reintentar una petición no los duplique.

## 14. Métricas

- **Mercado**: solicitudes abiertas por día, tasa de adjudicación, tiempo hasta la primera oferta, tiempo hasta la adjudicación, ofertas por solicitud, tiempo de espera en la cola y aceptaciones que esperan, diferencia entre precio propuesto y acordado, hectáreas servidas, solicitudes esperando operador y relanzamientos, demanda abierta por departamento, solicitudes ampliadas a otros departamentos y aceptaciones que llegaron de otro departamento, avisos por paso de oleada, tiempo hasta la primera oferta por paso, y solicitudes urgentes sin aceptación y tiempo hasta la primera aceptación de las urgentes frente a las normales.
- **Calidad**: calificación promedio, tasa de reclamos, incidencias por 1.000 hectáreas.
- **Oferta**: proveedores activos, drones aprobados, tasa de cancelación del proveedor, tiempo de aprobación de un proveedor.
- **Volumen**: monto final acumulado de los servicios finalizados e ingreso por hectárea acordado.
- **Dónde se ve cada cosa**: el tablero (Inicio) muestra cómo está el mercado hoy, de un vistazo: cinco tarjetas y cuatro gráficas (solicitudes por estado, actividad semanal de las últimas 12 semanas —publicadas y adjudicadas—, hectáreas en el mercado por departamento y precio por hectárea acordado, promedio semanal ponderado por hectáreas), más la cola de lo que espera una decisión. Las métricas del mercado (7, 30 o 90 días, permiso `metricas.panel.ver`) suman el análisis del período: las tarjetas, el embudo de la negociación (publicadas, con ofertas, adjudicadas y finalizadas), las solicitudes por departamento según su estado, la distribución del tiempo hasta la adjudicación y de las rondas por negociación, y la tabla de proveedores. Toda gráfica trae su tabla «Ver datos» con las mismas cifras y sale de los lectores de `Metricas`; ninguna cifra se inventa en la vista.

## 15. Alcance de la primera versión

Incluye: registro de cuentas de cliente y de proveedor (una persona, una cuenta de cada tipo), verificación de identidad y aprobación de clientes y proveedores con datos de la persona y del dron con fotos, propiedad y lotes en mapa, solicitud con precio por hectárea, mapa de solicitudes abiertas, negociación por rondas, adjudicación, cierre por el cliente o rescisión con penalización, chat, calificación, reclamos, incidencias y SOS, notificaciones con preferencias y métricas básicas. No incluye: avance, fotos ni ubicación del operador durante la ejecución, cobro dentro de la app, registro del pago, comisión calculada por la plataforma, cobertura de seguro propia, ruta ni tiempo estimado de llegada, ni facturación electrónica.
