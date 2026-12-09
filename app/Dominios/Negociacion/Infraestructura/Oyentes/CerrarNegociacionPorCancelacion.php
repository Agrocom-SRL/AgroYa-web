<?php

namespace App\Dominios\Negociacion\Infraestructura\Oyentes;

use App\Dominios\Negociacion\Aplicacion\Avisador;
use App\Dominios\Negociacion\Aplicacion\MaquinaEstados\MaquinaEstadosOferta;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Cancelacion;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudCancelada;
use App\Dominios\Solicitudes\Contratos\PasosDeSolicitud;
use Illuminate\Support\Facades\DB;

/**
 * Al cancelarse una solicitud cierra sus ofertas vigentes y, si ya estaba adjudicada y la canceló
 * el cliente, la registra en `neg_cancelaciones` (§3.5).
 */
final class CerrarNegociacionPorCancelacion
{
    public function __construct(
        private readonly MaquinaEstadosOferta $estados,
        private readonly Avisador $avisos,
        private readonly PasosDeSolicitud $solicitudes,
        private readonly LecturaProveedores $proveedores,
    ) {}

    public function handle(SolicitudCancelada $evento): void
    {
        DB::transaction(function () use ($evento): void {
            $vigentes = Oferta::query()
                ->where('solicitud_id', $evento->solicitudId)
                ->where('estado', EstadoOferta::Vigente->value)
                ->lockForUpdate()
                ->get();

            // Los proveedores a avisar se recogen antes de cerrar: con oferta vigente o la adjudicada.
            $proveedores = $vigentes->pluck('proveedor_id')->all();
            if ($evento->proveedorId !== null) {
                $proveedores[] = $evento->proveedorId;
            }

            $vigentes->each(fn (Oferta $oferta) => $this->estados->transicionar($oferta, EstadoOferta::Cerrada));

            $this->avisar($evento, array_values(array_unique($proveedores)));

            if ($evento->estadoPrevio === 'adjudicada' && $evento->canceladaPor === 'cliente') {
                Cancelacion::query()->create([
                    'solicitud_id' => $evento->solicitudId,
                    'proveedor_id' => $evento->proveedorId,
                    'parte' => 'cliente',
                    'motivo' => $evento->motivo,
                ]);
            }
        });
    }

    /** @param  list<int>  $proveedores */
    private function avisar(SolicitudCancelada $evento, array $proveedores): void
    {
        $usuarios = [];
        foreach ($proveedores as $proveedorId) {
            array_push($usuarios, ...$this->proveedores->usuariosDeAviso($proveedorId));
        }

        // Al cliente solo se le avisa si no canceló él (administrador o reclamo); su pantalla se sincroniza siempre
        // (sus otros dispositivos), también cuando no había ningún proveedor con oferta.
        $sincronizar = [];
        $cliente = $this->solicitudes->datos($evento->solicitudId);
        if ($cliente !== null) {
            if ($evento->canceladaPor !== 'cliente') {
                $usuarios[] = $cliente->clienteUsuarioId;
            }
            $sincronizar[] = $cliente->clienteUsuarioId;
        }

        $this->avisos->avisar('solicitud_cancelada', "solicitud_cancelada:{$evento->solicitudId}", ['solicitud' => $evento->solicitudId], $evento->solicitudId, $usuarios, null, $sincronizar);
    }
}
