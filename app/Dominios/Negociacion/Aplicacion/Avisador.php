<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Negociacion\Contratos\Eventos\EstadoDeSolicitudCambio;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use Illuminate\Support\Carbon;

/**
 * Emite un {@see AvisoDeNegociacion} a las cuentas que lo quieren: filtra por la
 * categoría que cada una dejó activa en sus preferencias. Una categoría `null` es
 * obligatoria (adjudicación, cierre) y llega siempre.
 */
final class Avisador
{
    public function __construct(private readonly PreferenciasDeAviso $preferencias, private readonly LecturaContextoSolicitudes $contexto) {}

    /**
     * @param  array<string, string|int>  $parametros
     * @param  list<int>  $usuarios  Quienes reciben el aviso (según sus preferencias).
     * @param  list<int>  $sincronizarTambien  Cuentas que solo sincronizan pantalla (p. ej. quien hizo la acción, sus otros dispositivos).
     */
    public function avisar(string $tipo, string $claveEvento, array $parametros, int $solicitudId, array $usuarios, ?string $categoria = null, array $sincronizarTambien = []): void
    {
        $destinatarios = array_values(array_filter(
            array_unique($usuarios),
            fn (int $usuarioId): bool => $categoria === null || $this->preferencias->permite($usuarioId, $categoria),
        ));

        // Primero el aviso de la bandeja (y su push), después el evento en vivo: cuando el socket avisa, la API ya responde completo.
        if ($destinatarios !== []) {
            event(new AvisoDeNegociacion($tipo, $claveEvento, $parametros, $solicitudId, $destinatarios));
        }

        $this->sincronizar($tipo, $solicitudId, array_values(array_unique([...$usuarios, ...$sincronizarTambien])));
    }

    /**
     * Estado de pantalla para el tiempo real: sale antes del filtro de preferencias y aunque nadie reciba el aviso.
     *
     * @param  list<int>  $usuarios
     */
    public function sincronizar(string $tipo, int $solicitudId, array $usuarios): void
    {
        $solicitud = $this->contexto->porIds([$solicitudId])[$solicitudId] ?? null;

        if ($solicitud === null) {
            return;
        }

        event(new EstadoDeSolicitudCambio($solicitudId, $tipo, $solicitud->estado, $solicitud->rescindida, $usuarios, Carbon::now('UTC')->toIso8601String()));
    }
}
