<?php

/*
 * Sistema › Datos de la empresa (`/panel/datos-empresa`): los datos públicos
 * que muestran el sitio web, el pie, las páginas legales, soporte y
 * eliminación de cuenta.
 */

return [
    'titulo' => 'Datos de la empresa',
    'subtitulo' => 'Lo que se publica en el sitio web, el pie, las páginas legales, soporte y eliminación de cuenta. Un campo vacío no se muestra.',
    'guardado' => 'Datos de la empresa guardados. El sitio ya muestra los cambios.',
    'error_correo' => 'Escribe un correo válido, por ejemplo soporte@empresa.bo.',
    'error_url' => 'Escribe una dirección completa que empiece con https://.',
    'error_largo' => 'El texto es demasiado largo.',
    'aside_titulo' => 'Dónde se publica',
    'aside_sitio' => 'Sitio público',
    'aside_actualizado' => 'Última actualización',
    'aside_nunca' => 'Todavía sin datos',

    'secciones' => [
        'empresa' => 'Empresa',
        'soporte' => 'Soporte',
        'tiendas' => 'Apps en las tiendas',
    ],

    'campos' => [
        'razon_social' => 'Razón social',
        'nit' => 'NIT',
        'correo_soporte' => 'Correo de soporte',
        'telefono_soporte' => 'Teléfono de soporte',
        'whatsapp_soporte' => 'WhatsApp de soporte',
        'direccion' => 'Dirección',
        'ciudad' => 'Ciudad',
        'url_publica' => 'Dirección web pública',
        'play_cliente_url' => 'Google Play · AgroYa',
        'appstore_cliente_url' => 'App Store · AgroYa',
        'play_operador_url' => 'Google Play · AgroYa Operador',
        'appstore_operador_url' => 'App Store · AgroYa Operador',
    ],

    'ayudas' => [
        'razon_social' => 'Se muestra en el pie y en las páginas legales.',
        'nit' => 'Opcional.',
        'correo_soporte' => 'El correo que aparece en Soporte y en Eliminar tu cuenta.',
        'telefono_soporte' => 'Opcional. Con código de país, por ejemplo +591 7…',
        'whatsapp_soporte' => 'Opcional. Con código de país.',
        'direccion' => 'La oficina donde se atiende en persona.',
        'ciudad' => 'Por ejemplo, Santa Cruz de la Sierra.',
        'url_publica' => 'El dominio del sitio, con https://.',
        'play_cliente_url' => 'Ficha de la app del cliente. Vacío: «Muy pronto».',
        'appstore_cliente_url' => 'Ficha de la app del cliente. Vacío: «Muy pronto».',
        'play_operador_url' => 'Ficha de la app del operador. Vacío: «Muy pronto».',
        'appstore_operador_url' => 'Ficha de la app del operador. Vacío: «Muy pronto».',
    ],
];
