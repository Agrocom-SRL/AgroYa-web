<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Compartido\Aplicacion\GuardarConfiguracion;
use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Negociacion\Dominio\ReglaDePreferente;
use App\Dominios\Solicitudes\Contratos\LecturaCultivos;
use App\Dominios\Solicitudes\Contratos\LecturaParaPreferentes;
use App\Dominios\Solicitudes\Contratos\LecturaUbicaciones;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** La configuración de las solicitudes preferentes desde el panel (ADR 0120): lo que hay, sus opciones, guardar y medir el efecto. */
final class ConfigurarPreferentes
{
    public const int DIAS_DEL_EFECTO = 90;

    public function __construct(
        private readonly ReservaPreferente $reserva,
        private readonly LecturaConfiguracion $configuracion,
        private readonly GuardarConfiguracion $guardar,
        private readonly LecturaCultivos $cultivos,
        private readonly LecturaUbicaciones $ubicaciones,
        private readonly LecturaParaPreferentes $solicitudes,
    ) {}

    /** @return array{encendida: bool, minutos: string, criterios_exigidos: string, hectareas_minimas: string, limpiezas: list<string>, cultivos: list<string>, provincias: list<string>} */
    public function actual(): array
    {
        $regla = $this->reserva->regla();

        return [
            'encendida' => $this->reserva->encendida(),
            'minutos' => (string) ($this->configuracion->valor('preferentes.minutos') ?? 30),
            'criterios_exigidos' => (string) $regla->exigidos,
            'hectareas_minimas' => (string) $regla->hectareasMinimas,
            'limpiezas' => $regla->limpiezas,
            'cultivos' => $regla->cultivos,
            'provincias' => $regla->provincias,
        ];
    }

    /** @return list<string> */
    public function limpiezas(): array
    {
        return $this->solicitudes->limpiezas();
    }

    /** @return list<string> Los cultivos del catálogo activo. */
    public function cultivosActivos(): array
    {
        return array_column($this->cultivos->activos(), 'nombre');
    }

    /** @return list<array{codigo: string, nombre: string, provincias: list<array{codigo: string, nombre: string}>}> */
    public function departamentos(): array
    {
        return $this->ubicaciones->catalogo();
    }

    /** @param  array{encendida: bool, minutos: string, criterios_exigidos: string, hectareas_minimas: string, limpiezas: list<string>, cultivos: list<string>, provincias: list<string>}  $datos */
    public function guardar(array $datos): void
    {
        $antes = $this->actual();
        $cambios = [];

        foreach ($datos as $campo => $valor) {
            $anterior = $antes[$campo];

            if (is_array($valor) && is_array($anterior)) {
                sort($valor);
                sort($anterior);
            }

            if ($valor === $anterior) {
                continue;
            }

            $cambios["preferentes.{$campo}"] = match (true) {
                is_array($valor) => (string) json_encode($valor, JSON_UNESCAPED_UNICODE),
                is_bool($valor) => $valor ? '1' : '0',
                default => $valor,
            };
        }

        DB::transaction(function () use ($cambios): void {
            // Un valor vacío no se guarda: quitar las hectáreas mínimas es borrar su valor.
            if (($cambios['preferentes.hectareas_minimas'] ?? null) === '') {
                $this->guardar->eliminar('preferentes.hectareas_minimas');
            }

            $this->guardar->ejecutar('preferentes', $cambios);
        });
    }

    /**
     * Con la regla del motor y sin guardar nada: cuántas de las publicadas (sin las urgentes) habrían sido preferentes.
     *
     * @param  array{criterios_exigidos: string, hectareas_minimas: string, limpiezas: list<string>, cultivos: list<string>, provincias: list<string>}  $datos
     * @return array{total: int, preferentes: int}
     */
    public function efecto(array $datos): array
    {
        $regla = new ReglaDePreferente(
            (int) $datos['criterios_exigidos'],
            $datos['hectareas_minimas'] === '' ? null : $datos['hectareas_minimas'],
            $datos['limpiezas'],
            $datos['cultivos'],
            $datos['provincias'],
        );
        $total = $preferentes = 0;

        foreach ($this->solicitudes->publicadasDesde(Carbon::now()->subDays(self::DIAS_DEL_EFECTO)) as $solicitud) {
            $total++;
            $preferentes += $regla->esPreferente($solicitud['hectareas'], $solicitud['limpieza'], $solicitud['cultivo'], $solicitud['provincia']) ? 1 : 0;
        }

        return ['total' => $total, 'preferentes' => $preferentes];
    }
}
