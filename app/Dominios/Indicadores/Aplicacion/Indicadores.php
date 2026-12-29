<?php

namespace App\Dominios\Indicadores\Aplicacion;

use App\Dominios\Indicadores\Contratos\DirectorioDeSujetos;
use App\Dominios\Indicadores\Contratos\FuenteDeAcciones;
use App\Dominios\Indicadores\Contratos\FuenteDeCalificaciones;
use App\Dominios\Indicadores\Contratos\FuenteDeHechos;
use App\Dominios\Indicadores\Contratos\HechoDeRiesgo;
use App\Dominios\Indicadores\Contratos\IndicadoresDeCuentas;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Indicadores\Dominio\Calculo;
use App\Dominios\Seguridad\Contratos\ActividadDeCuentas;
use App\Dominios\Seguridad\Contratos\VetosDeCuentas;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/** Junta los hechos de cada módulo, aplica la fórmula y guarda la posición en `ind_posiciones`. */
final class Indicadores implements IndicadoresDeCuentas
{
    /**
     * @param  iterable<DirectorioDeSujetos>  $directorios
     * @param  iterable<FuenteDeHechos>  $fuentes
     * @param  iterable<FuenteDeAcciones>  $acciones
     */
    public function __construct(
        private readonly iterable $directorios,
        private readonly iterable $fuentes,
        private readonly FuenteDeCalificaciones $calificaciones,
        private readonly ActividadDeCuentas $actividad,
        private readonly iterable $acciones,
        private readonly VetosDeCuentas $vetos,
    ) {}

    /** Permiso del panel para ver cada clase de hecho: la tarjeta no cuenta lo que el rol no puede ver en su módulo. */
    private const PERMISOS = [
        'rescision' => 'calificaciones.sancion.ver',
        'reclamo_en_contra' => 'reclamos.reclamo.ver',
        'reclamo_parcial' => 'reclamos.reclamo.ver',
        'reporte_confirmado' => 'negociacion.reporte.ver',
        'promedio' => 'calificaciones.calificacion.ver',
    ];

    public function refrescar(int $usuarioId): void
    {
        $this->guardar($usuarioId, $this->actividad->idsSinIndicador());
    }

    public function refrescarEntidad(string $entidad, int $id): void
    {
        foreach ($this->directorios as $directorio) {
            $usuarioId = $directorio->usuarioDe($entidad, $id);
            if ($usuarioId !== null) {
                $this->refrescar($usuarioId);
            }
        }
    }

    /** La tarea diaria: la inactividad avanza sola y los hechos salen de la ventana. */
    public function refrescarTodos(): int
    {
        $excluidas = $this->actividad->idsSinIndicador();
        $vivas = [];
        foreach ($this->directorios as $directorio) {
            foreach (array_diff($directorio->usuarios(), $excluidas) as $usuarioId) {
                $this->guardar($usuarioId, $excluidas);
                $vivas[] = $usuarioId;
            }
        }

        // Lo que ya no se mide (eliminada, de revisión o sin ficha) sale del resumen.
        DB::table('ind_posiciones')->whereIn('usuario_id', $excluidas)->delete();
        DB::table('ind_posiciones')->whereNotIn('usuario_id', $vivas)->whereNull('vetado_en')->delete();

        return count($vivas);
    }

    /** Las cuentas que todavía no tienen posición (recién desplegado o recién creadas), de a tandas. */
    public function refrescarFaltantes(int $maximo = 500): int
    {
        $excluidas = $this->actividad->idsSinIndicador();
        $calculadas = DB::table('ind_posiciones')->pluck('usuario_id')->map(fn ($id): int => (int) $id)->all();

        $faltan = [];
        foreach ($this->directorios as $directorio) {
            array_push($faltan, ...array_diff($directorio->usuarios(), $calculadas, $excluidas));
        }
        $faltan = array_slice($faltan, 0, $maximo);

        foreach ($faltan as $usuarioId) {
            $this->guardar($usuarioId, $excluidas);
        }

        return count($faltan);
    }

