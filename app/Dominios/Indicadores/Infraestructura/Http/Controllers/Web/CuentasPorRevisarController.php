<?php

namespace App\Dominios\Indicadores\Infraestructura\Http\Controllers\Web;

use App\Dominios\Indicadores\Aplicacion\AccionesSobreCuenta;
use App\Dominios\Indicadores\Aplicacion\Indicadores;
use App\Dominios\Indicadores\Contratos\DirectorioDeSujetos;
use App\Dominios\Indicadores\Contratos\HistorialDeCuenta;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Indicadores\Infraestructura\Eloquent\Accion;
use App\Dominios\Indicadores\Infraestructura\Http\Pestanas;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\EliminacionPorAdministrador;
use App\Dominios\Seguridad\Contratos\FotosDePerfil;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Mercado › Calificaciones › Usuarios por revisar (ADR 0111). Informa: las decisiones las toma una persona. */
final class CuentasPorRevisarController
{
    private const PERMISO_SUSPENDER = [
        'cliente' => 'solicitudes.cliente.suspender',
        'operador' => 'proveedores.operador.suspender',
    ];

    /** @param  iterable<DirectorioDeSujetos>  $directorios */
    public function __construct(
        private readonly AutorizacionPanelWeb $autorizacion,
        private readonly Indicadores $indicadores,
        private readonly Pestanas $pestanas,
        private readonly HistorialDeCuenta $historial,
        private readonly AccionesSobreCuenta $acciones,
        private readonly VetosDeCuentas $vetos,
        private readonly LecturaCuentas $personas,
        private readonly iterable $directorios,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $tipos = $this->pestanas->tipos($request);

        if ($tipos === []) {
            $otra = $this->pestanas->para($request, 'usuarios');
            abort_if($otra === [], 403);

            return redirect()->to($otra[0]['url']);
        }

        $tipo = in_array($request->query('tipo'), $tipos, true) ? (string) $request->query('tipo') : null;
        $nivel = in_array($request->query('nivel'), $this->indicadores->niveles(), true) ? (string) $request->query('nivel') : null;
        $ver = in_array($request->query('ver'), ['todas', 'cerradas'], true) ? (string) $request->query('ver') : null;
        $orden = in_array($request->query('orden'), ['recientes', 'antiguos'], true) ? (string) $request->query('orden') : null;
        $busqueda = trim((string) $request->query('q'));
        $encontrados = null;
        if ($busqueda !== '') {
            $encontrados = [];
            foreach ($this->directorios as $directorio) {
                array_push($encontrados, ...$directorio->buscar($busqueda));
            }
        }

        $cuentas = $this->indicadores->porRevisar($tipo === null ? $tipos : [$tipo], $nivel, $ver === 'todas', $encontrados, cerradas: $ver === 'cerradas', orden: $orden);

        $fichas = [];
        foreach ($this->directorios as $directorio) {
            $ids = array_values(array_map(fn (object $c): int => (int) $c->usuario_id, array_filter($cuentas->items(), fn (object $c): bool => $c->tipo === $directorio->tipo())));
            $fichas += $ids === [] ? [] : $directorio->fichas($ids);
        }

        $puedeVetar = $this->autorizacion->tienePermiso($request, 'seguridad.cuenta.vetar');
        // El tramo «Vetado» abre la misma lista que se cuenta.
        $verVetos = $request->query('ver') === 'vetos' || $request->query('nivel') === 'vetado';
        $tipoVetado = match ($request->query('tipo')) {
            'cliente' => 'cliente',
            'operador' => 'proveedor',
            default => null,
        };
        $vetos = $puedeVetar && $verVetos ? $this->vetos->vigentes(20, $tipoVetado) : null;
        $autores = $vetos === null ? [] : $this->personas->porIds(array_values(array_unique(array_map(fn (object $v): int => (int) $v->vetada_por, $vetos->items()))));

        return view('indicadores::pages.usuarios.index', [
            'puedeVetar' => $puedeVetar,
            'vetos' => $vetos,
            'cuentasVetadas' => $this->cuentasVetadas($vetos === null ? [] : array_map(fn (object $v): int => (int) $v->usuario_id, $vetos->items())),
            'autores' => $autores,
            ...$this->autorizacion->cascara($request),
            'pestanas' => $this->pestanas->para($request, 'usuarios'),
            'resumen' => array_intersect_key($this->indicadores->resumen(), array_flip($tipos)),
            'cuentas' => $cuentas,
            'fichas' => $fichas,
            'puede' => fn (string $permiso): bool => $this->autorizacion->tienePermiso($request, $permiso),
            'filtros' => ['tipo' => $tipo, 'nivel' => $nivel, 'ver' => $ver, 'orden' => $orden, 'q' => $busqueda],
            'opcionesNivel' => array_combine($this->indicadores->niveles(), array_map(fn (string $n): string => __('indicadores.nivel.'.$n), $this->indicadores->niveles())),
            'opcionesTipo' => array_combine($tipos, array_map(fn (string $t): string => __('indicadores.tipo.'.$t), $tipos)),
        ]);
    }

