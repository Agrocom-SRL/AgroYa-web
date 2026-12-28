<?php

namespace App\Dominios\Verificacion\Aplicacion\MaquinaEstados;

use App\Dominios\Verificacion\Dominio\EstadoDocumento;
use App\Dominios\Verificacion\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Verificacion\Dominio\TransicionesDocumento;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use Illuminate\Support\Carbon;

/**
 * Única clase que crea y cambia el `estado` de un documento de proveedor
 * (invariante 7 de CLAUDE.md): consulta {@see TransicionesDocumento} antes de
 * escribir. Un documento nace `en_revision`; quién lo revisa y el motivo del
 * rechazo se fijan junto con la transición.
 */
final class MaquinaEstadosDocumento
{
    /** @param  array<string, mixed>  $atributos  sin `estado`: lo fija esta clase. */
    public function cargar(array $atributos): Documento
    {
        return Documento::query()->create([...$atributos, 'estado' => EstadoDocumento::EnRevision]);
    }

    /** @throws RegistroInvalido si el documento ya no está en revisión. */
    public function aprobar(Documento $documento, int $actorUsuarioId, bool $aprobacionTotal = false): Documento
    {
        if ($aprobacionTotal && TransicionesDocumento::aprobableEnTotal($documento->estado)) {
            $documento->estado = EstadoDocumento::Aprobado;
        } else {
            $this->transicionar($documento, EstadoDocumento::Aprobado);
        }

        $documento->revisado_por = $actorUsuarioId;
        $documento->revisado_en = Carbon::now();
        $documento->motivo_rechazo = null;
        $documento->save();

        return $documento;
    }

    /** @throws RegistroInvalido si el documento ya no está en revisión. */
    public function rechazar(Documento $documento, int $actorUsuarioId, string $motivo): Documento
    {
        $this->transicionar($documento, EstadoDocumento::Rechazado);

        $documento->revisado_por = $actorUsuarioId;
        $documento->revisado_en = Carbon::now();
        $documento->motivo_rechazo = trim($motivo);
        $documento->save();

        return $documento;
    }

    /**
     * Retira una versión sin revisar (la anula su dueño o la reemplaza otra subida sin revisar).
     *
     * @throws RegistroInvalido si el documento ya no está en revisión.
     */
    public function anular(Documento $documento, ?int $actorUsuarioId): Documento
    {
        $this->transicionar($documento, EstadoDocumento::Anulado);

        $documento->anulado_por = $actorUsuarioId;
        $documento->anulado_en = Carbon::now();
        $documento->save();

        return $documento;
    }

    /**
     * La versión vigente que otra versión aprobada reemplazó: pasa a historia, sin perder su archivo.
     *
     * @throws RegistroInvalido si el documento ya no es la vigente.
     */
    public function archivar(Documento $documento): Documento
    {
        $this->transicionar($documento, EstadoDocumento::Archivado);

        $documento->archivado_en = Carbon::now();
        $documento->save();

        return $documento;
    }

    /** @throws RegistroInvalido si el documento ya venció o fue rechazado. */
    public function vencer(Documento $documento): Documento
    {
        $this->transicionar($documento, EstadoDocumento::Vencido);
        $documento->save();

        return $documento;
    }

    private function transicionar(Documento $documento, EstadoDocumento $hacia): void
    {
        if (! TransicionesDocumento::permitida($documento->estado, $hacia)) {
            throw RegistroInvalido::documentoYaRevisado();
        }

        $documento->estado = $hacia;
    }
}
