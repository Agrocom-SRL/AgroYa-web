<?php

use App\Dominios\Verificacion\Dominio\RequisitosDocumentales;

/*
|--------------------------------------------------------------------------
| Proveedores del marketplace (ADR 0032 y 0036)
|--------------------------------------------------------------------------
|
| Parámetros de la verificación de proveedores, operadores y drones.
| «El catálogo de documentos se ajusta por parámetro» (política de verificación):
| la normativa local de una región puede pedir, por ejemplo, el certificado de
| aplicador de agroquímicos al operador. Los valores de aquí son el piso; no hay
| secretos.
|
*/

return [
    /*
     * Disco privado de los documentos. Nunca `public`: solo administradores y
     * soporte los ven (política de verificación, «Privacidad»), y se sirven por
     * un controlador con permiso, no por URL.
     */
    'disco_documentos' => env('PROVEEDORES_DISCO_DOCUMENTOS', 'local'),

    /*
     * Tamaño máximo de UN archivo (una petición lleva un solo archivo), en kilobytes: 50 MB por defecto
     * (ADR 0070), para no cortar a los teléfonos de gama alta ni a un PDF escaneado. Tiene que caber en
     * `upload_max_filesize` y `post_max_size` de `docker/uploads.ini` y en `client_max_body_size` de nginx.
     */
    'documento_max_kb' => (int) env('PROVEEDORES_DOCUMENTO_MAX_KB', 51200),

    /* Formatos de imagen aceptados (también la selfie, que es solo imagen). Se valida el contenido real, no solo la extensión. */
    'imagen_extensiones' => ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'avif', 'gif'],

    /* Extensiones aceptadas para un documento: las imágenes y el PDF (ADR 0070, que sustituye al 0053 en esto). */
    'documento_extensiones' => ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'avif', 'gif', 'pdf'],

    /* Vida de las URL firmadas de vista previa de un documento que recibe la app (minutos). */
    'vista_previa_url_minutos' => (int) env('PROVEEDORES_VISTA_PREVIA_MINUTOS', 15),

    /*
     * Páginas que admite cada requisito documental (ADR 0073). Hoy anverso y reverso de la cédula son dos tipos de una
     * página; un requisito de varias páginas se declara aquí. Lo obligatorio se cumple con la página 1 aprobada.
     */
    'paginas_por_requisito' => [
        'selfie' => 1,
        'cedula_anverso' => 1,
        'cedula_reverso' => 1,
        'documento_identidad' => 1,
    ],

    /*
     * Documentos obligatorios por sujeto. Solo se aprueba a un sujeto que
     * tiene cada uno de estos documentos aprobado y vigente.
     */
    'documentos_requeridos' => [
        'proveedor' => array_values(array_filter(explode(',', (string) env('PROVEEDORES_DOCS_PROVEEDOR', implode(',', RequisitosDocumentales::POR_DEFECTO['proveedor']))))),
        'operador' => array_values(array_filter(explode(',', (string) env('PROVEEDORES_DOCS_OPERADOR', implode(',', RequisitosDocumentales::POR_DEFECTO['operador']))))),
        'cliente' => array_values(array_filter(explode(',', (string) env('PROVEEDORES_DOCS_CLIENTE', implode(',', RequisitosDocumentales::POR_DEFECTO['cliente']))))),
    ],

    /*
     * Separación de funciones: nadie aprueba su propia cuenta de proveedor u
     * operador, y quien registra a mano un dron en el panel no lo aprueba él
     * mismo. `false` lo permite (decisión del dueño).
     */
    'separar_funciones' => (bool) env('PROVEEDORES_SEPARAR_FUNCIONES', true),
];
