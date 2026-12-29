<?php

/*
 * Texto de las páginas públicas «Términos y condiciones del servicio» y
 * «Política de privacidad» (`docs/politicas/legal.md`; ADR 0013: ningún texto
 * visible va en duro en una vista).
 *
 * Cada afirmación sale de una política o ADR del repo o de una decisión del
 * dueño (la tabla de trazabilidad está en `docs/politicas/legal.md`). El texto
 * se actualiza versión a versión; la versión y la vigencia viven en
 * `config/legal.php`.
 *
 * Estructura de cada documento: `titulo`, `introduccion` (lista de párrafos) y
 * `secciones`, cada una con `titulo`, `parrafos`, `items` y `condicionales`
 * (todos opcionales). Un condicional es `['si' => clave, 'texto' => ...]`: se
 * muestra solo si el dato de esa clave está configurado (`jurisdiccion`,
 * `redes`, `correo`, `telefono`) y reemplaza `:valor` por él.
 *
 * Marcadores que la vista reemplaza con `config/legal.php`: `:producto`,
 * `:titular`, `:sitio`, `:sitio_empresa`, `:direccion`, `:meses`,
 * `:dias_sin_antecedentes`, `:gracia`, `:plazo`, `:respaldos`,
 * `:servicio_meses` y `:emergencia_dias`. La vista agrega al final de cada
 * documento la sección «Contacto y datos del titular» con lo que esté
 * configurado.
 */

