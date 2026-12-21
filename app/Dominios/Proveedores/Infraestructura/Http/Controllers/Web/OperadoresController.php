<?php

namespace App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Negociacion\Contratos\LecturaPreferenciasDelOperador;
use App\Dominios\Notificaciones\Contratos\LecturaPreferenciasDeAvisosDeUsuario;
use App\Dominios\Proveedores\Aplicacion\CambiarCelularDeProveedorOOperador;
use App\Dominios\Proveedores\Aplicacion\CambiarCorreoDeProveedorOOperador;
use App\Dominios\Proveedores\Aplicacion\RegistrarOperador;
use App\Dominios\Proveedores\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\HistorialEstado;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarOperadorDesdePanelRequest;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarProveedorDesdePanelRequest;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\CambioDeCelular;
use App\Dominios\Seguridad\Contratos\CambioDeCorreo;
use App\Dominios\Seguridad\Contratos\CuentaDuplicada;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\LecturaAceptacionesDeUsuario;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Seguridad\Contratos\LecturaEliminacionDeUsuario;
use App\Dominios\Seguridad\Contratos\LecturaSesionesDeUsuario;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Verificacion\Contratos\ItemsDeRevisionDeDocumentosDeSujeto;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * `GET /panel/cuentas/operadores` y `GET /panel/cuentas/operadores/{operador}`: operadores de todos los
 * proveedores y su ficha de revisión (ADR 0032), y el alta a mano de un operador de un
 * proveedor tercero (`GET /panel/cuentas/operadores/crear`, `POST /panel/cuentas/operadores`), con el mismo caso
 * de uso que la app ({@see RegistrarOperador}). Gateada por `proveedores.operador.ver` y, el
 * alta, por `proveedores.operador.crear`, y el cambio de celular (`POST /panel/cuentas/operadores/{operador}/celular`,
 * ADR 0082, enmienda del 2026-12-16) por `proveedores.operador.cambiar_celular`, contra el ROL ACTIVO.
 */
final class OperadoresController
{
    use ArmaFichasDeAprobacion;

    private const PERMISO_VER = 'proveedores.operador.ver';

    private const PERMISO_CREAR = RegistrarOperadorDesdePanelRequest::PERMISO;

    private const PERMISO_CAMBIAR_CELULAR = 'proveedores.operador.cambiar_celular';

    private const PERMISO_CAMBIAR_CORREO = 'proveedores.operador.cambiar_correo';

    /** Lectura de sesiones, términos aceptados y estado de eliminación (ADR 0096 F6): no se abre a cualquiera que vea la ficha. */
    private const PERMISO_VER_SESIONES = 'seguridad.sesion.ver';

    public function __construct(private readonly AutorizacionPanelWeb $autorizacion) {}

    public function index(Request $request, LecturaCuentas $cuentas): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $busqueda = TextoDeFiltro::de($request, 'q');
        $estado = EstadoAprobacion::tryFrom(TextoDeFiltro::de($request, 'estado'));
        $enEspera = $request->boolean('en_espera');
        // F5: la ficha de un proveedor sin operador a quien redirigir (por ejemplo, una empresa recién
        // dada de alta por la oficina) manda acá filtrado por esa empresa (`?proveedor=`).
        $proveedorId = $request->integer('proveedor') ?: null;
        $empresaFiltrada = $proveedorId !== null ? Proveedor::query()->find($proveedorId) : null;

        $operadores = Operador::query()
            ->when($enEspera, fn ($consulta) => $consulta->whereNotNull('en_espera_desde'))
            ->when($proveedorId !== null, fn ($consulta) => $consulta->where('proveedor_id', $proveedorId))
            ->when($busqueda !== '', fn ($consulta) => $consulta->where(function ($interna) use ($busqueda): void {
                $interna->where('licencia_numero', 'like', '%'.$busqueda.'%');
                // El nombre vive en la cuenta (otro módulo): se resuelve por contrato, no con un join.
                $interna->orWhereIn('usuario_id', $this->idsDeCuentaPorNombre($busqueda));
                // Empresa (ADR 0096, punto 3): la razón social del proveedor tercero o la de referencia
                // opcional que declaró el titular independiente, junto a la búsqueda por persona.
                $interna->orWhereIn('proveedor_id', $this->idsDeProveedorPorEmpresa($busqueda));
            }))
            ->when($estado !== null, fn ($consulta) => $consulta->where('estado', $estado->value))
            ->orderByRaw("CASE estado WHEN 'pendiente' THEN 0 WHEN 'aprobado' THEN 1 WHEN 'suspendido' THEN 2 ELSE 3 END")
            ->orderBy('created_at')
            ->paginate(15)
            ->withQueryString();

