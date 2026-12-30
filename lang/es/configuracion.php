<?php

return [

    // Pantalla `/panel/configuracion` (tarea 78, HU-55): llaves y tokens de
    // infraestructura, separados a propósito de los datos de la empresa
    // (`seguridad.organizacion.*`, en lang/es/seguridad.php).
    'titulo' => 'Configuración del sistema',
    'subtitulo' => 'Claves y tokens que el sistema necesita para funcionar. Están separados de los datos de la empresa.',
    'tabs_aria' => 'Secciones de configuración',

    'grupo_mapas' => 'Mapas',
    'grupo_correo' => 'Correo',
    'grupo_oleadas' => 'Oleadas de avisos',
    'grupo_preferentes' => 'Solicitudes preferentes',

    'guardada' => 'Configuración actualizada.',
    'eliminada' => 'Se eliminó «:campo». El sistema usa el valor del servidor, si lo hay.',

    'estado_configurada' => 'Configurada',
    'estado_guardada_panel' => 'Guardado en el panel',
    'estado_servidor' => 'Tomado del servidor',
    'estado_sin_configurar' => 'Sin configurar',
    'estado_termina_en' => 'Termina en :ultimos4',

    'accion_quitar' => 'Eliminar',
    'quitar_titulo' => '¿Eliminar este valor?',
    'quitar_mensaje' => 'Se elimina «:campo» guardado en el panel. Si el servidor tiene un valor propio, se usa ese. No se puede deshacer.',
    'quitar_confirmar' => 'Eliminar',
    'ayuda_texto' => 'Déjalo vacío para conservarlo. Para eliminarlo, usa «Eliminar».',
    'ayuda_secreto' => 'Déjalo vacío para conservarlo. Para reemplazarlo, escribe el valor nuevo completo.',

    // Descripciones de cada clave del catálogo (config/configuracion.php).
    // Búsqueda por llave LITERAL (`$descripciones[$clave]`), nunca
    // `__("configuracion.claves.{$clave}")`: ver el docblock de
    // `ListarConfiguracionPorGrupo::ejecutar()`.
    'claves' => [
        'mapas.google_maps_api_key' => 'Clave de Google Maps',
        'correo.password' => 'Contraseña de aplicación',
        'correo.remitente' => 'Correo de Gmail del remitente',
        'correo.remitente_nombre' => 'Nombre visible del remitente',
        'correo.avisos_activos' => 'Enviar los avisos del sistema por correo',
        'correo.avisos_destinatarios' => 'Correos que reciben los avisos del sistema',
        'oleadas.minutos_normal' => 'Minutos entre anillos, solicitud normal',
        'oleadas.minutos_urgente' => 'Minutos entre anillos, solicitud urgente',
        'oleadas.tamano_anillo' => 'Cuentas por anillo',
        'oleadas.horas_en_visto' => 'Horas sin respuesta para «en visto»',
        'preferentes.encendida' => 'Solicitudes preferentes encendidas',
        'preferentes.minutos' => 'Minutos de prioridad',
        'preferentes.criterios_exigidos' => 'Criterios exigidos',
        'preferentes.hectareas_minimas' => 'Hectáreas mínimas',
        'preferentes.limpiezas' => 'Limpiezas admitidas',
        'preferentes.cultivos' => 'Cultivos',
        'preferentes.provincias' => 'Provincias',
    ],

    // Nombres de los campos del correo en los mensajes de validación (ver ActualizarConfiguracionRequest).
    'campos_correo' => [
        'remitente' => 'correo del remitente',
        'remitente_nombre' => 'nombre del remitente',
    ],

    // Pestaña Correo: el servidor que envía los códigos de verificación y los enlaces para recuperar el acceso.
    'correo' => [
        'ayuda_password' => 'No es la contraseña de tu correo. Déjala vacía para conservar la guardada; para cambiarla, escribe la nueva completa.',
        'ayuda_avisos' => 'Uno o varios, separados por comas. Si lo dejas vacío, llegan a los administradores activos.',
        'sin_destinatarios' => 'Nadie está recibiendo los avisos: agrega un correo.',
        'avisos_si' => 'Activados',
        'avisos_no' => 'Desactivados',
        'destinatarios_invalidos' => 'Escribe correos válidos separados por comas.',
        'ayuda_remitente' => 'La cuenta de Gmail o de Google Workspace que envía los correos: con ella se inicia sesión y es la dirección que ve quien los recibe.',
        'password_guardada' => 'Guardada',
        'prueba_ayuda' => 'Guarda los cambios y luego envía un correo de prueba a la dirección de tu cuenta.',
        'prueba_boton' => 'Enviar correo de prueba',
    ],

    'correo_prueba' => [
        'asunto' => 'Correo de prueba de AgroYa',
        'cuerpo' => 'Si lees esto, el servidor de correo de AgroYa está bien configurado.',
        'nota' => 'Ya puede enviar códigos de verificación y enlaces para recuperar el acceso.',
        'despedida' => 'Saludos, AgroYa.',
        'exito' => 'Correo de prueba enviado a :destino. Revisa tu bandeja de entrada.',
        'error' => [
            'sin_configurar' => 'Todavía no hay un correo configurado. Guarda el correo y la contraseña de aplicación, y vuelve a intentarlo.',
            'sin_destino' => 'Tu cuenta no tiene un correo registrado, así que no hay dónde enviar la prueba. Agrégalo en tu perfil.',
            'autenticacion' => 'Gmail rechazó el correo o la contraseña. Usa una contraseña de aplicación, no la de tu correo, y revisa que el correo del remitente sea la dirección completa.',
            'conexion' => 'No se pudo conectar con Gmail. Revisa que el servidor tenga salida a internet por el puerto 465.',
            'tiempo' => 'Gmail tardó demasiado en responder. Intenta de nuevo en unos minutos.',
            'cifrado' => 'No se pudo asegurar la conexión con Gmail. Revisa que el servidor tenga salida a internet por el puerto 465 y vuelve a intentarlo.',
            'desconocido' => 'No se pudo enviar el correo de prueba. Revisa los datos del correo e intenta de nuevo.',
        ],
    ],

    // Errores por campo del grupo «oleadas» (ver ActualizarConfiguracionRequest::erroresPorClave()).
    'errores' => [
        'entero_positivo' => 'Escribe un número entero mayor que cero.',
        'enlace' => 'Escribe un enlace que empiece con http:// o https://.',
        'version' => 'Escribe la versión con tres números, por ejemplo 1.2.0.',
    ],

    'grupo_revision' => 'Cuentas de revisión',
    'revision' => [
        'titulo' => 'Cuentas de revisión de las tiendas',
        'contador' => '{0} 0 cuentas|{1} :cantidad cuenta|[2,*] :cantidad cuentas',
        'ayuda' => 'Los correos de esta lista entran a la app con su código fijo, sin recibir correo, solo mientras «Activas» está encendido. Cada ingreso queda en la bitácora.',
        'activas' => 'Activas',
        'insignia' => 'Revisión de tiendas',
        'correo' => 'Correo',
        'correo_ayuda' => 'Correo de la cuenta de App Store Connect o Play Console.',
        'app' => 'App',
        'app_cliente' => 'Cliente',
        'app_proveedor' => 'Operador',
        'nota' => 'Nota (opcional)',
        'nota_ayuda' => 'Referencia interna, por ejemplo el nombre de la persona que revisa.',
        'codigo' => 'Código fijo',
        'ingresos' => 'Ingresos',
        'agregar' => 'Agregar cuenta',
        'regenerar' => 'Generar otro código',
        'quitar' => 'Quitar',
        'confirmar_regenerar_titulo' => '¿Generar otro código?',
        'confirmar_regenerar' => 'El código actual de :correo deja de servir. Copia el nuevo a App Store Connect o a Play Console.',
        'confirmar_quitar_titulo' => '¿Quitar la cuenta de revisión?',
        'confirmar_quitar' => ':correo ya no podrá entrar con su código fijo y se cierran sus sesiones.',
        'vacio_titulo' => 'Sin cuentas de revisión',
        'vacio_detalle' => 'Agrega el correo que usan los revisores de App Store y Google Play para entrar a las apps.',
        'agregada' => 'Cuenta de revisión guardada.',
        'regenerado' => 'Código nuevo generado. El anterior ya no vale.',
        'quitada' => 'Cuenta de revisión quitada y sus sesiones cerradas.',
        'interruptor_guardado' => 'Interruptor de las cuentas de revisión guardado.',
    ],
];