    public function show(Request $request, int $usuario): View
    {
        $tipos = $this->pestanas->tipos($request);
        abort_if($tipos === [], 403);

        [$sujeto, $directorio] = $this->sujeto($usuario);
        abort_unless($sujeto !== null, 404);
        abort_unless($this->autorizacion->tienePermiso($request, Pestanas::PERMISO_POR_TIPO[$sujeto->tipo]), 403);

        $puede = fn (string $permiso): bool => $this->autorizacion->tienePermiso($request, $permiso);
        $indicador = $this->indicadores->deFicha($usuario, $puede);
        // Las eliminadas y las de revisión de las tiendas no se miden.
        abort_if($indicador === null, 404);

        $ficha = $directorio->fichas([$usuario])[$usuario];

        $otra = $puede('seguridad.cuenta.vetar') ? $this->vetos->otraCuenta($usuario) : null;
        $otraCuenta = null;
        if ($otra !== null) {
            [$otroSujeto] = $this->sujeto($otra);
            if ($otroSujeto !== null && in_array($otroSujeto->tipo, $tipos, true)) {
                $otraCuenta = ['tipo' => $otroSujeto->tipo, 'url' => route('panel.calificaciones.usuarios.show', $otra)];
            }
        }

        $impedimentos = $this->acciones->impedimentosParaEliminar($sujeto, $indicador['nivel']);
        $registro = Accion::query()->where('usuario_id', $usuario)->orderByDesc('id')->limit(20)->get();
        $actores = $this->personas->porIds(array_values(array_filter($registro->pluck('actor_usuario_id')->all())));
        $calificaciones = $puede('calificaciones.calificacion.ver') ? $this->historial->calificaciones($sujeto) : null;

        return view('indicadores::pages.usuarios.show', [
            ...$this->autorizacion->cascara($request),
            'sujeto' => $sujeto,
            'ficha' => $ficha,
            // Misma condición que la página: sin permiso de ver la cuenta no se llega aquí. Es la foto de perfil, nunca la selfie.
            'fotoUrl' => app(FotosDePerfil::class)->urlDe($usuario),
            'indicador' => $indicador,
            'calificaciones' => $calificaciones,
            'ultimaFecha' => $indicador['ultima_actividad']?->format('d/m/Y') ?? '—',
            'promedio' => $indicador['promedio']['valor'] ?? '—',
            'cantidadDeCalificaciones' => $indicador['promedio']['cantidad'] ?? count($calificaciones ?? []),
            'penalizaciones' => $puede('calificaciones.sancion.ver') ? $this->historial->penalizaciones($sujeto) : null,
            'suspendible' => ($ficha['suspendible'] || $indicador['suspendida']) && $indicador['nivel'] !== 'vetado',
            'veto' => $this->vetos->vigente($usuario),
            'otraCuenta' => $otraCuenta,
            'puedeVetar' => $puede('seguridad.cuenta.vetar'),
            'puedeEliminar' => $puede('seguridad.cuenta.eliminar'),
            'puedeEscribir' => $puede('seguridad.cuenta.escribir'),
            'trabajoEnMarcha' => in_array('servicio_en_curso', $impedimentos, true),
            'impedimentos' => $impedimentos,
            'historialDeAcciones' => $registro->map(fn (Accion $a): array => [
                'fecha' => $a->getAttribute('created_at')->timezone('America/La_Paz'),
                'accion' => (string) $a->getAttribute('accion'),
                'actor' => $actores[$a->getAttribute('actor_usuario_id')]->nombre ?? '',
                'detalle' => (string) ($a->getAttribute('texto') ?? $a->getAttribute('motivo')),
            ])->all(),
            'puedeReactivar' => $indicador['suspendida'] && $indicador['nivel'] !== 'vetado' && $puede(self::PERMISO_SUSPENDER[$sujeto->tipo]),
            'puedeVerSolicitudes' => $puede('solicitudes.solicitud.ver'),
            'puedeSuspender' => $ficha['suspendible'] && $indicador['nivel'] !== 'vetado' && $puede(self::PERMISO_SUSPENDER[$sujeto->tipo]),
        ]);
    }

    /**
     * El nombre se lee de la cuenta viva: la tabla de vetos no guarda datos de la persona.
     *
     * @param  list<int>  $usuarios
     * @return array<int, array{nombre: string, tipo: ?string}>
     */
    private function cuentasVetadas(array $usuarios): array
    {
        $cuentas = [];
        foreach ($usuarios as $usuario) {
            [$sujeto, $directorio] = $this->sujeto($usuario);
            $eliminada = app(EliminacionPorAdministrador::class)->eliminada($usuario);
            $nombre = $sujeto === null || $eliminada ? null : ($directorio->fichas([$usuario])[$usuario]['nombre'] ?? null);
            $cuentas[$usuario] = [
                'nombre' => $nombre ?? __('indicadores.cuenta_eliminada'),
                'tipo' => $sujeto !== null ? $sujeto->tipo : Accion::query()->where('usuario_id', $usuario)->value('sujeto_tipo'),
            ];
        }

        return $cuentas;
    }

    /** @return array{0: ?SujetoDelIndicador, 1: ?DirectorioDeSujetos} */
    private function sujeto(int $usuarioId): array
    {
        foreach ($this->directorios as $directorio) {
            $sujeto = $directorio->sujeto($usuarioId);
            if ($sujeto !== null) {
                return [$sujeto, $directorio];
            }
        }

        return [null, null];
    }
}
