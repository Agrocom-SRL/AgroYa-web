<?php

namespace App\Dominios\Proveedores\Infraestructura;

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Flota\Contratos\LecturaDrones;
use App\Dominios\Proveedores\Contratos\DatosPropiosDelProveedor;
use App\Dominios\Proveedores\Contratos\LecturaDeDatosPropiosDelProveedor;
use App\Dominios\Proveedores\Dominio\SiguientePasoDelRegistro;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use Illuminate\Support\Carbon;

/** Implementación Eloquent de {@see LecturaDeDatosPropiosDelProveedor}. */
final class LecturaDeDatosPropiosDelProveedorEloquent implements LecturaDeDatosPropiosDelProveedor
{
    public function __construct(
        private readonly VerificacionDocumental $documental,
        private readonly RestriccionesDeCuenta $restricciones,
        private readonly LecturaDrones $drones,
    ) {}

    public function de(int $usuarioId): ?DatosPropiosDelProveedor
    {
        $proveedor = Proveedor::query()->where('usuario_titular_id', $usuarioId)->first();

        if ($proveedor !== null) {
            $porSubir = $this->documental->sinSubir(TipoSujeto::Proveedor->value, $proveedor->id);

            return new DatosPropiosDelProveedor(
                rol: 'titular',
                tipo: $proveedor->tipo->value,
                razonSocial: $proveedor->razon_social,
                empresa: $proveedor->empresa,
                documentoFiscal: $proveedor->documento_fiscal,
                estado: $proveedor->estado->value,
                motivoEstado: $this->motivo($proveedor->estado, $proveedor->motivo_estado),
                aprobadoEn: $proveedor->aprobado_en?->toIso8601String(),
                documentosFaltantes: $this->documental->faltantes(TipoSujeto::Proveedor->value, $proveedor->id),
                documentosPorSubir: $porSubir,
                siguientePaso: $this->siguientePasoDelTitular($proveedor, $porSubir),
                enEsperaDesde: $proveedor->en_espera_desde?->toIso8601String(),
                enEsperaMotivo: $proveedor->en_espera_desde === null ? null : $proveedor->en_espera_motivo,
                recibeSolicitudes: $this->recibe($proveedor->estado, $proveedor->en_espera_desde, $usuarioId),
            );
        }

        $operador = Operador::query()->with('proveedor')->where('usuario_id', $usuarioId)->first();

        if ($operador === null) {
            return null;
        }

        $faltantes = $this->documental->faltantes(TipoSujeto::Operador->value, $operador->id);
        $porSubir = $this->documental->sinSubir(TipoSujeto::Operador->value, $operador->id);

        // El operador de una empresa nunca pide los pasos del dron: los registra y aprueba el titular (ver {@see siguientePasoDelTitular()}).
        return new DatosPropiosDelProveedor(
            rol: 'operador',
            tipo: $operador->proveedor->tipo->value,
            razonSocial: $operador->proveedor->razon_social,
            // El operador de una empresa no declara su propia «empresa opcional»: ya pertenece formalmente a una (ADR 0096).
            empresa: null,
            documentoFiscal: null,
            estado: $operador->estado->value,
            motivoEstado: $this->motivo($operador->estado, $operador->motivo_estado),
            aprobadoEn: $operador->aprobado_en?->toIso8601String(),
            documentosFaltantes: $faltantes,
            documentosPorSubir: $porSubir,
            siguientePaso: SiguientePasoDelRegistro::de($operador->estado, $porSubir)->value,
            verificadaPorOficina: $operador->verificada_por_oficina_en !== null && $faltantes !== [],
            enEsperaDesde: $operador->en_espera_desde?->toIso8601String(),
            enEsperaMotivo: $operador->en_espera_desde === null ? null : $operador->en_espera_motivo,
            recibeSolicitudes: $this->recibe($operador->estado, $operador->en_espera_desde, $usuarioId),
        );
    }

    /**
     * Mismo criterio que `MiProveedorController::siguientePaso()` (`GET /api/proveedores/mi`): el proveedor propio no
     * registra su propio dron, y el titular independiente o tercero sí (ADR 0046, punto 26).
     *
     * @param  list<string>  $porSubir
     */
    private function siguientePasoDelTitular(Proveedor $proveedor, array $porSubir): string
    {
        if ($proveedor->tipo === TipoProveedor::Propio) {
            return SiguientePasoDelRegistro::de($proveedor->estado, $porSubir)->value;
        }

        $conDron = $this->drones->tieneDron($proveedor->id);
        $fotosSubidas = $conDron && $this->drones->tieneDronConFotosSubidas($proveedor->id);
        $dronAprobado = $conDron && $this->drones->tieneDronAprobado($proveedor->id);

        return SiguientePasoDelRegistro::de($proveedor->estado, $porSubir, $conDron, $fotosSubidas, $dronAprobado)->value;
    }

    private function recibe(EstadoAprobacion $estado, ?Carbon $enEsperaDesde, int $usuarioId): bool
    {
        return $estado === EstadoAprobacion::Aprobado && $enEsperaDesde === null && $this->restricciones->restriccionVigente($usuarioId) === null;
    }

    private function motivo(EstadoAprobacion $estado, ?string $motivo): ?string
    {
        return $estado === EstadoAprobacion::Aprobado || $estado === EstadoAprobacion::Pendiente ? null : $motivo;
    }
}