        // F5: Absorber datos del proveedor (razón social, estado) en el listado de operadores.
        // Cargar proveedores y datos relacionados en una sola consulta.
        $proveedoresIds = $operadores->getCollection()->pluck('proveedor_id')->unique()->all();
        $proveedores = Proveedor::query()->whereIn('id', $proveedoresIds)->get()->keyBy('id');

        return view('proveedores::pages.operadores.index', [
            ...$this->autorizacion->cascara($request),
            'operadores' => $operadores,
            'nombres' => $cuentas->porIds($operadores->getCollection()->pluck('usuario_id')->all()),
            'proveedores' => $proveedores->pluck('razon_social', 'id')->all(),
            'proveedoresObjetos' => $proveedores,
            'filtros' => ['q' => $busqueda, 'estado' => $estado?->value, 'en_espera' => $enEspera ? '1' : null, 'proveedor' => $proveedorId],
            'empresaFiltrada' => $empresaFiltrada,
            'estadosFiltro' => EstadoAprobacion::cases(),
            'puedeCrear' => $this->autorizacion->tienePermiso($request, self::PERMISO_CREAR),
            // F5 (ADR 0096): "Proveedores" ya no es un ítem del menú, pero dar de alta una empresa o
            // un proveedor independiente (`panel.cuentas.proveedores.create`) sigue siendo la única
            // puerta para eso — acá se ofrece como botón, no en un ítem propio.
            'puedeCrearProveedor' => $this->autorizacion->tienePermiso($request, RegistrarProveedorDesdePanelRequest::PERMISO),
            'accionesPorEstado' => $this->accionesPorEstado($request, $this->autorizacion, 'proveedores.operador'),
        ]);
    }

    /** `GET /panel/cuentas/operadores/crear`: el formulario de alta a mano; `?proveedor=` preselecciona al proveedor. */
    public function create(Request $request): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_CREAR), 403);

        return view('proveedores::pages.operadores.create', [
            ...$this->autorizacion->cascara($request),
            'proveedores' => Proveedor::query()
                ->where('tipo', TipoProveedor::Tercero->value)
                ->whereIn('estado', [EstadoAprobacion::Pendiente->value, EstadoAprobacion::Aprobado->value])
                ->orderBy('razon_social')
                ->pluck('razon_social', 'id')
                ->all(),
            'proveedorElegido' => $request->integer('proveedor') ?: null,
        ]);
    }

    /** `POST /panel/cuentas/operadores`: registra al operador `pendiente`; quien lo carga no podrá aprobarlo. */
    public function store(RegistrarOperadorDesdePanelRequest $request, RegistrarOperador $registrar): RedirectResponse
    {
        $datos = $request->validated();
        $proveedorId = (int) $datos['proveedor_id'];
        unset($datos['proveedor_id']);

        try {
            $operador = $registrar->ejecutarParaProveedor($proveedorId, (int) Auth::guard('interno')->id(), $datos);
        } catch (CuentaYaRegistrada) {
            // El mensaje de la excepción le habla a quien se registra en la app; la oficina lee el suyo.
            return redirect()->back()->withInput()->withErrors(['estado' => __('proveedores.alta_manual.ya_registrado')]);
        } catch (CuentaDuplicada|RegistroInvalido $excepcion) {
            return redirect()->back()->withInput()->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return redirect()->route('panel.cuentas.operadores.show', $operador)->with('estado', __('proveedores.alta_manual.operador_registrado'));
    }

    public function show(
        Request $request,
        Operador $operador,
        LecturaCuentas $cuentas,
        VerificacionDocumental $estadoDocumental,
        ItemsDeRevisionDeDocumentosDeSujeto $itemsDeRevision,
        CambioDeCelular $celular,
        CambioDeCorreo $correo,
        LecturaEquipos $equipos,
        LecturaSesionesDeUsuario $sesiones,
        LecturaAceptacionesDeUsuario $aceptaciones,
        LecturaEliminacionDeUsuario $eliminaciones,
        LecturaPreferenciasDeAvisosDeUsuario $preferenciasAvisos,
        LecturaPreferenciasDelOperador $preferenciasOperador,
    ): View {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $cascara = $this->autorizacion->cascara($request);

        $operador->load('proveedor');
        $proveedor = $operador->proveedor;

        $historial = HistorialEstado::query()
            ->where('sujeto_tipo', TipoSujeto::Operador->value)
            ->where('sujeto_id', $operador->id)
            ->orderByDesc('id')
            ->get();

        $documentos = $this->documentosDe(TipoSujeto::Operador, $operador->id);
        $puedeRevisarDocumentos = $this->autorizacion->tienePermiso($request, 'verificacion.documento.revisar');

        $faltantes = array_map(
            static fn (string $tipo): TipoDocumento => TipoDocumento::from($tipo),
            $estadoDocumental->faltantes(TipoSujeto::Operador->value, $operador->id),
        );
        $acciones = $this->accionesOfrecidas($request, $this->autorizacion, 'proveedores.operador', $operador->estado);
        $autorOficina = $operador->verificada_por_oficina_por;

        // F5: Absorber datos del proveedor. Si el operador es titular (independiente), mostrar datos del proveedor.
        // Si el operador es vinculado a empresa, mostrar el proveedor empresa y sus otros operadores.
        $esIndependiente = $proveedor->tipo === TipoProveedor::Independiente;
        // ADR 0096, punto 2: un independiente es titular y operador a la vez —misma persona, dos filas—; desde
        // ResolverAprobacion (ver su documentación) una sola acción sobre este operador sincroniza las dos, así
        // que la ficha ya no ofrece una segunda aprobación para el proveedor (antes de este cambio, el
        // administrador tenía que aprobar acá y, por separado, en la ficha de Proveedores — ver #658). Si
        // quedaron desparejas (por ejemplo, por ese bug, antes de que existiera esta sincronización), se avisa:
        // la próxima acción sobre este operador las vuelve a alinear.
        $proveedorDesparejo = $esIndependiente && $proveedor->estado !== $operador->estado;
        $operadoresVinculados = collect();
        if (! $esIndependiente && $proveedor->tipo === TipoProveedor::Tercero) {
            $operadoresVinculados = Operador::query()
                ->where('proveedor_id', $proveedor->id)
                ->where('id', '!=', $operador->id)
                ->orderBy('id')
                ->get();
        }
        $nombresOperadores = $cuentas->porIds($operadoresVinculados->pluck('usuario_id')->all());

        // F6 (ADR 0096): las mismas secciones que absorbió la ficha de Clientes (#648), montadas acá con el
        // mismo criterio — dispositivos y sesiones, términos aceptados y eliminación piden su propio permiso
        // de lectura (seguridad.sesion.ver), distinto del que abre la ficha; notificaciones y disponibilidad
        // no. La cuenta es siempre la del operador ($operador->usuario_id), también para el titular
        // independiente: es la misma persona, el mismo login, sin una cuenta aparte para el proveedor.
        $puedeVerSesiones = $this->autorizacion->tienePermiso($request, self::PERMISO_VER_SESIONES);
        $sesionesVivas = $puedeVerSesiones ? collect($sesiones->vivasDelUsuario($operador->usuario_id)) : collect();
        $sesionesRevocadas = $puedeVerSesiones ? collect($sesiones->revocadasDelUsuario($operador->usuario_id)) : collect();

        return view('proveedores::pages.operadores.show', [
            ...$cascara,
            'operador' => $operador,
            'proveedor' => $proveedor,
            'esIndependiente' => $esIndependiente,
            'cuenta' => $cuentas->porIds([$operador->usuario_id])[$operador->usuario_id] ?? null,
            'documentos' => $documentos,
            'itemsDocumentos' => $itemsDeRevision->deFicha($documentos, $puedeRevisarDocumentos, $this->autorizacion->tienePermiso($request, 'verificacion.documento.descargar')),
            'documentosFaltantes' => $faltantes,
            'acciones' => $acciones,
            // «Aprobar por la oficina» solo cuando faltan documentos y la ficha admite aprobar (ADR 0062).
            'aprobarPorOficina' => $faltantes !== [] && in_array(AccionAprobacion::Aprobar, $acciones, true),
            'verificadaPor' => $autorOficina === null ? null : ($cuentas->porIds([$autorOficina])[$autorOficina]->nombre ?? "#{$autorOficina}"),
            'espera' => $this->datosDeEspera($request, $this->autorizacion, $cuentas, $operador, 'proveedores.operador.suspender', route('panel.cuentas.operadores.espera', $operador)),
            'puedeRevisarDocumentos' => $puedeRevisarDocumentos,
            'puedeVerDocumentos' => $this->autorizacion->tienePermiso($request, 'verificacion.documento.ver'),
            'puedeSubirDocumentos' => $this->autorizacion->tienePermiso($request, 'verificacion.documento.cargar_oficina'),
            // F5: gatea la nota de aprobación única del proveedor (ver nota arriba), no un enlace a su ficha (ya no existe).
            'puedeVerProveedor' => $this->autorizacion->tienePermiso($request, 'proveedores.proveedor.ver'),
            'proveedorDesparejo' => $proveedorDesparejo,
            'esperaProveedor' => $esIndependiente
                ? $this->datosDeEspera($request, $this->autorizacion, $cuentas, $proveedor, 'proveedores.proveedor.suspender', route('panel.cuentas.proveedores.espera', $proveedor))
                : null,
            'puedeRegistrarOperador' => ! $esIndependiente && $this->autorizacion->tienePermiso($request, 'proveedores.operador.crear'),
            'puedeRegistrarDron' => $this->autorizacion->tienePermiso($request, 'flota.dron.crear'),
            'operadoresVinculados' => $operadoresVinculados,
            'nombresOperadores' => $nombresOperadores,
            'aptoParaOfertas' => $equipos->tieneEquipoApto($proveedor->id),
            'lineaDeTiempo' => $this->lineaDeTiempo($historial, $cuentas, $cascara['zonaHoraria'] ?? null),
            'celular' => $this->autorizacion->tienePermiso($request, self::PERMISO_CAMBIAR_CELULAR)
                ? ['actual' => $celular->actual($operador->usuario_id), 'url' => route('panel.cuentas.operadores.celular', $operador)]
                : null,
            'correo' => $this->autorizacion->tienePermiso($request, self::PERMISO_CAMBIAR_CORREO)
                ? ['actual' => $correo->actual($operador->usuario_id), 'url' => route('panel.cuentas.operadores.correo', $operador)]
                : null,
            // F6: secciones nuevas (ver nota arriba).
            'puedeVerSesiones' => $puedeVerSesiones,
            'sesionesVivas' => $sesionesVivas,
            'sesionesRevocadas' => $sesionesRevocadas,
            'puedeCerrarSesion' => $puedeVerSesiones && $this->autorizacion->tienePermiso($request, 'seguridad.sesion.cerrar'),
            'aceptaciones' => $puedeVerSesiones ? collect($aceptaciones->delUsuario($operador->usuario_id)) : collect(),
            'eliminacion' => $puedeVerSesiones ? $eliminaciones->delUsuario($operador->usuario_id) : null,
            'preferenciaAvisos' => $preferenciasAvisos->delUsuario($operador->usuario_id, 'operador'),
            'preferenciaOperador' => $preferenciasOperador->delUsuario($operador->usuario_id),
        ]);
    }

    /**
     * `POST /panel/cuentas/operadores/{operador}/celular`: la oficina carga o corrige el celular con el que el operador entra a
     * su app (ADR 0082, enmienda del 2026-12-16). Queda sin verificar y se cierran sus sesiones abiertas.
     */
    public function cambiarCelular(Request $request, Operador $operador, CambiarCelularDeProveedorOOperador $cambiar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_CAMBIAR_CELULAR), 403);

        $telefono = (string) $request->validate([
            'telefono' => ['required', 'string', 'max:30', ReglasDeContacto::reglaTelefono()],
        ])['telefono'];

        try {
            $cambio = $cambiar->deOperador($operador->id, $telefono);
        } catch (CuentaYaRegistrada) {
            return redirect()->route('panel.cuentas.operadores.show', $operador)->withInput()->withErrors(['telefono' => __('proveedores.celular.ya_registrado_proveedor')]);
        }

        return redirect()->route('panel.cuentas.operadores.show', $operador)
            ->with('estado', __($cambio ? 'proveedores.celular.cambiado' : 'proveedores.celular.sin_cambios'));
    }

    /**
     * `POST /panel/cuentas/operadores/{operador}/correo`: la oficina carga o corrige el correo con el que el operador entra a
     * su app (acompaña al ADR 0089: acceso solo con el código por correo). Queda sin verificar y
     * se cierran sus sesiones abiertas.
     */
    public function cambiarCorreo(Request $request, Operador $operador, CambiarCorreoDeProveedorOOperador $cambiar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_CAMBIAR_CORREO), 403);

        $correo = (string) $request->validate([
            'correo' => ['required', 'string', 'email:rfc', 'max:150'],
        ])['correo'];

        try {
            $cambio = $cambiar->deOperador($operador->id, $correo);
        } catch (CuentaYaRegistrada) {
            return redirect()->route('panel.cuentas.operadores.show', $operador)->withInput()->withErrors(['correo' => __('proveedores.correo.ya_registrado_proveedor')]);
        }

        return redirect()->route('panel.cuentas.operadores.show', $operador)
            ->with('estado', __($cambio ? 'proveedores.correo.cambiado' : 'proveedores.correo.sin_cambios'));
    }

    /**
     * `POST /panel/cuentas/operadores/{usuarioId}/cerrar-sesion/{tokenId}`: revoca una sesión (F6, ADR 0096),
     * con el mismo contrato que usa `ClientesController::cerrarSesion()` (#648). El cierre queda auditado
     * (invariante 9 de CLAUDE.md).
     */
    public function cerrarSesion(
        Request $request,
        int $usuarioId,
        int $tokenId,
        LecturaSesionesDeUsuario $sesiones,
    ): RedirectResponse {
        abort_unless($this->autorizacion->tienePermiso($request, 'seguridad.sesion.cerrar'), 403);

        // {$usuarioId} es sec_usuarios.id (Operador::usuario_id), no el id propio de prv_operadores. Resolverlo
        // primero exige además que sea una cuenta de operador real antes de tocar ninguna sesión.
        $operador = Operador::query()->where('usuario_id', $usuarioId)->firstOrFail();

        // Revoca solo si el token es de este usuario: uno ajeno pasado por la URL responde 404 (ModelNotFoundException),
        // no se revoca. Revocar una sesión ya revocada no es un error (dos personas del panel pueden pulsar el mismo botón).
        $sesiones->revocar($tokenId, $usuarioId, (int) Auth::guard('interno')->id());

        return redirect()->route('panel.cuentas.operadores.show', $operador)->with('estado', __('seguridad.sesion.cerrada'));
    }

    /**
     * Ids de proveedor cuya razón social (la empresa formal de un tercero) o cuya empresa de
     * referencia opcional (la que declaró un titular independiente, ADR 0096 punto 3) contienen
     * el texto — ambas son la propia tabla `prv_proveedores`, sin salir del módulo.
     *
     * @return list<int>
     */
    private function idsDeProveedorPorEmpresa(string $busqueda): array
    {
        return Proveedor::query()
            ->where(function ($consulta) use ($busqueda): void {
                $consulta->where('razon_social', 'like', '%'.$busqueda.'%')
                    ->orWhere('empresa', 'like', '%'.$busqueda.'%');
            })
            ->pluck('id')
            ->all();
    }

    /**
     * Ids de cuenta cuyo nombre contiene el texto. Se consulta `sec_usuarios` por
     * contrato de lectura de cuentas no existe una búsqueda por nombre: se acota
     * a las cuentas que son operadores (pocas) y se filtra en memoria.
     *
     * @return list<int>
     */
    private function idsDeCuentaPorNombre(string $busqueda): array
    {
        $cuentas = app(LecturaCuentas::class);
        $candidatas = Operador::query()->pluck('usuario_id')->all();
        $patron = mb_strtolower($busqueda);

        return array_values(array_map(
            static fn ($cuenta): int => $cuenta->id,
            array_filter($cuentas->porIds($candidatas), static fn ($cuenta): bool => str_contains(mb_strtolower($cuenta->nombre), $patron)),
        ));
    }
}
