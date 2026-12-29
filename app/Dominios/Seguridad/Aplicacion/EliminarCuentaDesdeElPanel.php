<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Aplicacion\MaquinaEstados\MaquinaEstadosEliminacion;
use App\Dominios\Seguridad\Contratos\EliminacionPorAdministrador;
use App\Dominios\Seguridad\Contratos\EliminacionRechazada;
use App\Dominios\Seguridad\Contratos\ImpideEliminacionPorOficina;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecEliminacion;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Facades\DB;

final class EliminarCuentaDesdeElPanel implements EliminacionPorAdministrador
{
    /** @param  iterable<ParticipanteDeEliminacion>  $participantes */
    public function __construct(private readonly iterable $participantes, private readonly AnonimizarCuentaDeSeguridad $seguridad,
        private readonly MaquinaEstadosEliminacion $estados) {}

    public function impedimentos(int $usuarioId): array
    {
        $motivos = [];
        foreach ($this->participantes as $participante) {
            array_push($motivos, ...$participante->impedimentos($usuarioId));
            if ($participante instanceof ImpideEliminacionPorOficina) {
                array_push($motivos, ...$participante->impedimentosDeOficina($usuarioId));
            }
        }

        return array_values(array_unique($motivos));
    }

    public function eliminar(int $usuarioId): void
    {
        DB::transaction(function () use ($usuarioId): void {
            $usuario = SecUser::query()->lockForUpdate()->findOrFail($usuarioId);

            if (DB::table('sec_eliminaciones')->where('usuario_id', $usuarioId)->where('estado', 'ejecutada')->exists()) {
                return;
            }

            $motivos = $this->impedimentos($usuarioId);
            if ($motivos !== []) {
                throw new EliminacionRechazada($motivos);
            }

            ArchivosDeUnaEliminacion::alConfirmar($usuarioId, function () use ($usuarioId): void {
                foreach ($this->participantes as $participante) {
                    $participante->alSolicitar($usuarioId);
                }
                foreach ($this->participantes as $participante) {
                    $participante->anonimizar($usuarioId);
                }
                $this->seguridad->ejecutar($usuarioId);
            });

            // Un pedido propio en curso queda resuelto por esta eliminación; sin pedido, se registra como de la oficina.
            $pedido = SecEliminacion::query()->where('usuario_id', $usuarioId)->whereIn('estado', ['solicitada', 'pospuesta'])->first()
                ?? $this->estados->solicitar([
                    'usuario_id' => $usuarioId, 'tipo_cuenta' => $usuario->tipo_cuenta->value, 'origen' => 'oficina',
                    'solicitada_en' => now(), 'ejecutar_desde' => now(),
                ]);
            $this->estados->ejecutar($pedido);
        });
    }

    public function bloquear(int $usuarioId): void
    {
        SecUser::query()->lockForUpdate()->find($usuarioId);
    }

    public function eliminada(int $usuarioId): bool
    {
        return DB::table('sec_eliminaciones')->where('usuario_id', $usuarioId)->where('estado', 'ejecutada')->exists();
    }

    public function esPropiaODelPanel(int $usuarioId, int $actorUsuarioId): bool
    {
        $cuenta = SecUser::query()->find($usuarioId);
        $actor = SecUser::query()->find($actorUsuarioId);

        return $cuenta === null || $usuarioId === $actorUsuarioId || $cuenta->tipo_cuenta->esDeApp() !== true
            || ($cuenta->persona_id !== null && $cuenta->persona_id === $actor?->persona_id);
    }
}
