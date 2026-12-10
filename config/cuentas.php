<?php

/*
 * Cuentas de app (ADR 0066).
 *
 * Una cuenta que la oficina aprobó sin todos sus documentos entra a la app igual, pero el sistema le recuerda que los suba: un aviso al
 * aprobarla y luego uno cada `cada_dias` días, hasta `maximo` avisos en total. El recordatorio se detiene solo cuando ya subió todo lo que
 * le faltaba (lo que queda en revisión es de quien revisa).
 */
return [
    'recordatorio_documentos' => [
        'cada_dias' => (int) env('RECORDATORIO_DOCUMENTOS_CADA_DIAS', 3),
        'maximo' => (int) env('RECORDATORIO_DOCUMENTOS_MAXIMO', 5),
    ],
];
