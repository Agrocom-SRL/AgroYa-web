<?php

namespace App\Dominios\Reclamos\Infraestructura;

use App\Dominios\Indicadores\Contratos\IndicadoresDeCuentas;
use App\Dominios\Indicadores\Contratos\RefrescoAlGuardar;
use App\Dominios\Reclamos\Aplicacion\EliminacionDeReclamos;
use App\Dominios\Reclamos\Aplicacion\HechosParaElIndicador;
use App\Dominios\Reclamos\Contratos\ReclamosDelServicio;
use App\Dominios\Reclamos\Infraestructura\Eloquent\Reclamo;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Cablea el módulo `Reclamos` (especificación del marketplace §4.8, ADR 0033 y
 * 0039): el reclamo de un servicio, su mediación y sus reembolsos. Solo registra el
 * namespace de vistas `reclamos::`: lee y mueve la solicitud por los contratos de
 * `Solicitudes`, que ese módulo enlaza.
 */
final class ReclamosServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(HechosParaElIndicador::class, 'indicadores.hechos');
        // Eliminación de cuenta (ADR 0047): un reclamo abierto la impide; Seguridad lo recibe por tag.
        $this->app->tag(EliminacionDeReclamos::class, 'eliminacion.participantes');

        // Lo que Negociación lee de los reclamos para la lectura del chat por el personal y la retención (ADR 0047).
        $this->app->bind(ReclamosDelServicio::class, ReclamosDelServicioEloquent::class);
    }

    public function boot(): void
    {
        Reclamo::saved(static function (Reclamo $reclamo): void {
            [$cliente, $proveedor] = [$reclamo->cliente_id, $reclamo->proveedor_id];
            RefrescoAlGuardar::despues(static function (IndicadoresDeCuentas $i) use ($cliente, $proveedor): void {
                $i->refrescarEntidad('cliente', $cliente);
                if ($proveedor !== null) {
                    $i->refrescarEntidad('proveedor', $proveedor);
                }
            });
        });
        View::addNamespace('reclamos', app_path('Dominios/Reclamos/Infraestructura/Http/Views'));
    }
}
