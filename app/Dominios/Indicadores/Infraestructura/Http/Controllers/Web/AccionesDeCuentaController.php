<?php

namespace App\Dominios\Indicadores\Infraestructura\Http\Controllers\Web;

use App\Dominios\Indicadores\Aplicacion\AccionesSobreCuenta;
use App\Dominios\Indicadores\Aplicacion\Indicadores;
use App\Dominios\Indicadores\Contratos\DirectorioDeSujetos;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Indicadores\Dominio\AccionRechazada;
use App\Dominios\Indicadores\Infraestructura\Http\Pestanas;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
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
        private readonly iterable $directorios,
    ) {}

    public function suspender(Request $request, int $usuario): RedirectResponse
    {
        $sujeto = $this->sujeto($request, $usuario);
        $this->exigir($request, self::PERMISO_SUSPENDER[$sujeto->tipo]);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:255'], 'hasta' => ['nullable', 'date', 'after:today']]);
        $hasta = isset($datos['hasta']) ? Carbon::parse($datos['hasta'], 'America/La_Paz')->startOfDay()->utc() : null;

        if (! $this->ficha($sujeto)['suspendible']) {
            return $this->volver($usuario)->withErrors(['estado' => __('indicadores.rechazo.no_suspendible')]);
        }

        return $this->hacer($usuario, 'suspendida', fn () => $this->acciones->suspender($sujeto, $datos['motivo'], $hasta, $this->actor()));
    }

    public function vetar(Request $request, int $usuario): RedirectResponse
    {
        return $this->conMotivo($request, $usuario, 'seguridad.cuenta.vetar', 'vetada', $this->acciones->vetar(...));
    }

    public function quitarVeto(Request $request, int $usuario): RedirectResponse
    {
        return $this->conMotivo($request, $usuario, 'seguridad.cuenta.vetar', 'veto_quitado', $this->acciones->quitarVeto(...));
    }

    public function renovarVeto(Request $request, int $usuario): RedirectResponse
    {
        return $this->conMotivo($request, $usuario, 'seguridad.cuenta.vetar', 'veto_renovado', $this->acciones->renovarVeto(...));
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

        return $this->hacer($usuario, 'mensaje_enviado', fn () => $this->acciones->escribir($sujeto, trim(strip_tags($datos['texto'])), $datos['clave'], $this->actor()));
    }

    /** @param  \Closure(SujetoDelIndicador, string, int): void  $accion */
    private function conMotivo(Request $request, int $usuario, string $permiso, string $aviso, \Closure $accion): RedirectResponse
    {
        $sujeto = $this->sujeto($request, $usuario);
        $this->exigir($request, $permiso);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:255']]);

        return $this->hacer($usuario, $aviso, fn () => $accion($sujeto, $datos['motivo'], $this->actor()));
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
