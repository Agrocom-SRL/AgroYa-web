<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Aplicacion\SeparacionDeFunciones;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeAprobacionCambiado;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeCuentaCambio;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionPropia;
use App\Dominios\Compartido\Dominio\Excepciones\DocumentosIncompletos;
use App\Dominios\Compartido\Dominio\Excepciones\MotivoRequerido;
use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Dominio\OrigenCambio;
use App\Dominios\Compartido\Dominio\TransicionesAprobacion;
use App\Dominios\Proveedores\Aplicacion\MaquinaEstados\MaquinaEstadosAprobacion;
use App\Dominios\Proveedores\Dominio\TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\HistorialEstado;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Único camino para cambiar el estado de aprobación de un proveedor o operador
 * (invariante 7 de CLAUDE.md; ADR 0032): valida la transición contra
 * la tabla de {@see TransicionesAprobacion},
 * exige motivo donde corresponde, exige los documentos obligatorios vigentes
 * para aprobar o rehabilitar, deja la fila de historial con autor y motivo y
 * anuncia {@see EstadoDeAprobacionCambiado}. Todo en una transacción, con la
 * fila bloqueada: dos administradores decidiendo a la vez no se pisan.
 *
 * Quién puede decidir (el permiso por acción) lo verifica el controlador contra
 * el rol activo; quién puede reenviar (el solicitante) lo verifica el alcance
 * de la API. Acá solo se aplican las reglas del dominio.
 */
final class ResolverAprobacion
{
    public function __construct(
        private readonly EstadoDocumentalDeSujeto $documentos,
        private readonly ResolverSujeto $sujetos,
        private readonly MaquinaEstadosAprobacion $estados,
        private readonly RecordarDocumentosDeOperadores $recordatorio,
    ) {}

    /**
     * @throws TransicionDeAprobacionInvalida
     * @throws MotivoRequerido
     * @throws AprobacionPropia si el actor aprueba lo que él mismo registró en el panel.
     * @throws DocumentosIncompletos si se aprueba o rehabilita a quien no tiene todos sus documentos obligatorios aprobados y vigentes.
     *
     * `$motivoDeLaOficina` (solo operadores y solo al aprobar; ADR 0062, que amplía el 0046 punto 19): si faltan documentos y la
     * oficina comprobó la identidad en persona, se aprueba igual y la ficha queda marcada «verificada por la oficina» con autor
     * y motivo. Sin motivo, faltar documentos sigue impidiendo aprobar.
     */
    public function ejecutar(
        TipoSujeto $tipo,
        int $sujetoId,
        AccionAprobacion $accion,
        ?int $actorUsuarioId,
        ?string $motivo = null,
        OrigenCambio $origen = OrigenCambio::Administrador,
        ?string $motivoDeLaOficina = null,
    ): void {
        if ($tipo === TipoSujeto::Cliente) {
            throw new InvalidArgumentException('El cliente se resuelve en Solicitudes (CambiarEstadoDeCliente).');
        }

        if ($tipo === TipoSujeto::Dron) {
            throw new InvalidArgumentException('El dron se resuelve en Flota (ResolverAprobacionDron).');
        }

        DB::transaction(function () use ($tipo, $sujetoId, $accion, $actorUsuarioId, $motivo, $origen, $motivoDeLaOficina): void {
            $sujeto = $this->bloquear($tipo, $sujetoId);
            $anterior = $sujeto->estado;

            $destino = $this->estados->destino($sujeto, $accion, $motivo);

            SeparacionDeFunciones::exigir($accion, $sujeto->created_by, $actorUsuarioId);

            $motivoDeLaOficina = trim((string) $motivoDeLaOficina);
            $marcarPorOficina = false;

            if ($destino === EstadoAprobacion::Aprobado) {
                $faltantes = $this->documentos->faltantesDe($tipo, $sujetoId);
                $porOficina = $tipo === TipoSujeto::Operador && $accion === AccionAprobacion::Aprobar && $motivoDeLaOficina !== '';

                if ($faltantes !== [] && ! $porOficina) {
                    throw new DocumentosIncompletos($faltantes);
                }

                $marcarPorOficina = $faltantes !== [];
            }

            $this->estados->aplicar($sujeto, $accion, $destino, $actorUsuarioId, $motivo);

            if ($marcarPorOficina) {
                $sujeto->forceFill([
                    'verificada_por_oficina_en' => Carbon::now(),
                    'verificada_por_oficina_por' => $actorUsuarioId,
                    'verificada_por_oficina_motivo' => mb_substr($motivoDeLaOficina, 0, 255),
                ])->save();
            }

            $historial = new HistorialEstado([
                'sujeto_tipo' => $tipo,
                'sujeto_id' => $sujetoId,
                'estado_anterior' => $anterior,
                'estado_nuevo' => $destino,
                'accion' => $accion,
                'origen' => $origen,
                'actor_usuario_id' => $actorUsuarioId,
                'motivo' => $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null,
            ]);
            $historial->save();

            $this->anunciar($tipo, $sujetoId, $historial->id, $accion, $motivo, $origen);
            $this->anunciarEnVivo($tipo, $sujeto);

            // Entra sin sus documentos y el sistema se los recuerda: el primer aviso sale ahora (ADR 0066).
            if ($marcarPorOficina && $sujeto instanceof Operador) {
                $this->recordatorio->alAprobar($sujeto);
            }
        });
    }

    private function bloquear(TipoSujeto $tipo, int $id): Proveedor|Operador
    {
        $consulta = match ($tipo) {
            TipoSujeto::Proveedor => Proveedor::query(),
            TipoSujeto::Operador => Operador::query(),
            TipoSujeto::Dron, TipoSujeto::Cliente => throw new InvalidArgumentException('El dron se resuelve en Flota y el cliente en Solicitudes.'),
        };

        return $consulta->lockForUpdate()->findOrFail($id);
    }

    /** La app que tiene abierta la cuenta del sujeto se entera al instante del cambio de estado (ADR 0066). */
    private function anunciarEnVivo(TipoSujeto $tipo, Proveedor|Operador $sujeto): void
    {
        $usuarioId = $sujeto instanceof Operador ? $sujeto->usuario_id : $sujeto->usuario_titular_id;

        if ($usuarioId === null) {
            return;
        }

        event(new EstadoDeCuentaCambio($usuarioId, EstadoDeCuentaCambio::APROBACION, $sujeto->estado->value, $sujeto->en_espera_desde !== null, $this->documentos->sinSubir($tipo->value, $sujeto->id) === []));
    }

    private function anunciar(TipoSujeto $tipo, int $id, int $historialId, AccionAprobacion $accion, ?string $motivo, OrigenCambio $origen): void
    {
        $sujeto = $this->sujetos->ejecutar($tipo, $id);

        event(new EstadoDeAprobacionCambiado(
            sujetoTipo: $tipo->value,
            sujetoId: $id,
            nombre: $sujeto->nombre ?? "#{$id}",
            historialId: $historialId,
            accion: $accion,
            motivo: $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null,
            usuariosDestinatarios: $sujeto->usuariosAAvisar ?? [],
            porElSistema: $origen === OrigenCambio::Sistema,
        ));
    }
}
