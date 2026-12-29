<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Compartido\Infraestructura\Busqueda\BusquedaTexto;
use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Flota\Contratos\RelacionesDeFlota;
use App\Dominios\Negociacion\Contratos\LecturaNegociacionParaPanel;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\FotosDePerfil;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Solicitudes\Aplicacion\CancelarSolicitud;
use App\Dominios\Solicitudes\Aplicacion\FinalizarTrabajo;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use App\Dominios\Solicitudes\Contratos\LecturaUbicaciones;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Dominio\Excepciones\TransicionSolicitudNoPermitida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\AvanceDelTrabajo;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Departamento;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Terreno;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\CancelarSolicitudRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\FinalizarTrabajoDesdePanelRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Panel de solicitudes de servicio (ADR 0027): `GET /panel/solicitudes` (cola y
 * seguimiento), `GET /panel/solicitudes/{solicitud}` (ficha con su historial y sus
 * negociaciones), `GET /panel/solicitudes/{solicitud}/chat` (la ficha con el chat, solo
 * con un reclamo o un ticket abierto, ADR 0047) y
 * `POST /panel/solicitudes/{solicitud}/cancelar` (soporte cancela con motivo).
 * `POST /panel/solicitudes/{solicitud}/finalizar` (el administrador finaliza un trabajo que el operador no marcó como
 * terminado, con motivo, ADR 0104). El cliente las crea desde la app; el panel solo las consulta, las cancela y las finaliza.
 *
 * Gateada por `solicitudes.solicitud.ver` (y `.cancelar` y `.finalizar` para cada acción; el chat, `.ver_seguimiento`),
 * verificados DENTRO del controlador contra el ROL ACTIVO (invariante 10).
 */
final class SolicitudesController
{
    private const PERMISO_VER = 'solicitudes.solicitud.ver';

    private const PERMISO_CANCELAR = 'solicitudes.solicitud.cancelar';

    private const PERMISO_FINALIZAR = 'solicitudes.solicitud.finalizar';

    private const PERMISO_SEGUIMIENTO = 'solicitudes.solicitud.ver_seguimiento';

    private const PERMISO_INTERVENIR = 'solicitudes.solicitud.intervenir';

    public function __construct(private readonly AutorizacionPanelWeb $autorizacion) {}

    public function index(Request $request, LecturaProveedores $proveedores, RelacionesDeFlota $flota): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $busqueda = TextoDeFiltro::de($request, 'q');
        $estado = EstadoSolicitud::tryFrom(TextoDeFiltro::de($request, 'estado'));
        $departamentos = Departamento::query()->orderBy('nombre')->pluck('nombre', 'codigo')->all();
        $departamento = array_key_exists(TextoDeFiltro::de($request, 'departamento'), $departamentos) ? TextoDeFiltro::de($request, 'departamento') : null;

        $relacion = $this->filtroDeRelacion($request, $proveedores, $flota);

