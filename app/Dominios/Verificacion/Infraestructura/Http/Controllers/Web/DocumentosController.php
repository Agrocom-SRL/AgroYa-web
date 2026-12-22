<?php

namespace App\Dominios\Verificacion\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Aplicacion\Medios\RegistrarAccesoAMedio;
use App\Dominios\Compartido\Dominio\Excepciones\MotivoRequerido;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Compartido\Infraestructura\Busqueda\BusquedaTexto;
use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Verificacion\Aplicacion\CargarDocumento;
use App\Dominios\Verificacion\Aplicacion\EliminarDocumento;
use App\Dominios\Verificacion\Aplicacion\ItemsDeRevisionDeDocumentos;
use App\Dominios\Verificacion\Aplicacion\ResolverSujeto;
use App\Dominios\Verificacion\Aplicacion\RevisarDocumento;
use App\Dominios\Verificacion\Dominio\EstadoDocumento;
use App\Dominios\Verificacion\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use App\Dominios\Verificacion\Infraestructura\Http\Requests\EliminarDocumentoRequest;
use App\Dominios\Verificacion\Infraestructura\Http\Requests\RevisarDocumentoRequest;
use App\Dominios\Verificacion\Infraestructura\Http\Requests\SubirDocumentoDePanelRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cola de revisión de documentos (ADR 0032, punto 3): el administrador ve lo que
 * espera revisión, abre el archivo (acceso restringido, nunca por URL pública) y
 * lo aprueba o lo rechaza con motivo.
 *
 * `verificacion.documento.ver` abre la cola y el archivo; `.revisar` aprueba o
 * rechaza. Los dos se verifican contra el ROL ACTIVO.
 */
final class DocumentosController
{
    private const PERMISO_VER = 'verificacion.documento.ver';

    private const PERMISO_REVISAR = 'verificacion.documento.revisar';

    private const PERMISO_ELIMINAR = 'verificacion.documento.eliminar';

    private const PERMISO_SUBIR = 'verificacion.documento.cargar_oficina';

    private const PERMISO_DESCARGAR = 'verificacion.documento.descargar';

    private const RUTA_FICHA = [
        'proveedor' => 'panel.cuentas.proveedores.show',
        'operador' => 'panel.cuentas.operadores.show',
        'dron' => 'panel.cuentas.drones.show',
        'cliente' => 'panel.cuentas.clientes.show',
    ];

    public function __construct(
        private readonly AutorizacionPanelWeb $autorizacion,
        private readonly AlmacenDeMedios $almacen,
        private readonly RegistrarAccesoAMedio $accesos,
    ) {}

    public function index(Request $request, ResolverSujeto $sujetos): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $estado = TextoDeFiltro::de($request, 'estado');
        // Si el usuario no cambió el filtro, usa el valor por defecto para la consulta pero pasa null a la vista
        $estadoParaVista = $request->has('estado') ? EstadoDocumento::tryFrom($estado) : null;
        $estadoParaConsulta = $request->has('estado')
            ? EstadoDocumento::tryFrom($estado)
            : EstadoDocumento::EnRevision;
        $sujetoTipoFiltro = TextoDeFiltro::de($request, 'sujeto_tipo_tab');
        // La pestaña elegida, o null para «Todos». El dron es del operador: sus documentos van en esa pestaña.
        $sujetoTipo = TipoSujeto::tryFrom($sujetoTipoFiltro);
        $sujetosDeLaPestana = match ($sujetoTipo) {
            null => [],
            TipoSujeto::Operador, TipoSujeto::Dron => [TipoSujeto::Operador->value, TipoSujeto::Dron->value],
            default => [$sujetoTipo->value],
        };
        $tipo = TipoDocumento::tryFrom(TextoDeFiltro::de($request, 'tipo'));

        $busqueda = TextoDeFiltro::de($request, 'q');

