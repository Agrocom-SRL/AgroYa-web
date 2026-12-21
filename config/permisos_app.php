<?php

/*
|--------------------------------------------------------------------------
| Permisos de las cuentas de app (ADR 0046, punto 18)
|--------------------------------------------------------------------------
|
| Lo que cada tipo de cuenta de app puede hacer desde su app. No son permisos
| del panel: viven acá (no en la matriz de `sec_roles`), no se editan desde el
| panel y `sec_permisos.ambito` los marca como `app` para que la pantalla de
| roles no los ofrezca. El alcance (qué es «lo suyo») lo hacen los casos de uso.
|
| TRANSITORIO hasta la fase A5 (contrato del token): el token de dispositivo
| sigue resolviendo permisos por los roles `cliente`, `proveedor` y `operador`
| de `sec_roles` (ámbito `app`), que `SeguridadSeeder` siembra desde esta lista.
| La clave `operador` desaparece cuando el operador con cuenta propia de un tercero
| sea una cuenta `proveedor` (A5); `IdentidadOperarioTokenSanctum` pasará a
| leer esta lista por tipo y estado de la cuenta.
*/

return [
    'cliente' => [
        'solicitudes.cliente.gestionar',
        'solicitudes.terreno.gestionar',
        'solicitudes.solicitud.gestionar',
        'negociacion.oferta.cliente',
        'negociacion.mensaje.usar',
        'negociacion.preferencias.gestionar',
        'calificaciones.calificacion.calificar_proveedor',
        'reclamos.reclamo.gestionar_cliente',
        'soporte.ticket.gestionar',
        // `GET /api/verificacion`, `POST /api/verificacion/documentos` y `DELETE /api/verificacion/documentos/{id}`
        // (ADR 0100, F-C): la fachada única los exige por igual a las tres cuentas de app.
        'proveedores.documento.cargar',
    ],

    'proveedor' => [
        'proveedores.cuenta.gestionar',
        'proveedores.disponibilidad.gestionar',
        'proveedores.documento.cargar',
        'negociacion.mercado.ver',
        'negociacion.oferta.proveedor',
        'negociacion.mensaje.usar',
        'negociacion.preferencias.gestionar',
        'calificaciones.calificacion.calificar_cliente',
        'calificaciones.calificacion.ver_recibidas',
        'calificaciones.calificacion.reportar',
        'reclamos.reclamo.gestionar_proveedor',
        'soporte.ticket.gestionar',
    ],

    // Operador con cuenta propia de un tercero: lo que hace desde `agroya`.
    'operador' => [
        'proveedores.cuenta.ver',
        'proveedores.disponibilidad.gestionar',
        'proveedores.documento.cargar',
        'negociacion.mercado.ver',
        'negociacion.oferta.proveedor',
        'negociacion.mensaje.usar',
        'negociacion.preferencias.gestionar',
        'calificaciones.calificacion.calificar_cliente',
        'calificaciones.calificacion.ver_recibidas',
        'calificaciones.calificacion.reportar',
        'reclamos.reclamo.gestionar_proveedor',
        'soporte.ticket.gestionar',
    ],
];
