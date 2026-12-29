<?php

/*
 * Clave de las huellas de las cuentas vetadas (ADR 0116). La clave real se deriva de ella con la versión, así no sirve para
 * nada más. Sin `VETOS_CLAVE` se deriva de `APP_KEY`; las claves anteriores (`APP_PREVIOUS_KEYS`) siguen reconociéndose.
 */
return [
    'clave' => env('VETOS_CLAVE'),
    'version' => 'v1',
];
