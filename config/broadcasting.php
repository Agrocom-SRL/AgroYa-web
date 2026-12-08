<?php

return [

    /*
    | Conexión de difusión. El socket solo avisa («algo cambió»); la API decide
    | y es la fuente de verdad. Sin BROADCAST_CONNECTION no se difunde nada.
    */
    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [

        // Host, puerto y esquema con los que PHP PUBLICA en Reverb (no los del cliente).
        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => env('REVERB_HOST'),
                'port' => env('REVERB_PORT', 443),
                'scheme' => env('REVERB_SCHEME', 'https'),
                'useTLS' => env('REVERB_SCHEME', 'https') === 'https',
            ],
            'client_options' => [],
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
