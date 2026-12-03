<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosSitio;

/**
 * Guarda los datos públicos de la empresa (Sistema › Datos de la empresa) en
 * la única fila de `sec_datos_sitio` y olvida la caché que lee el sitio, para
 * que el cambio se vea en la próxima visita. Un campo vacío se guarda como
 * `null`: el sitio oculta esa línea.
 */
final class GuardarDatosSitio
{
    public function __construct(private readonly DatosPublicosDeLaEmpresa $datosPublicos) {}

    /** @param  array<string, mixed>  $datos */
    public function ejecutar(array $datos): SecDatosSitio
    {
        $fila = SecDatosSitio::query()->first() ?? new SecDatosSitio;

        foreach (SecDatosSitio::CAMPOS as $campo) {
            $valor = $datos[$campo] ?? null;
            $fila->{$campo} = is_string($valor) && trim($valor) !== '' ? trim($valor) : null;
        }

        $fila->save();

        $this->datosPublicos->olvidar();

        return $fila;
    }
}