        $documentos = Documento::query()
            ->when($busqueda !== '', fn ($consulta) => BusquedaTexto::aplicar($consulta, ['nombre_original'], $busqueda))
            ->when($estadoParaConsulta !== null, fn ($consulta) => $consulta->where('estado', $estadoParaConsulta->value))
            ->when($sujetosDeLaPestana !== [], fn ($consulta) => $consulta->whereIn('sujeto_tipo', $sujetosDeLaPestana))
            ->when($tipo !== null, fn ($consulta) => $consulta->where('tipo', $tipo->value))
            ->orderBy('created_at')
            ->paginate(15)
            ->withQueryString()
            // `?estado=` (todos) llega vacío y el middleware lo vuelve null: sin esto el enlace de la página 2
            // pierde el parámetro y se reaplica «En revisión» por omisión (la página 2 salía vacía).
            ->appends($request->has('estado') ? ['estado' => (string) $request->query('estado')] : [])
            ->appends($sujetoTipoFiltro !== '' ? ['sujeto_tipo_tab' => $sujetoTipoFiltro] : []);

        $etiquetas = [];
        $sujetosInfo = [];
        $duenosDron = [];
        foreach ($documentos->getCollection() as $documento) {
            $sujeto = $sujetos->ejecutar($documento->sujeto_tipo, $documento->sujeto_id);
            $etiquetas[$documento->id] = $sujeto ? $sujeto->nombre : "#{$documento->sujeto_id}";
            $sujetosInfo[$documento->id] = [
                'nombre' => $etiquetas[$documento->id],
                'tipo' => $documento->sujeto_tipo->value,
            ];
            // Para drones, necesitamos el nombre del dueño (proveedor)
            if ($documento->sujeto_tipo->value === 'dron' && $sujeto?->proveedorId !== null) {
                $dueno = $sujetos->ejecutar(TipoSujeto::Proveedor, $sujeto->proveedorId);
                $duenosDron[$documento->id] = $dueno ? $dueno->nombre : $etiquetas[$documento->id];
            }
        }

        // Contadores de documentos por tipo de sujeto para las tabs
        $contadores = Documento::query()
            ->when($busqueda !== '', fn ($consulta) => BusquedaTexto::aplicar($consulta, ['nombre_original'], $busqueda))
            ->when($estadoParaConsulta !== null, fn ($consulta) => $consulta->where('estado', $estadoParaConsulta->value))
            ->when($tipo !== null, fn ($consulta) => $consulta->where('tipo', $tipo->value))
            ->selectRaw('sujeto_tipo, COUNT(*) as cantidad')
            ->groupBy('sujeto_tipo')
            ->pluck('cantidad', 'sujeto_tipo')
            ->all();

        $totalDocumentos = Documento::query()
            ->when($busqueda !== '', fn ($consulta) => BusquedaTexto::aplicar($consulta, ['nombre_original'], $busqueda))
            ->when($estadoParaConsulta !== null, fn ($consulta) => $consulta->where('estado', $estadoParaConsulta->value))
            ->when($tipo !== null, fn ($consulta) => $consulta->where('tipo', $tipo->value))
            ->count();

        // `?estado=` (todos) es distinto de no mandarlo («En revisión» por omisión): se conserva tal como vino.
        $estadoEnUrl = $request->has('estado') ? $estado : null;
        $urlDePestana = static fn (?TipoSujeto $sujeto): string => route('panel.verificacion.documentos.index', array_filter([
            'sujeto_tipo_tab' => $sujeto?->value,
            'estado' => $estadoEnUrl,
            'tipo' => $tipo?->value,
            'q' => $busqueda !== '' ? $busqueda : null,
        ], static fn (?string $valor): bool => $valor !== null));

