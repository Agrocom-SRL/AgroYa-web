<?php

namespace App\Dominios\Flota\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\MotivoRequerido;
use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Dominio\TransicionesAprobacion;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Compartido\Infraestructura\Busqueda\BusquedaTexto;
use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Flota\Aplicacion\FotosObligatorias;
use App\Dominios\Flota\Aplicacion\GestionarFotosDeDron;
use App\Dominios\Flota\Aplicacion\ItemsDeRevisionDeFotos;
use App\Dominios\Flota\Aplicacion\RegistrarDron;
use App\Dominios\Flota\Aplicacion\ResolverAprobacionDron;
use App\Dominios\Flota\Contratos\RelacionesDeFlota;
use App\Dominios\Flota\Dominio\Excepciones\OperacionDeFlotaInvalida;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Flota\Infraestructura\Eloquent\HistorialEstadoDron;
use App\Dominios\Flota\Infraestructura\Http\Requests\RegistrarDronDesdePanelRequest;
use App\Dominios\Flota\Infraestructura\Http\Requests\ResolverAprobacionDronRequest;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\FotosDePerfil;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Solicitudes\Contratos\TrabajosParaPanel;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * `GET /panel/cuentas/drones` y su ficha: los drones del marketplace de todos los
 * proveedores, con su dueño, su estado de aprobación y sus ciclos de batería
 * (ADR 0029) y la revisión de sus fotos (ADR 0042).
 *
 * También el alta a mano del dron de un proveedor (`GET /panel/cuentas/drones/crear`,
 * `POST /panel/cuentas/drones`), con el mismo caso de uso que la app ({@see RegistrarDron}).
 *
 * Gateada por `flota.dron.ver`; las acciones, por `.crear`, `.aprobar`, `.suspender` y
 * `.dar_baja`, todas contra el ROL ACTIVO. Revisar las fotos exige `verificacion.foto_dron.revisar`
 * (unificado con la bandeja de Verificación, ADR 0096 F4); servir la miniatura (`foto()`, consumida
 * también por esa bandeja) acepta además `verificacion.foto_dron.ver`.
 */
final class DronesController
{
    private const PERMISO_VER = 'flota.dron.ver';

    private const PERMISO_VER_FOTO_VERIFICACION = 'verificacion.foto_dron.ver';

    private const PERMISO_REVISAR_FOTO = 'verificacion.foto_dron.revisar';

    private const PERMISO_CREAR = RegistrarDronDesdePanelRequest::PERMISO;

    public function __construct(
        private readonly AutorizacionPanelWeb $autorizacion,
        private readonly LecturaProveedores $proveedores,
        private readonly AlmacenDeMedios $almacen,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $busqueda = TextoDeFiltro::de($request, 'q');
        $estado = EstadoAprobacion::tryFrom(TextoDeFiltro::de($request, 'estado'));

        $drones = Dron::query()
            ->when($busqueda !== '', fn ($consulta) => BusquedaTexto::aplicar($consulta, ['marca', 'modelo'], $busqueda))
            ->when($estado !== null, fn ($consulta) => $consulta->where('estado', $estado->value))
            ->orderByRaw("CASE estado WHEN 'pendiente' THEN 0 WHEN 'aprobado' THEN 1 WHEN 'suspendido' THEN 2 ELSE 3 END")
            ->orderBy('created_at')
            ->paginate(15)
            ->withQueryString();

        $duenos = [];
        foreach ($drones->getCollection()->pluck('dueno_proveedor_id')->unique() as $id) {
            $duenos[$id] = $this->proveedores->proveedor($id)->razonSocial ?? "#{$id}";
        }

        return view('flota::pages.drones.index', [
            ...$this->autorizacion->cascara($request),
            'drones' => $drones,
            'duenos' => $duenos,
            'filtros' => ['q' => $busqueda, 'estado' => $estado?->value],
            'estadosFiltro' => EstadoAprobacion::cases(),
            'puedeCrear' => $this->autorizacion->tienePermiso($request, self::PERMISO_CREAR),
            'accionesPorEstado' => $this->accionesPorEstado($request),
        ]);
    }

    /**
     * Las acciones de aprobación que el rol activo ofrece en cada estado, para las filas del listado.
     *
     * @return array<string, list<AccionAprobacion>>
     */
    private function accionesPorEstado(Request $request): array
    {
        $porEstado = [];

        foreach (EstadoAprobacion::cases() as $estado) {
            $porEstado[$estado->value] = array_values(array_filter(
                TransicionesAprobacion::accionesDesde($estado),
                fn (AccionAprobacion $accion): bool => ! $accion->esDelSolicitante()
                    && $this->autorizacion->tienePermiso($request, 'flota.dron.'.self::permisoDeAccion($accion)),
            ));
        }

        return $porEstado;
    }

