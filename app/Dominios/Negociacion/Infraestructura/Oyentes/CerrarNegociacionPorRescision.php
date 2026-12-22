<?php

namespace App\Dominios\Negociacion\Infraestructura\Oyentes;

use App\Dominios\Negociacion\Aplicacion\Avisador;
use App\Dominios\Negociacion\Aplicacion\MaquinaEstados\MaquinaEstadosOferta;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\Eventos\SolicitudRescindida;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use Illuminate\Support\Facades\DB;

/**
 * Al rescindirse un servicio (ADR 0052) cierra la oferta adjudicada y las vigentes y avisa a la
 * contraparte de quien rescindió. La penalización de quien rescinde ya quedó registrada en la misma transacción que la rescisión.
 * Si la rescisión ya dejó la solicitud republicada (baja de la cuenta del proveedor, ADR 0047/0099 §D: {@see
 * \App\Dominios\Solicitudes\Aplicacion\DarDeBajaTodosMisTrabajos}), el cliente recibe un aviso propio y
 * distinguible (`solicitud_republicada`) con el id de la copia en vez del genérico `solicitud_rescindida`.
 */
final class CerrarNegociacionPorRescision
{
    public function __construct(
        private readonly MaquinaEstadosOferta $estados,
        private readonly Avisador $avisos,
        private readonly LecturaProveedores $proveedores,
        private readonly LecturaContextoSolicitudes $contexto,
    ) {}

    public function handle(SolicitudRescindida $evento): void
    {
        DB::transaction(function () use ($evento): void {
            Oferta::query()
                ->where('solicitud_id', $evento->solicitudId)
                ->whereIn('estado', [EstadoOferta::Aceptada->value, EstadoOferta::Vigente->value])
                ->lockForUpdate()
                ->get()
                ->each(fn (Oferta $oferta) => $this->estados->transicionar($oferta, EstadoOferta::Cerrada));
        });

        $partes = [$evento->clienteUsuarioId, ...($evento->proveedorId === null ? [] : $this->proveedores->usuariosDeAviso($evento->proveedorId))];

        // El mutuo acuerdo (ADR 0058) ya avisó a quien lo propuso; aquí se cierra la negociación y se sincroniza la pantalla de las dos partes.
        if ($evento->rescindidaPor === 'mutuo') {
            $this->avisos->sincronizar('solicitud_rescindida', $evento->solicitudId, array_values(array_unique($partes)));

            return;
        }

        $contraparte = $evento->rescindidaPor === 'cliente'
            ? ($evento->proveedorId === null ? [] : $this->proveedores->usuariosDeAviso($evento->proveedorId))
            : [$evento->clienteUsuarioId];

        // La republicación de `DarDeBajaTodosMisTrabajos` ya corrió, en la misma transacción, antes de este aviso
        // (el evento se despacha después del commit): si dejó una copia, el cliente ve el aviso dedicado.
        $contexto = $this->contexto->porIds([$evento->solicitudId])[$evento->solicitudId] ?? null;
        $republicadaEnId = $contexto?->republicadaEnId;

        // La contraparte no ve el motivo de la rescisión (decisión del 21/12/2026): solo quien rescindió lo conoce, y el panel.
        if ($republicadaEnId !== null) {
            // `dato_solicitud_republicada_en` estructura el id de la copia para la app (ver `TextoDeAviso::datos()` y
            // `ArmarPush`): el texto ya lo nombra, pero la app necesita el id suelto para poder abrir esa solicitud.
            $parametros = ['solicitud' => $republicadaEnId, 'dato_solicitud_republicada_en' => $republicadaEnId];
            $this->avisos->avisar('solicitud_republicada', "solicitud_republicada:{$evento->solicitudId}", $parametros, $evento->solicitudId, $contraparte, $partes);

            return;
        }

        $this->avisos->avisar('solicitud_rescindida', "solicitud_rescindida:{$evento->solicitudId}", ['solicitud' => $evento->solicitudId], $evento->solicitudId, $contraparte, $partes);
    }
}