        // Arma las tabs: Todos, Clientes, Operadores
        $tabs = [
            [
                'id' => 'ag-tab-documentos-todos',
                'label' => __('verificacion.documentos.tab_todos', ['count' => $totalDocumentos]),
                'url' => $urlDePestana(null),
                'active' => $sujetoTipo === null,
            ],
            [
                'id' => 'ag-tab-documentos-clientes',
                'label' => __('verificacion.documentos.tab_clientes', ['count' => $contadores[TipoSujeto::Cliente->value] ?? 0]),
                'url' => $urlDePestana(TipoSujeto::Cliente),
                'active' => $sujetoTipo === TipoSujeto::Cliente,
            ],
            [
                'id' => 'ag-tab-documentos-operadores',
                'label' => __('verificacion.documentos.tab_operadores', ['count' => ($contadores[TipoSujeto::Operador->value] ?? 0) + ($contadores[TipoSujeto::Dron->value] ?? 0)]),
                'url' => $urlDePestana(TipoSujeto::Operador),
                'active' => $sujetoTipo === TipoSujeto::Operador || $sujetoTipo === TipoSujeto::Dron,
            ],
        ];

        return view('verificacion::pages.documentos.index', [
            ...$this->autorizacion->cascara($request),
            'documentos' => $documentos,
            'etiquetas' => $etiquetas,
            'sujetosInfo' => $sujetosInfo,
            'duenosDron' => $duenosDron,
            'rutaFicha' => self::RUTA_FICHA,
            'itemsDocumentos' => $this->itemsDeLaCola(Documento::query()->whereIn('id', array_keys($etiquetas))->orderBy('created_at')->orderBy('id')->get()->all(), $etiquetas, $request),
            'filtros' => ['q' => $busqueda, 'estado' => $estadoParaVista?->value, 'sujeto_tipo' => $sujetoTipo?->value, 'tipo' => $tipo?->value],
            'estadosFiltro' => EstadoDocumento::cases(),
            'sujetosFiltro' => TipoSujeto::cases(),
            'tiposFiltro' => TipoDocumento::cases(),
            'puedeRevisar' => $this->autorizacion->tienePermiso($request, self::PERMISO_REVISAR),
            'puedeEliminar' => $this->autorizacion->tienePermiso($request, self::PERMISO_ELIMINAR),
            'tabs' => $tabs,
            'estadoEnUrl' => $estadoEnUrl,
        ]);
    }

    /**
     * Los documentos de la página como ítems del modal de revisión: el título es el tipo, el subtítulo a quién
     * pertenece y el enlace lleva a su ficha (solo si quien mira puede abrirla).
     *
     * @param  list<Documento>  $documentos
     * @param  array<int, string>  $etiquetas
     * @return list<array<string, mixed>>
     */
    private function itemsDeLaCola(array $documentos, array $etiquetas, Request $request): array
    {
        $items = ItemsDeRevisionDeDocumentos::deModelos(
            $documentos,
            $this->autorizacion->tienePermiso($request, self::PERMISO_REVISAR),
            $this->autorizacion->tienePermiso($request, self::PERMISO_DESCARGAR),
            $etiquetas,
        );

        $fichas = [];
        foreach ($documentos as $documento) {
            $fichas['d'.$documento->id] = route(self::RUTA_FICHA[$documento->sujeto_tipo->value], $documento->sujeto_id, false);
        }

        return array_map(static fn (array $item): array => [...$item, 'url_ficha' => $fichas[$item['clave']] ?? null], $items);
    }

    /**
     * El archivo en el visor del panel. `?variante=miniatura|media` entrega el derivado reducido (cuadrículas y
     * vistas previas); sin variante, el original, y solo ese acceso queda en la bitácora (quién y cuándo).
     */
    public function archivo(Request $request, Documento $documento): StreamedResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $variante = VarianteDeMedio::desde($request->query('variante'));

        $respuesta = $this->almacen->respuesta(
            $documento->archivo_ref,
            $variante,
            $this->disco(),
            mime: $documento->mime,
        );

        abort_if($respuesta === null, 404, __('proveedores.errores.archivo_no_disponible'));

        if ($variante === VarianteDeMedio::Original) {
            $this->accesos->ejecutar($this->actor(), $documento->getTable(), $documento->id, 'visto');
        }

        return $respuesta;
    }

    /**
     * Descarga del ORIGINAL con un permiso propio (`verificacion.documento.descargar`): los documentos de
     * identidad y licencia son sensibles. Cada descarga queda en la bitácora (quién, qué y cuándo). El nombre
     * del archivo lo arma el servidor (`{tipo}-{id}.{ext}`): no repite el que subió la persona.
     */
    public function descargar(Request $request, Documento $documento): StreamedResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_DESCARGAR), 403);

        $extension = pathinfo($documento->archivo_ref, PATHINFO_EXTENSION);
        $nombre = $documento->tipo->value.'-'.$documento->id.($extension === '' ? '' : '.'.$extension);

        $respuesta = $this->almacen->respuesta($documento->archivo_ref, VarianteDeMedio::Original, $this->disco(), $nombre, true, $documento->mime);

        abort_if($respuesta === null, 404, __('proveedores.errores.archivo_no_disponible'));

        $this->accesos->ejecutar($this->actor(), $documento->getTable(), $documento->id, 'descargado');

        return $respuesta;
    }

    public function revisar(RevisarDocumentoRequest $request, Documento $documento, RevisarDocumento $revisar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_REVISAR), 403);

        $volver = redirect()->back(fallback: route('panel.verificacion.documentos.index'));
        $actor = (int) Auth::guard('interno')->id();

        try {
            if ($request->validated('decision') === 'aprobar') {
                $revisar->aprobar($documento->id, $actor);
            } else {
                $revisar->rechazar($documento->id, $actor, $request->validated('motivo'));
            }
        } catch (RegistroInvalido|MotivoRequerido $excepcion) {
            return $volver->withErrors(['documento' => $excepcion->getMessage()]);
        }

        return $volver->with('estado', __('proveedores.documentos.revisado.'.$request->validated('decision')));
    }

    /**
     * Sube UN archivo en nombre de la persona (`origen_subida = oficina`). Pasa por el mismo caso de uso que la
     * app —versiones, límites y aviso de documentos completos incluidos—; la carga múltiple del panel lanza una
     * petición por archivo. Responde JSON: la pantalla pinta el éxito o el error de cada archivo por separado.
     */
    public function subir(SubirDocumentoDePanelRequest $request, ResolverSujeto $sujetos, CargarDocumento $cargar): JsonResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_SUBIR), 403);

        $sujeto = TipoSujeto::from($request->validated('sujeto_tipo'));
        $sujetoId = (int) $request->validated('sujeto_id');

        if ($sujetos->ejecutar($sujeto, $sujetoId) === null) {
            return response()->json(['message' => __('proveedores.errores.sujeto_no_encontrado')], 404);
        }

        try {
            $documento = $cargar->ejecutar(
                $sujeto,
                $sujetoId,
                TipoDocumento::from($request->validated('tipo')),
                $request->file('archivo'),
                null,
                (int) Auth::guard('interno')->id(),
                origen: 'oficina',
                pagina: (int) ($request->validated('pagina') ?? 1),
            );
        } catch (RegistroInvalido $excepcion) {
            return response()->json(['message' => $excepcion->getMessage()], 422);
        }

        return response()->json([
            'id' => $documento->id,
            'estado' => $documento->estado->value,
            'es_reemplazo' => $documento->reemplaza_a_id !== null,
        ], 201);
    }

    /**
     * Elimina un documento (borrado lógico + retiro del archivo; ver {@see EliminarDocumento}). Permiso propio
     * `verificacion.documento.eliminar`, sensible; el motivo es obligatorio.
     */
    public function destroy(EliminarDocumentoRequest $request, Documento $documento, EliminarDocumento $eliminar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_ELIMINAR), 403);

        $volver = redirect()->back(fallback: route('panel.verificacion.documentos.index'));

        try {
            $eliminar->ejecutar($documento->id, (int) Auth::guard('interno')->id(), $request->validated('motivo'));
        } catch (RegistroInvalido|MotivoRequerido $excepcion) {
            return $volver->withErrors(['documento' => $excepcion->getMessage()]);
        }

        return $volver->with('estado', __('proveedores.documentos.eliminar.hecho'));
    }

    private function disco(): string
    {
        return (string) config('proveedores.disco_documentos', 'local');
    }

    private function actor(): ?int
    {
        $id = Auth::guard('interno')->id();

        return $id === null ? null : (int) $id;
    }
}
