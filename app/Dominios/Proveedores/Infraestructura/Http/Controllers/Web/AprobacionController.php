<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionPropia;
use App\Dominios\Compartido\Dominio\Excepciones\DocumentosIncompletos;
use App\Dominios\Compartido\Dominio\Excepciones\EsperaInvalida;
use App\Dominios\Compartido\Dominio\Excepciones\MotivoRequerido;
use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Proveedores\Aplicacion\CambiarEsperaDeSujeto;
use App\Dominios\Proveedores\Aplicacion\ResolverAprobacion;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\ResolverAprobacionRequest;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * `POST /panel/{proveedores|operadores}/{id}/resolver`: aprobar,
 * rechazar, suspender, rehabilitar o dar de baja, con motivo donde corresponde
 * (ADR 0032). El permiso es por entidad y por acción y se verifica contra el
 * ROL ACTIVO; la transición la valida {@see ResolverAprobacion}, nunca esta
 * pantalla.
 */
final class AprobacionController
{
    use ArmaFichasDeAprobacion;

    private const PERMISO_POR_SUJETO = [
        'proveedor' => 'proveedores.proveedor',
        'operador' => 'proveedores.operador',
    ];

    private const RUTA_LISTADO_POR_SUJETO = [
        'proveedor' => 'panel.cuentas.proveedores.index',
        'operador' => 'panel.cuentas.operadores.index',
    ];

    private const RUTA_POR_SUJETO = [
        'proveedor' => 'panel.cuentas.proveedores.show',
        'operador' => 'panel.cuentas.operadores.show',
    ];

    public function __construct(
        private readonly AutorizacionPanelWeb $autorizacion,
        private readonly ResolverAprobacion $resolver,
        private readonly CambiarEsperaDeSujeto $espera,
    ) {}

    public function proveedor(ResolverAprobacionRequest $request, int $id): RedirectResponse
    {
        return $this->resolver($request, TipoSujeto::Proveedor, $id);
    }

    public function operador(ResolverAprobacionRequest $request, int $id): RedirectResponse
    {
        return $this->resolver($request, TipoSujeto::Operador, $id);
    }

    public function esperaProveedor(Request $request, int $id): RedirectResponse
    {
        return $this->espera($request, TipoSujeto::Proveedor, $id);
    }

    public function esperaOperador(Request $request, int $id): RedirectResponse
    {
        return $this->espera($request, TipoSujeto::Operador, $id);
    }

    /**
     * `POST /panel/{proveedores|operadores}/{id}/espera`: pone o quita la cuenta de espera, con motivo obligatorio (ADR 0066). Es una decisión de
     * quien puede suspender al sujeto: no se agrega un permiso nuevo.
     */
    private function espera(Request $request, TipoSujeto $tipo, int $id): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_POR_SUJETO[$tipo->value].'.suspender'), 403);

        $datos = $request->validate([
            'accion' => ['required', 'in:poner,quitar'],
            'motivo' => ['required', 'string', 'max:255'],
        ]);

        $volver = redirect()->route(self::RUTA_POR_SUJETO[$tipo->value], $id);

        try {
            $datos['accion'] === 'poner'
                ? $this->espera->poner($tipo, $id, $datos['motivo'], (int) Auth::guard('interno')->id())
                : $this->espera->quitar($tipo, $id, $datos['motivo'], (int) Auth::guard('interno')->id());
        } catch (EsperaInvalida $excepcion) {
            return $volver->withErrors(['aprobacion' => $excepcion->getMessage()]);
        }

        return $volver->with('estado', __('proveedores.aprobacion.espera.'.$datos['accion']));
    }

    private function resolver(ResolverAprobacionRequest $request, TipoSujeto $tipo, int $id): RedirectResponse
    {
        $accion = AccionAprobacion::from($request->validated('accion'));
        $permiso = self::PERMISO_POR_SUJETO[$tipo->value].'.'.self::permisoDeAccion($accion);

        abort_unless($this->autorizacion->tienePermiso($request, $permiso), 403);

        // Desde una fila del listado se vuelve al listado, con sus filtros; desde la ficha, a la ficha.
        $volver = $request->input('desde') === 'listado'
            ? redirect()->to(url()->previous(route(self::RUTA_LISTADO_POR_SUJETO[$tipo->value])))
            : redirect()->route(self::RUTA_POR_SUJETO[$tipo->value], $id);

        try {
            $this->resolver->ejecutar(
                $tipo,
                $id,
                $accion,
                (int) Auth::guard('interno')->id(),
                $request->validated('motivo'),
                motivoDeLaOficina: $tipo === TipoSujeto::Operador ? $request->validated('motivo_oficina') : null,
            );
        } catch (TransicionDeAprobacionInvalida|MotivoRequerido|DocumentosIncompletos|AprobacionPropia $excepcion) {
            return $volver->withErrors(['aprobacion' => $excepcion->getMessage()]);
        }

        return $volver->with('estado', __('proveedores.aprobacion.resuelta.'.$accion->value));
    }
}
