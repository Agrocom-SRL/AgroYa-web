<?php

namespace App\Dominios\Verificacion\Infraestructura;

use App\Dominios\Verificacion\Aplicacion\CargarDocumento;
use App\Dominios\Verificacion\Aplicacion\EstadoDocumentalDeSujeto;
use App\Dominios\Verificacion\Aplicacion\ItemsDeRevisionDeDocumentosDeFicha;
use App\Dominios\Verificacion\Aplicacion\ListarDocumentosDeSujeto;
use App\Dominios\Verificacion\Aplicacion\RetirarDocumentosDeSujeto;
use App\Dominios\Verificacion\Aplicacion\VersionesDeDocumento;
use App\Dominios\Verificacion\Contratos\CargaDocumentos;
use App\Dominios\Verificacion\Contratos\ItemsDeRevisionDeDocumentosDeSujeto;
use App\Dominios\Verificacion\Contratos\LecturaDocumentos;
use App\Dominios\Verificacion\Contratos\RetiroDeDocumentos;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use App\Dominios\Verificacion\Contratos\VersionesDeDocumentos;
use App\Dominios\Verificacion\Infraestructura\Console\ProcesarVencimientosCommand;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Cablea el módulo `Verificacion` (ADR 0096, F2a y F-A/F-B del ADR 0100): lo que la oficina revisa y aprueba antes
 * de que una cuenta opere. Aloja la bandeja «Cambios de datos», las fotos de dron y, desde la F-A, los documentos
 * de verificación (movidos de `Proveedores`; la F-B renombró su tabla física de `prv_documentos` a `ver_documentos`
 * junto con sus índices, claves foráneas y CHECK). Registra el namespace de vistas `verificacion::` y el comando
 * diario de vencimientos; consulta a `Proveedores`, `Solicitudes`, `Flota` y `Seguridad` solo por su `Contratos/`.
 */
final class VerificacionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CargaDocumentos::class, CargarDocumento::class);
        $this->app->bind(VersionesDeDocumentos::class, VersionesDeDocumento::class);
        $this->app->bind(VerificacionDocumental::class, EstadoDocumentalDeSujeto::class);
        $this->app->bind(LecturaDocumentos::class, ListarDocumentosDeSujeto::class);
        $this->app->bind(RetiroDeDocumentos::class, RetirarDocumentosDeSujeto::class);
        $this->app->bind(ItemsDeRevisionDeDocumentosDeSujeto::class, ItemsDeRevisionDeDocumentosDeFicha::class);
    }

    public function boot(): void
    {
        View::addNamespace('verificacion', app_path('Dominios/Verificacion/Infraestructura/Http/Views'));

        if ($this->app->runningInConsole()) {
            $this->commands([ProcesarVencimientosCommand::class]);
        }
    }
}
