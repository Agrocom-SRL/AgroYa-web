<?php

/*
 * Sitio web público de AgroYa (`/`, `/soporte`, `/eliminar-cuenta`).
 *
 * Los enlaces de las tiendas entran por entorno porque todavía no hay fichas
 * publicadas: mientras no tengan valor, los botones apuntan a `#` y la página
 * lo dice («Muy pronto»). El correo, el teléfono y el domicilio de contacto no
 * se repiten aquí: salen de `config/legal.php`, igual que en los documentos
 * legales.
 */

return [

    /*
     * Fichas de las dos apps en cada tienda. `null` = sin publicar todavía.
     * - `cliente`: «AgroYa» (com.agrocom.agroya.cliente).
     * - `operador`: «AgroYa Operador» (com.agrocom.agroya.operador).
     */
    'tiendas' => [
        'cliente' => [
            'google_play' => env('SITIO_PLAY_CLIENTE_URL'),
            'app_store' => env('SITIO_APPSTORE_CLIENTE_URL'),
        ],
        'operador' => [
            'google_play' => env('SITIO_PLAY_OPERADOR_URL'),
            'app_store' => env('SITIO_APPSTORE_OPERADOR_URL'),
        ],
    ],

    /*
     * Modelo 3D del dron exportado desde Blender (glTF binario). Si el archivo
     * no existe en `public/`, la escena del inicio dibuja el dron procedimental.
     */
    'modelo_dron' => 'modelos/dron.glb',

    /*
     * Campo de soya de Blender: terreno, plantas y la textura de la hoja
     * estresada (`tools/blender/`). Solo se usan si existen los tres archivos;
     * si no, la escena dibuja el campo procedimental.
     */
    'modelo_campo' => [
        'terreno' => 'modelos/terreno.glb',
        'soya' => 'modelos/soya.glb',
        'soya_estres' => 'modelos/soya_hoja_estres.webp',
    ],

];