    /** `GET /panel/cuentas/drones/crear`: el formulario de alta a mano; `?operador=` preselecciona al operador. */
    public function create(Request $request): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_CREAR), 403);

        $operadorElegido = $request->integer('operador') ?: null;

        return view('flota::pages.drones.create', [
            ...$this->autorizacion->cascara($request),
            'operadores' => $this->proveedores->operadoresQueAdmiten(),
            'operadorElegido' => $operadorElegido,
        ]);
    }

    /** `POST /panel/cuentas/drones`: registra el dron `pendiente`. */
    public function store(RegistrarDronDesdePanelRequest $request, RegistrarDron $registrar): RedirectResponse
    {
        $datos = $request->validated();
        $operadorId = (int) $datos['operador_id'];
        unset($datos['operador_id']);

        // Resuelve el proveedor del operador
        $operador = $this->proveedores->operador($operadorId);
        if ($operador === null) {
            return redirect()->back()->withInput()->withErrors(['operador_id' => __('flota.errores.operador_ajeno')]);
        }

        try {
            $dron = $registrar->ejecutarParaProveedor($operador->proveedorId, (int) Auth::guard('interno')->id(), $datos);
        } catch (OperacionDeFlotaInvalida $excepcion) {
            return redirect()->back()->withInput()->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return redirect()->route('panel.cuentas.drones.show', $dron)->with('estado', __('flota.alta_manual.registrado'));
    }

    public function show(Request $request, Dron $dron, LecturaCuentas $cuentas, FotosObligatorias $fotosObligatorias, RelacionesDeFlota $relaciones, TrabajosParaPanel $trabajosParaPanel, FotosDePerfil $fotosDePerfil): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $cascara = $this->autorizacion->cascara($request);

        $acciones = array_values(array_filter(
            TransicionesAprobacion::accionesDesde($dron->estado),
            fn (AccionAprobacion $accion): bool => ! $accion->esDelSolicitante()
                && $this->autorizacion->tienePermiso($request, 'flota.dron.'.self::permisoDeAccion($accion)),
        ));

        $historial = HistorialEstadoDron::query()->where('dron_id', $dron->id)->orderByDesc('id')->get();
        $actores = $cuentas->porIds($historial->pluck('actor_usuario_id')->filter()->unique()->values()->all());

        $puedeRevisarFotos = $this->autorizacion->tienePermiso($request, self::PERMISO_REVISAR_FOTO);

        $equipos = $relaciones->delDron($dron->id);
        $operadorId = $equipos === [] ? null : $equipos[array_key_first($equipos)]->operadorId;
        $deLaCuenta = $this->proveedores->operadoresDe($dron->operador_proveedor_id);
        $persona = $operadorId !== null ? $this->proveedores->operador($operadorId) : (count($deLaCuenta) === 1 ? $deLaCuenta[0] : null);
        $puedeVerOperador = $this->autorizacion->tienePermiso($request, 'proveedores.operador.ver');

        return view('flota::pages.drones.show', [
            ...$cascara,
            'dron' => $dron,
            'dueno' => $this->proveedores->proveedor($dron->dueno_proveedor_id),
            'operador' => $this->proveedores->proveedor($dron->operador_proveedor_id),
            'acciones' => $acciones,
            'persona' => $persona,
            'fotoPersona' => $persona !== null && $puedeVerOperador ? $fotosDePerfil->urlDe($persona->usuarioId) : null,
            'puedeVerOperador' => $puedeVerOperador,
            'equipos' => $equipos,
            'trabajos' => $this->autorizacion->tienePermiso($request, 'solicitudes.solicitud.ver') ? $trabajosParaPanel->deEquipos(array_keys($equipos)) : null,
            'totalTrabajos' => $trabajosParaPanel->totalDeEquipos(array_keys($equipos)),
            'puedeVerPropiedades' => $this->autorizacion->tienePermiso($request, 'solicitudes.propiedad.ver'),
            'itemsFotos' => ItemsDeRevisionDeFotos::de(
                DB::table('flo_dron_fotos')->where('dron_id', $dron->id)->whereNull('deleted_at')->orderBy('id')->get(['id', 'estado', 'motivo', 'archivo', 'created_at'])->all(),
                $puedeRevisarFotos,
            ),
            'fotosCompletas' => $fotosObligatorias->completas($dron->id),
            'puedeRevisarFotos' => $puedeRevisarFotos,
            'puedeVerProveedor' => $this->autorizacion->tienePermiso($request, 'proveedores.proveedor.ver'),
            'lineaDeTiempo' => $historial->map(fn (HistorialEstadoDron $fila): array => [
                'title' => __('proveedores.historial.cambio', [
                    'de' => __('aprobacion.estado.'.$fila->estado_anterior->value),
                    'a' => __('aprobacion.estado.'.$fila->estado_nuevo->value),
                ]),
                'meta' => implode(' · ', array_filter([
                    $this->fechaHora($fila->created_at, $cascara['zonaHoraria'] ?? null),
                    $fila->origen->value === 'sistema'
                        ? __('proveedores.historial.por_el_sistema')
                        : ($fila->actor_usuario_id === null ? __('proveedores.historial.sin_autor') : ($actores[$fila->actor_usuario_id]->nombre ?? "#{$fila->actor_usuario_id}")),
                    $fila->motivo,
                ])),
                'tone' => $fila->estado_nuevo->tono(),
            ])->all(),
        ]);
    }

    public function resolver(ResolverAprobacionDronRequest $request, Dron $dron, ResolverAprobacionDron $resolver): RedirectResponse
    {
        $accion = AccionAprobacion::from($request->validated('accion'));

        abort_unless($this->autorizacion->tienePermiso($request, 'flota.dron.'.self::permisoDeAccion($accion)), 403);

        // Desde una fila del listado se vuelve al listado, con sus filtros; desde la ficha, a la ficha.
        $volver = $request->input('desde') === 'listado'
            ? redirect()->to(url()->previous(route('panel.cuentas.drones.index')))
            : redirect()->route('panel.cuentas.drones.show', $dron);

        try {
            $resolver->ejecutar($dron->id, $accion, (int) Auth::guard('interno')->id(), $request->validated('motivo'), motivoInterno: $request->validated('motivo_sin_fotos'));
        } catch (TransicionDeAprobacionInvalida|MotivoRequerido $excepcion) {
            return $volver->withErrors(['aprobacion' => $excepcion->getMessage()]);
        }

        return $volver->with('estado', __('proveedores.aprobacion.resuelta.'.$accion->value));
    }

    /**
     * `GET /panel/cuentas/drones/fotos/{foto}/archivo`: la foto, desde el disco privado (nunca una URL pública).
     * `?variante=miniatura|media` entrega el derivado reducido; sin variante, el original.
     */
    public function foto(Request $request, int $foto): StreamedResponse
    {
        abort_unless(
            $this->autorizacion->tienePermiso($request, self::PERMISO_VER)
                || $this->autorizacion->tienePermiso($request, self::PERMISO_VER_FOTO_VERIFICACION),
            403,
        );

        $fila = DB::table('flo_dron_fotos')->whereNull('deleted_at')->where('id', $foto)->first();

        $respuesta = $fila === null ? null : $this->almacen->respuesta($fila->archivo, VarianteDeMedio::desde($request->query('variante')));

        abort_if($respuesta === null, 404);

        return $respuesta;
    }

    /** `POST /panel/cuentas/drones/fotos/{foto}/revisar`: aprueba o rechaza una foto (el rechazo lleva motivo). */
    public function revisarFoto(Request $request, int $foto, GestionarFotosDeDron $fotos): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_REVISAR_FOTO), 403);

        $datos = $request->validate([
            'decision' => ['required', 'in:aprobar,rechazar'],
            'motivo' => ['required_if:decision,rechazar', 'nullable', 'string', 'max:500'],
        ], [
            'motivo.required_if' => __('flota.fotos.motivo_requerido'),
        ]);

        $dronId = (int) DB::table('flo_dron_fotos')->whereNull('deleted_at')->where('id', $foto)->value('dron_id');
        abort_if($dronId === 0, 404);

        $volver = redirect()->route('panel.cuentas.drones.show', $dronId);
        $aprobar = $datos['decision'] === 'aprobar';

        try {
            $fotos->revisar((int) Auth::guard('interno')->id(), $foto, $aprobar, $datos['motivo'] ?? null);
        } catch (OperacionDeFlotaInvalida $excepcion) {
            return $volver->withErrors(['foto' => $excepcion->getMessage()]);
        }

        return $volver->with('estado', __($aprobar ? 'flota.fotos.aprobada' : 'flota.fotos.rechazada'));
    }

    /**
     * `POST /panel/cuentas/drones/{dron}/fotos`: el administrador sube una foto del dron desde el panel.
     * Responde JSON esperado por carga-documentos.js.
     */
    public function subirFoto(Request $request, Dron $dron, GestionarFotosDeDron $fotos): JsonResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, 'flota.dron.crear'), 403);

        $archivo = $request->file('archivo');
        if (! $archivo || ! $archivo->isValid()) {
            return response()->json(['message' => __('flota.fotos.archivo_invalido')], 422);
        }

        try {
            $foto = $fotos->subirDesdePanel((int) Auth::guard('interno')->id(), $dron->id, $archivo);

            return response()->json(['es_reemplazo' => false] + $foto, 201);
        } catch (OperacionDeFlotaInvalida $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Aprobar, rechazar y rehabilitar comparten `aprobar`; suspender y dar de baja tienen el suyo. */
    private static function permisoDeAccion(AccionAprobacion $accion): string
    {
        return match ($accion) {
            AccionAprobacion::Suspender => 'suspender',
            AccionAprobacion::DarDeBaja => 'dar_baja',
            default => 'aprobar',
        };
    }

    private function fechaHora(?DateTimeInterface $momento, ?string $zonaHoraria): string
    {
        return $momento === null ? '—' : Carbon::instance($momento)->timezone($zonaHoraria ?: config('app.timezone'))->format('d/m/Y H:i');
    }
}
