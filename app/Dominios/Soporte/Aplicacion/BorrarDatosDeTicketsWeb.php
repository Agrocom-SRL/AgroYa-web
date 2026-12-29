<?php

namespace App\Dominios\Soporte\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use App\Dominios\Compartido\Aplicacion\Bitacora\RegistrarEventoDeBitacora;
use App\Dominios\Compartido\Dominio\AccionBitacora;
use App\Dominios\Soporte\Dominio\EstadoTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\MensajeDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Retención del formulario público (ADR 0112): pasados `soporte.web_borrar_datos_meses` desde que se CERRÓ un ticket
 * web sin cuenta, se borran el nombre, el contacto y el texto (también en la bitácora). Quedan número, tipo, fechas y
 * estado. No toca tickets con cuenta ni sin cerrar; reabrir quita `cerrado_en` y el plazo vuelve a empezar. Idempotente.
 */
final class BorrarDatosDeTicketsWeb
{
    private const LOTE = 100;

    public function __construct(
        private readonly ParametrosDeSoporte $parametros,
        private readonly RedactarBitacora $redactar,
        private readonly RegistrarEventoDeBitacora $bitacora,
    ) {}

    /** @return int cuántos tickets se borraron. */
    public function ejecutar(?Carbon $ahora = null): int
    {
        $ahora ??= now();
        $limite = $ahora->copy()->subMonthsNoOverflow($this->parametros->webBorrarDatosMeses());
        $borrados = 0;

        $this->vencidos($limite)->select('id')->chunkById(self::LOTE, function ($lote) use ($limite, $ahora, &$borrados): void {
            DB::transaction(function () use ($lote, $limite, $ahora, &$borrados): void {
                // Se vuelve a filtrar con la fila bloqueada: la oficina pudo reabrirlo entre tanto.
                $ids = $this->vencidos($limite)->whereIn('id', $lote->pluck('id'))->lockForUpdate()->pluck('id')->map(fn ($id): int => (int) $id)->all();

                if ($ids === []) {
                    return;
                }

                $texto = __('soporte.web.datos_borrados', [], 'es');
                $mensajes = DB::table((new MensajeDeTicket)->getTable())->whereIn('ticket_id', $ids);
                $idsDeMensajes = (clone $mensajes)->pluck('id')->map(fn ($id): int => (int) $id)->all();

                $mensajes->update(['texto' => $texto]);
                DB::table((new Ticket)->getTable())->whereIn('id', $ids)->update([
                    'contacto_nombre' => null,
                    'contacto_correo' => null,
                    'contacto_celular' => null,
                    'detalle' => $texto,
                    'datos_borrados_en' => $ahora,
                ]);

                $this->redactar->registros((new Ticket)->getTable(), $ids, ['contacto_nombre', 'contacto_correo', 'contacto_celular', 'detalle']);
                $this->redactar->registros((new MensajeDeTicket)->getTable(), $idsDeMensajes, ['texto']);

                foreach ($ids as $id) {
                    $this->bitacora->ejecutar(null, (new Ticket)->getTable(), $id, AccionBitacora::Actualizado, ['datos_borrados' => 'sí']);
                }

                $borrados += count($ids);
            });
        });

        return $borrados;
    }

    /** @return Builder<Ticket> */
    private function vencidos(Carbon $limite): Builder
    {
        return Ticket::withTrashed()
            ->where('app', Ticket::APP_WEB)
            ->whereNull('usuario_id')
            ->whereNull('datos_borrados_en')
            ->where('estado', EstadoTicket::Cerrado->value)
            ->where('cerrado_en', '<=', $limite);
    }
}
