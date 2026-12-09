<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Compartido\Dominio\FormatoDeCifras;
use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Negociacion\Contratos\Eventos\EstadoDeSolicitudCambio;
use App\Dominios\Solicitudes\Contratos\DatosContextoSolicitud;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use App\Dominios\Solicitudes\Contratos\LecturaUbicaciones;
use Illuminate\Support\Carbon;

/**
 * Emite un {@see AvisoDeNegociacion} a las cuentas que lo quieren: filtra por la
 * categoría que cada una dejó activa en sus preferencias. Una categoría `null` es
 * obligatoria (adjudicación, cierre) y llega siempre.
 *
 * También deja listo lo que el texto muestra: las cifras con formato («Bs 117», «100 ha») y la
 * referencia a la solicitud, distinta para cada cuenta: el cliente lee su cultivo y su propiedad;
 * el proveedor, el cultivo y el departamento (la propiedad solo cuando el trabajo ya es suyo).
 */
final class Avisador
{
    /** Avisos en que el proveedor ya tiene el trabajo y puede leer el nombre de la propiedad. */
    private const CON_PROPIEDAD_PARA_PROVEEDOR = ['solicitud_adjudicada', 'solicitud_finalizada', 'solicitud_rescindida'];

    public function __construct(
        private readonly PreferenciasDeAviso $preferencias,
        private readonly LecturaContextoSolicitudes $contexto,
        private readonly LecturaUbicaciones $ubicaciones,
    ) {}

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
            event(new AvisoDeNegociacion($tipo, $claveEvento, $parametros, $solicitudId, $destinatarios, $this->parametrosDeTexto($tipo, $parametros, $solicitudId, $destinatarios)));
        }

        $this->sincronizar($tipo, $solicitudId, array_values(array_unique([...$usuarios, ...$sincronizarTambien])));
    }

    /**
     * @param  array<string, string|int>  $parametros
     * @param  list<int>  $destinatarios
     * @return array<int, array<string, string|int>>
     */
    private function parametrosDeTexto(string $tipo, array $parametros, int $solicitudId, array $destinatarios): array
    {
        $solicitud = $this->contexto->porIds([$solicitudId])[$solicitudId] ?? null;
        $comunes = $this->cifras($parametros, $solicitud);
        $porUsuario = [];

        foreach ($destinatarios as $usuarioId) {
            $esCliente = $solicitud !== null && $solicitud->clienteUsuarioId === $usuarioId;
            $porUsuario[$usuarioId] = [...$comunes, ...$this->referencia($tipo, $solicitud, $esCliente)];
        }

        return $porUsuario;
    }

    /**
     * Las cifras del texto con formato y, aparte, los datos exactos que la bandeja entrega a las apps (`dato_*`).
     *
     * @param  array<string, string|int>  $parametros
     * @return array<string, string|int>
     */
    private function cifras(array $parametros, ?DatosContextoSolicitud $solicitud): array
    {
        $salida = [];

        if (isset($parametros['precio'])) {
            $salida['precio'] = FormatoDeCifras::precio((string) $parametros['precio']);
            $salida['dato_precio_por_hectarea'] = (string) $parametros['precio'];
        }

        if (isset($parametros['monto'])) {
            $salida['monto'] = FormatoDeCifras::monto((string) $parametros['monto']);
        }

        $hectareas = isset($parametros['hectareas']) ? (string) $parametros['hectareas'] : $solicitud?->hectareasSolicitadas;

        if ($hectareas !== null) {
            $salida['hectareas'] = FormatoDeCifras::hectareasCortas($hectareas);
            $salida['dato_hectareas'] = $hectareas;
        }

        if (isset($parametros['proveedor'])) {
            $salida['dato_proveedor'] = (string) $parametros['proveedor'];
        }

        if ($solicitud?->cultivo !== null && $solicitud->cultivo !== '') {
            $salida['dato_cultivo'] = $solicitud->cultivo;
        }

        return $salida;
    }

    /**
     * @return array<string, string>
     */
    private function referencia(string $tipo, ?DatosContextoSolicitud $solicitud, bool $esCliente): array
    {
        $cultivo = $solicitud?->cultivo !== null && $solicitud->cultivo !== '' ? $solicitud->cultivo : null;
        $departamento = $solicitud?->departamentoCodigo !== null ? $this->ubicaciones->nombreDeDepartamento($solicitud->departamentoCodigo) : null;
        $provincia = $solicitud?->provinciaCodigo !== null ? $this->ubicaciones->nombreDeProvincia($solicitud->provinciaCodigo) : null;
        $lugar = $departamento === null ? null : $departamento.($provincia === null ? '' : " ({$provincia})");

        if ($esCliente) {
            $donde = $solicitud?->terrenoNombre;
            $articulo = 'tu solicitud';
        } else {
            $donde = in_array($tipo, self::CON_PROPIEDAD_PARA_PROVEEDOR, true) && $solicitud?->terrenoNombre !== null ? $solicitud->terrenoNombre : $lugar;
            $articulo = 'la solicitud';
        }

        $frase = $articulo.($cultivo === null ? '' : " de {$cultivo}").($donde === null ? '' : " en {$donde}");

        return [
            'referencia' => $frase,
            'cultivo' => $cultivo ?? 'fumigación',
            'ubicacion' => $lugar ?? 'tu zona de trabajo',
        ];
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
