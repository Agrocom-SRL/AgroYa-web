<?php

namespace App\Dominios\Notificaciones\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use App\Dominios\Notificaciones\Contratos\RedaccionDeAvisos;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Va por consulta directa: el modelo dejaría en la bitácora otra copia de lo que se quiere borrar. */
final class RedactarAvisos implements RedaccionDeAvisos
{
    /** Los avisos cuyo parámetro `nombre` es el de la cuenta dueña del recurso. */
    private const array CON_NOMBRE = [
        TipoNotificacion::ClienteRegistrado, TipoNotificacion::ProveedorRegistrado, TipoNotificacion::DocumentosPorRevisar,
        TipoNotificacion::DronPorRevisar, TipoNotificacion::CambioDeDatosSolicitado, TipoNotificacion::TicketCreado,
        TipoNotificacion::TicketReabierto, TipoNotificacion::SujetoAprobado, TipoNotificacion::SujetoRechazado,
        TipoNotificacion::SujetoSuspendido, TipoNotificacion::SujetoRehabilitado, TipoNotificacion::SujetoDadoDeBaja,
        TipoNotificacion::SujetoReenviado,
    ];

    public function __construct(private readonly RedactarBitacora $bitacora) {}

    public function delRecurso(string $recurso, array $ids): void
    {
        $this->redactar(
            DB::table('ntf_notificaciones')->where('recurso_tipo', $recurso)->whereIn('recurso_id', $ids)
                ->whereIn('tipo', array_map(static fn (TipoNotificacion $t): string => $t->value, self::CON_NOMBRE)),
            'nombre',
        );
    }

    public function delProveedorAdjudicado(array $ids): void
    {
        $this->redactar(
            DB::table('ntf_notificaciones')->where('recurso_tipo', 'solicitud')->whereIn('recurso_id', $ids)
                ->whereIn('tipo', [TipoNotificacion::SolicitudAdjudicada->value, TipoNotificacion::CalificacionReportada->value]),
            'proveedor',
        );
    }

    public function deOfertas(array $ids): void
    {
        $this->redactar(
            DB::table('ntf_notificaciones')->whereIn('clave_evento', array_map(
                static fn (int $id): string => TipoNotificacion::OfertaRecibida->value.':'.$id,
                $ids,
            )),
            'proveedor',
        );
    }

    private function redactar(Builder $consulta, string $clave): void
    {
        $redactados = [];

        foreach ($consulta->get(['id', 'parametros']) as $aviso) {
            $parametros = json_decode((string) $aviso->parametros, true);

            if (! is_array($parametros) || ! array_key_exists($clave, $parametros)) {
                continue;
            }

            $parametros[$clave] = __('seguridad.eliminacion.nombre_anonimo');
            DB::table('ntf_notificaciones')->where('id', $aviso->id)->update(['parametros' => json_encode($parametros, JSON_UNESCAPED_UNICODE)]);
            $redactados[] = (int) $aviso->id;
        }

        $this->bitacora->registros('ntf_notificaciones', $redactados, ['parametros']);
    }
}