        $solicitudes = SolicitudServicio::query()
            ->when($relacion !== null, fn ($consulta) => $consulta->whereIn($relacion['columna'], $relacion['ids']))
            ->with(['terreno:id,nombre', 'cliente:id,razon_social'])
            ->when($departamento !== null, fn ($consulta) => $consulta->where('departamento_codigo', $departamento))
            ->when($estado !== null, fn ($consulta) => $consulta->where('estado', $estado->value))
            ->when($busqueda !== '', function ($consulta) use ($busqueda): void {
                $consulta->where(function ($interna) use ($busqueda): void {
                    BusquedaTexto::aplicar($interna, ['producto_indicado', 'cultivo'], $busqueda);
                    // El nombre de la propiedad es lo primero que el personal recuerda de una solicitud.
                    $interna->orWhereHas('terreno', fn ($terreno) => BusquedaTexto::aplicar($terreno, ['nombre'], $busqueda));

                    if (ctype_digit(ltrim($busqueda, '#'))) {
                        $interna->orWhere('id', (int) ltrim($busqueda, '#'));
                    }
                });
            })
            ->orderByRaw("CASE estado WHEN 'abierta' THEN 0 WHEN 'con_ofertas' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('solicitudes::pages.solicitudes.index', [
            ...$this->autorizacion->cascara($request),
            'solicitudes' => $solicitudes,
            'filtros' => ['q' => $busqueda, 'estado' => $estado?->value, 'departamento' => $departamento],
            'estadosFiltro' => EstadoSolicitud::cases(),
            'departamentosFiltro' => $departamentos,
            'relacion' => $relacion,
        ]);
    }

    /**
     * El filtro con el que llegan los «Ver todas» de las fichas: `cliente`, `propiedad`, `operador` o `dron`. Un id que no es un
     * número, o sin permiso sobre esa ficha, se ignora.
     *
     * @return ?array{clave: string, id: int, columna: string, ids: list<int>, titulo: string}
     */
    private function filtroDeRelacion(Request $request, LecturaProveedores $proveedores, RelacionesDeFlota $flota): ?array
    {
        $permisos = ['cliente' => 'solicitudes.cliente.ver', 'propiedad' => 'solicitudes.propiedad.ver', 'operador' => 'proveedores.operador.ver', 'dron' => 'flota.dron.ver'];

        foreach ($permisos as $clave => $permiso) {
            $valor = $request->query->all()[$clave] ?? null;
            $id = is_int($valor) || (is_string($valor) && ctype_digit($valor)) ? (int) $valor : 0;

            if ($id <= 0 || ! $this->autorizacion->tienePermiso($request, $permiso)) {
                continue;
            }

            $equipos = match ($clave) {
                'operador' => $flota->delOperador($id),
                'dron' => $flota->delDron($id),
                default => [],
            };
            $nombre = match ($clave) {
                'cliente' => Cliente::query()->find($id)?->razon_social,
                'propiedad' => Terreno::query()->find($id)?->nombre,
                'operador' => $proveedores->operador($id)?->nombre,
                'dron' => $equipos === [] ? null : $equipos[array_key_first($equipos)]->dron,
            };

            return [
                'clave' => $clave,
                'id' => $id,
                'columna' => ['cliente' => 'cliente_id', 'propiedad' => 'terreno_id', 'operador' => 'equipo_id', 'dron' => 'equipo_id'][$clave],
                'ids' => in_array($clave, ['operador', 'dron'], true) ? array_keys($equipos) : [$id],
                'titulo' => __('solicitudes.relaciones.filtro_'.$clave, ['nombre' => $nombre ?? "#{$id}"]),
            ];
        }

        return null;
    }

    public function show(Request $request, SolicitudServicio $solicitud, LecturaCuentas $cuentas, LecturaContextoSolicitudes $contexto, LecturaNegociacionParaPanel $negociacion, LecturaProveedores $proveedores, LecturaUbicaciones $ubicaciones): View
    {
        return $this->ficha($request, $solicitud, $cuentas, $contexto, $negociacion, $proveedores, $ubicaciones, false);
    }

    /**
     * `GET /panel/solicitudes/{solicitud}/chat`: la misma ficha con el chat abierto. Exige `.ver_seguimiento` y, además, un
     * reclamo abierto o un ticket de soporte sin cerrar sobre esta solicitud (ADR 0047, enmienda del 2026-12-09); sin eso
     * responde 403. Cada apertura queda en la bitácora.
     */
    public function chat(Request $request, SolicitudServicio $solicitud, LecturaCuentas $cuentas, LecturaContextoSolicitudes $contexto, LecturaNegociacionParaPanel $negociacion, LecturaProveedores $proveedores, LecturaUbicaciones $ubicaciones): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_SEGUIMIENTO), 403);
        abort_if($negociacion->accesoAlChat($solicitud->id) === null, 403, __('solicitudes.panel.chat_bloqueado'));

        return $this->ficha($request, $solicitud, $cuentas, $contexto, $negociacion, $proveedores, $ubicaciones, true);
    }

    private function ficha(Request $request, SolicitudServicio $solicitud, LecturaCuentas $cuentas, LecturaContextoSolicitudes $contexto, LecturaNegociacionParaPanel $negociacion, LecturaProveedores $proveedores, LecturaUbicaciones $ubicaciones, bool $leerChat): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $solicitud->load(['terreno.fotos', 'cliente', 'historial']);
        $cascara = $this->autorizacion->cascara($request);
        $puedeVerSeguimiento = $this->autorizacion->tienePermiso($request, self::PERMISO_SEGUIMIENTO);

        // El chat es de las partes: sin el permiso no se dice ni si hay motivo; con él, solo se lee si hay un reclamo o un
        // ticket abierto sobre el servicio, y solo cuando se pide (la ficha sola no lo lee).
        $accesoAlChat = $puedeVerSeguimiento ? $negociacion->accesoAlChat($solicitud->id) : null;
        $chat = $leerChat && $accesoAlChat !== null
            ? $negociacion->leerChat($solicitud->id, (int) $request->user('interno')->getAuthIdentifier())
            : null;

        return view('solicitudes::pages.solicitudes.show', [
            ...$cascara,
            'solicitud' => $solicitud,
            'puedeCancelar' => $this->autorizacion->tienePermiso($request, self::PERMISO_CANCELAR) && $solicitud->estado->admiteCancelacion(),
            'puedeFinalizar' => $this->autorizacion->tienePermiso($request, self::PERMISO_FINALIZAR) && $solicitud->estado->admiteRescision(),
            'avances' => AvanceDelTrabajo::query()->where('solicitud_id', $solicitud->id)->orderByDesc('id')->get(),
            'puedeIntervenir' => $this->autorizacion->tienePermiso($request, self::PERMISO_INTERVENIR) && $solicitud->estado->enMercado(),
            'nombreProveedor' => $solicitud->proveedor_id === null ? null : ($proveedores->proveedor($solicitud->proveedor_id)->razonSocial ?? "#{$solicitud->proveedor_id}"),
            'puedeVerSeguimiento' => $puedeVerSeguimiento,
            'accesoAlChat' => $accesoAlChat,
            'chat' => $chat,
            'negocia' => $negociacion->deLaSolicitud($solicitud->id),
            'lineaDeTiempo' => $this->lineaDeTiempo($solicitud, $cuentas, $cascara['zonaHoraria'] ?? null),
            'contexto' => $contexto->porIds([$solicitud->id])[$solicitud->id] ?? null,
            'ubicacion' => $this->ubicacion($solicitud, $ubicaciones),
            'relaciones' => $this->relaciones($request, $solicitud, $proveedores),
        ]);
    }

    /**
     * Las tarjetas «Quiénes y qué»: cada destino con su permiso; sin él, la tarjeta no salta ni trae su foto.
     *
     * @return array<string, mixed>
     */
    private function relaciones(Request $request, SolicitudServicio $solicitud, LecturaProveedores $proveedores): array
    {
        $puede = fn (string $permiso): bool => $this->autorizacion->tienePermiso($request, $permiso);
        $fotos = app(FotosDePerfil::class);
        $equipo = $solicitud->equipo_id === null ? null : (app(RelacionesDeFlota::class)->equipos([$solicitud->equipo_id])[$solicitud->equipo_id] ?? null);
        $operador = $equipo === null ? null : $proveedores->operador($equipo->operadorId);

        return [
            'verCliente' => $puede('solicitudes.cliente.ver'),
            'verOperador' => $puede('proveedores.operador.ver'),
            'verProveedor' => $puede('proveedores.proveedor.ver'),
            'verPropiedad' => $puede('solicitudes.propiedad.ver'),
            'verDron' => $puede('flota.dron.ver'),
            'fotoCliente' => $puede('solicitudes.cliente.ver') ? $fotos->urlDe($solicitud->cliente->usuario_id) : null,
            'fotoOperador' => $operador !== null && $puede('proveedores.operador.ver') ? $fotos->urlDe($operador->usuarioId) : null,
            'operador' => $operador,
            'equipo' => $equipo,
        ];
    }

    public function cancelar(CancelarSolicitudRequest $request, SolicitudServicio $solicitud, CancelarSolicitud $cancelar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_CANCELAR), 403);

        try {
            $cancelar->porAdministrador((int) $request->user('interno')->getAuthIdentifier(), $solicitud->id, (string) $request->validated('motivo'));
        } catch (SolicitudInvalida|TransicionSolicitudNoPermitida $excepcion) {
            return redirect()
                ->route('panel.solicitudes.show', $solicitud)
                ->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return redirect()
            ->route('panel.solicitudes.show', $solicitud)
            ->with('estado', __('solicitudes.panel.cancelada'));
    }

    /** El mismo cierre de la app del operador ({@see FinalizarTrabajo}), con el administrador como autor y su motivo (ADR 0104). */
    public function finalizar(FinalizarTrabajoDesdePanelRequest $request, SolicitudServicio $solicitud, FinalizarTrabajo $finalizar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_FINALIZAR), 403);

        try {
            $finalizar->porAdministrador((int) $request->user('interno')->getAuthIdentifier(), $solicitud->id, (string) $request->validated('motivo'));
        } catch (SolicitudInvalida|EstadoNoPermiteAccion $excepcion) {
            return redirect()
                ->route('panel.solicitudes.show', $solicitud)
                ->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return redirect()
            ->route('panel.solicitudes.show', $solicitud)
            ->with('estado', __('solicitudes.panel.finalizada'));
    }

    /** `GET /panel/solicitudes/avances/{avance}/archivo`: una foto del avance, desde el disco privado, con el permiso de la ficha. */
    public function avance(Request $request, int $avance, AlmacenDeMedios $almacen): StreamedResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $respuesta = $almacen->respuesta(AvanceDelTrabajo::query()->find($avance)?->archivo, VarianteDeMedio::desde($request->query('variante')));

        abort_if($respuesta === null, 404);

        return $respuesta;
    }

    /**
     * Dónde queda el terreno: nombres legibles del catálogo (no los códigos), los
     * dos números del centroide y el polígono si el terreno trae geometría.
     * Con el terreno sin ubicación cae a la que la solicitud congeló al publicar.
     *
     * @return array{municipio: ?string, provincia: ?string, departamento: ?string, latitud: ?float, longitud: ?float, geometria: ?array<string, mixed>, enlace: ?string}
     */
    private function ubicacion(SolicitudServicio $solicitud, LecturaUbicaciones $ubicaciones): array
    {
        $terreno = $solicitud->terreno;
        $departamento = $terreno->departamento_codigo ?? $solicitud->departamento_codigo;
        $provincia = $terreno->provincia_codigo ?? $solicitud->provincia_codigo;
        $municipio = trim((string) ($terreno->municipio ?? $solicitud->municipio));
        $latitud = $terreno->latitud === null || $terreno->longitud === null ? null : (float) $terreno->latitud;
        $longitud = $latitud === null ? null : (float) $terreno->longitud;

        return [
            'municipio' => $municipio === '' ? null : $municipio,
            'provincia' => $provincia === null ? null : $ubicaciones->nombreDeProvincia($provincia),
            'departamento' => $departamento === null ? null : $ubicaciones->nombreDeDepartamento($departamento),
            'latitud' => $latitud,
            'longitud' => $longitud,
            'geometria' => $latitud === null ? null : $terreno->geometria,
            'enlace' => $latitud === null ? null : 'https://www.google.com/maps/search/?api=1&query='.number_format($latitud, 7, '.', '').','.number_format((float) $longitud, 7, '.', ''),
        ];
    }

    /**
     * El historial inmutable de la solicitud, del primer al último paso, con
     * el autor ya resuelto a nombre.
     *
     * @return list<array{title: string, meta: string, tone: string}>
     */
    private function lineaDeTiempo(SolicitudServicio $solicitud, LecturaCuentas $cuentas, ?string $zonaHoraria): array
    {
        $actores = $cuentas->porIds($solicitud->historial->pluck('actor_usuario_id')->filter()->unique()->values()->all());

        return $solicitud->historial->map(function ($paso) use ($actores, $zonaHoraria): array {
            $autor = $paso->actor_usuario_id === null ? null : ($actores[$paso->actor_usuario_id]->nombre ?? "#{$paso->actor_usuario_id}");
            $partes = [
                Carbon::instance($paso->created_at)->timezone($zonaHoraria ?: config('app.timezone'))->format('d/m/Y H:i'),
                $autor ?? __('solicitudes.origen.'.$paso->origen->value),
            ];

            if ($paso->motivo !== null && $paso->motivo !== '') {
                $partes[] = $paso->motivo;
            }

            return [
                'title' => $paso->estado_anterior === null
                    ? __('solicitudes.panel.historial_creada')
                    : __('solicitudes.panel.historial_cambio', [
                        'de' => __('solicitudes.estado.'.$paso->estado_anterior->value),
                        'a' => __('solicitudes.estado.'.$paso->estado_nuevo->value),
                    ]),
                'meta' => implode(' · ', $partes),
                'tone' => $paso->estado_nuevo->tono(),
            ];
        })->values()->all();
    }
}
