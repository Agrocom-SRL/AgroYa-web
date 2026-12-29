<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionTotalImposible;
use App\Dominios\Compartido\Dominio\Excepciones\EsperaInvalida;
use App\Dominios\Compartido\Dominio\Excepciones\MotivoRequerido;
use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Compartido\Infraestructura\Busqueda\BusquedaTexto;
use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Indicadores\Contratos\IndicadoresDeCuentas;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\CambioDeCelular;
use App\Dominios\Seguridad\Contratos\CambioDeCorreo;
use App\Dominios\Seguridad\Contratos\CuentaDuplicada;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Seguridad\Contratos\LecturaEliminacionDeUsuario;
use App\Dominios\Seguridad\Contratos\LecturaSesionesDeUsuario;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Solicitudes\Aplicacion\AprobarTodoDelCliente;
use App\Dominios\Solicitudes\Aplicacion\CambiarCelularDeCliente;
use App\Dominios\Solicitudes\Aplicacion\CambiarCorreoDeCliente;
use App\Dominios\Solicitudes\Aplicacion\CambiarEsperaDeCliente;
use App\Dominios\Solicitudes\Aplicacion\CambiarEstadoDeCliente;
use App\Dominios\Solicitudes\Aplicacion\RegistrarCliente;
use App\Dominios\Solicitudes\Dominio\Excepciones\ClienteDuplicado;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\ClienteHistorialEstado;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Terreno;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\RegistrarClienteDesdePanelRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\SuspenderClienteRequest;
use App\Dominios\Verificacion\Contratos\ItemsDeRevisionDeDocumentosDeSujeto;
use App\Dominios\Verificacion\Contratos\LecturaDocumentos;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Los clientes del marketplace en el panel: `GET /panel/cuentas/clientes` (cola y búsqueda),
 * `GET /panel/cuentas/clientes/{cliente}` (ficha con su reputación y sus solicitudes) y la
 * suspensión o reactivación con motivo. El cliente se registra solo desde la app o,
 * para quien llega a la oficina, lo carga a mano el panel con el mismo caso de uso
 * ({@see RegistrarCliente}); el panel no lo edita.
 *
 * Gateada por `solicitudes.cliente.ver`; suspender y reactivar exigen además
 * `solicitudes.cliente.suspender`, el alta a mano `solicitudes.cliente.crear` y el cambio
 * de celular `solicitudes.cliente.cambiar_celular` (ADR 0082, enmienda del 2026-12-16),
 * verificados DENTRO del controlador contra el ROL ACTIVO (invariante 10).
 */
final class ClientesController
{
    private const PERMISO_VER = 'solicitudes.cliente.ver';

    private const PERMISO_SUSPENDER = 'solicitudes.cliente.suspender';

    private const PERMISO_APROBAR = 'solicitudes.cliente.aprobar';

    private const PERMISO_CREAR = RegistrarClienteDesdePanelRequest::PERMISO;

    private const PERMISO_CAMBIAR_CELULAR = 'solicitudes.cliente.cambiar_celular';

    private const PERMISO_CAMBIAR_CORREO = 'solicitudes.cliente.cambiar_correo';

    private const PERMISO_CREAR_PROPIEDAD = 'solicitudes.propiedad.crear';

    /** Lectura de sesiones y estado de eliminación (ADR 0096 F6): no se abre a cualquiera que vea la ficha. */
    private const PERMISO_VER_SESIONES = 'seguridad.sesion.ver';

    public function __construct(private readonly AutorizacionPanelWeb $autorizacion) {}

