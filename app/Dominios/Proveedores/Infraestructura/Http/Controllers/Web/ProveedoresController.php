<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Compartido\Infraestructura\Busqueda\BusquedaTexto;
use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Proveedores\Aplicacion\CambiarCelularDeProveedorOOperador;
use App\Dominios\Proveedores\Aplicacion\CambiarCorreoDeProveedorOOperador;
use App\Dominios\Proveedores\Aplicacion\RegistrarProveedor;
use App\Dominios\Proveedores\Dominio\Excepciones\RegistroDuplicado;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\HistorialEstado;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarProveedorDesdePanelRequest;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\CambioDeCelular;
use App\Dominios\Seguridad\Contratos\CambioDeCorreo;
use App\Dominios\Seguridad\Contratos\CuentaDuplicada;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Verificacion\Contratos\ItemsDeRevisionDeDocumentosDeSujeto;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * `GET /panel/cuentas/proveedores` y `GET /panel/cuentas/proveedores/{proveedor}`: la cola de
 * proveedores y su ficha de revisión (ADR 0032). Cuatro estados de aprobación
 * y tres tipos; la ficha reúne datos, documentos, personal, flota e historial,
 * y ofrece las acciones de aprobación que el rol activo puede hacer.
 *
 * También el alta a mano para quien llega a la oficina (`GET /panel/cuentas/operadores/crear`,
 * `POST /panel/cuentas/operadores`; las rutas viejas bajo `/panel/cuentas/proveedores` solo
 * redirigen, salvo el `POST`, que sigue aceptando): reutiliza {@see RegistrarProveedor}, deja al
 * proveedor `pendiente` y a quien lo registró como autor, que no podrá aprobarlo.
 *
 * Gateada por `proveedores.proveedor.ver`; el alta, por `proveedores.proveedor.crear`, y el cambio del celular
 * del titular (`POST /panel/cuentas/proveedores/{proveedor}/celular`, ADR 0082, enmienda del 2026-12-16), por
 * `proveedores.proveedor.cambiar_celular`,
 * verificados DENTRO del controlador contra el ROL ACTIVO (invariante 10).
 */
final class ProveedoresController
{
    use ArmaFichasDeAprobacion;

    private const PERMISO_VER = 'proveedores.proveedor.ver';

    private const PERMISO_CREAR = RegistrarProveedorDesdePanelRequest::PERMISO;

    private const PERMISO_CAMBIAR_CELULAR = 'proveedores.proveedor.cambiar_celular';

    private const PERMISO_CAMBIAR_CORREO = 'proveedores.proveedor.cambiar_correo';

    public function __construct(private readonly AutorizacionPanelWeb $autorizacion) {}

    public function index(Request $request, LecturaCuentas $cuentas): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $busqueda = TextoDeFiltro::de($request, 'q');
        $estado = EstadoAprobacion::tryFrom(TextoDeFiltro::de($request, 'estado'));
        $tipo = TipoProveedor::tryFrom(TextoDeFiltro::de($request, 'tipo'));

        $proveedores = Proveedor::query()
            ->when($busqueda !== '', fn ($consulta) => BusquedaTexto::aplicar($consulta, ['razon_social', 'documento_fiscal'], $busqueda))
            ->when($estado !== null, fn ($consulta) => $consulta->where('estado', $estado->value))
            ->when($tipo !== null, fn ($consulta) => $consulta->where('tipo', $tipo->value))
            // La cola de revisión primero: los pendientes más antiguos arriba.
            ->orderByRaw("CASE estado WHEN 'pendiente' THEN 0 WHEN 'aprobado' THEN 1 WHEN 'suspendido' THEN 2 ELSE 3 END")
            ->orderBy('created_at')
            ->paginate(15)
            ->withQueryString();

