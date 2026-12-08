<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Dominio\Excepciones\CalificacionInvalida;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Restriccion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\RestriccionApelacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\RestriccionResolucion;
use App\Dominios\Compartido\Contratos\Eventos\AvisoDeCuenta;
use App\Dominios\Compartido\Dominio\TextoLibre;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Un administrador decide sobre la restricción que el sistema propuso (ADR 0057, punto 7): la CONFIRMA (una suspensión de
 * 14 días desde ahora; una revisión rige hasta que la levante), la RECHAZA, o LEVANTA una ya confirmada (por ejemplo, al
 * aceptar una apelación). La suspensión alcanza solo a la cuenta que rescindió. Las resoluciones son registros del administrador.
 * La persona restringida puede apelar durante 7 días desde que se confirma.
 */
final class ResolverRestriccion
{
    public function __construct(private readonly ParametrosDePenalizacion $parametros) {}

    /** @throws CalificacionInvalida */
    public function ejecutar(int $adminId, int $restriccionId, string $decision, string $motivo): RestriccionResolucion
    {
        $motivo = TextoLibre::sanear($motivo);

        if ($motivo === null || mb_strlen($motivo) < 10) {
            throw CalificacionInvalida::motivoRequerido();
        }

        if (! in_array($decision, ['confirmada', 'rechazada', 'levantada'], true)) {
            throw CalificacionInvalida::decisionInvalida();
        }

        return DB::transaction(function () use ($adminId, $restriccionId, $decision, $motivo): RestriccionResolucion {
            /** @var Restriccion|null $restriccion */
            $restriccion = Restriccion::query()->lockForUpdate()->find($restriccionId);

            if ($restriccion === null) {
                throw CalificacionInvalida::restriccionInexistente();
            }

            $ultima = $restriccion->resoluciones()->reorder('id', 'desc')->first();
            $pendiente = $ultima === null;
            $vigente = $ultima !== null && $ultima->decision === 'confirmada';

            if (($decision === 'levantada' && ! $vigente) || ($decision !== 'levantada' && ! $pendiente)) {
                throw CalificacionInvalida::restriccionYaResuelta();
            }

            $ahora = Carbon::now();
            $resolucion = RestriccionResolucion::query()->create([
                'restriccion_id' => $restriccion->id,
                'decision' => $decision,
                'desde' => $decision === 'confirmada' ? $ahora : null,
                'hasta' => $decision === 'confirmada' && $restriccion->nivel === 'suspension' ? $ahora->copy()->addDays($this->parametros->suspensionDias()) : null,
                'motivo' => $motivo,
                'autor_usuario_id' => $adminId,
            ]);

            if ($decision === 'confirmada') {
                event(new AvisoDeCuenta('restriccion_aplicada', "restriccion_aplicada:{$resolucion->id}", ['hasta' => $resolucion->hasta?->format('d/m/Y') ?? '—'], $restriccion->solicitud_id, [$restriccion->cuenta_usuario_id]));
            } elseif ($decision === 'levantada') {
                event(new AvisoDeCuenta('restriccion_levantada', "restriccion_levantada:{$resolucion->id}", ['solicitud' => $restriccion->solicitud_id], $restriccion->solicitud_id, [$restriccion->cuenta_usuario_id]));
            }

            return $resolucion;
        });
    }

    /** La persona restringida apela (una vez, dentro de los 7 días desde la confirmación). Solo la cuenta restringida. */
    public function apelar(int $usuarioId, int $restriccionId, string $texto): RestriccionApelacion
    {
        $texto = TextoLibre::sanear($texto);

        if ($texto === null || mb_strlen($texto) < 10 || mb_strlen($texto) > 2000) {
            throw CalificacionInvalida::motivoRequerido();
        }

        $restriccion = Restriccion::query()->where('id', $restriccionId)->where('cuenta_usuario_id', $usuarioId)->first()
            ?? throw CalificacionInvalida::restriccionInexistente();

        $confirmada = $restriccion->resoluciones()->reorder('id', 'desc')->first();

        if ($confirmada === null || $confirmada->decision !== 'confirmada'
            || $confirmada->created_at->addDays($this->parametros->apelacionDias())->lessThan(Carbon::now())
            || $restriccion->apelacion()->exists()) {
            throw CalificacionInvalida::apelacionNoProcede();
        }

        $apelacion = RestriccionApelacion::query()->create(['restriccion_id' => $restriccion->id, 'autor_usuario_id' => $usuarioId, 'texto' => $texto]);

        event(new AvisoDeCuenta('evidencia_recibida', "apelacion_recibida:{$apelacion->id}", ['solicitud' => $restriccion->solicitud_id], $restriccion->solicitud_id, [], true));

        return $apelacion;
    }
}
