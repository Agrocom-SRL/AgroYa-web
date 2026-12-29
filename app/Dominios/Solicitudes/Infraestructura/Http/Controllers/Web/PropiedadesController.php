<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Compartido\Infraestructura\Busqueda\BusquedaTexto;
use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\FotosDePerfil;
use App\Dominios\Solicitudes\Aplicacion\GestionarTerrenos;
use App\Dominios\Solicitudes\Contratos\LecturaUbicaciones;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cultivo;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Departamento;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Provincia;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Terreno;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\TerrenoFoto;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\CrearTerrenoDesdePanelRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cuentas › Propiedades (`GET /panel/cuentas/propiedades`, ADR 0096 F7): los terrenos de los clientes,
 * con filtro por departamento y provincia, y su ficha de solo lectura (datos, punto en el mapa,
 * cliente dueño, fotos del terreno y las solicitudes publicadas sobre esa propiedad). La propiedad es
 * del cliente igual que el dron es del operador: no hay edición desde el panel (el cliente la registra
 * y la corrige desde la app) ni control de duplicados por cercanía.
 *
 * Gateada por `solicitudes.propiedad.ver`, verificado DENTRO del controlador contra el ROL ACTIVO
 * (invariante 10). Servir una foto exige el mismo permiso.
 */
final class PropiedadesController
{
    private const PERMISO_VER = 'solicitudes.propiedad.ver';

    public function __construct(private readonly AutorizacionPanelWeb $autorizacion) {}

    public function index(Request $request, LecturaUbicaciones $ubicaciones): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $busqueda = TextoDeFiltro::de($request, 'q');
        $departamentos = Departamento::query()->orderBy('nombre')->pluck('nombre', 'codigo')->all();
        $departamento = array_key_exists(TextoDeFiltro::de($request, 'departamento'), $departamentos) ? TextoDeFiltro::de($request, 'departamento') : null;

        // La provincia solo se puede elegir una vez fijado el departamento (pertenece a uno solo).
        $provincias = $departamento === null
            ? []
            : Provincia::query()->where('departamento_codigo', $departamento)->orderBy('nombre')->pluck('nombre', 'codigo')->all();
        $provincia = $departamento !== null && array_key_exists(TextoDeFiltro::de($request, 'provincia'), $provincias)
            ? TextoDeFiltro::de($request, 'provincia')
            : null;

        // `?cliente=` llega desde la ficha del cliente (su stat-card de propiedades): si el id no es de un
        // cliente real, se ignora en silencio (es un filtro de conveniencia, no una ruta con 404 por un id ajeno).
        $clienteFiltroId = $request->integer('cliente') ?: null;
        $clienteFiltro = $clienteFiltroId === null ? null : Cliente::query()->find($clienteFiltroId);
        $clienteFiltroId = $clienteFiltro?->id;

        $propiedades = Terreno::query()
            ->with('cliente:id,razon_social')
            ->withCount(['fotos'])
            ->when($departamento !== null, fn ($consulta) => $consulta->where('departamento_codigo', $departamento))
            ->when($provincia !== null, fn ($consulta) => $consulta->where('provincia_codigo', $provincia))
            ->when($clienteFiltroId !== null, fn ($consulta) => $consulta->where('cliente_id', $clienteFiltroId))
            ->when($busqueda !== '', fn ($consulta) => BusquedaTexto::aplicar($consulta, ['nombre', 'cultivo'], $busqueda))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        // Nombres legibles para la columna de ubicación de cada fila (no los códigos INE), sin importar el
        // departamento del filtro: todas las provincias, por su código (único en todo el país).
        $provinciasNombres = Provincia::query()->pluck('nombre', 'codigo')->all();

