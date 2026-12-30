<?php

/*
 * Claves de traducción del sistema de diseño (atoms/molecules/organisms/
 * templates del catálogo Atomic Design), distintas de las claves de texto
 * específicas de cada pantalla de negocio (ADR 0013 punto pendiente,
 * resuelto acá: `lang/es/ui.php` es del catálogo de componentes; el texto
 * propio de una pantalla —copy del login, nombres de rol, etc.— va en un
 * archivo por módulo/pantalla, p. ej. `lang/es/seguridad.php`, a cargo de
 * quien construya esa pantalla).
 */

return [

    'logo' => [
        'alt' => 'AgroYa',
    ],

    // Vista previa al compartir un enlace (Open Graph / Twitter).
    'marca' => [
        'descripcion' => 'AgroYa conecta a quien necesita fumigar con quien opera el dron: publica tu solicitud, negocia el precio por hectárea y elige.',
    ],

    'input' => [
        'show_password' => 'Mostrar contraseña',
        'hide_password' => 'Ocultar contraseña',
    ],

    // Chrome del combobox atoms/select (tarea 76, HU-53): microcopy propia
    // del control, no del formulario que lo usa (ADR 0013) — mismo criterio
    // que 'input' de arriba.
    'select' => [
        'search_placeholder' => 'Buscar…',
        'no_results' => 'Sin resultados',
        'clear' => 'Limpiar selección',
    ],

    // Chrome del calendario atoms/date (tarea 76, HU-53), etapa 2: nombres
    // de mes/día y microcopy de navegación — no son texto de negocio, son
    // el vocabulario del propio calendario (mismo criterio que 'select' de
    // arriba). 'dias_cortos'/'dias_completos' arrancan en lunes (invariante
    // de la tarea: semana empezando lunes) — date.js nunca reordena estos
    // arreglos, calcula el índice de columna directo desde la fecha.
    'date' => [
        'meses' => [
            'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
            'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
        ],
        'dias_cortos' => ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'],
        'dias_completos' => ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'],
        'mes_anterior' => 'Mes anterior',
        'mes_siguiente' => 'Mes siguiente',
        'hoy' => 'Hoy',
        'limpiar' => 'Limpiar fecha',
        'elegir_fecha' => 'Elegir fecha',
        // Formato que se muestra como guía al escribir fecha y hora.
        'formato_fecha_hora' => 'dd/mm/aaaa hh:mm',
    ],

    // Chrome de la búsqueda de atoms/checkbox-group (tarea 76, HU-53), etapa
    // 3: mismo criterio que 'select' de arriba — microcopy propia del
    // filtro, no del formulario que lo usa (ADR 0013).
    'checkbox_group' => [
        'search_placeholder' => 'Buscar…',
        'no_results' => 'Sin resultados',
    ],

    'theme' => [
        'light' => 'Tema claro',
        'dark' => 'Tema oscuro',
        'toggle' => 'Cambiar tema',
    ],

    'timezone' => [
        'badge_title' => 'Zona horaria',
    ],

    'image_modal' => [
        'ver_completa' => 'Ver imagen completa',
    ],

    'action' => [
        'save' => 'Guardar',
        'cancel' => 'Cancelar',
        'continue' => 'Continuar',
        'close' => 'Cerrar',
        'add' => 'Agregar',
        'confirm' => 'Confirmar',
    ],

    // Datos faltantes, genéricos del panel.
    'sin_datos' => '—',

    // Complementos para texto (segundo, tercero, etc.).
    'complemento' => [
        'segundo' => '(segundo)',
    ],

    // Estados genéricos de vigor.
    'estado' => [
        'vigente' => 'Vigente',
        'finalizado' => 'Finalizado',
    ],

    // Botón "Volver" del header de formularios (molecules/boton-volver,
    // memento de navegación, 17/9/2026): microcopy del componente, no de
    // cada pantalla — mismo criterio que 'action' de arriba.
    'navegacion' => [
        'ver_calificacion' => 'Ver calificación',
        'volver' => 'Volver',
        'volver_a' => 'Volver a :origen',
        'rastro' => 'Pasos recorridos',
        'aqui' => 'Aquí',
    ],

    // Botón de cerrar genérico.
    'cerrar' => 'Cerrar',

    // Chrome genérico del panel (organisms/sidebar-nav, organisms/topbar,
    // HU-02): acciones de la cáscara de navegación, reutilizables en
    // cualquier pantalla — no específicas de una pantalla de negocio, por
    // eso viven acá y no en seguridad.php (ver sistema_diseno_panel.md §5).
    'sidebar' => [
        'open' => 'Abrir menú',
        'close' => 'Cerrar menú',
        'collapse' => 'Contraer menú',
        'expand' => 'Expandir menú',
    ],

    'footer' => [
        'copyright' => 'AGROCOM SRL · :year',
    ],

    // Chrome del layout de tres niveles (quinta vuelta — organisms/module-rail,
    // organisms/module-sidebar, organisms/topbar): riel de módulos, buscador
    // global y drawer móvil. Genérico del catálogo — el CONTENIDO (badges,
    // breadcrumb) lo pasa quien arma la página.
    'rail' => [
        'aria' => 'Módulos',
        'configuracion' => 'Configuración',
    ],
    'header' => [
        'buscador_placeholder' => 'Buscar cliente, operador o dron',
        'buscador_aria' => 'Buscador global',
        'atajo_buscador' => '⌘K',
    ],
    'drawer' => [
        'abrir' => 'Abrir módulos',
        'cerrar' => 'Cerrar módulos',
    ],

    // organisms/topbar (mockup de dashboard, HU-02 segunda ronda): chrome
    // genérico de la campana de notificaciones, reutilizable en cualquier
    // pantalla — el CONTENIDO de cada notificación (título, ícono, hora) lo
    // pasa quien arme la pantalla, esta clave es solo el rótulo del
    // disparador y el estado vacío.
    'topbar' => [
        'notifications' => 'Notificaciones',
        'no_notifications' => 'Sin notificaciones nuevas',
        'mark_all_read' => 'Marcar todas como leídas',
        'clear_all' => 'Eliminar todas',
        'clear_all_label' => 'Eliminar todas las notificaciones',
        'see_all' => 'Ver todas',
        'logout' => 'Cerrar sesión',
    ],

    // Chrome de una tabla de listado (patrón `.ag-<pagina>__tabla`) — el
    // índice numérico de fila y el link de "Limpiar" de molecules/table-search
    // son idénticos en cualquier pantalla, no hace falta redefinirlos en cada
    // lang/es/<dominio>.php.
    // Gráficas del panel (molecules/grafico).
    'grafico' => [
        'cargando' => 'Cargando la gráfica…',
        'error' => 'No se pudo dibujar la gráfica. Abre «Ver datos» para ver las cifras en una tabla.',
        'vacio' => 'Todavía no hay datos para graficar.',
        'ver_datos' => 'Ver datos en una tabla',
        'sin_dato' => 'sin datos',
        'alternativa' => 'Gráfica sin soporte en este navegador; las cifras están en la tabla «Ver datos».',
    ],

    'tabla' => [
        'col_indice' => '#',
        'orden_registro' => 'Ordenar por registro',
        'orden_recientes' => 'Más recientes primero',
        'orden_antiguos' => 'Más antiguos primero',
        'orden_por_estado' => 'Por estado',
        'col_acciones' => 'Acciones',
        'col_integrantes' => 'Integrantes',
        'col_dron' => 'Dron',
        'col_recurso' => 'Recurso',
        'col_estado' => 'Estado',
        'buscador_limpiar' => 'Limpiar búsqueda',
        'mas_acciones' => 'Más acciones',
        'acciones_fila' => 'Acciones de la fila',
        'ver' => 'Ver',
        'filtros_boton' => 'Filtros',
        'filtros_aplicar' => 'Aplicar',
        'filtros_limpiar' => 'Limpiar filtros',
        'filtro_placeholder' => 'Filtrar…',
        'vista_grupo' => 'Vista del listado',
        'vista_lista' => 'Ver como lista',
        'vista_grilla' => 'Ver como cuadrícula',
    ],

    // Paginador de listas que ya están completas en la página (modal de
    // lotes, tabla de lotes de un contrato).
    'paginador' => [
        'anterior' => 'Página anterior',
        'siguiente' => 'Página siguiente',
        'pagina' => 'Página :numero',
    ],

    // Selector de horario (inicio y fin en una sola casilla).
    'time_range' => [
        'placeholder' => '--:-- – --:--',
        'elegir_horario' => 'Elegir horario',
        'limpiar_horario' => 'Limpiar horario',
        'inicio' => 'Inicio',
        'fin' => 'Fin',
        'hora' => 'Hora',
        'minutos' => 'Minutos',
        'periodo' => 'a. m. o p. m.',
        'am' => 'a. m.',
        'pm' => 'p. m.',
        'formato' => '6:30 a. m.',
        'ayuda_teclado' => 'Escribe la hora como 6:30 a. m., 6 pm o 18:30.',
        'limpiar' => 'Limpiar',
        'cancelar' => 'Cancelar',
        'aceptar' => 'Aceptar',
        'usar_teclado' => 'Usar teclado',
        'usar_reloj' => 'Usar reloj',
        'error_ambas' => 'Indica la hora de inicio y la de fin.',
        'error_orden' => 'La hora de fin debe ser posterior a la de inicio.',
        'error_formato' => 'Escribe la hora como 6:30 a. m., 6 pm o 18:30.',
    ],

    // Pasos del estado de un objeto (molecules/step-arrow): la pista de los
    // pasos que no se pueden usar y el cierre del párrafo de ayuda. El texto
    // de cada estado lo define el propio objeto en su archivo de idioma.
    'pasos' => [
        'pista_sin_permiso' => 'No tienes permiso para cambiar el estado.',
        'pista_bloqueado' => 'Primero debe pasar por «:paso».',
        'ayuda_accion' => 'Para avanzar, haz clic en «:paso».',
        'ayuda_sin_permiso' => 'Con tu rol no puedes cambiar el estado.',
    ],

    // Mensajes de error.
    'archivo' => [
        'foto_ilegible' => 'No pudimos procesar esta foto. Súbela en JPG o PNG.',
    ],
    'errores' => [
        'borrado_fisico_no_permitido' => 'No se puede eliminar definitivamente ningún dato de :clase: los datos solo se marcan como eliminados y la bitácora conserva el rastro.',
        'escritura_en_modo_solo_lectura' => 'Estás en modo de solo lectura: no se puede guardar, eliminar ni restaurar nada. Vuelve a tu vista para hacerlo.',
        // Aviso cuando no carga el mapa de Google.
        'google_maps_no_disponible' => 'No se pudo cargar Google Maps. Revisa tu conexión y vuelve a intentarlo.',
    ],

    // Botones plegables: aria-label y texto del botón para expandir/contraer.
    'plegable' => [
        'contraer' => 'Contraer',
        'expandir' => 'Expandir',
    ],

    // Textos de los comandos de consola.
    'consola' => [
        'listar_modelos_ruta_inexistente' => 'No existe :ruta',
        'listar_modelos_vacio' => 'No se encontró ningún modelo Eloquent bajo app/Dominios/*/Infraestructura/Eloquent.',
        'listar_modelos_columnas' => ['Módulo', 'Modelo', 'Tabla', 'Namespace'],
        'listar_modelos_resumen' => ':cantidad modelo(s) en :modulos módulo(s).',

        // `php artisan agroya:cuentas-demo`: cuentas de revisión de las tiendas.
        'cuentas_demo' => [
            'pregunta_telefono_cliente' => 'Teléfono de la cuenta demo de cliente',
            'pregunta_telefono_operador' => 'Teléfono de la cuenta demo de operador',
            'pregunta_correo_cliente' => 'Correo de respaldo de la cuenta demo de cliente',
            'pregunta_correo_operador' => 'Correo de respaldo de la cuenta demo de operador',
            'faltan_opciones' => 'Faltan datos y el comando corre sin interacción. Pasa :opciones.',
            'dato_invalido' => ':campo: :error',
            'sin_administrador' => 'No hay ninguna cuenta de administrador activa. Crea primero el administrador de la plataforma y vuelve a correr el comando.',
            'administrador_no_encontrado' => 'La cuenta «:usuario» no es un administrador activo del panel.',
            'telefono_ajeno' => 'El teléfono :telefono ya tiene una cuenta de :app que no es de demostración («:usuario»). Usa otro teléfono.',
            'autor' => 'Autor de las altas: :usuario.',
            'cuenta_creada' => 'Cuenta de :app creada, aprobada y verificada por la oficina: :usuario.',
            'cuenta_existente' => 'La cuenta de :app ya existía (:usuario): no se cambió nada.',
            'clave_restablecida' => 'Contraseña de la cuenta de :app restablecida (:usuario); sus sesiones en dispositivos se cerraron.',
            'solicitud_creada' => 'Solicitud abierta #:id creada para el cliente demo.',
            'solicitud_existente' => 'El cliente demo ya tiene la solicitud abierta #:id: no se creó otra.',
            'solicitud_omitida' => 'El cliente demo no está aprobado (:estado): no se creó la solicitud.',
            'fallo' => 'No se creó nada: :error',
            'columnas' => ['App', 'Usuario', 'Teléfono', 'Contraseña'],
            'app_cliente' => 'AgroYa (cliente)',
            'app_operador' => 'AgroYa Operador',
            'claves_una_vez' => 'Las contraseñas se muestran solo esta vez y no se guardan en ningún lado: cópialas ahora.',
            'sin_claves' => 'No hay contraseñas nuevas que mostrar. Usa --restablecer-clave para generar otras.',
            'advertencia' => 'Cuando termine la revisión de las tiendas, rota las contraseñas (--restablecer-clave) o da de baja estas cuentas desde el panel.',
            // Motivo que queda en el historial de aprobación y en la bitácora.
            'motivo_aprobacion' => 'Cuenta demo para revisión de tiendas; verificada por la oficina, sin documento de la persona.',
            'observaciones_solicitud' => 'Cuenta demo para revisión de tiendas.',
            'referencias_terreno' => 'Lote de demostración para la revisión de las tiendas.',
            // Leyenda del archivo marcador que reemplaza a la selfie y al documento (ADR 0046, punto 19).
            'leyenda_marcador' => 'Documento no cargado por la persona; verificada por la oficina. Cuenta demo para revisión de tiendas.',
        ],

        // `php artisan agroya:crear-admin`: arranque de una instalación nueva en producción.
        'crear_admin' => [
            'requiere_interactivo' => 'Este comando necesita una terminal interactiva para pedir la contraseña en forma oculta: usa -it (sin -T) al correrlo con docker compose.',
            'pregunta_usuario' => 'Usuario (username) de la cuenta de administrador',
            'pregunta_nombre' => 'Nombre completo de la persona',
            'pregunta_password' => 'Contraseña',
            'pregunta_password_confirmar' => 'Confirma la contraseña',
            'password_no_coincide' => 'La confirmación no coincide con la contraseña. Vuelve a intentarlo.',
            'dato_invalido' => ':campo: :error',
            'creado' => 'Cuenta de administrador creada: «:usuario» (id :id).',
        ],

        // `php artisan agroya:demo`: datos de prueba completos para desarrollar el marketplace a mano.
        'demo' => [
            'etiqueta_clave' => 'la contraseña',
            'clave_invalida' => 'La contraseña no es válida: :error',
            'cuenta_ajena' => 'El usuario «:usuario» ya existe y no es una cuenta de demostración. Elige otro usuario o revisa esa cuenta a mano.',
            'cuenta_creada' => 'Cuenta de :app creada, aprobada y verificada por la oficina: :usuario.',
            'cuenta_existente' => 'La cuenta de :app ya existía (:usuario): no se cambió nada.',
            'clave_restablecida' => 'Contraseña de la cuenta de :app restablecida (:usuario); sus sesiones en dispositivos se cerraron.',
            'app_cliente' => 'AgroYa (cliente)',
            'app_operador' => 'AgroYa Operador',
            // Motivo que queda en el historial de aprobación y en la bitácora.
            'motivo_aprobacion' => 'Cuenta demo para desarrollo y pruebas; verificada por la oficina.',
            'referencias_terreno' => 'Lote de demostración para desarrollar y probar el marketplace.',
            'observaciones_solicitud' => 'Solicitud de demostración para desarrollar y probar el marketplace.',
            'nota_contraoferta' => 'Incluye el traslado del equipo hasta el lote.',
            'solicitud_creada' => 'Solicitud #:id creada: :estado.',
            'estado_abierta_sin_ofertas' => 'abierta, sin ofertas',
            'estado_con_ofertas' => 'abierta, con ofertas de los dos operadores',
            'estado_adjudicada' => 'adjudicada al operador 1',
            'chat_creado' => 'Chat de la solicitud #:id con mensajes de prueba entre el cliente y el operador.',
            'mensajes' => [
                1 => 'Hola, ¿a qué hora llegarías al lote?',
                2 => 'Buen día. Estaré llegando a las siete de la mañana con el equipo.',
                3 => 'Perfecto, te espero en el acceso principal.',
            ],
            'advertencia' => 'Las cuatro cuentas quedan habilitadas para todo: cuando termines de probar, da de baja estas cuentas desde el panel o usa agroya:limpiar-base.',
        ],

        // `php artisan agroya:limpiar-base`: vacía la base dejando solo el panel y los catálogos.
        'limpiar_base' => [
            'base_no_configurada' => 'No se pudo determinar el nombre de la base de datos de la conexión «:conexion». Revisa la configuración antes de continuar.',
            'tabla_base' => 'Base de datos: :base',
            'fila_usuarios_app' => 'Cuentas de app (cliente y operador)',
            'fila_roles_app' => 'Roles transitorios de cuentas de app',
            'fila_preferencias_app' => 'Preferencias de cuentas de app',
            'columnas_plan' => ['Tabla', 'Filas'],
            'resumen_plan' => 'Se conservan :panel cuenta(s) de panel, los roles, los catálogos, la configuración y los datos de empresa y del sitio público. Se borrarían :filas fila(s) en :tablas tabla(s).',
            'simulacion' => 'Simulación: no se tocó nada. Corre el comando sin --simular para borrar de verdad.',
            'requiere_interaccion' => 'Este comando pide confirmación escrita y no corre con --no-interaction. Córrelo en una terminal interactiva.',
            'confirmar' => 'Esta acción borra datos de forma permanente y no se puede deshacer. Escribe el nombre de la base de datos (:base) para confirmar',
            'cancelado' => 'No escribiste el nombre de la base de datos: no se borró nada.',
            'resultado' => 'Se borraron :filas fila(s) en :tablas tabla(s), incluidas :usuarios cuenta(s) de app. Se conservan :panel cuenta(s) de panel, los catálogos y la configuración.',
            'archivos_borrados' => 'Se borraron :cantidad archivo(s) del disco.',
            'resembrar' => 'Si el operador propio de Agrocom se borró con los demás, vuelve a sembrar los catálogos con «php artisan db:seed --class=Database\Seeders\Catalogo\CatalogoSeeder» (es seguro repetirlo).',
        ],
    ],

];
