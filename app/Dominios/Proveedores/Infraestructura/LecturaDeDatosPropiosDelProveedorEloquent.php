<?php

namespace App\Dominios\Proveedores\Infraestructura;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Proveedores\Aplicacion\EstadoDocumentalDeSujeto;
use App\Dominios\Proveedores\Contratos\DatosPropiosDelProveedor;
use App\Dominios\Proveedores\Contratos\LecturaDeDatosPropiosDelProveedor;
use App\Dominios\Proveedores\Dominio\TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;

/** Implementación Eloquent de {@see LecturaDeDatosPropiosDelProveedor}. */
final class LecturaDeDatosPropiosDelProveedorEloquent implements LecturaDeDatosPropiosDelProveedor
{
    public function __construct(private readonly EstadoDocumentalDeSujeto $documental) {}

    public function de(int $usuarioId): ?DatosPropiosDelProveedor
    {
        $proveedor = Proveedor::query()->where('usuario_titular_id', $usuarioId)->first();

        if ($proveedor !== null) {
            return new DatosPropiosDelProveedor(
                rol: 'titular',
                tipo: $proveedor->tipo->value,
                razonSocial: $proveedor->razon_social,
                documentoFiscal: $proveedor->documento_fiscal,
                estado: $proveedor->estado->value,
                motivoEstado: $this->motivo($proveedor->estado, $proveedor->motivo_estado),
                aprobadoEn: $proveedor->aprobado_en?->toIso8601String(),
                documentosFaltantes: $this->documental->faltantes(TipoSujeto::Proveedor->value, $proveedor->id),
            );
        }

        $operador = Operador::query()->with('proveedor')->where('usuario_id', $usuarioId)->first();

        if ($operador === null) {
            return null;
        }

        // El operador ve su propio estado y el nombre de su proveedor, nunca el documento fiscal de la empresa.
        return new DatosPropiosDelProveedor(
            rol: 'operador',
            tipo: $operador->proveedor->tipo->value,
            razonSocial: $operador->proveedor->razon_social,
            documentoFiscal: null,
            estado: $operador->estado->value,
            motivoEstado: $this->motivo($operador->estado, $operador->motivo_estado),
            aprobadoEn: $operador->aprobado_en?->toIso8601String(),
            documentosFaltantes: $this->documental->faltantes(TipoSujeto::Operador->value, $operador->id),
        );
    }

    private function motivo(EstadoAprobacion $estado, ?string $motivo): ?string
    {
        return $estado === EstadoAprobacion::Aprobado || $estado === EstadoAprobacion::Pendiente ? null : $motivo;
    }
}
