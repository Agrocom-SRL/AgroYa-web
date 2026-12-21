<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\OrigenCambio;
use App\Dominios\Proveedores\Contratos\ReaccionADocumentoDeSujeto;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\HistorialEstado;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;

/**
 * Lo que la aprobación de un proveedor o de un operador hace sola cuando cambia su documentación (ADR 0032, puntos
 * 3 y 4): antes de la F-A del ADR 0100 esto vivía dentro de `Verificacion\Aplicacion\RevisarDocumento` y
 * `ProcesarVencimientos`, con una llamada directa a {@see ResolverAprobacion}; al mudarse esas dos clases a
 * `Verificacion`, la reacción de este módulo pasa a pedirse por este contrato, sin que `Verificacion` conozca
 * `prv_proveedores` ni `prv_operadores`. Dron y cliente no son de este módulo: no hace nada.
 */
final class ReaccionDeAprobacionADocumentos implements ReaccionADocumentoDeSujeto
{
    public function __construct(
        private readonly VerificacionDocumental $documentos,
        private readonly ResolverAprobacion $aprobacion,
    ) {}

    public function alAprobarSinReemplazo(string $sujetoTipo, int $sujetoId): void
    {
        $tipo = TipoSujetoProveedor::tryFrom($sujetoTipo);

        if ($tipo === null) {
            return;
        }

        $ultimo = HistorialEstado::query()
            ->where('sujeto_tipo', $tipo->value)
            ->where('sujeto_id', $sujetoId)
            ->orderByDesc('id')
            ->first();

        $suspendidoPorElSistema = $ultimo !== null
            && $ultimo->estado_nuevo === EstadoAprobacion::Suspendido
            && $ultimo->origen === OrigenCambio::Sistema;

        if (! $suspendidoPorElSistema) {
            return;
        }

        if ($this->documentos->faltantes($sujetoTipo, $sujetoId) !== []) {
            return;
        }

        $this->aprobacion->ejecutar($tipo, $sujetoId, AccionAprobacion::Rehabilitar, null, null, OrigenCambio::Sistema);
    }

    public function alVencer(string $sujetoTipo, int $sujetoId, string $tipoDocumento, string $motivo): bool
    {
        $tipo = TipoSujetoProveedor::tryFrom($sujetoTipo);

        if ($tipo === null) {
            return false;
        }

        $estado = match ($tipo) {
            TipoSujetoProveedor::Proveedor => Proveedor::query()->find($sujetoId)?->estado,
            TipoSujetoProveedor::Operador => Operador::query()->find($sujetoId)?->estado,
        };

        if ($estado !== EstadoAprobacion::Aprobado) {
            return false;
        }

        if (! in_array($tipoDocumento, $this->documentos->faltantes($sujetoTipo, $sujetoId), true)) {
            return false;
        }

        $this->aprobacion->ejecutar($tipo, $sujetoId, AccionAprobacion::Suspender, null, $motivo, OrigenCambio::Sistema);

        return true;
    }
}