    public function index(Request $request, IndicadoresDeCuentas $semaforo): View
    {
        $nivel = in_array($request->query('nivel'), $semaforo->niveles(), true) ? (string) $request->query('nivel') : null;
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $busqueda = TextoDeFiltro::de($request, 'q');
        $estado = EstadoAprobacion::tryFrom(TextoDeFiltro::de($request, 'estado'));
        $enEspera = $request->boolean('en_espera');
        $orden = in_array(TextoDeFiltro::de($request, 'orden'), ['recientes', 'antiguos', 'riesgo', 'inactividad'], true) ? TextoDeFiltro::de($request, 'orden') : null;

        $clientes = Cliente::query()
            ->tap(fn ($consulta) => $semaforo->aplicar($consulta, 'cliente', 'usuario_id', $nivel, $orden))
            ->when($enEspera, fn ($consulta) => $consulta->whereNotNull('en_espera_desde'))
            // «empresa» (ADR 0096, punto 3): la referencia opcional que la persona declaró, junto al nombre.
            ->when($busqueda !== '', fn ($consulta) => BusquedaTexto::aplicar($consulta, ['razon_social', 'empresa', 'documento_fiscal', 'telefono'], $busqueda))
            ->when($estado !== null, fn ($consulta) => $consulta->where('estado', $estado->value))
            // La cola primero: lo que espera una decisión, luego lo suspendido. Al pedir un orden por registro, manda la fecha.
            ->when($orden === null, fn ($consulta) => $consulta->orderByRaw("CASE estado WHEN 'pendiente' THEN 0 WHEN 'suspendido' THEN 1 ELSE 2 END")->orderByDesc('id'))
            ->when($orden === 'recientes' || $orden === 'antiguos', fn ($consulta) => $consulta->orderBy('created_at', $orden === 'recientes' ? 'desc' : 'asc')->orderBy('id', $orden === 'recientes' ? 'desc' : 'asc'))
            // Por indicador: a igual posición, lo más nuevo primero.
            ->when($orden === 'riesgo' || $orden === 'inactividad', fn ($consulta) => $consulta->orderByDesc('id'))
            ->paginate(15)
            ->withQueryString();
        $indicadores = $semaforo->deListado($clientes->pluck('usuario_id')->map(fn ($id): int => (int) $id)->all());

        return view('solicitudes::pages.clientes.index', [
            ...$this->autorizacion->cascara($request),
            'clientes' => $clientes,
            'indicadores' => $indicadores,
            'nivelesIndicador' => $semaforo->niveles(),
            'filtros' => ['nivel' => $nivel, 'orden' => $orden, 'q' => $busqueda, 'estado' => $estado?->value, 'en_espera' => $enEspera ? '1' : null],
            'estadosFiltro' => EstadoAprobacion::cases(),
            'puedeAprobar' => $this->autorizacion->tienePermiso($request, self::PERMISO_APROBAR),
            'puedeSuspender' => $this->autorizacion->tienePermiso($request, self::PERMISO_SUSPENDER),
            'puedeCrear' => $this->autorizacion->tienePermiso($request, self::PERMISO_CREAR),
        ]);
    }

