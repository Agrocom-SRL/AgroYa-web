<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Negociacion\Aplicacion\MaquinaEstados\MaquinaEstadosOferta;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Bloqueo;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Proveedores\Contratos\NombreVisibleDelProveedor;
use App\Dominios\Solicitudes\Contratos\DatosContextoSolicitud;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use App\Dominios\Solicitudes\Contratos\PasosDeSolicitud;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bloquear a la otra parte de un servicio y deshacerlo (ADR 0047, punto 18; política «Contenido de usuarios, conducta,
 * reportes y bloqueos»). Solo las dos partes del servicio bloquean (otra cuenta recibe 404). El bloqueo es del par
 * cliente-proveedor y simétrico, sin avisar al bloqueado:
 *
 * - el chat de esa solicitud queda cerrado para las dos partes (solo lectura);
 * - un servicio ya adjudicado o en ejecución sigue: se cierra, se cancela o se abre un reclamo por la vía normal;
 * - las negociaciones vigentes entre el par se cierran, sin aviso, y se libera la casilla del proveedor;
 * - hacia adelante, el proveedor no ve las solicitudes del cliente en el mapa, no recibe sus avisos y no puede ofertar.
 *
 * Idempotente: bloquear a quien ya está bloqueado devuelve el bloqueo vigente. Solo quien bloqueó lo deshace; deshacerlo
 * no reabre las negociaciones cerradas.
 */
final class BloquearContraparte
{
    public const string MOTIVO_DE_CIERRE = 'bloqueo';

    public function __construct(
        private readonly LecturaIntegrantesDeEquipo $integrantesDeEquipo,
        private readonly Participantes $participantes,
        private readonly Bloqueos $bloqueos,
        private readonly PasosDeSolicitud $solicitudes,
        private readonly MaquinaEstadosOferta $estados,
        private readonly Negociar $negociar,
        private readonly LecturaProveedores $proveedores,
        private readonly NombreVisibleDelProveedor $nombreVisible,
        private readonly LecturaContextoSolicitudes $contexto,
    ) {}