    /** Los niveles que piden que una persona mire la cuenta. */
    private const POR_ATENDER = ['vetado', 'bloquear', 'observacion', 'atencion'];

    public function porRevisar(array $tipos, ?string $nivel, bool $todas, ?array $soloUsuarios = null, int $porPagina = 20, bool $cerradas = false, ?string $orden = null): LengthAwarePaginator
    {
        return $this->cuentas($tipos)
            ->when($nivel !== null, fn (QueryBuilder $c) => $c->where('nivel', $nivel))
            ->when($soloUsuarios !== null, fn (QueryBuilder $c) => $c->whereIn('usuario_id', $soloUsuarios))
            ->when($cerradas, fn (QueryBuilder $c) => $c->where(fn (QueryBuilder $q) => $q->where('suspendida', true)->orWhere('nivel', 'vetado')))
            ->when($nivel === null && ! $todas && ! $cerradas && $soloUsuarios === null, fn (QueryBuilder $c) => $this->pendientes($c))
            // Mayor riesgo primero: el vetado y, después, de rojo a blanco.
            ->when($orden === 'recientes', fn (QueryBuilder $c) => $c->orderByDesc('ultima_actividad_en'))
            ->when($orden === 'antiguos', fn (QueryBuilder $c) => $c->orderBy('ultima_actividad_en'))
            ->orderByRaw("CASE WHEN nivel = 'vetado' THEN -101 ELSE posicion END")
            ->orderBy('usuario_id')
            ->paginate($porPagina, ['usuario_id', 'tipo', 'posicion', 'nivel', 'suspendida', 'hechos', 'ultima_actividad_en'])
            ->withQueryString();
    }

    public function porAtender(array $tipos): int
    {
        return (int) rescue(fn (): int => $this->pendientes($this->cuentas($tipos))->count(), 0);
    }

    /** Una cuenta suspendida o vetada ya se decidió: no queda pendiente. */
    private function pendientes(QueryBuilder $consulta): QueryBuilder
    {
        return $consulta->whereIn('nivel', self::POR_ATENDER)->where('nivel', '!=', 'vetado')->where('suspendida', false);
    }

    /** @param  list<string>  $tipos */
    private function cuentas(array $tipos): QueryBuilder
    {
        return DB::table('ind_posiciones')->whereIn('tipo', $tipos)->whereNotIn('usuario_id', $this->actividad->idsSinIndicador());
    }

    /**
     * Los hechos que puede ver quien pregunta, en el orden guardado, y cuántos quedan reservados.
     *
     * @param  list<array{tipo: string, puntos: int}>  $hechos  lo guardado en `ind_posiciones.hechos`
     * @param  \Closure(string): bool  $puede
     * @return array{visibles: list<array{tipo: string, puntos: int}>, ocultos: int}
     */
    public static function visibles(array $hechos, \Closure $puede): array
    {
        $visibles = array_values(array_filter($hechos, fn (array $h): bool => $puede(self::PERMISOS[$h['tipo']])));

        return ['visibles' => $visibles, 'ocultos' => count($hechos) - count($visibles)];
    }

    public function deFicha(int $usuarioId, ?\Closure $puede = null): ?array
    {
        return rescue(function () use ($usuarioId, $puede): ?array {
            $ficha = $this->guardar($usuarioId, $this->actividad->idsSinIndicador());

            if ($ficha === null) {
                return null;
            }

            $visible = static fn (string $tipo): bool => $puede !== null && $puede(self::PERMISOS[$tipo]);
            $total = count($ficha['hechos']);
            // Cifras de la cuenta entera: cuentan también lo que el rol no puede ver en detalle.
            $ficha['puntos'] = array_sum(array_column($ficha['hechos'], 'puntos'));
            $ficha['cantidad_de_hechos'] = $total;
            $ficha['hechos'] = array_values(array_filter($ficha['hechos'], static fn (array $h): bool => $visible($h['tipo'])));
            $ocultos = $total - count($ficha['hechos']);

            // El enlace de una rescisión va a la solicitud: sin ese permiso daría 403.
            if ($puede === null || ! $puede('solicitudes.solicitud.ver')) {
                $ficha['hechos'] = array_map(static fn (array $h): array => $h['tipo'] === 'rescision' ? [...$h, 'url' => null] : $h, $ficha['hechos']);
            }

            if (($ficha['promedio']['puntos'] ?? 0) > 0 && ! $visible('promedio')) {
                $ficha['promedio'] = null;
                $ocultos++;
            }

            return [...$ficha, 'ocultos' => $ocultos];
        });
    }

