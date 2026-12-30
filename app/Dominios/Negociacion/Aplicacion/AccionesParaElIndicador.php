<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Indicadores\Contratos\FuenteDeAcciones;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Mensaje;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/** Mensajes propios y ofertas del proveedor titular. */
final class AccionesParaElIndicador implements FuenteDeAcciones
{
    public function ultimaAccion(SujetoDelIndicador $sujeto): ?DateTimeInterface
    {
        $fechas = array_filter([
            Mensaje::query()->where('autor_usuario_id', $sujeto->usuarioId)->max('created_at'),
            $sujeto->proveedorId === null
                ? null
                : Oferta::query()->where('proveedor_id', $sujeto->proveedorId)->where('autor', 'proveedor')->max('created_at'),
        ]);

        return $fechas === [] ? null : Carbon::parse(max($fechas));
    }
}