return [

    'comun' => [
        'version' => 'Versión :version',
        'vigente_desde' => 'Vigente desde el :fecha',
        'indice' => 'Contenido',
        'indice_aria_label' => 'Secciones de este documento',
        'otro_documento' => 'También puedes leer',
        'pie_aria_label' => 'Otros documentos legales',

        // Sección final de contacto, armada con `config/legal.php`.
        'contacto' => [
            'titulo' => 'Contacto y datos del titular',
            'introduccion' => 'Para consultas sobre este documento, para ejercer tus derechos o para pedir soporte, puedes comunicarte con el titular por estos medios.',
            'titular' => 'Titular',
            'razon_social' => 'Razón social',
            'nit' => 'NIT',
            'representante' => 'Representante legal',
            'direccion' => 'Dirección',
            'ciudad' => 'Ciudad',
            'correo' => 'Correo electrónico',
            'telefono' => 'Teléfono',
            'sitio' => 'Sitio del servicio',
            'sitio_empresa' => 'Sitio de la empresa',
            'redes' => 'Redes sociales oficiales',
        ],

        'redes' => [
            'facebook' => 'Facebook',
            'instagram' => 'Instagram',
            'tiktok' => 'TikTok',
            'youtube' => 'YouTube',
        ],

        'enlace_otro' => [
            'terminos' => 'Términos y condiciones',
            'privacidad' => 'Política de privacidad',
        ],
    ],

    // Enlaces del pie del login y de las páginas legales.
    'enlaces' => [
        'terminos' => 'Términos',
        'privacidad' => 'Privacidad',
        'aria_label' => 'Información legal',
    ],

    // Editor del panel (ADR 0099 punto 7, Panel › Organización › Legal).
    'panel' => [
        'titulo' => 'Documentos legales',
        'subtitulo' => 'Términos, privacidad, eliminación de cuenta, preguntas frecuentes y soporte: cada uno con su versión y su historial.',
        'subtitulo_detalle' => 'Versión vigente, historial de versiones publicadas y borrador en curso.',
        'ver' => 'Ver',
        'vacio_titulo' => 'Todavía no hay documentos',
        'vacio_detalle' => 'El catálogo de documentos legales se siembra solo; si no aparece ninguno, revisa la siembra de datos.',
        'sin_publicar' => 'Sin publicar',
        'sin_publicar_detalle' => 'Este documento todavía no tiene ninguna versión publicada.',
        'vigente_desde' => 'Vigente desde el :fecha',
        'col_documento' => 'Documento',
        'col_vigente' => 'Vigente',
        'col_vigente_desde' => 'Vigente desde',
        'col_borrador' => 'Borrador',
        'seccion_vigente' => 'Versión vigente',
        'seccion_historial' => 'Historial de versiones publicadas',
        'seccion_borrador' => 'Borrador',
        'editor' => [
            'titulo' => 'Título',
            'titulo_pestana' => 'Título de la pestaña del navegador',
            'titulo_pestana_ayuda' => 'Opcional. Si lo dejas vacío, la pestaña muestra el título.',
            'introduccion' => 'Introducción',
            'parrafos_ayuda' => 'Separa los párrafos con una línea en blanco.',
            'secciones' => 'Secciones',
            'secciones_ayuda' => 'Se publican en este orden. Usa las flechas para moverlas.',
            'seccion' => 'Sección',
            'seccion_titulo' => 'Título de la sección',
            'parrafos' => 'Párrafos',
            'items' => 'Lista',
            'items_ayuda' => 'Un punto de la lista por línea.',
            'parrafos_finales' => 'Párrafos después de la lista',
            'preguntas' => 'Preguntas frecuentes',
            'preguntas_ayuda' => 'Un bloque por pregunta, separados por una línea en blanco: la primera línea es la pregunta y las siguientes, la respuesta. Si la pregunta lleva un enlace, agrega al final una línea que empiece con «→ » y su texto.',
            'condicionales' => 'Esta sección tiene texto que se completa con los datos de la empresa (:claves). Se conserva tal cual.',
            'agregar_seccion' => 'Agregar sección',
            'subir' => 'Subir sección',
            'bajar' => 'Bajar sección',
            'quitar' => 'Quitar sección',
            'confirmar_quitar' => '¿Quitar esta sección del borrador?',
            'error_pregunta_sin_respuesta' => 'Cada pregunta necesita su respuesta en la línea siguiente.',
            'error_condicionales' => 'El texto condicional de esta sección no es válido. Recarga la página para recuperarlo.',
        ],
        'visual' => [
            'ayuda' => 'Toca un texto y escribe ahí mismo. Arrastra un bloque desde su asa, o usa los botones para subirlo y bajarlo. Las etiquetas de color se completan solas y no se editan.',
            'sin_js' => 'Sin JavaScript se muestra el formulario por campos; puedes guardar y publicar igual.',
            'borrador_guardado_en' => 'Guardado: borrador :version',
            'sin_borrador' => 'Sin borrador: estás viendo la versión vigente.',
            'sin_guardar' => 'Cambios sin guardar',
            'vista_previa' => 'Vista previa',
            'telefono' => 'Teléfono',
            'escritorio' => 'Escritorio',
            'cerrar' => 'Cerrar',
            'cancelar' => 'Cancelar',
            'confirmar_publicar' => 'Publicar',
            'publicar_fija' => 'Desde ese momento la versión queda fija para siempre. Un error se corrige publicando otra.',
            'publicar_aceptacion' => 'Quienes ya aceptaron no tendrán que aceptarla de nuevo: cada cuenta acepta una sola vez. Quien todavía no aceptó, aceptará esta versión.',
            'publicar_sin_aceptacion' => 'Este documento no se acepta: los usuarios no tienen que hacer nada.',
            'publicar_pendiente' => 'Tienes cambios sin guardar. Guarda el borrador antes de publicar.',
            'previa_error' => 'No se pudo armar la vista previa. Revisa los textos e inténtalo otra vez.',
            'contacto_automatico' => 'Al final, la página agrega sola la sección «Contacto y datos del titular».',
            'condicional' => 'Texto automático según los datos de la empresa. No se edita aquí.',
            'condicional_oculto' => 'No se muestra: falta el dato.',
            'sin_dato' => 'sin dato',
            'deshacer' => 'Deshacer',
            'rehacer' => 'Rehacer',
            'rehecho' => 'Rehecho.',
            'seleccion_quitada' => 'Se quitó el texto seleccionado.',
            'sin_permiso' => 'No se envió nada: la cuenta con la que hay sesión abierta no tiene permiso para editar este documento. Lo que escribiste sigue aquí.',
            'vaciado' => 'Quedó vacío: :que.',
            'sin_marca' => 'Borraste un dato automático.',
            'conflicto_guardar' => 'No se guardó: este borrador cambió en otra pestaña o lo cambió otra persona. Tu texto sigue aquí. Abre el documento en otra pestaña para comparar; si vuelves a guardar, el tuyo reemplaza al otro.',
            'conflicto_publicar' => 'No se publicó: el borrador cambió desde que abriste la pantalla. Revisa el texto que ves ahora y, si está bien, publica.',
            'sesion_vencida' => 'No se envió nada: tu sesión venció o no hay conexión. Lo que escribiste sigue aquí. Ingresa en otra pestaña y vuelve a intentarlo.',
            'ingresar' => 'Ingresar en otra pestaña',
            'cambios_titulo' => 'Cambios respecto de la versión vigente',
            'cambios_cabecera' => 'Cambió el título o la introducción.',
            'cambios_agregadas' => 'Sección agregada: :titulo',
            'cambios_quitadas' => 'Sección quitada: :titulo',
            'cambios_modificadas' => 'Sección modificada: :titulo',
            'cambios_orden' => 'Cambió el orden de las secciones.',
            'cambios_marcador' => 'Ya no está el dato automático «:dato» (:veces).',
            'cambios_ninguno' => 'No hay cambios en el texto.',
            'quitado' => 'Se quitó: :que.',
            'restaurado' => 'Restaurado.',
            'movido' => 'Se movió :que a la posición :posicion de :total.',
            'agregado' => 'Agregado: :que.',
            'arrastrar' => 'Mover (arrastra, o usa las flechas arriba y abajo)',
            'subir' => 'Subir',
            'bajar' => 'Bajar',
            'quitar' => 'Quitar',
            'seccion' => 'Sección',
            'parrafo' => 'Párrafo',
            'item' => 'Punto de lista',
            'pregunta' => 'Pregunta',
            'respuesta' => 'Respuesta',
            'enlace' => 'Texto del enlace',
            'titulo_documento' => 'Título del documento',
            'titulo_seccion' => 'Título de la sección',
            'agregar_parrafo' => 'Párrafo',
            'agregar_item' => 'Punto de lista',
            'agregar_pregunta' => 'Pregunta',
            'agregar_parrafo_final' => 'Párrafo final',
            'insertar_seccion' => 'Insertar sección aquí',
        ],
        'guardar_borrador' => 'Guardar borrador',
        'publicar' => 'Publicar versión :version',
        'sin_permiso_editar' => 'No tienes permiso para editar este documento.',
        'borrador_guardado' => 'Borrador guardado.',
        'version_publicada' => 'Versión publicada.',
        'version_ya_publicada' => 'Esta versión ya está publicada: no se puede editar ni publicar de nuevo.',
        'documentos' => [
            'terminos' => 'Términos y condiciones',
            'privacidad' => 'Política de privacidad',
            'eliminacion_cuenta' => 'Eliminación de cuenta',
            'preguntas_frecuentes' => 'Preguntas frecuentes',
            'soporte' => 'Soporte',
        ],
    ],

    'terminos' => [
        'titulo_pestana' => 'Términos y condiciones',
        'titulo' => 'Términos y condiciones del servicio',
        'enlace_otro' => 'Política de privacidad',
        'introduccion' => [
            ':producto es un servicio de :titular que conecta a quienes necesitan una fumigación con drones (clientes) con quienes prestan ese servicio (operadores). Estos términos explican cómo funciona, qué puedes esperar de :titular y qué se espera de ti.',
            'Al crear una cuenta o aceptarlos en la app, y al usar las apps y el sitio de :producto, aceptas estos términos y la política de privacidad. Si no estás de acuerdo, no uses el servicio.',
        ],
        'secciones' => [
            [
                'titulo' => 'Qué es :producto y qué no es',
                'parrafos' => [
                    ':producto es una plataforma de intermediación: un cliente publica una solicitud sobre su terreno con un precio por hectárea; los operadores la ven, aceptan ese precio o proponen el suyo con su dron, y el cliente elige. :titular es el nexo entre las partes y el registro del estado y del resultado del trabajo.',
                    ':titular no fumiga ni hace el trabajo en el lote: lo hacen los operadores, bajo su propia responsabilidad. El operador que acepta un trabajo es quien lo hace, en persona.',
                    'Cómo se trabaja en el lote, cuándo se vuela y con qué condiciones lo acuerdan en persona el cliente y el operador. El trabajo de fumigación es un acuerdo entre ellos; :titular no es parte de ese acuerdo.',
                ],
            ],
            [
                'titulo' => 'Operadores de :titular: tienen prioridad',
                'parrafos' => [
                    'Algunos operadores trabajan directamente para :titular. En la plataforma pasan por la misma verificación y se rigen por las mismas reglas que los demás, pero tienen prioridad en dos cosas:',
                ],
                'items' => [
                    'Avisos de solicitudes nuevas: salen por grupos, con unos minutos de diferencia. Primero los reciben los operadores de :titular y después los demás, ordenados por calificación. Mientras la solicitud siga abierta, los grupos continúan hasta llegar a los operadores que cumplen sus condiciones.',
                    'Orden «Recomendado» de las ofertas: la app muestra primero las ofertas de los operadores de :titular y después las demás por calificación.',
                ],
                'parrafos_finales' => [
                    'El cliente puede ordenar las ofertas por menor precio, por mejor calificación o por más reciente, y decide libremente con quién trabaja.',
                ],
            ],
            [
                'titulo' => 'Aceptación y edad mínima',
                'items' => [
                    'Para usar :producto debes tener 18 años cumplidos o más. Al registrarte declaras que cumples esa edad.',
                    'Aceptas estos términos y la política de privacidad una sola vez: al registrarte en la app o, si la oficina de :titular creó tu cuenta, en tu primer ingreso a la app, antes de publicar o subir contenido. Guardamos la versión que aceptaste y la fecha mientras exista tu cuenta.',
                    'Si estos documentos cambian, publicamos la nueva versión con su fecha de vigencia. No te avisaremos en la app ni te pediremos aceptarla de nuevo.',
                ],
            ],
            [
                'titulo' => 'Cómo entras a tu cuenta',
                'parrafos' => [
                    'Las apps de :producto no usan contraseña. Te registras y entras con tu correo electrónico, y confirmas que es tuyo con un código de un solo uso que te enviamos a ese correo. Al registrarte también te pedimos tu celular, solo como dato de contacto: no se verifica ni sirve para entrar.',
                ],
                'items' => [
                    'Cada vez que te registras o entras, recibes el código en tu correo. Lo ingresas en la app y así confirmamos que ese correo es tuyo. El código vence a los pocos minutos y sirve una sola vez.',
                    'Si el código no te llega, revisa la carpeta de spam o de correo no deseado, o pide otro desde la app.',
                    'Después de verificar el código, la sesión queda abierta en ese celular hasta que la cierres, elimines tu cuenta o pasen 90 días sin usarla. Si pierdes o cambias de celular, escríbenos para cerrarla.',
                    'Eres responsable de mantener el acceso al correo que registras y de que tu celular de contacto esté al día, de no compartir los códigos que recibes y de avisarnos si crees que alguien entró a tu cuenta. Nadie de :titular te va a pedir un código.',
                    'Si perdiste el acceso a tu correo, escríbenos por los medios de contacto de esta página: un administrador verifica tu identidad y carga tu nuevo correo en la cuenta.',
                ],
            ],
            [
                'titulo' => 'Cuentas y verificación de identidad',
                'parrafos' => [
                    ':producto tiene dos apps, y cada una admite un solo tipo de cuenta: la app del cliente, para quien tiene el terreno, y la app del operador, para quien trabaja con su dron o sus drones. Cada cuenta tiene su propio acceso, su propia verificación de identidad y su propia aprobación. Una cuenta no se convierte en la otra: quien es cliente y quiere ser operador se registra de nuevo en la app del operador.',
                    'Las cuentas de clientes y operadores son de personas. Una misma persona puede tener, como máximo, una cuenta de cliente y una de operador. Eres responsable de lo que se haga con tu cuenta. La cuenta es personal: no la prestes ni la compartas, y no pases a otra persona un trabajo que aceptaste.',
                ],
                'items' => [
                    'Puedes registrarte y recorrer la app sin que te hayan aprobado. Para operar en el mercado, es decir, publicar solicitudes y aceptar ofertas como cliente, u ofertar como operador, tu cuenta debe estar aprobada por :titular.',
                    'Para aprobarte, :titular verifica tu identidad con una selfie tomada con la cámara de la app en ese momento y fotos de tu cédula de identidad, por los dos lados. Cada cuenta sube su propia selfie y su propio documento. Una persona del equipo de :titular compara la selfie con el documento; el sistema no hace reconocimiento facial automático.',
                    'Si eres operador, además se revisan las fotos y los datos de cada dron que registras (marca, modelo y capacidad del tanque). Mientras no estés aprobado puedes ver el mapa de solicitudes, pero no ofertar.',
                    'La mayoría de edad se acredita solo con la casilla «Soy mayor de 18 años»: no pedimos tu fecha de nacimiento.',
                    'La oficina de :titular puede aprobar tu cuenta aunque falten algunos documentos o las fotos del dron, que no son obligatorias para trabajar. Si faltan documentos, la app te dice cuáles y te recuerda subirlos con notificaciones. Si subes un documento nuevo cuando ya tienes uno vigente, el anterior sigue valiendo hasta que la oficina verifique el nuevo.',
                    'Un administrador puede poner tu cuenta «en espera», con un motivo que la app te muestra. Mientras tanto, un cliente no publica solicitudes nuevas y un operador no ve el mercado ni recibe notificaciones de solicitudes nuevas. Los trabajos en curso, el chat, las calificaciones y los reclamos siguen funcionando.',
                    'Los datos y documentos que cargas deben ser verdaderos y estar vigentes. Una falsedad documental puede llevar a la suspensión, la baja o el veto de la cuenta.',
                    'Una cuenta no puede ofertar sobre una solicitud publicada por ella misma ni por otra cuenta de la misma persona, y tampoco puede calificarse a sí misma.',
                ],
            ],
            [
                'titulo' => 'Cómo se negocia el precio',
                'parrafos' => [
                    'El precio por hectárea lo acuerdan el cliente y el operador. No hay un precio de referencia: lo ponen ellos. El sistema solo rechaza un precio por encima de un máximo, para evitar errores al escribir.',
                ],
                'items' => [
                    'El cliente publica la solicitud con su precio. El operador lo acepta o propone el suyo, indicando con cuál de sus drones aprobados trabajará. Después el cliente y el operador pueden aceptar, contraofertar o rechazar, por rondas, con una sola oferta vigente por negociación.',
                    'Una negociación admite hasta 5 ofertas; la última es definitiva y solo se acepta o se rechaza. Cada oferta vence a las 24 horas. Estos valores son parámetros de :titular y pueden cambiar.',
                    'Antes de adjudicar, el cliente puede editar su solicitud. Si cambia algo que altera el trabajo cotizado (terreno, hectáreas, cultivo, tipo de aplicación, número de aplicaciones o tipo de insumo), las ofertas vigentes se cierran sin penalizar a nadie y se avisa a los operadores. Si el cambio es menor (fecha, urgencia, observaciones, productos o precio), las ofertas siguen y se avisa a quienes ofertaron.',
                    'Cuando una parte acepta la oferta vigente de la otra, la solicitud queda adjudicada con ese precio y la app la muestra como «Trabajo en marcha». El precio acordado no cambia después, salvo por la resolución de un reclamo.',
                    'Nadie queda obligado por una oferta que no aceptó. Rechazar, retirar o dejar vencer una oferta no tiene consecuencia por sí solo, tampoco cuando la plataforma la retira (ver «Disponibilidad del operador»).',
                    'Publicar, ofertar, contraofertar, aceptar, rechazar y retirar una oferta requieren conexión a internet, porque el acuerdo entre las dos partes lo confirma el servidor. Si no hay conexión, la acción no se realiza y la app te lo avisa.',
                ],
            ],
            [
                'titulo' => 'Disponibilidad del operador',
                'parrafos' => [
                    'Para que el operador pueda cumplir lo que acuerda, la plataforma limita los trabajos que puede tomar. La app le indica cuándo puede ofertar.',
                ],
                'items' => [
                    'La plataforma puede retirar una oferta cuando el operador ya no está disponible. Eso no penaliza a nadie.',
                    'Al cliente se le avisa que ese operador ya no está disponible, y su solicitud puede seguir recibiendo ofertas de otros operadores.',
                ],
            ],
            [
                'titulo' => 'Precio, pago y costos de uso',
                'parrafos' => [
                    ':producto no cobra, no procesa pagos y no calcula comisión. El cliente le paga al operador fuera de la app, por transferencia o en efectivo; la app solo muestra el monto a pagar. Dentro de la app no se hacen compras ni pagos.',
                    'Por ahora, usar :producto no tiene costo para clientes ni para operadores. Si más adelante :titular define costos por usar la plataforma, los publicará en una versión nueva de estos términos antes de que empiecen a aplicarse.',
                ],
                'items' => [
                    'Al adjudicar, la app muestra un monto estimado: las hectáreas solicitadas por el precio acordado.',
                    'Cuando el operador marca el trabajo como terminado, el monto final es las hectáreas solicitadas por el precio acordado, redondeado a 2 decimales: la app no registra las hectáreas realmente aplicadas. Cliente y operador ven el mismo monto. Si hay desacuerdo, se puede abrir un reclamo.',
                    'Los reembolsos que resulten de un reclamo se liquidan entre las partes, fuera de la app. Los impuestos y la facturación del trabajo de fumigación corresponden a quien lo hace.',
                ],
            ],
            [
                'titulo' => 'Durante el trabajo',
                'items' => [
                    'Después de adjudicar, el cliente y el operador coordinan el trabajo por el chat de la solicitud. Cuando el trabajo termina, el operador lo marca como terminado en la app. Si no lo marca, puede hacerlo un administrador de :titular, con un motivo que ven las dos partes. Desde ese momento el chat queda solo para leer, salvo mientras haya un reclamo abierto, y se abre el plazo para calificar y, si hace falta, para reclamar.',
                    'El operador puede subir fotos del avance del trabajo para que el cliente las vea. La app no mide el avance en el lote y no sigue ni muestra la ubicación del operador: el cliente no ve dónde está el operador. El cliente ve el estado de la solicitud y los mensajes con el operador adjudicado.',
                    'Puedes elegir qué notificaciones recibir, por categoría, o apagarlas todas, salvo las de tu cuenta (aprobación, documentos, restricciones y seguridad), que siempre te llegan. Apagar una notificación no la borra: sigue en la campana de la app.',
                    'Las condiciones de vuelo, la mezcla y los resguardos los acuerdan y los asumen el operador y el cliente en el lote; :titular no los controla. El cliente declara los colindantes sensibles de su terreno (apiarios, cultivos orgánicos, viviendas, fuentes de agua) en las observaciones de la solicitud, y el operador las ve antes de ofertar.',
                    'Si hay personas o animales en el lote, o se ve deriva del producto, el operador detiene la aplicación. La app no tiene un botón de auxilio ni envía tu ubicación a :titular: si hay peligro para la vida, llama primero a los servicios de emergencia. Después, si hace falta, puedes abrir un reclamo o escribir a soporte desde la app.',
                ],
            ],
            [
                'titulo' => 'Contactos de referencia',
                'items' => [
                    'Seas cliente u operador, puedes agregar hasta 5 contactos de referencia, con su nombre y su número. Es opcional.',
                    'Al agregar un contacto declaras que tienes permiso de esa persona para registrar sus datos y para que la otra parte de un trabajo los vea.',
                    'La otra parte los ve solo después de acordar el trabajo, junto a tu teléfono principal, y hasta 30 días después de terminarlo o rescindirlo. Si hay un reclamo abierto, los siguen viendo y los 30 días cuentan desde que se resuelve o se retira.',
                    'Puedes cambiarlos o borrarlos cuando quieras.',
                ],
            ],
            [
                'titulo' => 'Cancelaciones y rescisión',
                'parrafos' => [
                    'Cancelar antes de adjudicar es fácil y no tiene consecuencias. Después de adjudicar, la única salida es rescindir el trabajo, y rescindir tiene una penalización escalonada en la reputación, nunca un cobro en dinero.',
                ],
                'items' => [
                    'Antes de adjudicar, el cliente cancela la solicitud con su motivo y el operador retira su oferta, sin ningún efecto.',
                    'Después de adjudicar, el cliente o el operador pueden rescindir indicando un motivo y una causa. La app te muestra antes la consecuencia exacta y la otra parte recibe una notificación. La solicitud queda cancelada.',
                    'La penalización de quien rescinde depende del momento y la calcula el servidor: no hay penalización dentro de las primeras 2 horas desde la adjudicación; si faltan más de 72 horas para el inicio, cuenta como 1 calificación de 1 estrella; y si faltan 72 horas o menos, como 2. Las rescisiones firmes suman además puntos.',
                    'Si rescindes por fuerza mayor o porque la otra parte incumplió, la penalización es provisional: tienes 72 horas para enviar tu evidencia con un ticket de soporte. Un administrador decide si la exonera, la confirma o, si se prueba el incumplimiento, la traslada a la otra parte.',
                    'Los puntos firmes de los últimos 90 días se acumulan. Desde 3 puntos tu cuenta muestra la insignia de cumplimiento bajo: es información y no cambia tus avisos ni el orden de tus ofertas. Desde 6 puntos el sistema propone una suspensión de 14 días, que solo vale si un administrador la confirma. Desde 9 puntos, o si ya tuviste una suspensión reciente, un administrador revisa tu cuenta. Los trabajos ya acordados siguen.',
                    'Las estrellas de una rescisión sí cuentan en tu promedio, y el promedio influye en el orden de las ofertas.',
                    'La otra parte puede calificar a quien rescindió durante los 7 días siguientes.',
                    'Si tu solicitud quedó cancelada y eres el cliente, puedes volver a publicarla. Se crea una solicitud nueva con los mismos datos; la cancelada conserva su historial y, si hubo rescisión, su penalización. El operador que rescindió queda fuera solo de la primera ronda de avisos de la solicitud nueva.',
                    'Una vez que el operador marca el trabajo como terminado ya no se rescinde: si hay desacuerdo, se abre un reclamo.',
                ],
            ],
            [
                'titulo' => 'Calificaciones',
                'items' => [
                    'El cliente califica al operador durante los 7 días siguientes a que el trabajo finaliza, con estrellas de 1 a 5, etiquetas de un catálogo cerrado y un comentario opcional.',
                    'El operador califica al cliente con estrellas, etiquetas y un comentario opcional. El cliente ve cada calificación que recibe, con el nombre del operador que la escribió, su comentario y su fecha, sin sus datos de contacto. El operador ve las calificaciones que recibe.',
                    'Una calificación no se edita. Un administrador puede ocultarla, con motivo y autor, si tiene insultos o datos personales, si responde a factores ajenos al operador, si es una represalia por un reclamo o si viene de una cuenta sin trabajo real. Ocultar no borra el registro: la calificación deja de contar para el promedio. Puedes reportar una calificación con un ticket de soporte.',
                    'Ninguna calificación restringe una cuenta de forma automática.',
                ],
            ],
            [
                'titulo' => 'Contenido de usuarios, conducta, reportes y bloqueos',
                'parrafos' => [
                    'Los mensajes, las ofertas, las calificaciones y las fotos que publicas son contenido tuyo y eres responsable de él. Nos autorizas a guardarlo, mostrarlo a la otra parte del trabajo y usarlo para operar la plataforma, atender reclamos y moderar; no lo usamos para otro fin ni lo publicamos de forma abierta.',
                ],
                'items' => [
                    'Se prohíben los insultos, el acoso, las amenazas, el contenido sexual o violento, publicar datos de terceros sin su permiso, la suplantación de identidad y los pagos o acuerdos por fuera para estafar.',
                    'Las fotos que envías por el chat y las del avance del trabajo no deben mostrar personas identificables ni viviendas de terceros más de lo necesario.',
                    'Puedes reportar un mensaje o una conversación desde la app, indicando un motivo. El reporte llega a soporte como un reclamo de conducta y, al reportar, aceptas que soporte lea solo lo reportado y su contexto cercano. A quien reportaste no se le dice quién lo hizo.',
                    'Puedes bloquear a la otra parte. El chat de esa solicitud se cierra para las dos y, hacia adelante, dejan de verse las solicitudes y las notificaciones del otro. Un trabajo ya adjudicado o en ejecución sigue: se cierra, se cancela o se abre un reclamo por la vía normal.',
                    'Soporte responde los reportes en 24 horas hábiles. Puede resolver sin lugar, con una advertencia, ocultando el contenido o suspendiendo la cuenta; un administrador puede además vetarla por un caso grave. Toda decisión tiene motivo y autor, y puedes apelarla con un ticket de soporte. Un filtro básico rechaza palabras y direcciones web que un administrador configura. Ninguna cuenta se restringe sola por un reporte o un bloqueo.',
                    'Se prohíbe calificar o presionar a alguien por haber abierto un reclamo.',
                    'Pactar por fuera de la plataforma lo ya adjudicado no está prohibido, pero la calificación y el reclamo solo cubren lo que quedó registrado en ella.',
                ],
            ],
            [
                'titulo' => 'Reclamos',
                'parrafos' => [
                    'Si el trabajo no salió como se acordó, puedes abrir un reclamo. Hay uno por solicitud.',
                ],
                'items' => [
                    'El cliente puede abrirlo desde que el trabajo finaliza y hasta 72 horas después. El operador puede abrirlo por cobro pendiente, por acceso negado al lote o por una calificación abusiva, hasta 30 días después de que el trabajo finaliza.',
                    'Al abrirlo indicas el motivo y el monto reclamado, y agregas tus pruebas. :titular conserva los mensajes y las fotos del chat, las fotos del avance del trabajo y el registro de la adjudicación, de la rescisión y del cierre. No hay ubicación del operador que conservar: la plataforma no la recibe.',
                    'Soporte pide información a la otra parte, que responde en 48 horas. Un administrador resuelve a favor del cliente, a favor del operador, de forma parcial o sin lugar, y deja la decisión por escrito, con su autor y su motivo.',
                    'Cualquiera de las partes puede apelar una vez, dentro de los 7 días siguientes, con pruebas nuevas, con un ticket de soporte.',
                    'Si la resolución fija un monto ajustado, ese pasa a ser el precio final. Si hay un daño probado, se deriva al seguro del operador y :titular facilita el expediente.',
                    'Puedes escribir a soporte desde la app (Ayuda y soporte) o por los medios de contacto de esta página, y dentro de un trabajo puedes tocar «Reportar un problema». La primera respuesta llega en 24 horas hábiles (parámetro de :titular). Los mensajes de una conversación solo los lee soporte mientras haya un reclamo abierto o un ticket de soporte sin cerrar sobre ese trabajo, o para revisar lo que reportaste, y cada lectura queda registrada.',
                ],
            ],
            [
                'titulo' => 'Suspensión, veto, baja y eliminación de cuentas',
                'items' => [
                    'Ninguna sanción por tu conducta se aplica sola: la decide un administrador.',
                    'Un administrador de :titular puede suspender una cuenta, hasta una fecha o sin fecha, incluso de forma inmediata por un incidente grave probado, por falsedad documental o por un reclamo de la autoridad. Si la suspensión tiene fecha, se levanta al cumplirse.',
                    'Aparte, si un documento obligatorio vence, la cuenta queda suspendida hasta que subas uno vigente. No es una sanción por tu conducta.',
                    'La baja definitiva procede por fraude, daño intencional o reincidencia en suspensión.',
                    'Por un caso grave, un administrador puede vetar una cuenta. La cuenta vetada pierde el acceso y, durante 5 años, no se puede registrar una cuenta con el mismo celular, correo o documento, en ninguna de las dos apps. Un administrador puede renovar ese plazo, con un motivo. El veto no se aplica mientras haya un trabajo en marcha.',
                    'En una suspensión te mostramos el motivo. Para apelar una suspensión, una baja o un veto, abre un ticket de soporte. Si no puedes entrar a la app, usa los medios de contacto de esta página.',
                    'Una calificación baja o una tasa de cancelación alta pueden generar una alerta para que un administrador revise. Nunca restringen la cuenta por sí solas.',
                    'Un cambio de estado de la cuenta no interrumpe por sí solo lo ya adjudicado: lo que pasa con un trabajo en curso lo decide un administrador caso por caso.',
                    'Un administrador puede eliminar una cuenta solo después de un año sin actividad, y solo si no tiene un trabajo en marcha, un reclamo abierto, un ticket de soporte sin cerrar, una solicitud u oferta vigente ni una penalización por decidir. En ese caso no hay plazo para arrepentirse.',
                    'Puedes eliminar tu cuenta cuando quieras, desde la app (Perfil, Privacidad y datos) o escribiendo a los canales de contacto. Qué se elimina y qué se conserva está en la política de privacidad. No puedes eliminarla mientras tengas un trabajo adjudicado o en ejecución o un reclamo abierto o en revisión; la app te explica el motivo y la salida.',
                ],
            ],
            [
                'titulo' => 'Responsabilidades de cada parte',
                'parrafos' => [
                    'Estas reglas buscan que cada quien responda por lo que de verdad controla.',
                ],
                'items' => [
                    'El operador responde por el trabajo que hace: las habilitaciones, los registros y los seguros que la ley le exija para volar y aplicar productos, el producto que usa, la forma en que opera y los daños que cause. Un daño probado se deriva a su seguro y :titular facilita el expediente.',
                    'El cliente responde por la veracidad de los datos de su terreno (lotes, hectáreas, cultivo, accesos y colindantes sensibles), por tener derecho a que se trabaje en él y por pagar al operador el monto acordado.',
                    'Lo que se hace en el lote lo acuerdan y lo asumen el cliente y el operador. El pago se acuerda y se hace entre ellos, fuera de la app.',
                    ':titular responde por mantener la plataforma, por verificar a las cuentas con los medios descritos en estos términos, por registrar con fidelidad lo que las partes hacen en ella y por proteger tus datos como dice la política de privacidad.',
                    ':titular no garantiza que un cliente reciba ofertas ni que un operador reciba trabajos, la calidad ni el resultado agronómico del trabajo, ni que la plataforma funcione sin interrupciones o errores. La verificación confirma identidad y documentos, no la capacidad técnica ni la conducta futura de nadie.',
                    'En la medida que la ley lo permita, :titular no responde por daños indirectos ni por lo que cliente y operador acuerden o hagan fuera de la plataforma. Nada de lo anterior limita los derechos que la ley te reconoce y que no se pueden renunciar.',
                ],
            ],
            [
                'titulo' => 'Datos personales',
                'parrafos' => [
                    'Cómo se recogen, usan, comparten, conservan y eliminan tus datos está en la política de privacidad, que forma parte de estos términos.',
                ],
            ],
            [
                'titulo' => 'Cambios en estos términos',
                'parrafos' => [
                    'Cada versión de este documento tiene un número y una fecha de vigencia, que aparecen al inicio de la página. Los términos pueden cambiar. Cuando cambian:',
                ],
                'items' => [
                    'Publicamos en esta misma página la nueva versión, con la fecha desde la que rige.',
                ],
                'parrafos_finales' => [
                    'Un cambio rige desde la fecha indicada. No te avisaremos en la app ni te pediremos aceptar la nueva versión. Si no estás de acuerdo, puedes dejar de usar el servicio y eliminar tu cuenta. Cada trabajo se rige por la versión que estaba publicada el día en que se adjudicó, salvo que la nueva sea más favorable para ti.',
                ],
            ],
            [
                'titulo' => 'Ley aplicable y diferencias',
                'parrafos' => [
                    'Estos términos se rigen por las leyes del Estado Plurinacional de Bolivia. Las diferencias entre tú y :titular se procuran resolver primero por diálogo, escribiendo a los canales de contacto, y, si no se resuelven, por la vía legal que corresponda.',
                ],
                'condicionales' => [
                    ['si' => 'jurisdiccion', 'texto' => 'Para lo que no se resuelva por esas vías, son competentes los tribunales de :valor.'],
                ],
            ],
        ],
    ],

    'privacidad' => [
        'titulo_pestana' => 'Política de privacidad',
        'titulo' => 'Política de privacidad',
        'enlace_otro' => 'Términos y condiciones',
        'introduccion' => [
            'Esta política explica qué datos recoge :titular a través de las apps de :producto (la app de cliente y la app del operador) y de su sitio, para qué los usa, quién los ve, con qué proveedores los comparte, cuánto tiempo los conserva y cómo puedes ejercer tus derechos. Describe lo que las apps y el servidor hacen hoy.',
            'Responsable de los datos: :titular, con domicilio en :direccion. Puedes escribirnos por los medios que figuran al final de esta página.',
        ],
        'secciones' => [
            [
                'titulo' => 'Qué datos recogemos',
                'items' => [
                    'Tu cuenta: nombre o nombres y apellidos, el correo electrónico con el que te registras y entras, y tu celular como dato de contacto (sin verificar). Las apps no usan contraseña. Tu nombre y tu apellido quedan en tu teléfono hasta que verifiques el código; con el código verificado se crea tu cuenta.',
                    'Tu identidad: tu cédula de identidad, con su número, que es obligatoria. No pedimos tu fecha de nacimiento: al registrarte declaras que eres mayor de 18 años con la casilla «Soy mayor de 18 años», y hoy no guardamos esa declaración.',
                    'La verificación de tu acceso: el correo que declaras, el código de un solo uso que te enviamos a ese correo y la fecha en que quedó verificado. El servidor guarda solo la huella digital del código, nunca el código en claro. Antes de que verifiques el código, el servidor guarda solo la verificación en curso, que se borra a las 24 horas de vencida.',
                    'Tu verificación: la selfie que tomas con la cámara de la app y las fotos de tu cédula de identidad, por los dos lados. Es distinta de tu foto de perfil, que sí ven las otras partes.',
                    'Contactos de referencia (opcional): el nombre y el número de hasta 5 personas que tú agregas. Son datos de otras personas: agrégalos solo si tienes su permiso.',
                    'Si eres operador: los datos y las fotos de cada dron que registras (marca, modelo, capacidad del tanque y ciclos de batería) y, si trabajas directamente para :titular, una marca en tu cuenta que pone la oficina.',
                    'Si eres cliente: tus propiedades, con la ubicación que marcas a mano en el mapa, las hectáreas, el departamento, la provincia y el municipio, los accesos y las fotos del terreno; y, en cada solicitud, el cultivo, el detalle de las hectáreas si lo escribes, los obstáculos del terreno y las observaciones, donde declaras los colindantes sensibles.',
                    'Tu actividad: solicitudes, ofertas y su historial, el precio acordado, las rescisiones con su motivo y sus pruebas escritas, el cierre del trabajo, las calificaciones y sus reportes, los reclamos, los tickets de soporte con sus capturas, tus preferencias de notificaciones por categoría y tus filtros.',
                    'El uso de tu cuenta: la fecha de la última vez que la usaste (abrir la app cuenta). Se guarda como mucho una vez al día. En cuentas antiguas la calculamos con tus sesiones, solicitudes, ofertas y mensajes.',
                    'Las decisiones sobre tu cuenta: las suspensiones, los vetos y otras acciones de un administrador, con su motivo, fecha y autor, y los mensajes que la oficina te envíe.',
                    'El chat y las fotos del avance de cada trabajo: los mensajes de texto y las fotos que intercambian el cliente y el operador adjudicado, y las fotos del avance que el operador adjudicado sube si quiere mientras el trabajo está en curso. De cada foto del avance guardamos la imagen, sin la ubicación donde se tomó, el comentario si lo escribe, la fecha y la cuenta que la subió.',
                    'Si escribes desde el formulario de soporte de la web, con o sin cuenta: tu nombre, tu correo o tu celular (o ambos), el tipo de consulta y tu mensaje. No verificamos esos datos y la consulta no se une a ninguna cuenta; la oficina puede ver que coinciden con una.',
                    'Datos técnicos: un identificador que la app genera para tu dispositivo y el token de tu sesión; si permites las notificaciones, el token de notificaciones de Firebase Cloud Messaging de tu dispositivo, con su plataforma (Android o iOS) y la app; la app y su versión cuando escribes a soporte; la versión de los términos y de la política de privacidad que aceptaste, la fecha y la app que usaste; la dirección IP y los registros técnicos del servidor; y un registro de las acciones relevantes sobre cuentas y trabajos (quién, cuándo y qué).',
                ],
                'parrafos_finales' => [
                    ':titular no recibe la ubicación de tu teléfono (ver «Tu ubicación»), pagos, la agenda de contactos de tu teléfono, tu galería completa (solo las fotos que eliges), audio, el identificador de publicidad ni tu huella o tu rostro. Las apps no incluyen herramientas de analíticas, de publicidad ni de reporte de errores de terceros. El SDK de Google Maps sí envía a Google algunos datos técnicos de forma directa (ver «Con qué proveedores compartimos datos»).',
                ],
            ],
            [
                'titulo' => 'Para qué los usamos',
                'parrafos' => [
                    'Usamos tus datos para operar el servicio y para nada más. No los vendemos, no hacemos publicidad ni seguimiento de tu actividad en otras apps o sitios.',
                ],
                'items' => [
                    'Crear tu cuenta, verificar que eres quien dices ser y evitar cuentas repetidas o fraudes. Por eso una misma persona tiene, como máximo, una cuenta de cliente y una de operador.',
                    'Mostrar las solicitudes a los operadores registrados, notificarles las nuevas según sus filtros y preferencias, y permitir la negociación entre las partes. Los operadores de :titular reciben antes esos avisos y sus ofertas aparecen primero en el orden «Recomendado» (ver los términos).',
                    'Usar las fechas de los trabajos de un operador para saber si está disponible.',
                    'Registrar el estado y el resultado de cada trabajo: fotos del avance, rescisiones, cierre, precio y calificaciones.',
                    'Enviarte notificaciones dentro de la app y notificaciones push de ofertas, adjudicaciones, mensajes, solicitudes nuevas y operadores que dejan de estar disponibles; recordarte los documentos que faltan o están por vencer (30 y 7 días antes, y cada pocos días mientras tu cuenta tenga documentos pendientes); y avisarte de los cambios de estado de tu cuenta.',
                    'Enviarte los códigos de un solo uso que pides para registrarte, entrar, verificar tu correo, recuperar tu cuenta o eliminarla, siempre por correo.',
                    'Atender reclamos, tickets de soporte y consultas de la web, moderar calificaciones y decidir sobre suspensiones, vetos y bajas.',
                    'Dar a la oficina un indicador interno de uso y de riesgo de cada cuenta. Usa la fecha de tu última actividad y, de los últimos 180 días: rescisiones firmes, reclamos resueltos en tu contra (en todo o en parte), reportes del chat confirmados y un promedio de calificaciones bajo (menor de 3,5 con al menos 5 calificaciones de 3 personas o más). Lo ve solo el personal autorizado de :titular; no se muestra en las apps ni a otros usuarios. Es informativo: por sí solo no suspende, no limita, no avisa ni elimina nada. Las decisiones las toma una persona.',
                    'Proteger el servicio: limitar intentos abusivos de inicio de sesión, de registro y de envíos del formulario web (con tu dirección IP y tu contacto), y revisar fallas y accesos indebidos.',
                    'Cumplir la ley cuando una autoridad competente nos lo exija.',
                    'La selfie y el documento de verificación se usan solo para verificar tu identidad y prevenir el fraude. No se venden ni se comparten.',
                ],
                'parrafos_finales' => [
                    'La aprobación de tu cuenta, las suspensiones por conducta, los vetos, las bajas y las eliminaciones hechas por la oficina las decide una persona. Ninguna sanción por tu conducta se aplica sola. El sistema sí aplica solo lo que explican los términos: las estrellas y los puntos de una rescisión, la insignia de cumplimiento bajo, dejar fuera de la primera ronda de avisos a quien rescindió esa solicitud, ordenar los avisos y las ofertas, limitar los trabajos que puede tomar un operador según su disponibilidad, retirar las ofertas de un operador que ya no está disponible y suspender una cuenta mientras tenga vencido un documento obligatorio.',
                ],
            ],
            [
                'titulo' => 'Quién ve tus datos y cuándo',
                'parrafos' => [
                    'Dentro de :titular, tus datos los ve solo el personal autorizado, y cada persona solo accede a lo que su función necesita. Las otras partes del trabajo ven únicamente lo que sigue.',
                    'Antes de ofertar, los operadores registrados, incluso los que siguen en revisión, ven en el mapa la ubicación de la propiedad que marcó el cliente, y además el departamento, la provincia y el municipio, las hectáreas y su detalle, el cultivo, los obstáculos, los accesos, las observaciones y las fotos del terreno, para decidir su precio. No ven quién es el cliente.',
                ],
                'items' => [
                    'Los datos de contacto del cliente (nombre, teléfono, documento y dirección) se entregan solo al operador adjudicado, y solo después de adjudicar. Un operador nunca ve datos de clientes que no le fueron adjudicados.',
                    'El teléfono y el documento del operador los ve el cliente solo después de adjudicar. Antes, en cada oferta el cliente ve el nombre y la foto del operador, la calificación, los trabajos y la tasa de cancelación del operador, los datos y las fotos aprobadas del dron, y que el operador está verificado.',
                    'Tus contactos de referencia los ve la otra parte solo después de acordar el trabajo y hasta 30 días después de terminarlo o rescindirlo (con un reclamo abierto, hasta 30 días después de que se resuelva o se retire). Nunca se ven en el mapa, en las ofertas ni en el chat. El personal autorizado de :titular los ve en el panel.',
                    'Si un operador deja de estar disponible, se lo avisamos al cliente.',
                    'Un operador nunca ve las ofertas de otros operadores. Los demás operadores no ven los mensajes ni los datos de contacto de un trabajo que no es suyo.',
                    'Los mensajes y las fotos del chat, y las fotos del avance, los ven el cliente y el operador de ese trabajo, también después de terminar. Las fotos del avance las ve además, en el panel, el personal autorizado de :titular. El personal de :titular puede leer los mensajes desde el panel solo con un permiso específico y solo mientras haya un reclamo abierto o un ticket de soporte sin cerrar sobre ese trabajo. Cada lectura queda registrada: quién, cuándo y por qué reclamo o ticket, sin copiar los mensajes. El panel no muestra las fotos del chat.',
                    'Tu selfie y tus documentos los ven solo los administradores y el soporte de :titular que revisan tu cuenta, con un permiso específico, y cada vez que alguien del personal abre o descarga uno de esos documentos queda registrado. Las otras partes ven únicamente la insignia «Verificado», sin los documentos.',
                    'La calificación que el cliente escribe la ve el operador, y la que el operador escribe sobre el cliente la ve el cliente, con el nombre visible de quien la escribió y sin sus datos de contacto. Las que oculta la moderación no las ve ninguna de las partes.',
                ],
            ],
            [
                'titulo' => 'Con qué proveedores compartimos datos',
                'parrafos' => [
                    ':titular no vende tus datos. Para operar usa proveedores que procesan datos en nombre de :titular y solo reciben lo necesario para su función:',
                ],
                'items' => [
                    'Servidores donde corren la API, la base de datos y la conexión en tiempo real de las apps (WebSocket), administrados por :titular.',
                    'Almacenamiento privado de archivos (fotos y documentos), compatible con S3; los archivos no son públicos y solo se abren con enlaces temporales a quien tiene permiso. En producción lo presta Cloudflare (servicio R2).',
                    'Google, con Google Maps: las dos apps muestran el mapa con el SDK de Google Maps. Para dibujarlo, Google recibe la dirección IP de tu dispositivo, la zona del mapa que miras y, según su propia declaración, datos técnicos del dispositivo, un identificador seudónimo, tus interacciones con el mapa (moverlo o acercarlo) y los fallos del propio SDK. Google trata esos datos según su política de privacidad (policies.google.com/privacy). :titular no envía a Google tu nombre, tu teléfono ni la ubicación de tu teléfono.',
                    'Google, con Firebase Cloud Messaging: para enviarte notificaciones push, tu app obtiene de Firebase un token de notificaciones y un identificador de instalación, y el servidor envía a Firebase ese token con el título y el texto del aviso (por ejemplo, «Tienes un mensaje nuevo en la solicitud»), nunca el contenido de tus mensajes del chat.',
                    'Un proveedor de correo (SMTP), que recibe las direcciones y el contenido de los correos que enviamos: códigos, avisos, respuestas de soporte y avisos internos a nuestra oficina, que pueden incluir tu nombre.',
                    'Si en el formulario web dejas solo un celular, la oficina puede llamarte o escribirte por WhatsApp, un servicio de Meta.',
                    'Autoridades, cuando una ley o una orden válida nos obligue a entregar información.',
                    'Algunos de estos proveedores procesan datos fuera de Bolivia. Si agregamos otros proveedores que reciban datos personales, lo diremos en una nueva versión de esta política.',
                ],
            ],
            [
                'titulo' => 'Tu ubicación',
                'items' => [
                    'La ubicación de tu teléfono no se envía a :titular ni a la otra parte. La app solo la lee cuando tocas «Usar mi ubicación», una vez y mientras la usas, para mostrarte en el mapa dónde estás y centrarlo ahí. No se lee en segundo plano ni se sigue en vivo. La app no la guarda: queda en la memoria de esa pantalla mientras esté abierta. Si el teléfono no logra una lectura nueva a tiempo, la app puede usar la posición más reciente que el propio sistema de tu teléfono ya tenga; esa posición se queda en tu teléfono. Funciona igual con la ubicación aproximada, y puedes negar o retirar el permiso en los ajustes de tu teléfono: la app sigue funcionando y puedes ubicar el mapa a mano.',
                    'La app del operador no comparte su posición con nadie, ni durante un trabajo. No hay seguimiento del operador ni botón de auxilio que envíe la ubicación.',
                    'La única ubicación que guarda el servidor es la de tus propiedades, que como cliente marcas a mano en el mapa. La ven los operadores registrados antes de ofertar, incluso los que siguen en revisión, sin saber quién eres, y el operador adjudicado. Puedes cambiarla en la app, y se borra al eliminar tu cuenta.',
                    'El buscador de lugares de la app usa una lista guardada en la propia app: lo que escribes ahí no se envía a nadie.',
                ],
            ],
            [
                'titulo' => 'Cámara, fotos y notificaciones',
                'items' => [
                    'La cámara se usa para tu selfie de verificación, la foto de tu documento, las fotos del terreno y del dron, tu foto de perfil, las fotos que envías por el chat y, si eres operador, las fotos del avance del trabajo. La app te explica para qué antes de pedirte el permiso.',
                    'Las fotos de tu teléfono se usan solo si tú las eliges con el selector del sistema. La app no lee el resto de tu galería, y no guarda en el teléfono la selfie ni la foto de tu documento.',
                    'En la app del operador para Android, para que la alarma de una solicitud nueva suene y se vea aunque el teléfono esté bloqueado, Android te puede pedir tres permisos: mostrar notificaciones a pantalla completa, mostrar sobre otras apps y no limitar la app por el ahorro de batería. Estos permisos no recogen datos y puedes retirarlos en los ajustes del teléfono; sin ellos recibes las notificaciones normales.',
                    'Las notificaciones no son obligatorias para usar la app: puedes elegir cuáles recibir, por categoría, o apagarlas todas en la app, y también en los ajustes de tu teléfono. Las de tu cuenta (aprobación, documentos, restricciones y seguridad) siempre te llegan. Esas preferencias se guardan en el servidor. Al cerrar sesión, el token de notificaciones de ese dispositivo se borra del servidor.',
                ],
            ],
            [
                'titulo' => 'Cuánto tiempo conservamos tus datos',
                'parrafos' => [
                    'Los datos se conservan mientras tu cuenta exista. Un administrador de :titular puede eliminar una cuenta solo después de un año sin actividad (ver los términos). Cuando una cuenta se elimina pasa lo que explica la sección siguiente; esto es lo que se conserva y por cuánto tiempo:',
                ],
                'items' => [
                    'La ubicación de tu teléfono no se conserva en el servidor: nunca le llega. La app tampoco la guarda en el teléfono.',
                    'Los trabajos, las ofertas, el precio acordado, las hectáreas, el cultivo, el cierre o la rescisión, el puntaje y las etiquetas de las calificaciones, las penalizaciones y los reclamos cerrados se conservan como registro del resultado, sin plazo de borrado automático. Después de eliminar tu cuenta aparecen a nombre de «Cuenta eliminada» y se borra el comentario de las calificaciones que diste o recibiste.',
                    'La nota que escribas en una oferta no se borra: queda en el historial de la negociación. No escribas ahí datos personales.',
                    'Los mensajes y las fotos del chat de un trabajo, las fotos de su avance y el texto de sus reclamos se borran :servicio_meses meses después de que el trabajo se cierra (finalizado, calificado o cancelado) y vencen los plazos para calificar y para abrir un reclamo, o de que vence la apelación del último reclamo, lo que ocurra después. Mientras haya un reclamo abierto no se borran. Quedan solo los avisos automáticos del chat. Si eliminas tu cuenta antes, el texto que escribiste, las fotos que enviaste y las fotos del avance que subiste se borran en ese momento; los mensajes y las fotos de la otra parte siguen hasta ese plazo.',
                    'Tus nombres, apellidos y el número de tu documento se anonimizan cuando se ejecuta la eliminación de tu cuenta. Si tienes otra cuenta (una persona puede tener una de cliente y una de operador), se conservan mientras esa otra cuenta exista.',
                    'Si un administrador vetó tu cuenta, guardamos durante 5 años una huella de tu celular, tu correo y tu documento. Es un código que no permite leer el dato y sirve solo para reconocerlo si alguien intenta registrarlo de nuevo. Guardamos además el número interno de la cuenta, las fechas, el motivo y quién lo decidió. Eliminar la cuenta no borra la huella, pero sí el texto del motivo. Un administrador puede renovar el plazo, con un motivo. Si el veto se quita, la huella se borra.',
                    'Las consultas enviadas desde la web sin cuenta: 12 meses después de cerrarlas borramos tu nombre, tu contacto y los mensajes. Quedan el número, el tipo, las fechas y el estado. Si se reabre, el plazo vuelve a empezar.',
                    'Guardamos la versión de los términos y de la política de privacidad que aceptaste, la fecha y la app que usaste, mientras exista tu cuenta. Al eliminarla, ese registro se borra con ella.',
                    'El registro de acciones relevantes (bitácora) conserva quién hizo qué y cuándo, y puede incluir los valores anteriores y nuevos de un cambio. Lo usa solo el personal autorizado, para seguridad y auditoría. Al ejecutar la eliminación de tu cuenta, los valores personales que guardó (nombre, documento, datos de contacto y texto que escribiste) se reemplazan por «[eliminado]»; se conserva quién hizo qué y cuándo.',
                    'Los registros técnicos de la aplicación (errores, con su fecha y, a veces, la dirección IP) se usan solo para seguridad y diagnóstico y se borran a los 14 días.',
                    'Las copias de seguridad de la base de datos rotan cada :respaldos días: si eliminaste tu cuenta, los datos borrados desaparecen también de ellas en ese plazo, y no se restauran.',
                    'Conservamos además lo que una ley nos obligue a conservar, por el tiempo que ella indique. Una calificación no se edita, y ocultarla no la borra. Un registro ya confirmado por el servidor no se reescribe: una corrección es un registro nuevo, con su motivo y su autor.',
                ],
            ],
            [
                'titulo' => 'Cómo eliminar tu cuenta y tus datos',
                'items' => [
                    'En la app: Perfil, Privacidad y datos, «Eliminar mi cuenta». Lo confirmas con un código de un solo uso que recibes por correo. Cada cuenta se elimina por separado: eliminar la de cliente no elimina la de operador. También se explica en :sitio/eliminar-cuenta.',
                    'Si no puedes entrar a la app, escríbenos por los medios de contacto de esta página; un administrador verifica tu identidad y registra la solicitud.',
                    'No puedes pedirla mientras tengas un trabajo adjudicado o en ejecución o un reclamo abierto o en revisión; la app te explica el motivo y la salida.',
                    'Al pedirla se cierran tus sesiones en todos tus dispositivos, se borran tus tokens de notificaciones, tus solicitudes abiertas se cancelan y tus ofertas vigentes se retiran. Tienes :gracia días para arrepentirte: entras a la app y eliges «Conservar mi cuenta». Pasado ese tiempo la eliminación se ejecuta, normalmente antes de :plazo días desde tu solicitud. Si mientras tanto se abre un reclamo, espera a que se resuelva y se ejecuta después.',
                    'Si un administrador elimina una cuenta después de un año sin actividad, se borra lo mismo, sin plazo para arrepentirse.',
                    'Al ejecutarla se borran o se anonimizan tu nombre visible, celular y correo; se borran tu foto de perfil, tus notificaciones, tus preferencias, tus códigos, la fecha de tu última actividad y tu indicador interno; la selfie y la foto de tu documento de verificación, con sus archivos; los documentos de operador, y los documentos y las fotos del dron; tus contactos de referencia; las propiedades sin trabajos y sus fotos, y, en las que tuvieron trabajos, la ubicación, los accesos, los colindantes, el municipio y la comunidad; las observaciones de tus solicitudes y el detalle de las hectáreas; tus nombres y el número de tu documento, si no tienes otra cuenta; las fotos del avance que subiste; el texto que escribiste en el chat y las fotos que enviaste por él, en los reclamos, en los tickets de soporte (con sus capturas), en los motivos de rescisión, y en las pruebas y apelaciones de una penalización; los mensajes que la oficina te envió; el texto de los motivos que la oficina anotó al actuar sobre tu cuenta, incluido el de un veto; y el comentario de las calificaciones que diste o recibiste.',
                    'Se conserva lo que detalla la sección anterior.',
                    'Un mensaje enviado desde la página web sin iniciar sesión no forma parte de tu cuenta, aunque uses el mismo correo; tu nombre, correo y celular se borran a los 12 meses de cerrado el ticket.',
                    'Si después vuelves, te registras de nuevo y empiezas de cero: no se recuperan la reputación ni los trabajos anteriores. Si tu cuenta fue vetada, no puedes volver a registrarte con el mismo celular, correo o documento mientras dure el veto.',
                ],
            ],
            [
                'titulo' => 'Cómo protegemos tus datos',
                'parrafos' => [
                    'Aplicamos estas medidas. Ningún sistema es totalmente invulnerable, pero no describimos aquí nada que no esté en funcionamiento.',
                ],
                'items' => [
                    'Las apps se comunican con el servidor solo por conexiones cifradas: HTTPS para la API y WebSocket seguro (wss) para los avisos en tiempo real.',
                    'Las apps no usan contraseña. Los códigos que te enviamos por correo no se guardan en claro (solo un hash con una clave del servidor), vencen en 10 minutos, se usan una sola vez y admiten 5 intentos.',
                    'La sesión de cada dispositivo usa un token propio. Se invalida al cerrar sesión, al eliminar tu cuenta, si la oficina la cierra o si pasan 90 días sin usarlo. En tu teléfono se guarda en el almacenamiento seguro del sistema (Keychain o Keystore) y se borra al cerrar sesión.',
                    'El registro, el ingreso y los códigos tienen límites de intentos y bloqueos temporales para frenar los intentos abusivos.',
                    'Los documentos del operador y la verificación se guardan en almacenamiento privado, se sirven con enlaces temporales solo a quien tiene permiso, y su contenido no entra a los registros técnicos ni a la bitácora.',
                    'Los permisos del personal son por función, y cada apertura o descarga de un documento de verificación queda registrada.',
                    'Si un incidente de seguridad afecta tus datos personales, te avisaremos por la app o por correo, indicando qué pasó y qué puedes hacer.',
                ],
            ],
            [
                'titulo' => 'Tus derechos',
                'parrafos' => [
                    'Tienes derecho a conocer qué datos tiene :titular sobre ti. La Constitución Política del Estado reconoce el derecho a la privacidad (art. 21) y la acción de protección de privacidad (art. 130), que te permite pedir que se conozcan, se rectifiquen o se eliminen tus datos. Además, :titular te ofrece directamente estos derechos:',
                ],
                'items' => [
                    'Acceso: ver los datos de tu cuenta en la app («Mis datos») y pedirnos una copia de los datos que tenemos sobre ti. La copia no se genera sola desde la app: la pides y la oficina la prepara a mano.',
                    'Rectificación: corregir los datos equivocados; muchos puedes cambiarlos tú mismo en tu perfil. Una corrección sobre un registro ya confirmado se hace con un registro nuevo.',
                    'Eliminación: eliminar tu cuenta y tus datos dentro de la app, como se explica más arriba.',
                    'Oposición y revocación: retirar tu consentimiento cuando el tratamiento se base en él, por ejemplo negando el permiso de ubicación o desactivando las notificaciones, sin perder el acceso a lo esencial de la app.',
                    'Portabilidad razonable: llevarte la copia de tus datos, en un archivo que puedas abrir, a otro servicio.',
                    'Revisión: pedir que una persona revise una suspensión, un veto o un dato del indicador interno que creas equivocado.',
                    'Reclamar: si crees que no atendimos bien tu solicitud, escríbenos y lo revisamos; también puedes acudir a la autoridad competente.',
                ],
                'parrafos_finales' => [
                    'Para ejercer un derecho, escríbenos a soporte desde la app (Ayuda y soporte, Escribir a soporte, y crea un ticket) o por los medios de contacto de esta página, desde el correo o el celular de tu cuenta. Para protegerte, podemos pedirte datos que confirmen que eres tú. La oficina atiende tu solicitud y, si es una solicitud de copia de tus datos, te la entrega en un plazo máximo de 30 días. Algunos datos se conservan como se indica más arriba, y te explicaremos cuáles y por qué.',
                    'Si alguien se registró con tu documento sin que seas tú, escríbenos: un administrador compara la selfie con el documento y elimina la cuenta falsa, con su motivo.',
                ],
            ],
            [
                'titulo' => 'Menores de edad',
                'parrafos' => [
                    ':producto es solo para mayores de 18 años y no está dirigido a niñas, niños ni adolescentes. Si nos enteramos de que una cuenta pertenece a un menor, la eliminamos.',
                ],
            ],
            [
                'titulo' => 'Cambios en esta política',
                'parrafos' => [
                    'Cada versión de este documento tiene un número y una fecha de vigencia, que aparecen al inicio de la página. Aceptas esta política una sola vez: al registrarte en la app o, si la oficina de :titular creó tu cuenta, en tu primer ingreso. Cuando la política cambia:',
                ],
                'items' => [
                    'Publicamos en esta misma página la nueva versión, con la fecha desde la que rige.',
                ],
                'parrafos_finales' => [
                    'No te avisaremos en la app ni te pediremos aceptarla de nuevo.',
                ],
            ],
        ],
    ],

];