    public function resumen(): array
    {
        return rescue(function (): array {
            $excluidas = $this->actividad->idsSinIndicador();
            $resumen = [];
            // El vetado se cuenta sobre los vetos, como su lista, no sobre la posición calculada.
            $vetadas = $this->vetos->vigentesPorTipoDeCuenta();
            foreach ($this->directorios as $directorio) {
                $tipo = $directorio->tipo();
                $cuentas = DB::table('ind_posiciones')->where('tipo', $tipo)->whereNotIn('usuario_id', $excluidas)
                    ->groupBy('nivel')->selectRaw('nivel, COUNT(*) as total')->pluck('total', 'nivel');
                foreach (Calculo::NIVELES as $nivel) {
                    $resumen[$tipo][$nivel] = (int) ($cuentas[$nivel] ?? 0);
                }
                $resumen[$tipo]['vetado'] = $vetadas[$tipo === 'cliente' ? 'cliente' : 'proveedor'] ?? 0;
            }

            return $resumen;
        }, []);
    }

    /** El color del lado de uso según cuánto hace de la última actividad, para la tarjeta de la cuenta. */
    public function nivelDeUso(?DateTimeInterface $ultima): string
    {
        ['activo' => $activo, 'poco_uso' => $poco, 'uso_escaso' => $escaso] = config('indicadores.dias');
        $dias = $ultima === null ? PHP_INT_MAX : (int) Carbon::instance($ultima)->diffInDays(now(), true);

        return match (true) {
            $dias <= $activo => 'activo',
            $dias <= $poco => 'poco_uso',
            $dias <= $escaso => 'uso_escaso',
            default => 'sin_actividad',
        };
    }

    public function niveles(): array
    {
        return Calculo::NIVELES;
    }

