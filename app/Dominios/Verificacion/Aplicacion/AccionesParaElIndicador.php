<?php

namespace App\Dominios\Verificacion\Aplicacion;

use App\Dominios\Indicadores\Contratos\FuenteDeAcciones;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/** Documentos que subió la persona. */
final class AccionesParaElIndicador implements FuenteDeAcciones
{
    public function ultimaAccion(SujetoDelIndicador $sujeto): ?DateTimeInterface
    {
        $suyos = array_filter(['cliente' => $sujeto->clienteId, 'proveedor' => $sujeto->proveedorId, 'operador' => $sujeto->operadorId]);
        $fechas = [];
        foreach ($suyos as $tipo => $id) {
            // Lo que subió la oficina no es algo que la persona haya hecho.
            $fechas[] = Documento::query()->where('sujeto_tipo', $tipo)->where('sujeto_id', $id)->where('origen_subida', 'usuario')->max('created_at');
        }
        $fechas = array_filter($fechas);

        return $fechas === [] ? null : Carbon::parse(max($fechas));
    }
}
