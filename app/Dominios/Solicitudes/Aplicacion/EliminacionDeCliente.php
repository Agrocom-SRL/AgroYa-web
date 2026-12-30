<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Notificaciones\Contratos\RedaccionDeAvisos;
use App\Dominios\Seguridad\Contratos\ImpideEliminacionPorOficina;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosCliente;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Dominio\Excepciones\TransicionSolicitudNoPermitida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Verificacion\Contratos\RetiroDeDocumentos;
use Illuminate\Support\Facades\DB;

/**
 * Lo que Solicitudes aporta a la eliminación de una cuenta de cliente (ADR 0047, puntos 3, 4 y 6): un servicio adjudicado o en
 * ejecución la impide; al pedirla se cancelan las solicitudes abiertas y los borradores (con motivo `cuenta_eliminada`); al
 * ejecutarla se borran los datos de la empresa, los contactos de referencia, los terrenos sin servicio y las fotos, y en los
 * servicios ya registrados se borran el contorno de los lotes, los accesos, las observaciones, el municipio y la comunidad.
 * Los servicios, el precio acordado y las hectáreas se conservan como registro del resultado.
 */
final class EliminacionDeCliente implements ImpideEliminacionPorOficina, ParticipanteDeEliminacion
{
    /** Lo que la bitácora de una solicitud copia del cliente, la haya escrito quien la haya escrito. */
    private const array DATOS_DEL_CLIENTE_EN_SOLICITUDES = [
        'detalle_hectareas', 'observaciones', 'justificacion_precio', 'referencias_acceso', 'colindantes_sensibles', 'geometria',
        'municipio', 'comunidad', 'ubicacion', 'nombre', 'telefono', 'contacto',
    ];

    public function __construct(private readonly RedaccionDeAvisos $avisos,
        private readonly CancelarSolicitud $cancelar,
        private readonly AlmacenDeMedios $almacen,
        private readonly RetiroDeDocumentos $documentos,
        private readonly RedactarBitacora $bitacora,
    ) {}

    public function impedimentos(int $usuarioId): array
    {
        $enCurso = SolicitudServicio::query()
            ->whereIn('cliente_id', $this->clientes($usuarioId))
            ->whereIn('estado', [EstadoSolicitud::Adjudicada->value, EstadoSolicitud::EnEjecucion->value])
            ->exists();

        return $enCurso ? ['servicio_en_curso'] : [];
    }

    public function impedimentosDeOficina(int $usuarioId): array
    {
        $abiertas = SolicitudServicio::query()->whereIn('cliente_id', $this->clientes($usuarioId))
            ->whereIn('estado', [EstadoSolicitud::Abierta->value, EstadoSolicitud::ConOfertas->value])->orderBy('id')->pluck('id');

        return $abiertas->isEmpty() ? [] : ['solicitud_abierta:#'.$abiertas->implode(', #')];
    }

    public function alSolicitar(int $usuarioId): void
    {
        SolicitudServicio::query()
            ->whereIn('cliente_id', $this->clientes($usuarioId))
            ->whereIn('estado', [EstadoSolicitud::Borrador->value, EstadoSolicitud::Abierta->value, EstadoSolicitud::ConOfertas->value])
            ->pluck('id')
            ->each(function (int $id) use ($usuarioId): void {
                try {
                    $this->cancelar->porCliente($usuarioId, $id, 'cuenta_eliminada');
                } catch (SolicitudInvalida|TransicionSolicitudNoPermitida $falla) {
                    report($falla);
                }
            });
    }

    public function anonimizar(int $usuarioId): void
    {
        $clientes = $this->clientes($usuarioId);

        if ($clientes === []) {
            return;
        }

        // La selfie y el documento de identidad son datos personales: se borran con la cuenta (ADR 0047).
        $this->documentos->retirar('cliente', $clientes);
        $terrenos = DB::table('sol_terrenos')->whereIn('cliente_id', $clientes)->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        DB::table('sol_solicitudes_servicio')
            ->whereIn('cliente_id', $clientes)
            ->update(['observaciones' => null, 'detalle_hectareas' => null]);

        foreach (DB::table('sol_terreno_fotos')->whereIn('terreno_id', $terrenos)->get(['id', 'archivo']) as $foto) {
            $this->almacen->borrar($foto->archivo);
            DB::table('sol_terreno_fotos')->where('id', $foto->id)->delete();
        }

        foreach ($terrenos as $terrenoId) {
            $conServicio = DB::table('sol_solicitudes_servicio')->where('terreno_id', $terrenoId)->exists();

            if (! $conServicio) {
                DB::table('sol_terrenos')->where('id', $terrenoId)->delete();

                continue;
            }

            DB::table('sol_terrenos')->where('id', $terrenoId)->update([
                'nombre' => __('seguridad.eliminacion.terreno_anonimo'),
                'geometria' => null,
                'latitud' => null,
                'longitud' => null,
                'referencias_acceso' => null,
                'colindantes_sensibles' => null,
                'municipio' => null,
                // Columna en desuso (ya no se pide): se vacía por si guarda datos de antes de retirarla.
                'comunidad' => null,
            ]);
        }

        DB::table('sol_clientes')->whereIn('id', $clientes)->update([
            'nombre' => __('seguridad.eliminacion.nombre_anonimo'),
            'telefono' => null,
            'verificada_por_oficina_motivo' => null,
            'en_espera_motivo' => null,
        ]);
        app(MaquinaEstadosCliente::class)->borrarMotivo($clientes);

        // Los motivos de suspender, rechazar o poner en espera los escribe la oficina y pueden nombrar a la persona.
        $historial = DB::table('sol_cliente_cambios_estado')->whereIn('cliente_id', $clientes)->whereNotNull('motivo')->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        DB::table('sol_cliente_cambios_estado')->whereIn('id', $historial)->update(['motivo' => __('seguridad.eliminacion.motivo_borrado')]);
        $this->bitacora->registros('sol_cliente_cambios_estado', $historial, ['motivo']);
        $this->bitacora->registros('sol_clientes', $clientes, ['motivo_estado', 'en_espera_motivo']);

        $this->avisos->delRecurso('cliente', $clientes);

        // La bitácora copió esos valores al darlos de alta o cambiarlos: se redactan también ahí (ADR 0047, punto 6).
        $this->bitacora->registros('sol_clientes', $clientes);
        // Los datos del cliente pudo escribirlos o corregirlos otra persona: no bastan las filas del actor. Los motivos de
        // cancelación o rescisión de la otra parte se quedan: sustentan penalizaciones y reclamos.
        $solicitudes = DB::table('sol_solicitudes_servicio')->whereIn('cliente_id', $clientes)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $this->bitacora->registros('sol_solicitudes_servicio', $solicitudes, self::DATOS_DEL_CLIENTE_EN_SOLICITUDES);
        $this->bitacora->registros('sol_terrenos', $terrenos);
    }

    /** @return list<int> los clientes (fichas) de la cuenta; hoy una sola. */
    private function clientes(int $usuarioId): array
    {
        return Cliente::query()->where('usuario_id', $usuarioId)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }
}