    /**
     * @param  list<int>  $revision
     * @return array{posicion: int, nivel: string, ultima_actividad: ?Carbon, hechos: list<array{tipo: string, fecha: DateTimeInterface, puntos: int, url: ?string}>, promedio: ?array{valor: string, cantidad: int, puntos: int}, suspendida: bool}|null
     */
    private function guardar(int $usuarioId, array $revision): ?array
    {
        if (in_array($usuarioId, $revision, true)) {
            DB::table('ind_posiciones')->where('usuario_id', $usuarioId)->delete();

            return null;
        }

        $sujeto = $this->sujeto($usuarioId);
        $actividad = $sujeto === null ? null : $this->actividad->de($usuarioId);

        if ($sujeto === null || $actividad === null) {
            return null;
        }

        $calculo = new Calculo((array) config('indicadores'));
        $ahora = Carbon::now();
        $desde = $ahora->copy()->subDays((int) config('indicadores.ventana_dias'));

        $hechos = [];
        foreach ($this->fuentes as $fuente) {
            foreach ($fuente->hechos($sujeto, $desde) as $hecho) {
                $hechos[] = $this->conContraparteResuelta($hecho);
            }
        }

        $cuentan = $calculo->hechosQueCuentan($hechos);
        $promedio = $calculo->promedio(
            $this->calificaciones->recibidas($sujeto, $desde),
            array_values(array_filter(array_map(fn (array $c): ?int => $c['hecho']->solicitudId, $cuentan))),
        );
        $puntos = array_sum(array_column($cuentan, 'puntos')) + ($promedio['puntos'] ?? 0);

        // Punto de entrada del veto: la columna la marcará un administrador (todavía no hay pantalla).
        $vetado = DB::table('ind_posiciones')->where('usuario_id', $usuarioId)->whereNotNull('vetado_en')->exists()
            || $this->vetos->vigente($usuarioId) !== null;
        $ultimaAccion = $this->ultimaAccion($sujeto);
        $ultima = $ultimaAccion !== null && $ultimaAccion > $actividad['ultima'] ? Carbon::instance($ultimaAccion) : $actividad['ultima'];
        $resultado = $calculo->resultado($puntos, $ultima, $actividad['creada'], $ahora, $vetado, $ultimaAccion !== null);

        // Los hechos de más peso primero: la lista muestra los dos principales.
        $resumen = array_map(fn (array $c): array => ['tipo' => $c['hecho']->tipo, 'puntos' => $c['puntos']], $cuentan);
        if (($promedio['puntos'] ?? 0) > 0) {
            $resumen[] = ['tipo' => 'promedio', 'puntos' => $promedio['puntos']];
        }
        usort($resumen, fn (array $a, array $b): int => $b['puntos'] <=> $a['puntos']);

        DB::table('ind_posiciones')->upsert(
            [['usuario_id' => $usuarioId, 'tipo' => $sujeto->tipo, ...$resultado, 'suspendida' => $sujeto->suspendida, 'hechos' => json_encode($resumen), 'ultima_actividad_en' => $ultima, 'calculado_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora]],
            ['usuario_id'],
            ['tipo', 'posicion', 'nivel', 'suspendida', 'hechos', 'ultima_actividad_en', 'calculado_en', 'updated_at'],
        );

        usort($cuentan, fn (array $a, array $b): int => $b['hecho']->fecha <=> $a['hecho']->fecha);

        return [
            ...$resultado,
            'suspendida' => $sujeto->suspendida,
            'ultima_actividad' => $ultima,
            'hechos' => array_map(fn (array $c): array => [
                'tipo' => $c['hecho']->tipo,
                'fecha' => $c['hecho']->fecha,
                'puntos' => $c['puntos'],
                'url' => $c['hecho']->ruta !== null && Route::has($c['hecho']->ruta) ? route($c['hecho']->ruta, $c['hecho']->origenId) : null,
            ], $cuentan),
            'promedio' => $promedio,
        ];
    }

    /** La última vez que la cuenta hizo algo; si nunca hizo nada, su registro. `null` si la cuenta no existe. */
    public function ultimaActividad(SujetoDelIndicador $sujeto): ?DateTimeInterface
    {
        $actividad = $this->actividad->de($sujeto->usuarioId);

        if ($actividad === null) {
            return null;
        }

        return max($actividad['ultima'], $this->ultimaAccion($sujeto)) ?? $actividad['creada'];
    }

    private function ultimaAccion(SujetoDelIndicador $sujeto): ?DateTimeInterface
    {
        $ultima = null;
        foreach ($this->acciones as $fuente) {
            $ultima = max($ultima, $fuente->ultimaAccion($sujeto));
        }

        return $ultima;
    }

    private function sujeto(int $usuarioId): ?SujetoDelIndicador
    {
        foreach ($this->directorios as $directorio) {
            $sujeto = $directorio->sujeto($usuarioId);
            if ($sujeto !== null) {
                return $sujeto;
            }
        }

        return null;
    }

    /** `usuario:ID` (reportes del chat) pasa a la misma clave que usan los demás hechos. */
    private function conContraparteResuelta(HechoDeRiesgo $h): HechoDeRiesgo
    {
        if (! str_starts_with($h->contraparte, 'usuario:')) {
            return $h;
        }

        $sujeto = $this->sujeto((int) substr($h->contraparte, 8));
        $clave = match (true) {
            $sujeto?->clienteId !== null => "cliente:{$sujeto->clienteId}",
            $sujeto?->proveedorId !== null => "proveedor:{$sujeto->proveedorId}",
            default => $h->contraparte,
        };

        return new HechoDeRiesgo($h->tipo, $h->fecha, $h->solicitudId, $clave, $h->puntos, $h->ruta, $h->origenId);
    }
}
