<?php

/*
 * Texto del sitio web público de AgroYa: inicio (`/`), soporte (`/soporte`) y
 * eliminación de cuenta (`/eliminar-cuenta`). Ningún texto visible va en duro
 * en las vistas (ADR 0013). Tuteo neutro (skill `redaccion-neutra`).
 *
 * Lo que dice cada sección sale de las políticas del repo: negociación y
 * cierre (`docs/especificacion/marketplace.md`), verificación
 * (`docs/politicas/verificacion_proveedores.md`), calificación y rescisión
 * (ADR 0052) y eliminación de cuenta (`docs/politicas/eliminacion_de_cuenta.md`).
 * Los marcadores `:gracia`, `:plazo`, `:dias`, `:meses` y `:respaldos` salen
 * de `config/legal.php`.
 */

return [

    'comun' => [
        'saltar' => 'Saltar al contenido',
        'menu_aria_label' => 'Navegación principal',
        'inicio_aria_label' => 'AgroYa, ir al inicio',
        'nav' => [
            'como_funciona' => 'Cómo funciona',
            'operadores' => 'Operadores',
            'confianza' => 'Confianza',
            'soporte' => 'Soporte',
            'descargar' => 'Descargar',
        ],
        'pie' => [
            'descripcion' => 'Fumigación con drones por negociación en Bolivia. AgroYa es un servicio de :titular.',
            'aria_label' => 'Enlaces legales y de ayuda',
            'producto' => 'Producto',
            'legal' => 'Legal y ayuda',
            'privacidad' => 'Política de privacidad',
            'terminos' => 'Términos y condiciones',
            'soporte' => 'Soporte y preguntas',
            'eliminar_cuenta' => 'Eliminar tu cuenta',
            'acceso_equipo' => 'Administración',
            'sistema_de' => 'Un sistema de',
            'agrocom_alt' => 'Agrocom SRL',
            'derechos' => '© :year :titular. Todos los derechos reservados.',
            'nit' => 'NIT :nit',
        ],
        'tiendas' => [
            'google_play_pre' => 'Disponible en',
            'google_play' => 'Google Play',
            'app_store_pre' => 'Descárgala en',
            'app_store' => 'App Store',
            'pronto' => 'Muy pronto',
            'aria' => ':app en :tienda',
            'aria_pronto' => ':app en :tienda, muy pronto',
        ],
    ],

    'inicio' => [
        'titulo_pestana' => 'AgroYa · Fumigación con drones al precio que acuerdas',
        'descripcion' => 'Publica tu lote, recibe ofertas de operadores de drones verificados y elige con quién trabajar. Sin comisión en la app.',

        'hero' => [
            'etiqueta' => 'Marketplace de fumigación con drones · Bolivia',
            'titulo' => 'Fumiga con drones al precio que acuerdas.',
            'texto' => 'Publica tu lote con el precio por hectárea que quieres pagar. Operadores verificados aceptan o te contraofertan, y tú eliges.',
            'cta' => 'Descarga la app',
            'cta_secundario' => 'Soy operador de drones',
            'escena_alt' => 'Un dron agrícola fumiga un campo de cultivo en hileras al amanecer.',
            'desplazar' => 'Desliza para ver cómo funciona',
        ],

        'relato' => [
            'aria_label' => 'Cómo funciona, paso a paso',
            'pasos' => [
                [
                    'numero' => '01',
                    'titulo' => 'Publica tu solicitud',
                    'texto' => 'Marca tu propiedad, las hectáreas, el cultivo y la fecha. Propón tu precio por hectárea: tú pones el punto de partida.',
                    'dato' => '120 ha · Bs 85/ha',
                ],
                [
                    'numero' => '02',
                    'titulo' => 'Recibe ofertas',
                    'texto' => 'Los operadores de tu departamento ven tu lote y aceptan tu precio o te contraofertan con su dron. Compara calificación, dron y precio.',
                    'dato' => '3 ofertas',
                ],
                [
                    'numero' => '03',
                    'titulo' => 'Cierra el acuerdo',
                    'texto' => 'Acepta la oferta que te convenga. El precio queda registrado y recién entonces ves el contacto del operador para coordinar en persona.',
                    'dato' => 'Bs 10.200 acordados',
                ],
                [
                    'numero' => '04',
                    'titulo' => 'Trabajo terminado y calificación',
                    'texto' => 'Cuando el trabajo está hecho, el operador lo marca como terminado y le pagas directo. Luego cada parte califica a la otra.',
                    'dato' => '★ 4,9',
                ],
            ],
        ],

        'roles' => [
            'titulo' => 'Dos apps, un mismo acuerdo',
            'texto' => 'Cada persona usa la app de su rol, con su propia cuenta y su propia verificación.',
            'cliente' => [
                'distintivo' => 'Cliente',
                'nombre' => 'AgroYa',
                'para' => 'Para dueños de campo y encargados',
                'items' => [
                    'Publica solicitudes con tu precio por hectárea y la fecha que necesitas.',
                    'Recibe ofertas y conversa con los operadores que te interesen.',
                    'Marca una solicitud como urgente cuando el tiempo apremia.',
                    'Ve el trabajo con el operador, el dron, el precio y el monto acordado.',
                    'Califica al operador cuando marque el trabajo como terminado.',
                ],
            ],
            'operador' => [
                'distintivo' => 'Operador',
                'nombre' => 'AgroYa Operador',
                'para' => 'Para operadores',
                'items' => [
                    'Mira en el mapa las solicitudes abiertas de los departamentos donde trabajas.',
                    'Acepta el precio o contraoferta, y explica por qué ese precio.',
                    'Elige qué notificaciones recibir: hectáreas mínimas, tipos de aplicación y urgentes.',
                    'Indica si estás disponible, ocupado o en trabajo.',
                    'Sigue tus trabajos con el contacto del cliente y el chat.',
                ],
            ],
        ],

        'confianza' => [
            'titulo' => 'Confianza de los dos lados',
            'texto' => 'Agrocom no ejecuta el trabajo: conecta a las partes, registra el acuerdo y su resultado.',
            'items' => [
                [
                    'titulo' => 'Cuentas verificadas',
                    'texto' => 'Cada persona sube una selfie tomada en el momento y su documento de identidad. Nadie publica ni oferta hasta que el equipo aprueba la cuenta.',
                ],
                [
                    'titulo' => 'Calificaciones reales',
                    'texto' => 'Tras cada servicio, cliente y operador se califican. Quien rescinde un trabajo recibe una penalización que cuenta en su promedio.',
                ],
                [
                    'titulo' => 'Precio negociado, sin comisión',
                    'texto' => 'El precio lo acuerdan las partes. La app no cobra ni procesa pagos: pagas el monto acordado directo al operador.',
                ],
            ],
            'calculo' => [
                'titulo' => 'Así se calcula el monto acordado',
                'hectareas' => '120 ha',
                'precio' => 'Bs 85/ha',
                'total' => 'Bs 10.200',
                'nota' => 'Hectáreas solicitadas por el precio acordado. Lo calcula el sistema y se paga fuera de la app.',
                'por' => 'por',
                'igual' => 'igual a',
            ],
            'privacidad' => 'Tu nombre y tu teléfono se muestran a la otra parte solo después de cerrar el acuerdo.',
        ],

        'descarga' => [
            'titulo' => 'Descarga nuestra aplicación',
            'texto' => 'Disponible para Android e iOS. Necesitas ser mayor de 18 años.',
            'cliente' => 'Para quien necesita fumigar su campo.',
            'operador' => 'Para quien fumiga con su dron.',
        ],

        'contacto' => [
            'titulo' => '¿Tienes preguntas?',
            'texto' => 'Revisa las preguntas frecuentes o escríbenos. Te respondemos en horario de oficina.',
            'enlace_soporte' => 'Ver soporte y preguntas frecuentes',
            'correo' => 'Correo',
            'telefono' => 'Teléfono',
            'oficina' => 'Oficina',
        ],
    ],

    'soporte' => [
        'titulo_pestana' => 'Soporte',
        'descripcion' => 'Contacto de soporte y preguntas frecuentes de las apps AgroYa y AgroYa Operador.',
        'titulo' => 'Soporte',
        'texto' => 'Ayuda para las apps AgroYa (cliente) y AgroYa Operador, de :titular.',
        'contacto_titulo' => 'Escríbenos',
        'contacto_texto' => 'Indica qué app usas y, si se trata de un servicio, la fecha de la solicitud. Dentro de la app, en Ayuda y soporte puedes escribir a soporte y revisar Mis tickets; la respuesta te llega también en las notificaciones.',
        'preguntas_titulo' => 'Preguntas frecuentes',
        'atajos_aria' => 'Temas de ayuda',
        'ver_preguntas' => ':cantidad preguntas',
        'seguridad_titulo' => 'Cuida tu cuenta',
        'seguridad_texto' => 'Nadie de :titular te va a pedir el código de verificación que recibes por correo, ni por teléfono ni por mensaje. Si alguien lo hace, no lo compartas y escríbenos.',
        'enlaces_titulo' => 'También te puede servir',
        'sin_canales' => 'Pronto publicaremos aquí nuestros canales de contacto.',
        'grupos' => [
            [
                'id' => 'cuenta',
                'titulo' => 'Cuenta y verificación',
                'descripcion' => 'Ingreso, aprobación de tu cuenta y tus datos.',
                'preguntas' => [
                    [
                        'pregunta' => '¿Cómo entro a la app?',
                        'respuesta' => 'Las apps no usan contraseña. Escribe tu correo, recibe el código en ese correo e ingrésalo en la app. La primera vez, con ese código se crea tu cuenta, y te pedimos también tu celular como dato de contacto. Después, la sesión queda abierta en tu celular hasta que cierres sesión, elimines tu cuenta o pasen 90 días sin usarla.',
                    ],
                    [
                        'pregunta' => 'No me llegó el código, ¿qué hago?',
                        'respuesta' => 'Revisa que el correo esté bien escrito y busca también en la carpeta de spam o de correo no deseado. Espera unos segundos y toca «Reenviar código». Si sigue sin llegar, escríbenos.',
                    ],
                    [
                        'pregunta' => 'Si ya no tengo acceso a mi correo, ¿cómo recupero mi cuenta?',
                        'respuesta' => 'Escríbenos o acércate a la oficina con tu documento: verificamos tu identidad y cargamos tu nuevo correo en tu cuenta. Después entras con el código que te llega a ese correo.',
                    ],
                    [
                        'pregunta' => '¿Cómo cierro sesión?',
                        'respuesta' => 'En la app entra a tu Perfil y toca «Cerrar sesión». La próxima vez que entres te enviaremos un código nuevo a tu correo.',
                    ],
                    [
                        'pregunta' => '¿Por qué me piden una selfie y mi documento?',
                        'respuesta' => 'Para que cada cuenta sea de una persona real. El equipo de :titular compara la selfie con el documento antes de aprobar la cuenta. Las otras personas solo ven la insignia «Verificado», nunca tus imágenes.',
                    ],
                    [
                        'pregunta' => '¿Por qué no puedo publicar ni ofertar todavía?',
                        'respuesta' => 'Tu cuenta tiene que estar aprobada y no estar en espera. Mientras tanto puedes entrar y mirar; la app te muestra el estado de tu verificación y qué documentos faltan. Si un administrador puso tu cuenta en espera, la app te muestra el motivo; los trabajos en curso y el chat siguen funcionando.',
                    ],
                    [
                        'pregunta' => '¿Puedo usar el mismo teléfono en las dos apps?',
                        'respuesta' => 'Sí. La cuenta de cliente y la de operador son separadas, cada una con su propio acceso y su propia verificación, y pueden usar el mismo correo y el mismo celular.',
                    ],
                    [
                        'pregunta' => '¿Cómo elimino mi cuenta?',
                        'respuesta' => 'Desde la app, en Perfil › Privacidad y datos. Todos los detalles están en la página de eliminación de cuenta.',
                        'enlace' => 'Ver cómo eliminar tu cuenta',
                    ],
                ],
            ],
            [
                'id' => 'precio',
                'titulo' => 'Precio y pagos',
                'descripcion' => 'Cuánto cuesta y cómo se calcula lo que pagas.',
                'preguntas' => [
                    [
                        'pregunta' => '¿Cuánto cuesta usar AgroYa?',
                        'respuesta' => 'Las apps son gratuitas y no cobran comisión. El precio del servicio lo acuerdan el cliente y el operador, y se paga directo entre ellos, fuera de la app.',
                    ],
                    [
                        'pregunta' => '¿Cómo se calcula lo que pago?',
                        'respuesta' => 'El monto acordado es igual a las hectáreas solicitadas por el precio por hectárea que aceptaron las dos partes. La app lo muestra en el trabajo adjudicado y al marcarlo como terminado.',
                    ],
                ],
            ],
            [
                'id' => 'servicio',
                'titulo' => 'Servicios y acuerdos',
                'descripcion' => 'Qué pasa durante y después del trabajo.',
                'preguntas' => [
                    [
                        'pregunta' => '¿Qué pasa si una de las partes no cumple?',
                        'respuesta' => 'Cualquiera de las dos partes puede rescindir el trabajo con un motivo. A quien rescinde se le registra una penalización en su calificación que depende del momento: ninguna si pasaron menos de 2 horas desde la adjudicación; 1 calificación de una estrella si faltan más de 72 horas para el inicio; y 2 si faltan 72 horas o menos. Antes de adjudicar, cancelar o retirar una oferta no tiene consecuencias. Si el trabajo ya se marcó como terminado y hay desacuerdo, abre un reclamo.',
                    ],
                    [
                        'pregunta' => '¿Cómo cambio las notificaciones?',
                        'respuesta' => 'En los ajustes de la app, entra a Notificaciones y elige qué categorías recibir. Las de tu cuenta (aprobación, documentos y seguridad) siempre te llegan.',
                    ],
                    [
                        'pregunta' => '¿Puedo cambiar o volver a publicar mi solicitud?',
                        'respuesta' => 'Hasta antes de adjudicar, toca «Editar solicitud» en el detalle. Si cambias algo que altera el trabajo (por ejemplo las hectáreas), las ofertas recibidas se cierran y avisamos a los operadores. Si la solicitud se canceló, toca «Volver a publicar» para crear una nueva con los mismos datos.',
                    ],
                    [
                        'pregunta' => '¿Funciona sin señal?',
                        'respuesta' => 'No. Publicar, ofertar, aceptar y calificar necesitan conexión. Sin señal la app te avisa y no envía nada hasta que vuelvas a tener red.',
                    ],
                ],
            ],
            [
                'id' => 'ayuda',
                'titulo' => 'Ayuda y reclamos',
                'descripcion' => 'Soporte, reclamos y reportes en el chat.',
                'preguntas' => [
                    [
                        'pregunta' => '¿Cómo hablo con soporte?',
                        'respuesta' => 'En la app entra a Ayuda y soporte, toca «Escribir a soporte», elige el tipo de consulta y envía. Puedes tener hasta 5 tickets sin cerrar. Soporte responde en 24 horas hábiles y la respuesta aparece en Mis tickets y en tus notificaciones.',
                    ],
                    [
                        'pregunta' => '¿Cómo hago un reclamo por un servicio?',
                        'respuesta' => 'Dentro del trabajo toca «Reportar un problema». El cliente puede hacerlo hasta 72 horas después de que el servicio termina; el operador, hasta 30 días después.',
                    ],
                    [
                        'pregunta' => '¿Cómo reporto o bloqueo a alguien en el chat?',
                        'respuesta' => 'Dentro del chat toca «Reportar mensaje», «Reportar conversación» o «Bloquear». Soporte revisa lo que reportas y a la otra persona no se le dice quién fue. Un trabajo ya adjudicado sigue su curso.',
                    ],
                ],
            ],
        ],
    ],

    'eliminar_cuenta' => [
        'titulo_pestana' => 'Eliminar tu cuenta',
        'descripcion' => 'Cómo eliminar tu cuenta de AgroYa o AgroYa Operador, qué datos se borran y cuáles se conservan.',
        'titulo' => 'Eliminar tu cuenta de AgroYa',
        'texto' => 'Esta página explica cómo eliminar tu cuenta de las apps AgroYa (cliente) y AgroYa Operador, de :titular, y qué pasa con tus datos.',
        'separadas' => 'Cada cuenta se elimina por separado: si tienes una cuenta de cliente y otra de operador, eliminar una no elimina la otra.',

        'como' => [
            'titulo' => 'Cómo eliminarla desde la app',
            'pasos' => [
                'Abre la app (AgroYa o AgroYa Operador) e inicia sesión.',
                'Entra a Perfil › Privacidad y datos › Eliminar mi cuenta.',
                'Lee qué se borra y qué se conserva, y toca Continuar.',
                'Recibe en tu correo el código de verificación e ingrésalo en la app para confirmar.',
                'Tu cuenta se cierra en todos tus dispositivos y queda :gracia días en espera antes de borrarse. Si te arrepientes, inicia sesión en ese plazo y toca «Conservar mi cuenta».',
            ],
            'nota' => 'Si tienes algo pendiente (por ejemplo, un servicio en curso), la app te dirá qué es y no podrás eliminar la cuenta hasta resolverlo.',
        ],

        'sin_acceso' => [
            'titulo' => 'Si no puedes entrar a la app',
            'texto' => 'Si ya no tienes acceso a tu correo, acércate a la oficina con tu documento: el equipo verifica tu identidad y registra la solicitud.',
            'correo' => 'También puedes escribirnos a :valor desde el correo registrado en tu cuenta, indicando qué app usas.',
        ],

        'impedimentos' => [
            'titulo' => 'Cuándo todavía no se puede',
            'texto' => 'La app te explica el motivo y qué hacer:',
            'items' => [
                'Tienes un trabajo en marcha: si eres el cliente, espera a que el operador lo marque como terminado o rescíndelo; si eres operador, márcalo como terminado cuando acabes o rescinde todos de una sola vez con «Rescindir todos mis trabajos».',
                'Tienes un reclamo abierto: si lo abriste tú, retíralo; si lo abrió la otra parte, espera a que se resuelva.',
            ],
            'nota' => 'Si después de pedirla se abre un reclamo, la eliminación espera a que se resuelva y se ejecuta luego.',
        ],

        'proceso' => [
            'titulo' => 'Qué pasa al pedirla',
            'pasos' => [
                [
                    'titulo' => 'Al pedirla',
                    'texto' => 'Se cierran tus sesiones, se borran tus tokens de notificaciones, tus solicitudes abiertas se cancelan y tus ofertas vigentes se retiran. Esto no se deshace.',
                    'peligro' => true,
                ],
                [
                    'titulo' => ':gracia días para arrepentirte',
                    'texto' => 'Entra a la app y elige «Conservar mi cuenta». Mientras tanto la cuenta no opera.',
                ],
                [
                    'titulo' => 'Eliminación',
                    'texto' => 'Pasado ese plazo se ejecuta y te avisamos por correo, normalmente antes de :plazo días desde tu solicitud. Ya no se puede revertir.',
                    'peligro' => true,
                ],
            ],
        ],

        'datos' => [
            'titulo' => 'Qué se elimina y qué se conserva',
            'columna_dato' => 'Dato',
            'columna_destino' => 'Qué pasa',
            'filas' => [
                ['dato' => 'Nombre visible, celular y correo', 'destino' => 'Se anonimizan. El celular y el correo quedan libres, salvo en una cuenta vetada.'],
                ['dato' => 'Foto de perfil, avisos, preferencias, códigos y sesiones', 'destino' => 'Se borran.'],
                ['dato' => 'Selfie y foto del documento de la verificación', 'destino' => 'Se borran, con sus archivos.'],
                ['dato' => 'Contactos de referencia, documentos de operador, documentos y fotos del dron', 'destino' => 'Se borran o se anonimizan, con sus archivos.'],
                ['dato' => 'Propiedades', 'destino' => 'Las que no tuvieron trabajos se borran con sus fotos. En las que sí, se borran la ubicación, las fotos, los accesos, los colindantes, el municipio, la comunidad y las observaciones de tus solicitudes.'],
                ['dato' => 'Mensajes y fotos del chat', 'destino' => 'Se borran el texto que escribiste y las fotos que enviaste. Los mensajes de la otra parte se borran 12 meses después de cerrado el trabajo y vencido el plazo de reclamo, salvo que haya un reclamo abierto.'],
                ['dato' => 'Fotos del avance del trabajo', 'destino' => 'Se borran las que subiste. Las que subió la otra parte se borran 12 meses después de cerrado el trabajo y vencidos los plazos de reclamo y calificación, salvo que haya un reclamo abierto.'],
                ['dato' => 'Reclamos', 'destino' => 'Se borra el texto que escribiste. El resto del texto se borra con el chat, 12 meses después de cerrado el trabajo; el resultado del reclamo se conserva.'],
                ['dato' => 'Tickets de soporte, motivos de rescisión y reprogramación, pruebas y apelaciones de una penalización', 'destino' => 'Se borra el texto que escribiste y las capturas de soporte.'],
                ['dato' => 'Nombres y apellidos y número de documento', 'destino' => 'Se anonimizan. Si tienes otra cuenta (de cliente o de operador), se conservan hasta que también la elimines.'],
                ['dato' => 'Trabajos, ofertas, precio acordado, cierre o rescisión, puntaje y etiquetas de las calificaciones, penalizaciones y resultado de los reclamos', 'destino' => 'Se conservan como registro del resultado y apareces como «Cuenta eliminada».'],
                ['dato' => 'Comentarios de las calificaciones que diste o recibiste', 'destino' => 'Se borran.'],
                ['dato' => 'Nota escrita en una oferta', 'destino' => 'No se borra: queda en el historial de la negociación. No escribas ahí datos personales.'],
                ['dato' => 'Mensaje enviado desde la página web sin iniciar sesión', 'destino' => 'No forma parte de tu cuenta, aunque uses el mismo correo. Tu nombre, correo y celular se borran a los 12 meses de cerrado el ticket.'],
                ['dato' => 'Cuenta vetada', 'destino' => 'Guardamos durante 5 años, renovables con un motivo, una huella de tu celular, correo y documento que no permite leer el dato. Eliminar la cuenta no la borra; sí borra el texto del motivo.'],
                ['dato' => 'Aceptación de términos y privacidad (versión, fecha y app)', 'destino' => 'Se borra.'],
                ['dato' => 'Bitácora de auditoría', 'destino' => 'Se conserva quién hizo qué y cuándo; los valores personales se reemplazan por «[eliminado]».'],
                ['dato' => 'Registros de errores de la aplicación', 'destino' => 'Se borran a los 14 días.'],
                ['dato' => 'Respaldos de la base de datos', 'destino' => 'Rotan en :respaldos días.'],
            ],
            'nota' => 'Lo conservado no se usa para otro fin, no se vende ni se comparte, y solo lo ve el personal autorizado. Mientras se conserva, el personal lee el chat de un trabajo solo si hay un reclamo abierto o un ticket de soporte sin cerrar sobre él, y cada lectura queda registrada.',
        ],

        'volver' => [
            'titulo' => 'Si vuelves, empiezas de cero',
            'texto' => 'Puedes registrarte de nuevo, pero ni la reputación ni los trabajos anteriores se recuperan. Si tu cuenta fue vetada, no puedes registrarte con el mismo celular, correo o documento mientras dure el veto.',
        ],

        'mas' => 'Más detalle en la',
        'politica' => 'política de privacidad',
    ],

];