    /** `GET /panel/cuentas/clientes/crear`: el formulario de alta a mano. */
    public function create(Request $request): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_CREAR), 403);

        return view('solicitudes::pages.clientes.create', [
            ...$this->autorizacion->cascara($request),
            'filasDeContacto' => RegistrarClienteDesdePanelRequest::FILAS_DE_CONTACTO,
        ]);
    }

    /**
     * `POST /panel/cuentas/clientes`: registra al cliente con el mismo caso de uso que el alta
     * pública, alineado al registro de la app: tipo=persona, razon_social=nombre+apellido,
     * documento_fiscal=null, sin documento de identidad. El autor queda en `created_by` y en
     * la bitácora; el cliente nace activo, como el que se registra solo (no hay aprobación de clientes).
     */
    public function store(RegistrarClienteDesdePanelRequest $request, RegistrarCliente $registrar): RedirectResponse
    {
        $datos = $request->validated();
        $datos['contactos'] = array_values($datos['contactos'] ?? []);
        $datos['registrado_por'] = (int) Auth::guard('interno')->id();
        // Alinea con el registro de la app: tipo, razon_social, documento_fiscal, sin documento de identidad.
        $datos['tipo'] = 'persona';
        $datos['razon_social'] = trim($datos['nombre'].' '.$datos['apellido']);
        // El caso de uso usa `nombre` como nombre de la cuenta (RegistroCuentas::crear); acá es el nombre completo.
        $datos['nombre'] = $datos['razon_social'];
        $datos['documento_fiscal'] = null;
        $datos['documento_tipo'] = null;
        $datos['documento_numero'] = null;
        $datos['nombres'] = null;
        $datos['apellidos'] = null;

        try {
            $cliente = $registrar->ejecutar($datos);
        } catch (CuentaYaRegistrada $excepcion) {
            // El mensaje de la excepción le habla a quien se registra en la app; la oficina lee el suyo.
            $errores = ['estado' => __('solicitudes.clientes.ya_registrado')];

            if ($excepcion->campo !== null) {
                $errores[$excepcion->campo] = $errores['estado'];
            }

            return redirect()->back()->withInput()->withErrors($errores);
        } catch (CuentaDuplicada $excepcion) {
            return redirect()->back()->withInput()->withErrors(['estado' => $excepcion->getMessage(), $excepcion->campo => $excepcion->getMessage()]);
        } catch (ClienteDuplicado|SolicitudInvalida $excepcion) {
            return redirect()->back()->withInput()->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return $this->volver($request, $cliente)->with('estado', __('solicitudes.clientes.registrado'));
    }

    public function show(
        Request $request,
        Cliente $cliente,
        LecturaCuentas $cuentas,
        LecturaDocumentos $lecturaDocumentos,
        VerificacionDocumental $verificacion,
        ItemsDeRevisionDeDocumentosDeSujeto $itemsDeRevision,
        CambioDeCelular $celular,
        CambioDeCorreo $correo,
        LecturaSesionesDeUsuario $sesiones,
        LecturaEliminacionDeUsuario $eliminaciones,
        AprobarTodoDelCliente $aprobarTodo,
        IndicadoresDeCuentas $semaforo,
    ): View {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $resumenTotal = $this->autorizacion->tienePermiso($request, self::PERMISO_APROBAR) ? $aprobarTodo->resumen($cliente) : null;

        // Su verificación de identidad (selfie y documento) vive con los documentos del proveedor y se revisa con el mismo permiso.
        $documentos = $lecturaDocumentos->de('cliente', $cliente->id);
        $puedeRevisarDocumentos = $this->autorizacion->tienePermiso($request, 'verificacion.documento.revisar');

        $solicitudes = SolicitudServicio::query()
            ->where('cliente_id', $cliente->id)
            ->with('terreno:id,nombre')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        $cascara = $this->autorizacion->cascara($request);

        // Sesiones y eliminación (ADR 0096 F6): detrás de su propio permiso de lectura,
        // no del genérico de ver la ficha (son datos de seguridad de la cuenta, no el expediente comercial).
        $puedeVerSesiones = $this->autorizacion->tienePermiso($request, self::PERMISO_VER_SESIONES);
        $sesionesVivas = $puedeVerSesiones ? collect($sesiones->vivasDelUsuario($cliente->usuario_id)) : collect();
        $sesionesRevocadas = $puedeVerSesiones ? collect($sesiones->revocadasDelUsuario($cliente->usuario_id)) : collect();

        return view('solicitudes::pages.clientes.show', [
            ...$cascara,
            'indicador' => $semaforo->deFicha((int) $cliente->usuario_id, fn (string $permiso): bool => $this->autorizacion->tienePermiso($request, $permiso)),
            'cliente' => $cliente,
            'cuenta' => $cuentas->porIds([$cliente->usuario_id])[$cliente->usuario_id] ?? null,
            'solicitudes' => $solicitudes,
            'totalSolicitudes' => SolicitudServicio::query()->where('cliente_id', $cliente->id)->count(),
            'terrenos' => Terreno::query()->where('cliente_id', $cliente->id)->with('fotos')->orderByDesc('id')->limit(15)->get(),
            'totalTerrenos' => Terreno::query()->where('cliente_id', $cliente->id)->count(),
            'contactos' => $cliente->contactos()->get(),
            'lineaDeTiempo' => $this->lineaDeTiempo($cliente, $cuentas, $cascara['zonaHoraria'] ?? null),
            'puedeSuspender' => $this->autorizacion->tienePermiso($request, self::PERMISO_SUSPENDER),
            'puedeAprobar' => $this->autorizacion->tienePermiso($request, self::PERMISO_APROBAR),
            'aprobarTodo' => $resumenTotal?->disponible ? $resumenTotal : null,
            'puedeVerSolicitudes' => $this->autorizacion->tienePermiso($request, 'solicitudes.solicitud.ver'),
            // F7 (ADR 0096): el KPI de propiedades enlaza a Cuentas › Propiedades, filtrado por este cliente.
            'puedeVerPropiedades' => $this->autorizacion->tienePermiso($request, 'solicitudes.propiedad.ver'),
            'puedeCrearPropiedad' => $this->autorizacion->tienePermiso($request, self::PERMISO_CREAR_PROPIEDAD),
            'documentos' => $documentos,
            'itemsDocumentos' => $itemsDeRevision->deFicha($documentos, $puedeRevisarDocumentos, $this->autorizacion->tienePermiso($request, 'verificacion.documento.descargar')),
            'documentosFaltantes' => array_map(static fn (string $tipo): TipoDocumento => TipoDocumento::from($tipo), $verificacion->faltantes('cliente', $cliente->id)),
            'puedeVerDocumentos' => $this->autorizacion->tienePermiso($request, 'verificacion.documento.ver'),
            'puedeSubirDocumentos' => $this->autorizacion->tienePermiso($request, 'verificacion.documento.cargar_oficina'),
            // «Poner en espera» no entra en esta versión (decisión del dueño, 2026-12-22): la ficha ya
            // no la muestra, así que no arma su dato. El endpoint `POST .../espera` y el caso de uso
            // siguen (los decide otro PR).
            'celular' => $this->autorizacion->tienePermiso($request, self::PERMISO_CAMBIAR_CELULAR)
                ? ['actual' => $celular->actual($cliente->usuario_id), 'url' => route('panel.cuentas.clientes.celular', $cliente)]
                : null,
            'correo' => $this->autorizacion->tienePermiso($request, self::PERMISO_CAMBIAR_CORREO)
                ? ['actual' => $correo->actual($cliente->usuario_id), 'url' => route('panel.cuentas.clientes.correo', $cliente)]
                : null,
            // F6: Secciones nuevas
            'puedeVerSesiones' => $puedeVerSesiones,
            'sesionesVivas' => $sesionesVivas,
            'sesionesRevocadas' => $sesionesRevocadas,
            'puedeCerrarSesion' => $puedeVerSesiones && $this->autorizacion->tienePermiso($request, 'seguridad.sesion.cerrar'),
            'eliminacion' => $puedeVerSesiones ? $eliminaciones->delUsuario($cliente->usuario_id) : null,
        ]);
    }

    public function suspender(SuspenderClienteRequest $request, Cliente $cliente, CambiarEstadoDeCliente $cambiar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_SUSPENDER), 403);

        try {
            $cambiar->suspender($cliente->id, (string) $request->validated('motivo'), (int) Auth::guard('interno')->id());
        } catch (TransicionDeAprobacionInvalida|MotivoRequerido $excepcion) {
            return $this->volver($request, $cliente)->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return $this->volver($request, $cliente)->with('estado', __('solicitudes.clientes.suspendido'));
    }

    public function reactivar(Request $request, Cliente $cliente, CambiarEstadoDeCliente $cambiar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_SUSPENDER), 403);

        try {
            $cambiar->reactivar($cliente->id, (int) Auth::guard('interno')->id());
        } catch (TransicionDeAprobacionInvalida $excepcion) {
            return $this->volver($request, $cliente)->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return $this->volver($request, $cliente)->with('estado', __('solicitudes.clientes.reactivado'));
    }

    /** `POST /panel/cuentas/clientes/{cliente}/aprobar`: el cliente pendiente pasa a aprobado y puede publicar y negociar. */
    public function aprobar(Request $request, Cliente $cliente, CambiarEstadoDeCliente $cambiar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_APROBAR), 403);

        // Opcional: que falten su selfie o su documento no impide aprobar (ADR 0103).
        $motivoDeLaOficina = $request->validate(['motivo_oficina' => ['nullable', 'string', 'max:255']])['motivo_oficina'] ?? null;

        try {
            $cambiar->aprobar($cliente->id, (int) Auth::guard('interno')->id(), $motivoDeLaOficina);
        } catch (TransicionDeAprobacionInvalida $excepcion) {
            return $this->volver($request, $cliente)->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return $this->volver($request, $cliente)->with('estado', __('solicitudes.clientes.aprobado'));
    }

    /** `POST /panel/cuentas/clientes/{cliente}/aprobar-todo` (ADR 0103): sus documentos y su cuenta en una sola decisión. */
    public function aprobarTodo(Request $request, Cliente $cliente, AprobarTodoDelCliente $aprobarTodo): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_APROBAR), 403);

        $datos = $request->validate(['motivo' => ['nullable', 'string', 'max:255'], 'huella' => ['required', 'string']]);
        $volver = redirect()->route('panel.cuentas.clientes.show', $cliente);

        try {
            $cambio = $aprobarTodo->ejecutar($cliente->id, (int) Auth::guard('interno')->id(), $datos['motivo'] ?? null, $datos['huella']);
        } catch (AprobacionTotalImposible $excepcion) {
            return $volver->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return $volver->with('estado', __($cambio ? 'aprobacion.total.hecho' : 'aprobacion.total.nada'));
    }

    /** `POST /panel/cuentas/clientes/{cliente}/rechazar`: con motivo; el cliente lo ve en su app y puede corregir y reenviar. */
    public function rechazar(SuspenderClienteRequest $request, Cliente $cliente, CambiarEstadoDeCliente $cambiar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_APROBAR), 403);

        try {
            $cambiar->ejecutar($cliente->id, AccionAprobacion::Rechazar, (string) $request->validated('motivo'), (int) Auth::guard('interno')->id());
        } catch (TransicionDeAprobacionInvalida|MotivoRequerido $excepcion) {
            return $this->volver($request, $cliente)->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return $this->volver($request, $cliente)->with('estado', __('solicitudes.clientes.rechazado'));
    }

    /** `POST /panel/cuentas/clientes/{cliente}/espera`: pone o quita al cliente de espera, con motivo obligatorio (ADR 0066). */
    public function espera(Request $request, Cliente $cliente, CambiarEsperaDeCliente $cambiar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_SUSPENDER), 403);

        $datos = $request->validate([
            'accion' => ['required', 'in:poner,quitar'],
            'motivo' => ['required', 'string', 'max:255'],
        ]);
        $actor = (int) Auth::guard('interno')->id();

        try {
            $datos['accion'] === 'poner'
                ? $cambiar->poner($cliente->id, $datos['motivo'], $actor)
                : $cambiar->quitar($cliente->id, $datos['motivo'], $actor);
        } catch (EsperaInvalida $excepcion) {
            return $this->volver($request, $cliente)->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return $this->volver($request, $cliente)->with('estado', __('solicitudes.clientes.espera.'.$datos['accion']));
    }

    /**
     * `POST /panel/cuentas/clientes/{cliente}/celular`: la oficina carga o corrige el celular con el que el cliente entra a su
     * app (ADR 0082, enmienda del 2026-12-16). Queda sin verificar y se cierran sus sesiones abiertas.
     */
    public function cambiarCelular(Request $request, Cliente $cliente, CambiarCelularDeCliente $cambiar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_CAMBIAR_CELULAR), 403);

        $telefono = (string) $request->validate([
            'telefono' => ['required', 'string', 'max:30', ReglasDeContacto::reglaTelefono()],
        ])['telefono'];

        try {
            $cambio = $cambiar->ejecutar($cliente->id, $telefono);
        } catch (CuentaYaRegistrada) {
            return redirect()->route('panel.cuentas.clientes.show', $cliente)->withInput()->withErrors(['telefono' => __('proveedores.celular.ya_registrado_cliente')]);
        }

        return redirect()->route('panel.cuentas.clientes.show', $cliente)
            ->with('estado', __($cambio ? 'proveedores.celular.cambiado' : 'proveedores.celular.sin_cambios'));
    }

    /**
     * `POST /panel/cuentas/clientes/{cliente}/correo`: la oficina carga o corrige el correo con el que el cliente entra a su
     * app (acompaña al ADR 0089: acceso solo con el código por correo). Queda sin verificar y
     * se cierran sus sesiones abiertas.
     */
    public function cambiarCorreo(Request $request, Cliente $cliente, CambiarCorreoDeCliente $cambiar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_CAMBIAR_CORREO), 403);

        $correo = (string) $request->validate([
            'correo' => ['required', 'string', 'email:rfc', 'max:150'],
        ])['correo'];

        try {
            $cambio = $cambiar->ejecutar($cliente->id, $correo);
        } catch (CuentaYaRegistrada) {
            return redirect()->route('panel.cuentas.clientes.show', $cliente)->withInput()->withErrors(['correo' => __('proveedores.correo.ya_registrado_cliente')]);
        }

        return redirect()->route('panel.cuentas.clientes.show', $cliente)
            ->with('estado', __($cambio ? 'proveedores.correo.cambiado' : 'proveedores.correo.sin_cambios'));
    }

    /**
     * `POST /panel/cuentas/clientes/{usuarioId}/cerrar-sesion/{tokenId}`: revoca una sesión (F6, ADR 0096).
     * El cierre queda auditado (invariante 9).
     */
    public function cerrarSesion(
        Request $request,
        int $usuarioId,
        int $tokenId,
        LecturaSesionesDeUsuario $sesiones,
    ): RedirectResponse {
        abort_unless($this->autorizacion->tienePermiso($request, 'seguridad.sesion.cerrar'), 403);

        // {$usuarioId} es sec_usuarios.id (Cliente::usuario_id), no el id propio de sol_clientes. Resolverlo
        // primero exige además que sea una cuenta de cliente real antes de tocar ninguna sesión.
        $cliente = Cliente::query()->where('usuario_id', $usuarioId)->firstOrFail();

        // Revoca solo si el token es de este usuario: uno ajeno pasado por la URL responde 404 (ModelNotFoundException),
        // no se revoca. Revocar una sesión ya revocada no es un error (dos personas del panel pueden pulsar el mismo botón).
        $sesiones->revocar($tokenId, $usuarioId, (int) Auth::guard('interno')->id());

        return $this->volver($request, $cliente)->with('estado', __('seguridad.sesion.cerrada'));
    }

    /** Desde una fila del listado se vuelve al listado, con sus filtros; desde la ficha, a la ficha. */
    private function volver(Request $request, Cliente $cliente): RedirectResponse
    {
        return $request->input('desde') === 'listado'
            ? redirect()->to(url()->previous(route('panel.cuentas.clientes.index')))
            : redirect()->route('panel.cuentas.clientes.show', $cliente);
    }

    /**
     * Cambios de estado del cliente (alta, aprobación, suspensión…), del más nuevo al más antiguo,
     * con quién los hizo y el motivo si lo hubo: solo eventos reales de `sol_cliente_cambios_estado`.
     *
     * @return list<array{title: string, meta: string, tone: string}>
     */
    private function lineaDeTiempo(Cliente $cliente, LecturaCuentas $cuentas, ?string $zonaHoraria): array
    {
        $filas = ClienteHistorialEstado::query()->where('cliente_id', $cliente->id)->orderByDesc('id')->get();
        $actores = $cuentas->porIds($filas->pluck('actor_usuario_id')->filter()->unique()->values()->all());

        return $filas->map(function (ClienteHistorialEstado $fila) use ($actores, $zonaHoraria): array {
            $actor = $fila->actor_usuario_id === null ? null : ($actores[$fila->actor_usuario_id]->nombre ?? "#{$fila->actor_usuario_id}");
            $partes = [
                Carbon::instance($fila->created_at)->timezone($zonaHoraria ?: config('app.timezone'))->format('d/m/Y H:i'),
                $fila->origen->value === 'sistema' ? __('solicitudes.clientes.historial_sistema') : ($actor ?? __('solicitudes.clientes.historial_sin_autor')),
            ];

            if ($fila->motivo !== null && $fila->motivo !== '') {
                $partes[] = $fila->motivo;
            }

            return [
                'title' => $fila->estado_anterior === null
                    ? __('solicitudes.clientes.historial_alta')
                    : __('solicitudes.clientes.historial_cambio', [
                        'de' => __('aprobacion.estado.'.$fila->estado_anterior->value),
                        'a' => __('aprobacion.estado.'.$fila->estado_nuevo->value),
                    ]),
                'meta' => implode(' · ', $partes),
                'tone' => $fila->estado_nuevo->tono(),
            ];
        })->values()->all();
    }
}
