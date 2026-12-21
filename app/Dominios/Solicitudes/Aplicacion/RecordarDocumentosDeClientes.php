<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Aplicacion\RecordatorioDeDocumentos;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Recuerda subir sus documentos al cliente que la oficina aprobó sin ellos (ADR 0066, que sigue al 0046 punto 19). Un aviso al aprobarlo
 * ({@see self::alAprobar()}) y luego uno cada pocos días, con tope; se detiene solo cuando ya no le queda nada por subir. Idempotente.
 * Que el cliente esté en espera no lo frena: subir documentos es lo que se le pide.
 */
final class RecordarDocumentosDeClientes
{
    public function __construct(private readonly RecordatorioDeDocumentos $recordatorio, private readonly VerificacionDocumental $verificacion) {}

    /** El primer aviso, en el momento de aprobar. Dentro de la transacción de la aprobación, con la ficha ya marcada por la oficina. */
    public function alAprobar(Cliente $cliente): void
    {
        $sinSubir = $this->verificacion->sinSubir('cliente', $cliente->id);

        if ($cliente->verificada_por_oficina_en !== null && $sinSubir !== []) {
            $this->recordatorio->enviar($cliente, 'cliente', $cliente->usuario_id, $sinSubir, Carbon::now());
        }
    }

    /** @return int cuántos avisos salieron */
    public function ejecutar(?CarbonInterface $ahora = null): int
    {
        $ahora ??= Carbon::now();
        $enviados = 0;

        $ids = Cliente::query()
            ->where('estado', EstadoAprobacion::Aprobado->value)
            ->whereNotNull('verificada_por_oficina_en')
            ->where('recordatorios_documentos', '<', max(0, (int) config('cuentas.recordatorio_documentos.maximo', 5)))
            ->pluck('id');

        foreach ($ids as $id) {
            $enviados += DB::transaction(function () use ($id, $ahora): int {
                $cliente = Cliente::query()->lockForUpdate()->find($id);

                if ($cliente === null || ! $this->recordatorio->haySiguiente($cliente, $ahora)) {
                    return 0;
                }

                $sinSubir = $this->verificacion->sinSubir('cliente', $cliente->id);

                if ($sinSubir === []) {
                    return 0;
                }

                $this->recordatorio->enviar($cliente, 'cliente', $cliente->usuario_id, $sinSubir, $ahora);

                return 1;
            });
        }

        return $enviados;
    }
}