        return view('solicitudes::pages.propiedades.index', [
            ...$this->autorizacion->cascara($request),
            'propiedades' => $propiedades,
            'filtros' => ['q' => $busqueda, 'departamento' => $departamento, 'provincia' => $provincia, 'cliente' => $clienteFiltroId],
            'departamentosFiltro' => $departamentos,
            'provinciasFiltro' => $provincias,
            'clienteFiltro' => $clienteFiltro,
            'ubicacionDeFila' => fn (Terreno $terreno): string => implode(', ', array_filter([
                $terreno->municipio,
                $provinciasNombres[$terreno->provincia_codigo] ?? null,
                $departamentos[$terreno->departamento_codigo] ?? null,
            ])) ?: __('solicitudes.propiedades.sin_ubicacion'),
            'puedeCrear' => $this->autorizacion->tienePermiso($request, CrearTerrenoDesdePanelRequest::PERMISO),
        ]);
    }

    /** `GET /panel/cuentas/propiedades/crear`: el formulario de alta a mano; `?cliente=` preselecciona al cliente. */
    public function create(Request $request): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, CrearTerrenoDesdePanelRequest::PERMISO), 403);

        $clientes = Cliente::query()->whereNull('deleted_at')->orderBy('razon_social')->pluck('razon_social', 'id')->all();
        $clienteElegido = $request->integer('cliente') ?: null;

        if ($clienteElegido !== null && ! array_key_exists($clienteElegido, $clientes)) {
            $clienteElegido = null;
        }

        // Cultivos agrupados por categoría para el selector opcional
        $cultivosPorCategoria = Cultivo::query()
            ->where('activo', true)
            ->orderBy('categoria')
            ->orderBy('nombre')
            ->get()
            ->groupBy(fn (Cultivo $c): string => $c->categoria->etiqueta());

        return view('solicitudes::pages.propiedades.create', [
            ...$this->autorizacion->cascara($request),
            'clientes' => $clientes,
            'clienteElegido' => $clienteElegido,
            'cultivosPorCategoria' => $cultivosPorCategoria,
        ]);
    }

    /** `POST /panel/cuentas/propiedades`: registra la propiedad. */
    public function store(CrearTerrenoDesdePanelRequest $request, GestionarTerrenos $terrenos): RedirectResponse
    {
        $datos = $request->validated();
        $clienteId = (int) $datos['cliente_id'];
        unset($datos['cliente_id']);

        try {
            $terreno = $terrenos->crearParaCliente($clienteId, $datos);
        } catch (SolicitudInvalida $excepcion) {
            return redirect()->back()->withInput()->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return redirect()->route('panel.cuentas.propiedades.show', $terreno)->with('estado', __('solicitudes.propiedades.registrada'));
    }

    public function show(Request $request, Terreno $terreno, LecturaUbicaciones $ubicaciones): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $terreno->load(['cliente', 'fotos']);

        $solicitudes = SolicitudServicio::query()
            ->where('terreno_id', $terreno->id)
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        return view('solicitudes::pages.propiedades.show', [
            ...$this->autorizacion->cascara($request),
            'terreno' => $terreno,
            'ubicacion' => $this->ubicacion($terreno, $ubicaciones),
            'solicitudes' => $solicitudes,
            'totalSolicitudes' => SolicitudServicio::query()->where('terreno_id', $terreno->id)->count(),
            'fotoCliente' => $terreno->cliente !== null && $this->autorizacion->tienePermiso($request, 'solicitudes.cliente.ver') ? app(FotosDePerfil::class)->urlDe($terreno->cliente->usuario_id) : null,
            'puedeVerCliente' => $this->autorizacion->tienePermiso($request, 'solicitudes.cliente.ver'),
            'puedeVerSolicitudes' => $this->autorizacion->tienePermiso($request, 'solicitudes.solicitud.ver'),
        ]);
    }

    /**
     * `GET /panel/cuentas/propiedades/fotos/{foto}/archivo`: la foto del terreno, desde el disco privado
     * (nunca una URL pública). `?variante=miniatura|media` entrega el derivado reducido; sin variante, el original.
     */
    public function foto(Request $request, int $foto, AlmacenDeMedios $almacen): StreamedResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $fila = TerrenoFoto::query()->find($foto);

        $respuesta = $fila === null ? null : $almacen->respuesta($fila->archivo, VarianteDeMedio::desde($request->query('variante')));

        abort_if($respuesta === null, 404);

        return $respuesta;
    }

    /**
     * Dónde queda el terreno: nombres legibles del catálogo (no los códigos), los dos números del
     * centroide y el polígono si trae geometría. Mismo cálculo que {@see SolicitudesController::ubicacion()}.
     *
     * @return array{municipio: ?string, provincia: ?string, departamento: ?string, latitud: ?float, longitud: ?float, geometria: ?array<string, mixed>, enlace: ?string}
     */
    private function ubicacion(Terreno $terreno, LecturaUbicaciones $ubicaciones): array
    {
        $municipio = trim((string) $terreno->municipio);
        $latitud = $terreno->latitud === null || $terreno->longitud === null ? null : (float) $terreno->latitud;
        $longitud = $latitud === null ? null : (float) $terreno->longitud;

        return [
            'municipio' => $municipio === '' ? null : $municipio,
            'provincia' => $terreno->provincia_codigo === null ? null : $ubicaciones->nombreDeProvincia($terreno->provincia_codigo),
            'departamento' => $terreno->departamento_codigo === null ? null : $ubicaciones->nombreDeDepartamento($terreno->departamento_codigo),
            'latitud' => $latitud,
            'longitud' => $longitud,
            'geometria' => $latitud === null ? null : $terreno->geometria,
            'enlace' => $latitud === null ? null : 'https://www.google.com/maps/search/?api=1&query='.number_format($latitud, 7, '.', '').','.number_format((float) $longitud, 7, '.', ''),
        ];
    }
}
