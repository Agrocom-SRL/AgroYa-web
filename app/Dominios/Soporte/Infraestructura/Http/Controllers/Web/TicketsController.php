<?php

namespace App\Dominios\Soporte\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Compartido\Infraestructura\Busqueda\BusquedaTexto;
use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\CuentasPorContacto;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Soporte\Aplicacion\AgregarMensajeDeTicket;
use App\Dominios\Soporte\Aplicacion\CerrarTicket;
use App\Dominios\Soporte\Aplicacion\ReabrirTicket;
use App\Dominios\Soporte\Aplicacion\TomarTicket;
use App\Dominios\Soporte\Dominio\CategoriaTicket;
use App\Dominios\Soporte\Dominio\EstadoTicket;
use App\Dominios\Soporte\Dominio\Excepciones\TicketInvalido;
use App\Dominios\Soporte\Dominio\ParteDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\AdjuntoDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\MensajeDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use App\Dominios\Soporte\Infraestructura\Http\Requests\CapturasDeTicket;
use App\Dominios\Soporte\Infraestructura\Http\Requests\MensajeDeTicketRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Panel de tickets de soporte (ADR 0057): `GET /panel/soporte` (la bandeja, lo que espera a soporte primero),
 * `GET /panel/soporte/{ticket}` (la ficha con el hilo y las capturas), `POST .../tomar`, `.../mensajes` (responder),
 * `.../cerrar` y `.../reabrir`, y `GET /panel/soporte/adjuntos/{adjunto}/archivo` (la captura, del disco privado).
 *
 * Gateada por `soporte.ticket.ver` (más `soporte.ticket.atender` para las acciones), verificados DENTRO del
 * controlador contra el ROL ACTIVO (invariante 10).
 */
final class TicketsController
{
    private const PERMISO_VER = 'soporte.ticket.ver';

    private const PERMISO_ATENDER = 'soporte.ticket.atender';

    public function __construct(
        private readonly AutorizacionPanelWeb $autorizacion,
        private readonly LecturaCuentas $cuentas,
        private readonly CuentasPorContacto $porContacto,
        private readonly AlmacenDeMedios $almacen,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $estado = EstadoTicket::tryFrom(TextoDeFiltro::de($request, 'estado'));
        $categoria = CategoriaTicket::tryFrom(TextoDeFiltro::de($request, 'categoria'));
        $tipoCuenta = ParteDeTicket::tryFrom(TextoDeFiltro::de($request, 'tipo_cuenta'));
        // «Web» no es un tipo de cuenta: son los tickets del formulario público.
        $deLaWeb = TextoDeFiltro::de($request, 'tipo_cuenta') === Ticket::APP_WEB;
        $busqueda = TextoDeFiltro::de($request, 'q');

        $tickets = Ticket::query()
            ->when($busqueda !== '', function ($consulta) use ($busqueda): void {
                BusquedaTexto::aplicar($consulta, ['asunto', 'detalle', 'contacto_nombre', 'contacto_correo', 'contacto_celular'], $busqueda);
            })
            ->when($estado !== null, fn ($consulta) => $consulta->where('estado', $estado->value))
            ->when($categoria !== null, fn ($consulta) => $consulta->where('categoria', $categoria->value))
            ->when($tipoCuenta !== null, fn ($consulta) => $consulta->where('tipo_cuenta', $tipoCuenta->value))
            ->when($deLaWeb, fn ($consulta) => $consulta->where('app', Ticket::APP_WEB))
            ->orderByRaw("CASE estado WHEN 'abierto' THEN 0 WHEN 'en_atencion' THEN 1 WHEN 'respondido' THEN 2 ELSE 3 END")
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('soporte::pages.soporte.index', [
            ...$this->autorizacion->cascara($request),
            'tickets' => $tickets,
            'autores' => $this->nombresDeAutores($tickets->getCollection()->all()),
            'filtros' => ['q' => $busqueda, 'estado' => $estado?->value, 'categoria' => $categoria?->value, 'tipo_cuenta' => $deLaWeb ? Ticket::APP_WEB : $tipoCuenta?->value],
            'estadosFiltro' => EstadoTicket::cases(),
            'categoriasFiltro' => CategoriaTicket::vigentes(),
            'tiposCuentaFiltro' => ParteDeTicket::cases(),
        ]);
    }

    public function show(Request $request, Ticket $ticket): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $ticket->load(['mensajes', 'adjuntos']);
        $cascara = $this->autorizacion->cascara($request);
        $zona = (string) ($cascara['zonaHoraria'] ?? '');
        $hora = fn (?Carbon $fecha): string => $fecha === null ? '—' : $fecha->copy()->timezone($zona ?: config('app.timezone'))->format('d/m H:i');

        $autores = $this->nombresDeAutores([$ticket]);
        $atiende = $ticket->atendido_por === null ? null : ($this->cuentas->porIds([$ticket->atendido_por])[$ticket->atendido_por]->nombre ?? null);

        $conversacion = $ticket->mensajes->map(fn (MensajeDeTicket $mensaje): array => [
            'title' => $mensaje->texto,
            'meta' => implode(' · ', array_filter([
                __('soporte.panel.autor_'.$mensaje->autor_rol),
                $hora($mensaje->created_at),
                ($n = $ticket->adjuntos->where('mensaje_id', $mensaje->id)->count()) > 0 ? __('soporte.panel.capturas_titulo').': '.$n : null,
            ])),
            'tone' => $mensaje->autor_rol === 'soporte' ? 'info' : 'primary-2',
        ])->values()->all();

