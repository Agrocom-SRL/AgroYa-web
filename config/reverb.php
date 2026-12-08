<?php

/*
| Laravel Reverb: un solo proceso, sin Redis, sin canales de presencia ni
| eventos de cliente. El socket solo avisa; la API decide. Sin TLS aquí: lo
| termina Nginx. Ningún secreto tiene valor por defecto.
*/
return [

    'default' => env('REVERB_SERVER', 'reverb'),

    'servers' => [

        'reverb' => [
            'host' => env('REVERB_SERVER_HOST', '0.0.0.0'),
            'port' => env('REVERB_SERVER_PORT', 8080),
            'path' => env('REVERB_SERVER_PATH', ''),
            'hostname' => env('REVERB_HOST'),
            'options' => [
                'tls' => [],
            ],
            'max_request_size' => env('REVERB_MAX_REQUEST_SIZE', 10_000),
            'scaling' => [
                'enabled' => false,
                'channel' => 'reverb',
                'server' => [],
            ],
            'pulse_ingest_interval' => 15,
            'telescope_ingest_interval' => 15,
        ],

    ],

    'apps' => [

        'provider' => 'config',

        'apps' => [
            [
                'key' => env('REVERB_APP_KEY'),
                'secret' => env('REVERB_APP_SECRET'),
                'app_id' => env('REVERB_APP_ID'),
                'options' => [
                    'host' => env('REVERB_HOST'),
                    'port' => env('REVERB_PORT', 443),
                    'scheme' => env('REVERB_SCHEME', 'https'),
                    'useTLS' => env('REVERB_SCHEME', 'https') === 'https',
                ],
                /*
                | Lista separada por comas en REVERB_ALLOWED_ORIGINS (hosts, sin
                | esquema; admite comodín `*.dominio`). Vacío = ninguno. Reverb
                | compara el host de la cabecera Origin: un cliente nativo SIN
                | Origin se rechaza (InvalidOrigin) cuando la lista no incluye
                | «*». Los clientes nativos deben enviar un Origin permitido.
                */
                'allowed_origins' => array_values(array_filter(array_map(
                    'trim',
                    explode(',', (string) env('REVERB_ALLOWED_ORIGINS', '')),
                ))),
                'ping_interval' => 60,
                'activity_timeout' => 30,
                'max_connections' => (int) env('REVERB_MAX_CONNECTIONS', 500),
                'max_message_size' => 10_000,
                'max_channels_per_connection' => 20,
                // Sin canales de presencia no hay «members»: no se aceptan eventos de cliente.
                'accept_client_events_from' => 'members',
                'rate_limiting' => [
                    'enabled' => false,
                    'max_attempts' => 60,
                    'decay_seconds' => 60,
                    'terminate_on_limit' => false,
                ],
            ],
        ],

    ],

];
