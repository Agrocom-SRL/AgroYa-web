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
use Illuminate\Database\Eloquent\Builder;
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
    ) {}

    public function refrescar(int $usuarioId): void
    {
        $this->guardar($usuarioId, $this->actividad->idsDeRevision());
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
        $revision = $this->actividad->idsDeRevision();
        DB::table('ind_posiciones')->whereIn('usuario_id', $revision)->delete();

        $vivas = [];
        foreach ($this->directorios as $directorio) {
            foreach ($directorio->usuarios() as $usuarioId) {
                $this->guardar($usuarioId, $revision);
                $vivas[] = $usuarioId;
            }
        }

        // Las cuentas que ya no son de un cliente u operador dejan de contarse en el resumen.
        DB::table('ind_posiciones')->whereNotIn('usuario_id', $vivas)->whereNull('vetado_en')->delete();

        return count($vivas);
    }

    public function aplicar(Builder $consulta, string $tipo, string $columnaUsuario, ?string $nivel, ?string $orden): void
    {
        // Un fallo del indicador se reporta y nunca tumba el listado ni la ficha.
        rescue(fn () => $this->completar($tipo));

        if ($nivel !== null) {
            $consulta->whereIn($columnaUsuario, fn ($sub) => $sub->select('usuario_id')->from('ind_posiciones')->where('nivel', $nivel));
        }

        if ($orden === 'riesgo' || $orden === 'inactividad') {
            $consulta->orderBy(
                DB::table('ind_posiciones')->select('posicion')->whereColumn('ind_posiciones.usuario_id', $consulta->getModel()->qualifyColumn($columnaUsuario)),
                $orden === 'riesgo' ? 'asc' : 'desc',
            );
        }
    }

    public function deListado(array $usuarioIds): array
    {
        return rescue(fn (): array => DB::table('ind_posiciones')->whereIn('usuario_id', $usuarioIds)->get(['usuario_id', 'posicion', 'nivel'])
            ->mapWithKeys(fn (object $f): array => [(int) $f->usuario_id => ['posicion' => (int) $f->posicion, 'nivel' => (string) $f->nivel]])
            ->all(), []);
    }

    public function deFicha(int $usuarioId): ?array
    {
        return rescue(fn (): ?array => $this->guardar($usuarioId, $this->actividad->idsDeRevision()));
    }

    public function resumen(): array
    {
        return rescue(fn (): array => $this->contar(), []);
    }

    /** @return array<string, array<string, int>> */
    private function contar(): array
    {
        $resumen = [];
        foreach ($this->directorios as $directorio) {
            $tipo = $directorio->tipo();
            $this->completar($tipo);
            $cuentas = DB::table('ind_posiciones')->where('tipo', $tipo)->groupBy('nivel')->selectRaw('nivel, COUNT(*) as total')->pluck('total', 'nivel');
            foreach (Calculo::NIVELES as $nivel) {
                $resumen[$tipo][$nivel] = (int) ($cuentas[$nivel] ?? 0);
            }
        }

        return $resumen;
    }

    public function niveles(): array
    {
        return Calculo::NIVELES;
    }

    private function completar(string $tipo): void
    {
        foreach ($this->directorios as $directorio) {
            if ($directorio->tipo() !== $tipo) {
                continue;
            }

            $revision = $this->actividad->idsDeRevision();
            $calculadas = DB::table('ind_posiciones')->pluck('usuario_id')->map(fn ($id): int => (int) $id)->all();
            foreach (array_diff($directorio->usuarios(), $calculadas, $revision) as $usuarioId) {
                $this->guardar($usuarioId, $revision);
            }
        }
    }

    /**
     * @param  list<int>  $revision
     * @return array{posicion: int, nivel: string, ultima_actividad: ?Carbon, hechos: list<array{tipo: string, fecha: \DateTimeInterface, puntos: int, url: ?string}>, promedio: ?array{valor: string, cantidad: int, puntos: int}}|null
     */
    private function guardar(int $usuarioId, array $revision): ?array
    {
        $sujeto = in_array($usuarioId, $revision, true) ? null : $this->sujeto($usuarioId);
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
        $vetado = DB::table('ind_posiciones')->where('usuario_id', $usuarioId)->whereNotNull('vetado_en')->exists();
        $ultimaAccion = null;
        foreach ($this->acciones as $fuente) {
            $ultimaAccion = max($ultimaAccion, $fuente->ultimaAccion($sujeto));
        }
        $ultima = $ultimaAccion !== null && $ultimaAccion > $actividad['ultima'] ? Carbon::instance($ultimaAccion) : $actividad['ultima'];
        $resultado = $calculo->resultado($puntos, $ultima, $actividad['creada'], $ahora, $vetado, $ultimaAccion !== null);

        DB::table('ind_posiciones')->upsert(
            [['usuario_id' => $usuarioId, 'tipo' => $sujeto->tipo, ...$resultado, 'calculado_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora]],
            ['usuario_id'],
            ['tipo', 'posicion', 'nivel', 'calculado_en', 'updated_at'],
        );

        usort($cuentan, fn (array $a, array $b): int => $b['hecho']->fecha <=> $a['hecho']->fecha);

        return [
            ...$resultado,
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
