<?php

namespace App\Dominios\Notificaciones\Infraestructura;

use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\Notificacion;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use Illuminate\Http\Request;

/**
 * A dónde lleva el click de un aviso, según quién lo abre (ADR 0025 punto 6).
 * Al aviso solo se le guarda el recurso; la URL se resuelve acá, al abrir,
 * contra el ROL ACTIVO de la sesión (invariante 10): si ese rol puede ver el
 * recurso, va a él; si no, cae en la primera pantalla que sí puede ver
 * (`primerDestinoVisible`), nunca en un 403. Un rol sin permiso
 * sobre el recurso aterriza en su primera pantalla visible.
 *
 * Es el único lugar que conoce las rutas y los permisos de los recursos de los
 * demás módulos; el aviso mismo no sabe nada de ellos. El click nunca concede
 * acceso: el permiso lo sigue evaluando la propia pantalla de destino.
 */
final class DestinoDeNotificacion
{
    public function __construct(private readonly AutorizacionPanelWeb $autorizacion) {}

    public function url(Request $request, Notificacion $notificacion): string
    {
        [$ruta, $permiso, $conId] = match ($notificacion->recurso_tipo) {
            // El trabajo ya no tiene pantalla en el panel: el aviso cae en la primera pantalla visible.
            RecursoNotificable::Trabajo => [null, null, false],
            RecursoNotificable::Proveedor => ['panel.cuentas.proveedores.show', 'proveedores.proveedor.ver', true],
            RecursoNotificable::Operador => ['panel.cuentas.operadores.show', 'proveedores.operador.ver', true],
            RecursoNotificable::Dron => ['panel.cuentas.drones.show', 'flota.dron.ver', true],
            // La cola de documentos no tiene ficha por documento: lleva a la cola.
            RecursoNotificable::Documento => ['panel.verificacion.documentos.index', 'verificacion.documento.ver', false],
            RecursoNotificable::Solicitud => ['panel.solicitudes.show', 'solicitudes.solicitud.ver', true],
            RecursoNotificable::Reclamo => ['panel.reclamos.show', 'reclamos.reclamo.ver', true],
            RecursoNotificable::Cliente => ['panel.cuentas.clientes.show', 'solicitudes.cliente.ver', true],
            RecursoNotificable::Ticket => ['panel.soporte.show', 'soporte.ticket.ver', true],
            RecursoNotificable::SolicitudCambioDatos => ['panel.verificacion.cambios-de-datos.show', 'seguridad.solicitud_datos.ver', true],
        };

        if ($ruta !== null && $this->autorizacion->tienePermiso($request, $permiso)) {
            return $conId ? route($ruta, $notificacion->recurso_id) : route($ruta);
        }

        return $this->autorizacion->primerDestinoVisible($request);
    }
}
