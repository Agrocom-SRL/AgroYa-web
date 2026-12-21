<?php

namespace App\Dominios\Verificacion\Aplicacion;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\MotivoRequerido;
use App\Dominios\Proveedores\Contratos\ReaccionADocumentoDeSujeto;
use App\Dominios\Verificacion\Aplicacion\MaquinaEstados\MaquinaEstadosDocumento;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentoAprobado;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentoRechazado;
use App\Dominios\Verificacion\Dominio\EstadoDocumento;
use App\Dominios\Verificacion\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use Illuminate\Support\Facades\DB;

/**
 * Un administrador aprueba o rechaza un documento en revisión (ADR 0032,
 * punto 3). El rechazo exige motivo. Aprobar una versión que reemplaza a la vigente archiva a la anterior; rechazarla la
 * deja como estaba (la vigente sigue valiendo y el estado de la cuenta no cambia, ADR 0073). Al aprobar, si el sujeto estaba suspendido
 * por el sistema a causa de un documento vencido y ahora tiene todos sus
 * documentos vigentes, se levanta la suspensión sin esperar a nadie («hasta
 * que se cargue uno vigente», especificación §5.2). Una suspensión puesta por
 * un administrador nunca se levanta sola.
 *
 * Levantar esa suspensión es cosa de la aprobación del proveedor o del operador (ADR 0032), que este módulo no
 * conoce: se pide por el contrato {@see ReaccionADocumentoDeSujeto} (F-A del ADR 0100), que no hace nada para un
 * dron (lo resuelve `Flota` al escuchar `DocumentoAprobado`) ni para un cliente.
 */
final class RevisarDocumento
{
    public function __construct(
        private readonly ReaccionADocumentoDeSujeto $reaccion,
        private readonly MaquinaEstadosDocumento $estados,
        private readonly ResolverSujeto $sujetos,
        private readonly AnunciarDocumentosDeCuenta $anuncio,
    ) {}

    /**
     * @throws RegistroInvalido si el documento ya fue revisado o, al aprobarlo, ya venció.
     * @throws MotivoRequerido si se rechaza sin motivo.
     */
    public function aprobar(int $documentoId, int $actorUsuarioId): Documento
    {
        $documento = DB::transaction(function () use ($documentoId, $actorUsuarioId): Documento {
            $documento = $this->bloquear($documentoId);

            // Solo un tipo que vence (ADR 0100, punto 15 y fase F-G) puede rechazarse por vencido al aprobarlo: la
            // cédula de identidad y la selfie no vencen para ninguna cuenta, aunque `vence_en` tenga una fecha vieja
            // guardada de antes de la F-G.
            if ($documento->tipo->vence() && $documento->vence_en !== null && $documento->vence_en->toDateString() < now()->toDateString()) {
                throw RegistroInvalido::documentoVencido();
            }

            // Una versión que reemplaza a la vigente (ADR 0073): al aprobarla, la anterior pasa a historia en la misma transacción.
            $vigente = $documento->reemplaza_a_id === null ? null : Documento::query()->lockForUpdate()->find($documento->reemplaza_a_id);

            if ($vigente !== null && $vigente->estado === EstadoDocumento::Aprobado) {
                $this->estados->archivar($vigente);
            }

            $this->estados->aprobar($documento, $actorUsuarioId);

            event(new DocumentoAprobado($documento->id, $documento->sujeto_tipo->value, $documento->sujeto_id, $documento->tipo->value));

            return $documento;
        });

        // Reemplazar una versión vigente no cambia el estado de la cuenta: no hay suspensión que levantar.
        if ($documento->reemplaza_a_id === null) {
            $this->reaccion->alAprobarSinReemplazo($documento->sujeto_tipo->value, $documento->sujeto_id);
        }

        $this->anuncio->ejecutar($documento->sujeto_tipo, $documento->sujeto_id);

        return $documento;
    }

    public function rechazar(int $documentoId, int $actorUsuarioId, ?string $motivo): Documento
    {
        if (trim((string) $motivo) === '') {
            throw MotivoRequerido::para(AccionAprobacion::Rechazar);
        }

        $rechazado = DB::transaction(function () use ($documentoId, $actorUsuarioId, $motivo): Documento {
            $documento = $this->bloquear($documentoId);

            $documento = $this->estados->rechazar($documento, $actorUsuarioId, (string) $motivo);

            // La persona que verifica su identidad se entera por la app: su selfie o su documento hay que subirlos de nuevo.
            if ($documento->sujeto_tipo === TipoSujeto::Cliente) {
                event(new DocumentoRechazado(
                    $documento->id,
                    $documento->sujeto_tipo->value,
                    $documento->sujeto_id,
                    $documento->tipo->value,
                    (string) $documento->motivo_rechazo,
                    $this->sujetos->ejecutar($documento->sujeto_tipo, $documento->sujeto_id)->usuariosAAvisar ?? [],
                ));
            }

            return $documento;
        });

        $this->anuncio->ejecutar($rechazado->sujeto_tipo, $rechazado->sujeto_id);

        return $rechazado;
    }

    private function bloquear(int $documentoId): Documento
    {
        $documento = Documento::query()->lockForUpdate()->findOrFail($documentoId);

        if ($documento->estado !== EstadoDocumento::EnRevision) {
            throw RegistroInvalido::documentoYaRevisado();
        }

        return $documento;
    }
}
