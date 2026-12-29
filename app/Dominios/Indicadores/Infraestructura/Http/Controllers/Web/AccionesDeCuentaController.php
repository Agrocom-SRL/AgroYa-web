<?php

namespace App\Dominios\Indicadores\Infraestructura\Http\Controllers\Web;

use App\Dominios\Indicadores\Aplicacion\AccionesSobreCuenta;
use App\Dominios\Indicadores\Aplicacion\Indicadores;
use App\Dominios\Indicadores\Contratos\DirectorioDeSujetos;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Indicadores\Dominio\AccionRechazada;
use App\Dominios\Indicadores\Infraestructura\Http\Pestanas;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

final class AccionesDeCuentaController
{
    private const PERMISO_SUSPENDER = [
        'cliente' => 'solicitudes.cliente.suspender',
        'operador' => 'proveedores.operador.suspender',
    ];

    /** @param  iterable<DirectorioDeSujetos>  $directorios */
    public function __construct(
        private readonly AutorizacionPanelWeb $autorizacion,
        private readonly AccionesSobreCuenta $acciones,
        private readonly Indicadores $indicadores,
        private readonly Pestanas $pestanas,
        private readonly VetosDeCuentas $vetos,
        private readonly iterable $directorios,
    ) {}

    public function suspender(Request $request, int $usuario): RedirectResponse
    {
        $sujeto = $this->sujeto($request, $usuario);
        $this->exigir($request, self::PERMISO_SUSPENDER[$sujeto->tipo]);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:255'], 'hasta' => ['nullable', 'date', 'after:'.Carbon::now('America/La_Paz')->toDateString()]]);
        $hasta = isset($datos['hasta']) ? Carbon::parse($datos['hasta'], 'America/La_Paz')->startOfDay()->utc() : null;

        if (! $this->ficha($sujeto)['suspendible']) {
            return $this->volver($usuario)->withErrors(['estado' => __('indicadores.rechazo.no_suspendible')]);
        }

        return $this->hacer($usuario, 'suspendida', fn () => $this->acciones->suspender($sujeto, $datos['motivo'], $hasta, $this->actor()));
    }

    public function vetar(Request $request, int $usuario): RedirectResponse
    {
        $sujeto = $this->sujeto($request, $usuario);
        $this->exigir($request, 'seguridad.cuenta.vetar');
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:255'], 'tambien_otra' => ['nullable', 'boolean']]);
        $sujetos = [$sujeto];
        $otra = ($datos['tambien_otra'] ?? false) ? $this->vetos->otraCuenta($usuario) : null;

        if ($otra !== null) {
            $sujetos[] = $this->sujeto($request, $otra);
        }

        return $this->hacer($usuario, 'vetada', fn () => $this->acciones->vetar($sujetos, $datos['motivo'], $this->actor()));
    }

    public function quitarVeto(Request $request, int $usuario): RedirectResponse
    {
        return $this->sobreElVeto($request, $usuario, 'veto_quitado', $this->acciones->quitarVeto(...));
    }

    public function renovarVeto(Request $request, int $usuario): RedirectResponse
    {
        return $this->sobreElVeto($request, $usuario, 'veto_renovado', $this->acciones->renovarVeto(...));
    }

    /**
     * No necesita la ficha: la cuenta vetada puede estar eliminada. Vuelve a donde estaba el botón.
     *
     * @param  \Closure(int, string, int): void  $accion
     */
    private function sobreElVeto(Request $request, int $usuario, string $aviso, \Closure $accion): RedirectResponse
    {
        abort_if($this->pestanas->tipos($request) === [], 403);
        $this->exigir($request, 'seguridad.cuenta.vetar');
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:255']]);

        try {
            $accion($usuario, $datos['motivo'], $this->actor());
        } catch (AccionRechazada $rechazo) {
            return back()->withErrors(['estado' => $rechazo->getMessage()]);
        }

        return back()->with('estado', __('indicadores.hecho_accion.'.$aviso));
    }

    public function eliminar(Request $request, int $usuario): RedirectResponse
    {
        $sujeto = $this->sujeto($request, $usuario);
        $this->exigir($request, 'seguridad.cuenta.eliminar');
        $nombre = $this->ficha($sujeto)['nombre'];
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:255'], 'nombre' => ['required', 'string', Rule::in([$nombre])]]);
        $nivel = (string) ($this->indicadores->deFicha($usuario)['nivel'] ?? '');

        try {
            $this->acciones->eliminar($sujeto, $nivel, $datos['motivo'], $this->actor());
        } catch (AccionRechazada $rechazo) {
            return $this->volver($usuario)->withErrors(['estado' => $rechazo->getMessage()]);
        }

        return redirect()->route('panel.calificaciones.usuarios')->with('estado', __('indicadores.hecho_accion.eliminada'));
    }

    public function escribir(Request $request, int $usuario): RedirectResponse
    {
        $sujeto = $this->sujeto($request, $usuario);
        $this->exigir($request, 'seguridad.cuenta.escribir');
        $datos = $request->validate(['texto' => ['required', 'string', 'max:500'], 'clave' => ['required', 'uuid']]);

        return $this->hacer($usuario, 'mensaje_enviado', fn () => $this->acciones->escribir($sujeto, $datos['texto'], $datos['clave'], $this->actor()));
    }

    private function hacer(int $usuario, string $aviso, \Closure $accion): RedirectResponse
    {
        try {
            $accion();
        } catch (AccionRechazada $rechazo) {
            return $this->volver($usuario)->withErrors(['estado' => $rechazo->getMessage()]);
        }

        return $this->volver($usuario)->with('estado', __('indicadores.hecho_accion.'.$aviso));
    }

    private function volver(int $usuario): RedirectResponse
    {
        return redirect()->route('panel.calificaciones.usuarios.show', $usuario);
    }

    private function sujeto(Request $request, int $usuario): SujetoDelIndicador
    {
        foreach ($this->directorios as $directorio) {
            $sujeto = $directorio->sujeto($usuario);
            if ($sujeto !== null) {
                // Solo sobre las cuentas que el rol puede ver en la sección.
                abort_unless(in_array($sujeto->tipo, $this->pestanas->tipos($request), true), 403);

                return $sujeto;
            }
        }

        abort(404);
    }

    /** @return array{id: int, nombre: string, suspendible: bool} */
    private function ficha(SujetoDelIndicador $sujeto): array
    {
        foreach ($this->directorios as $directorio) {
            if ($directorio->tipo() === $sujeto->tipo) {
                return $directorio->fichas([$sujeto->usuarioId])[$sujeto->usuarioId];
            }
        }

        abort(404);
    }

    private function exigir(Request $request, string $permiso): void
    {
        abort_unless($this->autorizacion->tienePermiso($request, $permiso), 403);
    }

    private function actor(): int
    {
        return (int) Auth::guard('interno')->id();
    }
}
