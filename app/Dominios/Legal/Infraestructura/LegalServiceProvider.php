<?php

namespace App\Dominios\Legal\Infraestructura;

use App\Dominios\Legal\Contratos\DocumentosLegalesPublicos;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Cablea el módulo `Legal` (ADR 0099 punto 7, documentos legales versionados): el contrato de lectura pública que
 * `Seguridad` usa para las constancias de aceptación, sin importar el Eloquent de este módulo (ADR 0003, regla 2).
 */
final class LegalServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DocumentosLegalesPublicos::class, DocumentosLegalesPublicosEloquent::class);
    }

    public function boot(): void
    {
        View::addNamespace('legal', app_path('Dominios/Legal/Infraestructura/Http/Views'));
    }
}