        $viva = $ticket->estado->estaVivo();
        $puedeAtender = $this->autorizacion->tienePermiso($request, self::PERMISO_ATENDER);

        $posibles = $ticket->esDeLaWeb()
            ? $this->cuentas->porIds($this->porContacto->idsDeAppPorContacto($ticket->contacto_correo, $ticket->contacto_celular))
            : [];

        return view('soporte::pages.soporte.show', [
            ...$cascara,
            'posibles' => array_values($posibles),
            'ticket' => $ticket,
            'autor' => $autores[$ticket->id],
            'atiende' => $atiende,
            'conversacion' => $conversacion,
            'capturas' => $ticket->adjuntos->values(),
            'enviado' => $hora($ticket->created_at),
            'actividad' => $hora($ticket->ultima_actividad_en),
            'cerradoEn' => $hora($ticket->cerrado_en),
            'puedeVerServicio' => $ticket->solicitud_id !== null && $this->autorizacion->tienePermiso($request, 'solicitudes.solicitud.ver'),
            'puedeTomar' => $ticket->estado === EstadoTicket::Abierto && $puedeAtender,
            'puedeResponder' => $viva && $puedeAtender && $ticket->datos_borrados_en === null,
            'puedeCerrar' => $viva && $puedeAtender,
            'puedeReabrir' => ! $viva && $puedeAtender && $ticket->datos_borrados_en === null,
        ]);
    }

    public function tomar(Request $request, int $ticket, TomarTicket $tomar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_ATENDER), 403);

        try {
            $tomar->ejecutar($this->actorId($request), $ticket);
        } catch (TicketInvalido $excepcion) {
            return redirect()->route('panel.soporte.show', $ticket)->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return redirect()->route('panel.soporte.show', $ticket)->with('estado', __('soporte.panel.tomado'));
    }

    public function mensaje(MensajeDeTicketRequest $request, int $ticket, AgregarMensajeDeTicket $agregar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_ATENDER), 403);

        try {
            $agregar->comoSoporte($this->actorId($request), $ticket, (string) $request->validated('texto'), CapturasDeTicket::de($request));
        } catch (TicketInvalido $excepcion) {
            return redirect()->route('panel.soporte.show', $ticket)->withInput()->withErrors(['estado' => $excepcion->getMessage()]);
        }

        $actual = Ticket::query()->find($ticket);
        $soloAnotacion = $actual !== null && $actual->esDeLaWeb() && $actual->contacto_correo === null;

        return redirect()->route('panel.soporte.show', $ticket)->with('estado', __($soloAnotacion ? 'soporte.panel.mensaje_anotado' : 'soporte.panel.mensaje_enviado'));
    }

    public function cerrar(Request $request, int $ticket, CerrarTicket $cerrar): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_ATENDER), 403);

        try {
            $cerrar->comoSoporte($this->actorId($request), $ticket);
        } catch (TicketInvalido $excepcion) {
            return redirect()->route('panel.soporte.show', $ticket)->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return redirect()->route('panel.soporte.show', $ticket)->with('estado', __('soporte.panel.cerrado'));
    }

    public function reabrir(Request $request, int $ticket, ReabrirTicket $reabrir): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_ATENDER), 403);

        try {
            $reabrir->comoSoporte($this->actorId($request), $ticket);
        } catch (TicketInvalido $excepcion) {
            return redirect()->route('panel.soporte.show', $ticket)->withErrors(['estado' => $excepcion->getMessage()]);
        }

        return redirect()->route('panel.soporte.show', $ticket)->with('estado', __('soporte.panel.reabierto'));
    }

    /** La captura de un ticket, solo para quien puede ver tickets. No se registra el nombre que subió la persona (no existe). */
    public function archivo(Request $request, int $adjunto): BinaryFileResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $captura = AdjuntoDeTicket::query()->findOrFail($adjunto);
        $ruta = $this->almacen->rutaAbsoluta($captura->archivo, VarianteDeMedio::desde($request->query('variante')));

        abort_if($ruta === null, 404);

        return response()->file($ruta, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    private function actorId(Request $request): int
    {
        return (int) $request->user('interno')->getAuthIdentifier();
    }

    /**
     * Nombre de quien escribió cada ticket de la página, por el contrato de `Seguridad`.
     *
     * @param  list<Ticket>  $tickets
     * @return array<int, string> por id de ticket.
     */
    private function nombresDeAutores(array $tickets): array
    {
        $cuentas = $this->cuentas->porIds(array_values(array_unique(array_filter(array_map(fn (Ticket $ticket): ?int => $ticket->usuario_id, $tickets)))));
        $nombres = [];

        foreach ($tickets as $ticket) {
            $nombres[$ticket->id] = $ticket->usuario_id === null
                ? ($ticket->datos_borrados_en === null ? (string) $ticket->contacto_nombre : __('soporte.panel.datos_borrados'))
                : ($cuentas[$ticket->usuario_id]->nombre ?? __('soporte.panel.sin_autor'));
        }

        return $nombres;
    }
}
