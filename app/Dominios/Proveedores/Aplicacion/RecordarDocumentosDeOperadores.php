<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Aplicacion\RecordatorioDeDocumentos;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Proveedores\Dominio\TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Recuerda subir sus documentos al operador que la oficina aprobó sin ellos (ADR 0066, que sigue al 0062). Un aviso al aprobarlo
 * ({@see self::alAprobar()}) y luego uno cada pocos días, con tope; se detiene solo cuando ya no le queda nada por subir. Idempotente.
 */
final class RecordarDocumentosDeOperadores
{
    public function __construct(private readonly RecordatorioDeDocumentos $recordatorio, private readonly EstadoDocumentalDeSujeto $documentos) {}

    /** El primer aviso, en el momento de aprobar. Dentro de la transacción de la aprobación, con la ficha ya marcada por la oficina. */
    public function alAprobar(Operador $operador): void
    {
        $sinSubir = $this->documentos->sinSubir(TipoSujeto::Operador->value, $operador->id);

        if ($operador->verificada_por_oficina_en !== null && $sinSubir !== []) {
            $this->recordatorio->enviar($operador, TipoSujeto::Operador->value, $operador->usuario_id, $sinSubir, Carbon::now());
        }
    }

    /** @return int cuántos avisos salieron */
    public function ejecutar(?CarbonInterface $ahora = null): int
    {
        $ahora ??= Carbon::now();
        $enviados = 0;

        $ids = Operador::query()
            ->where('estado', EstadoAprobacion::Aprobado->value)
            ->whereNotNull('verificada_por_oficina_en')
            ->where('recordatorios_documentos', '<', max(0, (int) config('cuentas.recordatorio_documentos.maximo', 5)))
            ->pluck('id');

        foreach ($ids as $id) {
            $enviados += DB::transaction(function () use ($id, $ahora): int {
                $operador = Operador::query()->lockForUpdate()->find($id);

                if ($operador === null || ! $this->recordatorio->haySiguiente($operador, $ahora)) {
                    return 0;
                }

                $sinSubir = $this->documentos->sinSubir(TipoSujeto::Operador->value, $operador->id);

                if ($sinSubir === []) {
                    return 0;
                }

                $this->recordatorio->enviar($operador, TipoSujeto::Operador->value, $operador->usuario_id, $sinSubir, $ahora);

                return 1;
            });
        }

        return $enviados;
    }
}
