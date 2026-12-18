<?php

namespace App\Dominios\Verificacion\Infraestructura;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Cablea el módulo `Verificacion` (ADR 0096, F2a): lo que la oficina revisa y aprueba antes de que una cuenta opere.
 * Hoy aloja la bandeja «Cambios de datos» y registra el namespace de vistas `verificacion::`; consulta a Seguridad
 * solo por su `Contratos/`.
 */
final class VerificacionServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        View::addNamespace('verificacion', app_path('Dominios/Verificacion/Infraestructura/Http/Views'));
    }
}
