<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Notificaciones\Contratos\RedaccionDeAvisos;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Proveedores\Contratos\NombreVisibleDelProveedor;
use Illuminate\Support\Facades\DB;

/**
 * Los avisos que nombran a la cuenta como proveedor: el de cada oferta y el de la adjudicación. En un `tercero` el nombre
 * visible es el de la persona que opera ESA oferta ({@see NombreVisibleDelProveedor}), así que solo se redactan las suyas y
 * nunca las que nombran a otro integrante. Se decide por los ids, sin buscar textos.
 */
final class RedactarAvisosDelProveedor
{
    public function __construct(
        private readonly RedaccionDeAvisos $avisos,
        private readonly LecturaProveedores $proveedores,
        private readonly NombreVisibleDelProveedor $nombreVisible,
        private readonly LecturaIntegrantesDeEquipo $equipos,
    ) {}

    public function ejecutar(int $usuarioId): void
    {
        $ids = DB::table('prv_proveedores')->where('usuario_titular_id', $usuarioId)->pluck('id')
            ->merge(DB::table('prv_operadores')->where('usuario_id', $usuarioId)->pluck('proveedor_id'))
            ->unique();

        foreach ($ids as $proveedorId) {
            $proveedor = $this->proveedores->proveedor((int) $proveedorId);

            if ($proveedor === null || ($proveedor->tipo !== 'tercero' && $proveedor->usuarioTitularId !== $usuarioId)) {
                continue;
            }

            $ofertas = DB::table('neg_ofertas')->where('proveedor_id', $proveedor->id)->get(['id', 'solicitud_id', 'estado', 'equipo_id']);

            if ($proveedor->tipo === 'tercero') {
                $ofertas = $ofertas->filter(function (object $oferta) use ($proveedor, $usuarioId): bool {
                    $operadorId = $oferta->equipo_id === null ? null : $this->equipos->integrantes((int) $oferta->equipo_id)?->operadorId;

                    return $this->nombreVisible->operadorVisible($proveedor, $operadorId)?->usuarioId === $usuarioId;
                });
            }

            $this->avisos->deOfertas($ofertas->map(static fn (object $o): int => (int) $o->id)->values()->all());
            $this->avisos->delProveedorAdjudicado($ofertas->where('estado', EstadoOferta::Aceptada->value)->map(static fn (object $o): int => (int) $o->solicitud_id)->values()->all());
        }
    }
}
