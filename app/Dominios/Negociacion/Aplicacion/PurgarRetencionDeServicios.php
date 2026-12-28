<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RegistrarEventoDeBitacora;
use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Dominio\AccionBitacora;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Mensaje;
use App\Dominios\Reclamos\Contratos\ReclamosDelServicio;
use App\Dominios\Solicitudes\Contratos\CierreDeServicios;
use App\Dominios\Solicitudes\Contratos\RetencionDeAvances;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * La tarea diaria de la retención del servicio (ADR 0047, punto 9, y enmienda del 2026-12-09): `retencion.servicio_meses`
 * (12) después del cierre de un servicio se borran los mensajes de su chat, las fotos del chat y del avance del trabajo (ADR 0104; el archivo del disco o de R2, con sus
 * derivados) y el texto de sus reclamos. Quedan el precio, las hectáreas, las calificaciones, los reclamos sin texto y los
 * avisos de sistema del chat («Servicio finalizado»), que no tienen datos personales.
 *
 * El plazo corre desde la última de estas fechas:
 * - el cierre del servicio (último cambio de estado a `finalizada`, `calificada` o `cancelada`, {@see CierreDeServicios})
 *   más el plazo para abrir un reclamo o calificar (lo mayor: hoy, los 30 días del proveedor);
 * - el fin del último reclamo cerrado (su última modificación o el fin del plazo de apelación).
 * Un servicio que no está cerrado (adjudicado, en ejecución, en reclamo) o con un reclamo abierto no se purga.
 *
 * Borrado físico por consulta directa (excepción del invariante 8, ADR 0047): el dato personal no se protege con un borrado
 * lógico. Deja un evento por servicio en la bitácora, solo con conteos. Idempotente: lo ya purgado no vuelve a aparecer.
 */
final class PurgarRetencionDeServicios
{
    private const int LOTE = 200;

    public function __construct(
        private readonly CierreDeServicios $cierres,
        private readonly RetencionDeAvances $avances,
        private readonly ReclamosDelServicio $reclamos,
        private readonly ParametrosDeNegociacion $parametros,
        private readonly AlmacenDeMedios $almacen,
        private readonly RegistrarEventoDeBitacora $bitacora,
    ) {}

    /** @return array{servicios: int, mensajes: int, fotos: int} */
    public function ejecutar(): array
    {
        $limite = CarbonImmutable::now()->subMonths(max(1, (int) config('retencion.servicio_meses', 12)));
        $plazo = max($this->reclamos->plazoDeAperturaDias(), $this->parametros->plazoCalificacionDias());
        $total = ['servicios' => 0, 'mensajes' => 0, 'fotos' => 0];

        $candidatas = collect(Mensaje::query()->whereIn('tipo', ['texto', 'foto'])->distinct()->pluck('solicitud_id')->all())
            ->merge($this->avances->solicitudesConAvances())
            ->merge($this->reclamos->conTextoSinPurgar())
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->sort()
            ->values();

        foreach ($candidatas->chunk(self::LOTE) as $lote) {
            $ids = $lote->values()->all();
            $cierres = $this->cierres->cerradosEn($ids);
            $abiertos = $this->reclamos->conReclamoAbierto($ids);
            $terminados = $this->reclamos->terminadosEn($ids);

            foreach ($cierres as $solicitudId => $cerradoEn) {
                if (in_array($solicitudId, $abiertos, true)) {
                    continue;
                }

                $desde = max(CarbonImmutable::instance($cerradoEn)->addDays($plazo), $terminados[$solicitudId] ?? $cerradoEn);

                if ($desde > $limite) {
                    continue;
                }

                [$mensajes, $fotos] = $this->purgar($solicitudId);
                $total['servicios']++;
                $total['mensajes'] += $mensajes;
                $total['fotos'] += $fotos;
            }
        }

        return $total;
    }

    /** @return array{0: int, 1: int} mensajes y fotos borrados */
    private function purgar(int $solicitudId): array
    {
        $tabla = (new Mensaje)->getTable();
        $fotos = DB::table($tabla)->where('solicitud_id', $solicitudId)->where('tipo', 'foto')->pluck('archivo');

        foreach ($fotos as $archivo) {
            $this->almacen->borrar($archivo);
        }

        return DB::transaction(function () use ($tabla, $solicitudId, $fotos): array {
            $mensajes = DB::table($tabla)->where('solicitud_id', $solicitudId)->whereIn('tipo', ['texto', 'foto'])->delete();
            $avances = $this->avances->purgar($solicitudId);
            $textos = $this->reclamos->purgarTexto($solicitudId);

            $this->bitacora->ejecutar(null, 'sol_solicitudes_servicio', $solicitudId, AccionBitacora::Eliminado, [
                'purga' => 'retencion_servicio',
                'motivo' => 'retencion_vencida',
                'mensajes' => $mensajes,
                'fotos' => $fotos->count(),
                'fotos_de_avance' => $avances,
                'textos_de_reclamo' => $textos,
            ]);

            return [$mensajes, $fotos->count() + $avances];
        });
    }
}