        return view('proveedores::pages.proveedores.index', [
            ...$this->autorizacion->cascara($request),
            'proveedores' => $proveedores,
            'titulares' => $cuentas->porIds($proveedores->getCollection()->pluck('usuario_titular_id')->filter()->all()),
            'filtros' => ['q' => $busqueda, 'estado' => $estado?->value, 'tipo' => $tipo?->value],
            'estadosFiltro' => EstadoAprobacion::cases(),
            'tiposFiltro' => TipoProveedor::cases(),
            'puedeCrear' => $this->autorizacion->tienePermiso($request, self::PERMISO_CREAR),
            'accionesPorEstado' => $this->accionesPorEstado($request, $this->autorizacion, 'proveedores.proveedor'),
        ]);
    }

    /**
     * `GET /panel/cuentas/proveedores/crear`: el formulario de alta a mano. Decisión del dueño (2026-12-21, ADR
     * 0101): el panel ya no ofrece `tercero` (no nacen más empresas con varios operadores) — toda alta es
     * `independiente`, su propio operador. `propio` (Agrocom) no se da de alta por este formulario.
     */
    public function create(Request $request): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_CREAR), 403);

        return view('proveedores::pages.proveedores.create', [
            ...$this->autorizacion->cascara($request),
            'tipos' => [TipoProveedor::Independiente],
        ]);
    }

    /**
     * `POST /panel/cuentas/proveedores`: registra al proveedor (y, si es independiente, a su operador)
     * con el mismo caso de uso que el registro de la app. Queda `pendiente`: otra persona de
     * la oficina lo aprueba, con sus documentos.
     */
    public function store(RegistrarProveedorDesdePanelRequest $request, RegistrarProveedor $registrar): RedirectResponse
    {
        // El nombre completo y la razón social (ya no se piden en este formulario, ADR 0101) los arma
        // RegistrarProveedor::ejecutar() a partir de nombres + apellidos — no este controlador.
        $datos = $request->validated();
        $datos['registrado_por'] = (int) Auth::guard('interno')->id();

        try {
            $proveedor = $registrar->ejecutar($datos);
        } catch (CuentaYaRegistrada) {
            // El mensaje de la excepción le habla a quien se registra en la app; la oficina lee el suyo.
            return redirect()->back()->withInput()->withErrors(['estado' => __('proveedores.alta_manual.ya_registrado')]);
        } catch (CuentaDuplicada|RegistroDuplicado $excepcion) {
            return redirect()->back()->withInput()->withErrors(['estado' => $excepcion->getMessage()]);
        }

        // A la ficha del operador (toda alta del panel es independiente, su propio operador, ADR 0101):
        // directo, sin pasar por el salto 301 de la ficha vieja de Proveedores (F5, ADR 0096).
        $operador = $proveedor->operadores()->firstOrFail();

        return redirect()->route('panel.cuentas.operadores.show', $operador)->with('estado', __('proveedores.alta_manual.registrado'));
    }

    public function show(
        Request $request,
        Proveedor $proveedor,
        LecturaCuentas $cuentas,
        LecturaEquipos $equipos,
        VerificacionDocumental $estadoDocumental,
        ItemsDeRevisionDeDocumentosDeSujeto $itemsDeRevision,
        CambioDeCelular $celular,
        CambioDeCorreo $correo,
    ): View {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $cascara = $this->autorizacion->cascara($request);

        $titular = $proveedor->usuario_titular_id === null ? null : ($cuentas->porIds([$proveedor->usuario_titular_id])[$proveedor->usuario_titular_id] ?? null);

        $operadores = Operador::query()->where('proveedor_id', $proveedor->id)->orderBy('id')->get();
        $nombres = $cuentas->porIds($operadores->pluck('usuario_id')->all());

        $historial = HistorialEstado::query()
            ->where('sujeto_tipo', TipoSujeto::Proveedor->value)
            ->where('sujeto_id', $proveedor->id)
            ->orderByDesc('id')
            ->get();

        $documentos = $this->documentosDe(TipoSujeto::Proveedor, $proveedor->id);
        $puedeRevisarDocumentos = $this->autorizacion->tienePermiso($request, 'verificacion.documento.revisar');

        return view('proveedores::pages.proveedores.show', [
            ...$cascara,
            'proveedor' => $proveedor,
            'espera' => $proveedor->usuario_titular_id === null ? null : $this->datosDeEspera($request, $this->autorizacion, $cuentas, $proveedor, 'proveedores.proveedor.suspender', route('panel.cuentas.proveedores.espera', $proveedor)),
            'titular' => $titular,
            'operadores' => $operadores,
            'nombres' => $nombres,
            'documentos' => $documentos,
            'itemsDocumentos' => $itemsDeRevision->deFicha($documentos, $puedeRevisarDocumentos, $this->autorizacion->tienePermiso($request, 'verificacion.documento.descargar')),
            'documentosFaltantes' => array_map(
                static fn (string $tipo): TipoDocumento => TipoDocumento::from($tipo),
                $estadoDocumental->faltantes(TipoSujeto::Proveedor->value, $proveedor->id),
            ),
            'aptoParaOfertas' => $equipos->tieneEquipoApto($proveedor->id),
            'acciones' => $this->accionesOfrecidas($request, $this->autorizacion, 'proveedores.proveedor', $proveedor->estado),
            'puedeRevisarDocumentos' => $puedeRevisarDocumentos,
            'puedeVerDocumentos' => $this->autorizacion->tienePermiso($request, 'verificacion.documento.ver'),
            'puedeRegistrarDron' => $this->autorizacion->tienePermiso($request, 'flota.dron.crear'),
            // Si lo cargó la oficina (no su propia cuenta), quién fue: esa persona no lo puede aprobar.
            'registradoPor' => $proveedor->created_by !== null && $proveedor->created_by !== $proveedor->usuario_titular_id
                ? ($cuentas->porIds([$proveedor->created_by])[$proveedor->created_by]->nombre ?? null)
                : null,
            'puedeVerOperadores' => $this->autorizacion->tienePermiso($request, 'proveedores.operador.ver'),
            'lineaDeTiempo' => $this->lineaDeTiempo($historial, $cuentas, $cascara['zonaHoraria'] ?? null),
            'celular' => $proveedor->usuario_titular_id !== null && $this->autorizacion->tienePermiso($request, self::PERMISO_CAMBIAR_CELULAR)
                ? ['actual' => $celular->actual($proveedor->usuario_titular_id), 'url' => route('panel.cuentas.proveedores.celular', $proveedor)]
                : null,
            'correo' => $proveedor->usuario_titular_id !== null && $this->autorizacion->tienePermiso($request, self::PERMISO_CAMBIAR_CORREO)
                ? ['actual' => $correo->actual($proveedor->usuario_titular_id), 'url' => route('panel.cuentas.proveedores.correo', $proveedor)]
                : null,
        ]);
    }

    /**
     * `POST /panel/cuentas/proveedores/{proveedor}/celular`: la oficina carga o corrige el celular con el que el titular entra
     * a su app (ADR 0082, enmienda del 2026-12-16). Queda sin verificar y se cierran sus sesiones abiertas.
     */
    public function cambiarCelular(Request $request, Proveedor $proveedor, CambiarCelularDeProveedorOOperador $cambiar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_CAMBIAR_CELULAR), 403);

        $telefono = (string) $request->validate([
            'telefono' => ['required', 'string', 'max:30', ReglasDeContacto::reglaTelefono()],
        ])['telefono'];

        if ($proveedor->usuario_titular_id === null) {
            return redirect()->route('panel.cuentas.proveedores.show', $proveedor)->withErrors(['telefono' => __('proveedores.celular.sin_titular')]);
        }

        try {
            $cambio = $cambiar->deProveedor($proveedor->id, $telefono);
        } catch (CuentaYaRegistrada) {
            return redirect()->route('panel.cuentas.proveedores.show', $proveedor)->withInput()->withErrors(['telefono' => __('proveedores.celular.ya_registrado_proveedor')]);
        }

        return redirect()->route('panel.cuentas.proveedores.show', $proveedor)
            ->with('estado', __($cambio ? 'proveedores.celular.cambiado' : 'proveedores.celular.sin_cambios'));
    }

    /**
     * `POST /panel/cuentas/proveedores/{proveedor}/correo`: la oficina carga o corrige el correo con el que el titular entra
     * a su app (acompaña al ADR 0089: acceso solo con el código por correo). Queda sin verificar y
     * se cierran sus sesiones abiertas.
     */
    public function cambiarCorreo(Request $request, Proveedor $proveedor, CambiarCorreoDeProveedorOOperador $cambiar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_CAMBIAR_CORREO), 403);

        $correo = (string) $request->validate([
            'correo' => ['required', 'string', 'email:rfc', 'max:150'],
        ])['correo'];

        if ($proveedor->usuario_titular_id === null) {
            return redirect()->route('panel.cuentas.proveedores.show', $proveedor)->withErrors(['correo' => __('proveedores.correo.sin_titular')]);
        }

        try {
            $cambio = $cambiar->deProveedor($proveedor->id, $correo);
        } catch (CuentaYaRegistrada) {
            return redirect()->route('panel.cuentas.proveedores.show', $proveedor)->withInput()->withErrors(['correo' => __('proveedores.correo.ya_registrado_proveedor')]);
        }

        return redirect()->route('panel.cuentas.proveedores.show', $proveedor)
            ->with('estado', __($cambio ? 'proveedores.correo.cambiado' : 'proveedores.correo.sin_cambios'));
    }
}
