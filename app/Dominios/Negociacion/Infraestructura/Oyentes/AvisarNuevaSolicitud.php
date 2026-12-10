<?php

namespace App\Dominios\Negociacion\Infraestructura\Oyentes;

use App\Dominios\Negociacion\Aplicacion\Avisador;
use App\Dominios\Negociacion\Aplicacion\DestinatariosDeNuevaSolicitud;
use App\Dominios\Negociacion\Aplicacion\FiltrosDeProveedor\SolicitudParaAviso;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudAbierta;

/**
 * Al abrirse una solicitud avisa a cada cuenta de proveedor aprobada y disponible cuyos filtros
 * la dejan pasar (`negociacion-contrato.md` §7; el departamento filtra desde que la solicitud lo trae). Una solicitud avisa
 * a una cuenta una sola vez: la clave del aviso es la solicitud, así que un nuevo aviso de la misma solicitud no repite.
 * Es el incentivo para que los operadores reciban ofertas de trabajo sin abrir la app.
 */
final class AvisarNuevaSolicitud
{
    public function __construct(
        private readonly DestinatariosDeNuevaSolicitud $destinatarios,
        private readonly Avisador $avisos,
    ) {}

    public function handle(SolicitudAbierta $evento): void
    {
        $usuarios = $this->destinatarios->de(
            new SolicitudParaAviso($evento->hectareas, $evento->departamentoCodigo, $evento->tipoAplicacion),
            $evento->clienteUsuarioId,
            $evento->proveedorExcluidoId,
        );

        $this->avisos->avisar('nueva_solicitud_abierta', "nueva_solicitud_abierta:{$evento->solicitudId}", [
            'solicitud' => $evento->solicitudId,
            'hectareas' => $evento->hectareas,
            'precio' => $evento->precioHa,
        ], $evento->solicitudId, $usuarios, null, [$evento->clienteUsuarioId]);
    }
}
