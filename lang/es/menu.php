<?php

/*
 * Etiquetas y descripciones del menú de tres niveles del panel (quinta
 * vuelta — maquetas aprobadas 4a/5a/5b/5c): módulos (nivel 1, riel) con sus
 * ítems (nivel 2, sidebar). `sec_menus.label`/`sec_menus.descripcion` guardan
 * estas claves tal cual (ver Database\Seeders\Catalogo\SecMenuSeeder) y se
 * resuelven vía __() recién en presentación (ADR 0013).
 *
 * Los módulos y su vocabulario salen de la ESPECIFICACIÓN
 * (`docs/especificacion/marketplace.md`): Mercado, Cuentas, Verificación, Atención,
 * Seguridad y Sistema, más el acceso directo a Inicio.
 *
 * Archivo propio (no `seguridad.php`): el menú es transversal a todos los
 * módulos de dominio, aunque el catálogo `sec_menus` viva en Seguridad.
 */

return [

    // Acceso directo del riel al tablero: no es un módulo con ítems.
    'inicio' => [
        'label' => 'Inicio',
        'descripcion' => 'El tablero del mercado, con lo que pasa hoy y lo que espera una decisión, y el mapa general de solicitudes y propiedades.',
        'items' => [
            'tablero' => 'Tablero',
            'mapas' => 'Mapas',
        ],
    ],

    // Marketplace (ADR 0027): la solicitud de servicio es la unidad de negocio.
    'solicitudes' => [
        'label' => 'Mercado',
        'descripcion' => 'Las métricas del mercado, las solicitudes con sus ofertas, las calificaciones que reciben operadores y clientes, y los cultivos que sugiere la app.',
        'items' => [
            'solicitudes' => 'Solicitudes',
            'metricas' => 'Métricas del mercado',
            'calificaciones' => 'Calificaciones',
            'sanciones' => 'Penalizaciones',
            'cultivos' => 'Cultivos',
        ],
    ],

    // Las cuentas de las apps: cada tipo con su ficha. Es la fila del viejo módulo Proveedores, renombrada
    // (reorganización del panel, fase 1); Proveedores ya no es un ítem visible (ADR 0096, F5): su ficha se
    // absorbe en la de Operadores y `SecMenuSeeder` ya no lo siembra. La clave de abajo queda igual: la
    // sigue necesitando la fila retirada (una base vieja que el seeder mueve y da de baja en el mismo paso).
    'cuentas' => [
        'label' => 'Cuentas',
        'descripcion' => 'Las cuentas de clientes y operadores, con su aprobación, sus documentos, su contacto y los drones registrados.',
        'items' => [
            'clientes' => 'Clientes',
            'operadores' => 'Operadores',
            'proveedores' => 'Proveedores',
            'propiedades' => 'Propiedades',
            'drones' => 'Drones',
        ],
    ],

    // Las bandejas de revisión de identidad de todas las cuentas.
    'verificacion' => [
        'label' => 'Verificación',
        'descripcion' => 'La revisión de la selfie y el documento de identidad de todas las cuentas, de las fotos de los drones y de los cambios de datos personales que piden.',
        'items' => [
            'documentos' => 'Documentos',
            'fotos_de_drones' => 'Fotos de drones',
            'cambios_de_datos' => 'Cambios de datos',
        ],
    ],

    // Lo que las personas piden o reportan.
    'atencion' => [
        'label' => 'Atención',
        'descripcion' => 'Tickets de soporte, reclamos y reportes del chat de quienes usan la plataforma.',
        'items' => [
            'soporte' => 'Soporte',
            'reclamos' => 'Reclamos',
            'reportes_chat' => 'Reportes del chat',
        ],
    ],

    'seguridad' => [
        'label' => 'Seguridad',
        'descripcion' => 'Usuarios, permisos y bitácora.',
        'items' => [
            'usuarios' => 'Usuarios',
            'roles' => 'Roles',
            'bitacora' => 'Bitácora',
        ],
    ],

    // Ajustes de la plataforma que se tocan poco, y los avisos del sistema,
    // que son una herramienta de auditoría y no de gestión del mercado.
    'sistema' => [
        'label' => 'Sistema',
        'descripcion' => 'Organización, historial de notificaciones y configuración del sistema.',
        'items' => [
            'organizacion' => 'Organización',
            'avisos' => 'Historial de notificaciones',
            'configuracion' => 'Configuración',
            'preferentes' => 'Solicitudes preferentes',
            'legal' => 'Legal',
        ],
    ],

];