    /**
     * @return array{0: Bloqueo, 1: bool} el bloqueo vigente y si se creó ahora.
     *
     * @throws NegociacionInvalida `solicitud_ajena` (404)
     */
    public function bloquear(int $usuarioId, int $solicitudId): array
    {
        [$solicitud, $lado] = $this->participantes->lado($usuarioId, $solicitudId);

        if ($solicitud->proveedorId === null) {
            throw NegociacionInvalida::ajeno('solicitud_ajena');
        }

        $existente = $this->bloqueos->vigenteEntre($solicitud->clienteUsuarioId, $solicitud->proveedorId);
        if ($existente !== null) {
            return [$existente, false];
        }

        try {
            $bloqueo = DB::transaction(function () use ($usuarioId, $solicitud, $lado): Bloqueo {
                $bloqueo = Bloqueo::query()->create([
                    'cliente_usuario_id' => $solicitud->clienteUsuarioId,
                    'proveedor_id' => $solicitud->proveedorId,
                    'bloqueado_por' => $lado,
                    'bloqueador_usuario_id' => $usuarioId,
                    'solicitud_id' => $solicitud->id,
                ]);
                $this->cerrarNegociaciones($solicitud->clienteUsuarioId, (int) $solicitud->proveedorId);

                return $bloqueo->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            return [$this->bloqueos->vigenteEntre($solicitud->clienteUsuarioId, $solicitud->proveedorId) ?? throw NegociacionInvalida::ajeno('solicitud_ajena'), false];
        }

        return [$bloqueo, true];
    }

    /**
     * Deshace un bloqueo de la cuenta. Repetirlo responde lo mismo.
     *
     * @throws NegociacionInvalida `bloqueo_ajeno` (404)
     */
    public function desbloquear(int $usuarioId, int $bloqueoId): Bloqueo
    {
        $bloqueo = Bloqueo::query()->where('bloqueador_usuario_id', $usuarioId)->find($bloqueoId) ?? throw NegociacionInvalida::ajeno('bloqueo_ajeno');

        if ($bloqueo->vigente === null) {
            return $bloqueo;
        }

        $bloqueo->forceFill(['vigente' => null, 'desbloqueado_en' => Carbon::now(), 'desbloqueado_por_usuario_id' => $usuarioId])->save();

        return $bloqueo;
    }

    /**
     * Los bloqueos vigentes de la cuenta, con el nombre de la otra parte.
     *
     * @return list<array{bloqueo: Bloqueo, contraparte: string}>
     */
    public function listar(int $usuarioId): array
    {
        $bloqueos = Bloqueo::query()->where('bloqueador_usuario_id', $usuarioId)->where('vigente', 1)->orderByDesc('id')->get();
        $contexto = $this->contexto->porIds($bloqueos->pluck('solicitud_id')->map(static fn (mixed $id): int => (int) $id)->all());

        return $bloqueos->map(fn (Bloqueo $bloqueo): array => ['bloqueo' => $bloqueo, 'contraparte' => $this->nombreDeLaContraparte($bloqueo, $contexto)])->all();
    }

    /**
     * El nombre de la otra parte para quien bloqueó: el proveedor si bloqueó el cliente, el cliente si bloqueó el proveedor.
     *
     * @param  array<int, DatosContextoSolicitud>|null  $contexto  el contexto de las solicitudes, si ya se leyó
     */
    public function nombreDeLaContraparte(Bloqueo $bloqueo, ?array $contexto = null): string
    {
        if ($bloqueo->bloqueado_por === Participantes::CLIENTE) {
            $proveedor = $this->proveedores->proveedor($bloqueo->proveedor_id);
            $equipoId = Oferta::query()->where('solicitud_id', $bloqueo->solicitud_id)->where('proveedor_id', $bloqueo->proveedor_id)->latest('id')->value('equipo_id');
            $operadorId = $equipoId === null ? null : $this->integrantesDeEquipo->integrantes((int) $equipoId)?->operadorId;

            return $proveedor === null ? "#{$bloqueo->proveedor_id}" : $this->nombreVisible->de($proveedor, $operadorId);
        }

        $contexto ??= $this->contexto->porIds([$bloqueo->solicitud_id]);

        return $contexto[$bloqueo->solicitud_id]->clienteNombre ?? "#{$bloqueo->cliente_usuario_id}";
    }

    /**
     * Cierra, sin avisar, las ofertas vigentes del proveedor en solicitudes del cliente que aún se negocian. Un servicio ya
     * adjudicado no se toca. Cada solicitud se bloquea antes que sus ofertas, como en toda decisión sobre una oferta.
     */
    private function cerrarNegociaciones(int $clienteUsuarioId, int $proveedorId): void
    {
        $solicitudIds = Oferta::query()->where('proveedor_id', $proveedorId)->where('estado', EstadoOferta::Vigente->value)
            ->distinct()->pluck('solicitud_id')->map(static fn (mixed $id): int => (int) $id)->all();

        foreach ($this->contexto->porIds($solicitudIds) as $solicitudId => $contexto) {
            if ($contexto->clienteUsuarioId !== $clienteUsuarioId) {
                continue;
            }

            $solicitud = $this->solicitudes->datos($solicitudId, true);
            if ($solicitud === null || ! $solicitud->enMercado()) {
                continue;
            }

            Oferta::query()->where('solicitud_id', $solicitudId)->where('proveedor_id', $proveedorId)->where('estado', EstadoOferta::Vigente->value)
                ->orderBy('id')->lockForUpdate()->get()
                ->each(fn (Oferta $oferta) => $this->estados->transicionar($oferta, EstadoOferta::Cerrada, self::MOTIVO_DE_CIERRE));

            $this->negociar->reabrirSiNoQuedan($solicitudId);
        }
    }
}
