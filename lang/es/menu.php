<?php

/*
 * Etiquetas y descripciones del menú de tres niveles del panel (quinta
 * vuelta — maquetas aprobadas 4a/5a/5b/5c): módulos (nivel 1, riel) con sus
 * ítems (nivel 2, sidebar). `sec_menus.label`/`sec_menus.descripcion` guardan
 * estas claves tal cual (ver Database\Seeders\Catalogo\SecMenuSeeder) y se
 * resuelven vía __() recién en presentación (ADR 0013).
 *
 * Los módulos y su vocabulario salen de la ESPECIFICACIÓN
 * (`docs/especificacion/marketplace.md`): Mercado, Proveedores, Atención,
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
            'metricas' => 'Métricas del mercado',
            'solicitudes' => 'Solicitudes',
            'calificaciones' => 'Calificaciones',
            'sanciones' => 'Penalizaciones',
            'cultivos' => 'Cultivos',
        ],
    ],

    // Marketplace (ADR 0028, 0029, 0032): aprobación de quienes prestan el servicio.
    'proveedores' => [
        'label' => 'Proveedores',
        'descripcion' => 'Aprobación de las cuentas de proveedores (personas y empresas que ofrecen el servicio), sus operadores, sus drones y los documentos de verificación.',
        'items' => [
            'proveedores' => 'Cuentas',
            'operadores' => 'Operadores',
            'drones_flota' => 'Drones',
            'documentos' => 'Documentos',
        ],
    ],

    // La relación con quienes usan la plataforma: quiénes son y qué reclaman.
    'atencion' => [
        'label' => 'Atención',
        'descripcion' => 'Clientes, reclamos y tickets de soporte de quienes usan la plataforma.',
        'items' => [
            'clientes' => 'Clientes',
            'reclamos' => 'Reclamos',
            'soporte' => 'Soporte',
            'reportes_chat' => 'Reportes del chat',
            'solicitudes_datos' => 'Cambios de datos',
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
            'informe_cuentas_sin_telefono' => 'Cuentas sin celular verificado',
        ],
    ],

];
