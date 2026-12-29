<?php

namespace App\Dominios\Calificaciones\Infraestructura;

use App\Dominios\Calificaciones\Aplicacion\CalcularCumplimiento;
use App\Dominios\Calificaciones\Aplicacion\ConductaDeLaCuenta;
use App\Dominios\Calificaciones\Aplicacion\ConfirmarPenalizacionesPorConservarCuenta;
use App\Dominios\Calificaciones\Aplicacion\ConsultarEstadoDeCalificacionDeLasSolicitudes;
use App\Dominios\Calificaciones\Aplicacion\EliminacionDeCalificaciones;
use App\Dominios\Calificaciones\Aplicacion\EliminacionDePenalizaciones;
use App\Dominios\Calificaciones\Aplicacion\HechosParaElIndicador;
use App\Dominios\Calificaciones\Aplicacion\PenalizarRescision;
use App\Dominios\Calificaciones\Aplicacion\ReincidenciaDeLaCuenta;
use App\Dominios\Calificaciones\Contratos\CumplimientoDeLasPartes;
use App\Dominios\Calificaciones\Contratos\EstadoDeCalificacionDeLasSolicitudes;
use App\Dominios\Calificaciones\Contratos\PenalizacionesPorRescision;
use App\Dominios\Calificaciones\Contratos\PuntajesDelClienteEnSolicitudes;
use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Calificacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\PenalizacionResolucion;
use App\Dominios\Indicadores\Contratos\FuenteDeCalificaciones;
use App\Dominios\Indicadores\Contratos\HistorialDeCuenta;
use App\Dominios\Indicadores\Contratos\IndicadoresDeCuentas;
use App\Dominios\Indicadores\Contratos\PendientesDeModeracion;
use App\Dominios\Indicadores\Contratos\RefrescoAlGuardar;
use App\Dominios\Seguridad\Contratos\ConfirmacionDePenalizacionesPorEliminacion;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * Cablea el módulo `Calificaciones` (especificación del marketplace §4.7, ADR 0031
 * y 0039): la calificación bidireccional de cada servicio completado, su
 * moderación y la reputación que de ella se deriva. Solo registra el namespace de
 * vistas `calificaciones::`: lee los demás módulos por sus contratos, que ellos
 * mismos enlazan.
 */
final class CalificacionesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(HechosParaElIndicador::class, 'indicadores.hechos');
        $this->app->bind(HistorialDeCuenta::class, ConductaDeLaCuenta::class);
        $this->app->bind(PendientesDeModeracion::class, ConductaDeLaCuenta::class);
        $this->app->bind(FuenteDeCalificaciones::class, HechosParaElIndicador::class);
        // Eliminación de cuenta (ADR 0047): lo que este módulo aporta; Seguridad lo recibe por tag.
        $this->app->tag(EliminacionDePenalizaciones::class, 'eliminacion.participantes');
        $this->app->tag(EliminacionDeCalificaciones::class, 'eliminacion.participantes');

        $this->app->bind(PenalizacionesPorRescision::class, PenalizarRescision::class);
        $this->app->bind(ConfirmacionDePenalizacionesPorEliminacion::class, ConfirmarPenalizacionesPorConservarCuenta::class);
        $this->app->bind(RestriccionesDeCuenta::class, ReincidenciaDeLaCuenta::class);
        $this->app->bind(CumplimientoDeLasPartes::class, CalcularCumplimiento::class);
        $this->app->bind(EstadoDeCalificacionDeLasSolicitudes::class, ConsultarEstadoDeCalificacionDeLasSolicitudes::class);
        $this->app->bind(PuntajesDelClienteEnSolicitudes::class, PuntajesDelClienteEnSolicitudesEloquent::class);
    }

    public function boot(): void
    {
        // El indicador de color (ADR 0111) se recalcula cuando cambia uno de sus hechos.
        Penalizacion::saved(static function (Penalizacion $p): void {
            if ($p->cuenta_usuario_id !== null) {
                $usuarioId = $p->cuenta_usuario_id;
                RefrescoAlGuardar::despues(static fn (IndicadoresDeCuentas $i) => $i->refrescar($usuarioId));
            }
        });
        PenalizacionResolucion::saved(static function (PenalizacionResolucion $r): void {
            $usuarioId = Penalizacion::query()->whereKey($r->getAttribute('penalizacion_id'))->value('cuenta_usuario_id');
            if ($usuarioId !== null) {
                RefrescoAlGuardar::despues(static fn (IndicadoresDeCuentas $i) => $i->refrescar((int) $usuarioId));
            }
        });
        Calificacion::saved(static function (Calificacion $c): void {
            [$entidad, $id] = [$c->sujeto_tipo->value, $c->sujeto_id];
            RefrescoAlGuardar::despues(static fn (IndicadoresDeCuentas $i) => $i->refrescarEntidad($entidad, $id));
        });
        View::addNamespace('calificaciones', app_path('Dominios/Calificaciones/Infraestructura/Http/Views'));
    }
}
