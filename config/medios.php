<?php

/*
|--------------------------------------------------------------------------
| Archivos multimedia de las personas (fotos y documentos)
|--------------------------------------------------------------------------
|
| Todo archivo que sube una persona (documentos de identidad y licencia, fotos
| del dron, del terreno, del chat y de perfil) pasa por
| `AlmacenDeMedios`: la base guarda solo la ruta RELATIVA dentro del disco
| (nunca una URL ni una ruta absoluta del servidor) y la URL se compone al
| responder. Nada de esto es un secreto.
|
*/

return [
    /*
     * Disco privado de los medios. Nunca `public`: se sirven por un controlador
     * con permiso o por una URL firmada de corta vida.
     */
    'disco' => env('MEDIOS_DISCO', 'local'),

    /*
     * Límites de archivos multimedia (los lee la app en `GET /api/medios/limites`).
     *
     * - `por_subida`: cuántos archivos puede traer UNA petición de subida.
     * - `por_entidad`: cuántos archivos activos puede tener a la vez cada entidad
     *   dueña, por categoría: fotos de un dron, fotos de un terreno, documentos
     *   EN REVISIÓN de un proveedor, operador o dron (el historial aprobado no
     *   cuenta), fotos del chat de un servicio, fotos del
     *   avance de un trabajo y capturas de un ticket de soporte.
     *   Pasarse responde 422 con el mensaje de la categoría.
     */
    'limites' => [
        'por_subida' => (int) env('MEDIOS_LIMITE_POR_SUBIDA', 10),
        'por_entidad' => [
            'dron_fotos' => (int) env('MEDIOS_LIMITE_DRON_FOTOS', 10),
            'terreno_fotos' => (int) env('MEDIOS_LIMITE_TERRENO_FOTOS', 10),
            'documentos' => (int) env('MEDIOS_LIMITE_DOCUMENTOS', 10),
            'servicio_chat' => (int) env('MEDIOS_LIMITE_SERVICIO_CHAT', 10),
            'trabajo_avances' => (int) env('MEDIOS_LIMITE_TRABAJO_AVANCES', 20),
            'soporte_ticket' => (int) env('MEDIOS_LIMITE_SOPORTE_TICKET', 5),
        ],
    ],

    /** Peso máximo de una foto subida, en KB: la app la comprime antes de enviarla. */
    'peso_maximo_kb' => (int) env('MEDIOS_PESO_MAXIMO_KB', 300),

    /*
     * Derivados reducidos de las imágenes. El original se conserva intacto; la
     * miniatura (cuadrículas y listas) y el tamaño medio (vista previa) pesan
     * poco. `lado` es el lado mayor en píxeles; `calidad`, de 1 a 100. Se
     * generan en cola (`cola`) y con `php artisan medios:regenerar`.
     */
    'derivados' => [
        'cola' => env('MEDIOS_COLA', 'medios'),
        'megapixeles_maximos' => (int) env('MEDIOS_MEGAPIXELES_MAXIMOS', 40),
        'miniatura' => ['lado' => 320, 'calidad' => 70],
        'media' => ['lado' => 960, 'calidad' => 78],
    ],

    /* Imagen que se muestra cuando el archivo ya no está en el disco (relativa a `public/`). */
    'placeholder' => 'images/medio-no-disponible.svg',
];
