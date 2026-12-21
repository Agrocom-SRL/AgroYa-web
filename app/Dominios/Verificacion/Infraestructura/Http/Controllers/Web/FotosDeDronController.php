<?php

namespace App\Dominios\Verificacion\Infraestructura\Http\Controllers\Web;

use App\Dominios\Compartido\Aplicacion\Medios\ArchivoDeMedio;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Compartido\Infraestructura\Http\ItemDeRevisionDeMedio;
use App\Dominios\Compartido\Infraestructura\Http\TextoDeFiltro;
use App\Dominios\Flota\Contratos\BandejaDeFotosDeDron;
use App\Dominios\Flota\Contratos\FotoDeDronNoRevisada;
use App\Dominios\Flota\Contratos\FotoEnBandeja;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Bandeja «Fotos de drones» de Verificación (ADR 0096, F2b; ADR 0091): `GET /panel/verificacion/fotos-de-drones` muestra las
 * fotos de todos los drones, las que esperan revisión primero, con filtro por estado y búsqueda por marca o modelo, y
 * `POST /panel/verificacion/fotos-de-drones/{foto}/revisar` aprueba o rechaza una (el rechazo lleva motivo). La revisión es la
 * misma que en la ficha del dron: pasa por {@see BandejaDeFotosDeDron}, el contrato de Flota.
 *
 * Gateada por `flota.dron.ver` para ver y `flota.dron.revisar_foto` para revisar, verificados DENTRO del controlador contra el
 * ROL ACTIVO, como el resto del panel. La F4 del ADR 0096 los pasa a `verificacion.foto_dron.*`.
 */
final class FotosDeDronController
{
    private const string PERMISO_VER = 'flota.dron.ver';

    private const string PERMISO_REVISAR = 'flota.dron.revisar_foto';

    public function __construct(
        private readonly AutorizacionPanelWeb $autorizacion,
        private readonly BandejaDeFotosDeDron $bandeja,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_VER), 403);

        $estados = $this->bandeja->estados();
        $estado = TextoDeFiltro::de($request, 'estado');
        $estado = in_array($estado, $estados, true) ? $estado : null;
        $busqueda = TextoDeFiltro::de($request, 'q');
        $puedeRevisar = $this->autorizacion->tienePermiso($request, self::PERMISO_REVISAR);

        $fotos = $this->bandeja->listar($estado, $busqueda === '' ? null : $busqueda);

        return view('verificacion::pages.fotos-de-drones.index', [
            ...$this->autorizacion->cascara($request),
            'fotos' => $fotos,
            'items' => array_map(fn (FotoEnBandeja $foto): array => $this->item($foto, $puedeRevisar), $fotos->items()),
            'filtros' => ['q' => $busqueda, 'estado' => $estado],
            'estadosFiltro' => $estados,
        ]);
    }

    public function revisar(Request $request, int $foto): RedirectResponse
    {
        abort_unless($this->autorizacion->tienePermiso($request, self::PERMISO_REVISAR), 403);

        $datos = $request->validate([
            'decision' => ['required', 'in:aprobar,rechazar'],
            'motivo' => ['required_if:decision,rechazar', 'nullable', 'string', 'max:500'],
        ], [
            'motivo.required_if' => __('flota.fotos.motivo_requerido'),
        ]);
        $aprobar = $datos['decision'] === 'aprobar';

        try {
            $this->bandeja->revisar((int) $request->user('interno')->getAuthIdentifier(), $foto, $aprobar, $datos['motivo'] ?? null);
        } catch (FotoDeDronNoRevisada $excepcion) {
            return back()->withErrors(['foto' => $excepcion->getMessage()]);
        }

        return back()->with('estado', __($aprobar ? 'flota.fotos.aprobada' : 'flota.fotos.rechazada'));
    }

    /** @return array<string, mixed> */
    private function item(FotoEnBandeja $foto, bool $puedeRevisar): array
    {
        $medio = ArchivoDeMedio::de(
            ruta: $foto->archivo,
            disco: null,
            nombreVisible: $foto->dron,
            mime: null,
            peso: null,
            url: static fn (VarianteDeMedio $variante): string => $variante === VarianteDeMedio::Original
                ? route('panel.cuentas.drones.foto', ['foto' => $foto->id], false)
                : route('panel.cuentas.drones.foto', ['foto' => $foto->id, 'variante' => $variante->value], false),
        );

        return (new ItemDeRevisionDeMedio(
            clave: 'f'.$foto->id,
            titulo: $foto->dron === '' ? __('flota.bandeja_fotos.dron_sin_nombre') : $foto->dron,
            estado: $foto->estado,
            estadoEtiqueta: __('flota.fotos.estado.'.$foto->estado),
            tono: match ($foto->estado) {
                'aprobada' => 'success',
                'rechazada' => 'danger',
                default => 'warning',
            },
            medio: $medio->aArray(),
            pendiente: $foto->estado === 'en_revision',
            puedeAprobar: $puedeRevisar && $foto->estado !== 'aprobada',
            puedeRechazar: $puedeRevisar && $foto->estado === 'en_revision',
            urlRevisar: route('panel.verificacion.fotos-de-drones.revisar', ['foto' => $foto->id], false),
            subtitulo: $foto->proveedor,
            urlFicha: route('panel.cuentas.drones.show', $foto->dronId, false),
            fecha: $foto->subidaEn?->format('d/m/Y'),
            motivo: $foto->motivo,
        ))->aArray();
    }
}
