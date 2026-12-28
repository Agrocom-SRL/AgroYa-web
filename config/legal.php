<?php

/*
 * Documentos legales públicos: términos y condiciones, y política de
 * privacidad (`docs/politicas/legal.md`).
 *
 * Desde ADR 0099 punto 7, la versión, la vigencia y el texto de cada
 * documento (términos, privacidad, eliminación de cuenta, preguntas
 * frecuentes y soporte) viven versionados en `leg_documentos`/`leg_versiones`
 * (módulo `Legal`), con editor en Panel › Organización › Legal — ya no en
 * este archivo. El contacto único también se editó desde acá y ahora sale de
 * Panel › Organización (`sec_datos_empresa`, `DatosPublicosDeLaEmpresa`).
 *
 * `documentos` abajo queda solo como respaldo transitorio para una base que
 * todavía no corrió `LegalDocumentosSeeder` (sin ninguna versión publicada):
 * `AceptacionesLegalesEloquent` cae a este valor fijo en ese caso.
 *
 * Los datos de identidad y de la empresa sí entran por entorno: todavía no
 * están definidos y las vistas omiten, sin marcas visibles, lo que sea nulo.
 */

return [

    /* Respaldo transitorio: ver nota de arriba. */
    'documentos' => [
        'terminos' => [
            'version' => '2026-15',
            'vigente_desde' => '2026-12-28',
        ],
        'privacidad' => [
            'version' => '2026-14',
            'vigente_desde' => '2026-12-28',
        ],
    ],

    /*
     * Dirección pública (https) de cada página, la que las apps abren y enlazan
     * (`GET /api/legal/vigentes`). Sin valor, se usa la ruta `legal.terminos` o
     * `legal.privacidad` de este servidor.
     */
    'urls' => [
        'terminos' => env('LEGAL_TERMINOS_URL'),
        'privacidad' => env('LEGAL_PRIVACIDAD_URL'),
    ],

    /* Edad mínima para usar las apps: el registro pide declararla («Soy mayor de 18 años»). */
    'edad_minima' => 18,

    /*
     * Meses que se conservan la selfie y el documento de verificación cuando
     * hubo antecedentes o una baja administrativa; luego se eliminan. Lo usa el
     * texto de la política de privacidad (marcador `:meses`).
     */
    'conservacion_verificacion_meses' => 12,

    /*
     * Días que se conservan la selfie y el documento de quien eliminó su cuenta
     * sin antecedentes (marcador `:dias_verificacion`). Es el mismo valor que
     * `verificacion.retencion_eliminacion_dias` de la eliminación de cuenta.
     */
    'conservacion_verificacion_dias_sin_antecedentes' => 90,

    /* Días de arrepentimiento al pedir la eliminación (`config/eliminacion.php`). */
    'eliminacion_gracia_dias' => (int) env('ELIMINACION_GRACIA_DIAS', 7),

    /* Plazo máximo para completar la eliminación (`config/eliminacion.php`). */
    'eliminacion_plazo_dias' => (int) env('ELIMINACION_PLAZO_DIAS', 30),

    /* Días que rotan los respaldos (`respaldos.retencion_dias`). */
    'respaldos_dias' => 30,

    /* Meses que se conservan los mensajes, las fotos del chat y las del avance de un trabajo tras cerrar los plazos de reclamo y calificación. */
    'conservacion_servicio_meses' => 12,

    /* Días que se conserva la ubicación de una emergencia tras cerrar la incidencia. */
    'conservacion_emergencia_dias' => 90,

    /*
     * Producto y titular. `producto` es el nombre visible; `titular` es quien
     * responde por los datos y presta la plataforma; `sitio` y `sitio_empresa`
     * son los dominios públicos.
     */
    'producto' => env('LEGAL_PRODUCTO', 'AgroYa'),
    'titular' => env('LEGAL_TITULAR', 'Agrocom'),
    'sitio' => env('LEGAL_SITIO', 'https://app.agroya.com.bo'),
    'sitio_empresa' => env('LEGAL_SITIO_EMPRESA', 'https://agrocom.com.bo'),

    /* Domicilio del titular. */
    'direccion' => env(
        'LEGAL_DIRECCION',
        'Ciudad Comercio, pasillo J, oficina 229, Santa Cruz de la Sierra, Bolivia (código plus 6VP9+48 Santa Cruz de la Sierra)'
    ),

    /*
     * Datos de la empresa que todavía no están definidos. Nulos: la vista los
     * omite. `jurisdiccion` es la ciudad cuyos tribunales resuelven.
     */
    'empresa' => [
        'razon_social' => env('LEGAL_RAZON_SOCIAL'),
        'nit' => env('LEGAL_NIT'),
        'representante' => env('LEGAL_REPRESENTANTE'),
        'jurisdiccion' => env('LEGAL_JURISDICCION'),
    ],

    /*
     * Redes sociales oficiales donde se avisan los cambios de los documentos:
     * `red => nombre de la cuenta` (por ejemplo `facebook`, `instagram`,
     * `tiktok`). Nulos: la vista los omite.
     */
    'redes' => [
        'facebook' => env('LEGAL_RED_FACEBOOK'),
        'instagram' => env('LEGAL_RED_INSTAGRAM'),
        'tiktok' => env('LEGAL_RED_TIKTOK'),
        'youtube' => env('LEGAL_RED_YOUTUBE'),
    ],

];
