<?php

namespace App\Dominios\Indicadores\Dominio;

use App\Dominios\Indicadores\Contratos\CalificacionRecibida;
use App\Dominios\Indicadores\Contratos\HechoDeRiesgo;
use DateTimeInterface;

/** La fórmula del indicador (ADR 0111). Pura: recibe los hechos y los parámetros de `config/indicadores.php`. */
final class Calculo
{
    /** De peor riesgo a más inactivo. `vetado` solo lo marca un administrador. */
    public const NIVELES = ['vetado', 'bloquear', 'observacion', 'atencion', 'leve', 'activo', 'nuevo', 'poco_uso', 'uso_escaso', 'sin_actividad'];

    private const DIA = 86400;

    /** @param array<string, mixed> $p */
    public function __construct(private readonly array $p) {}

    /**
     * Los hechos que puntúan: un trabajo cuenta una vez (la señal mayor) y la misma contraparte una vez cada 90 días.
     *
     * @param  list<HechoDeRiesgo>  $hechos
     * @return list<array{hecho: HechoDeRiesgo, puntos: int}>
     */
    public function hechosQueCuentan(array $hechos): array
    {
        $conPuntos = array_map(fn (HechoDeRiesgo $h): array => ['hecho' => $h, 'puntos' => $h->puntos ?? (int) ($this->p['pesos'][$h->tipo] ?? 0)], $hechos);
        usort($conPuntos, fn (array $a, array $b): int => [$b['puntos'], $b['hecho']->fecha] <=> [$a['puntos'], $a['hecho']->fecha]);

        $cuentan = [];
        foreach ($conPuntos as $candidato) {
            $hecho = $candidato['hecho'];
            $repetido = false;
            foreach ($cuentan as $previo) {
                $otro = $previo['hecho'];
                $mismoTrabajo = $hecho->solicitudId !== null && $hecho->solicitudId === $otro->solicitudId;
                $mismaParte = $hecho->contraparte === $otro->contraparte
                    && abs($hecho->fecha->getTimestamp() - $otro->fecha->getTimestamp()) < $this->p['dias_por_contraparte'] * self::DIA;
                $repetido = $repetido || $mismoTrabajo || $mismaParte;
            }

            if (! $repetido && $candidato['puntos'] > 0) {
                $cuentan[] = $candidato;
            }
        }

        return $cuentan;
    }

    /**
     * Promedio en el que cada persona pesa una sola vez. Los trabajos que ya puntuaron como hecho no entran.
     *
     * @param  list<CalificacionRecibida>  $calificaciones
     * @param  list<int>  $trabajosYaContados
     * @return array{valor: string, cantidad: int, puntos: int}|null `null` sin los mínimos.
     */
    public function promedio(array $calificaciones, array $trabajosYaContados = []): ?array
    {
        $porTrabajo = [];
        foreach ($calificaciones as $c) {
            if (in_array($c->solicitudId, $trabajosYaContados, true)) {
                continue;
            }
            if (! isset($porTrabajo[$c->solicitudId]) || $c->estrellas < $porTrabajo[$c->solicitudId]->estrellas) {
                $porTrabajo[$c->solicitudId] = $c;
            }
        }

        $porPersona = [];
        foreach ($porTrabajo as $c) {
            $porPersona[$c->contraparte][] = $c->estrellas;
        }

        if (count($porTrabajo) < $this->p['calificaciones_minimas'] || count($porPersona) < $this->p['personas_minimas']) {
            return null;
        }

        $medias = array_map(fn (array $e): float => array_sum($e) / count($e), $porPersona);
        $valor = round(array_sum($medias) / count($medias), 2);

        $puntos = 0;
        foreach ($this->p['cortes_de_promedio'] as $corte => $valeN) {
            if ($valor < (float) $corte) {
                $puntos = max($puntos, (int) $valeN);
            }
        }

        return ['valor' => number_format($valor, 2, '.', ''), 'cantidad' => count($porTrabajo), 'puntos' => $puntos];
    }

    public function posicionDeRiesgo(int $puntos): int
    {
        $anterior = [0, 0];
        foreach ($this->p['anclas'] as $enPuntos => $posicion) {
            if ($puntos <= $enPuntos) {
                return $enPuntos === $anterior[0]
                    ? $posicion
                    : (int) round($anterior[1] + ($posicion - $anterior[1]) * ($puntos - $anterior[0]) / ($enPuntos - $anterior[0]));
            }
            $anterior = [$enPuntos, $posicion];
        }

        return -100;
    }

    /**
     * El riesgo manda: la inactividad solo se mira con cero puntos.
     *
     * @return array{posicion: int, nivel: string}
     */
    public function resultado(int $puntos, ?DateTimeInterface $ultima, DateTimeInterface $creada, DateTimeInterface $ahora, bool $vetado = false, bool $hizoAlgo = false): array
    {
        if ($vetado) {
            return ['posicion' => -100, 'nivel' => 'vetado'];
        }

        if ($puntos > 0) {
            $posicion = $this->posicionDeRiesgo($puntos);
            foreach ($this->p['niveles_de_riesgo'] as $nivel => $maxima) {
                if ($posicion <= $maxima) {
                    return ['posicion' => $posicion, 'nivel' => $nivel];
                }
            }
        }

        // Solo se registró: no hizo nada y tampoco volvió a abrir la app después de ese día.
        if ($ultima === null || (! $hizoAlgo && $ultima->format('Y-m-d') <= $creada->format('Y-m-d'))) {
            return $this->dias($creada, $ahora) <= $this->p['dias_de_gracia_al_registrarse']
                ? ['posicion' => $this->p['posicion_recien_registrado'], 'nivel' => 'nuevo']
                : ['posicion' => 100, 'nivel' => 'sin_actividad'];
        }

        $dias = $this->dias($ultima, $ahora);
        ['activo' => $activo, 'poco_uso' => $poco, 'uso_escaso' => $escaso] = $this->p['dias'];

        return match (true) {
            $dias <= $activo => ['posicion' => 0, 'nivel' => 'activo'],
            $dias <= $poco => ['posicion' => $this->tramo($dias, $activo + 1, $poco, 10, 40), 'nivel' => 'poco_uso'],
            $dias <= $escaso => ['posicion' => $this->tramo($dias, $poco + 1, $escaso, 41, 99), 'nivel' => 'uso_escaso'],
            default => ['posicion' => 100, 'nivel' => 'sin_actividad'],
        };
    }

    private function dias(DateTimeInterface $desde, DateTimeInterface $hasta): int
    {
        return intdiv(max(0, $hasta->getTimestamp() - $desde->getTimestamp()), self::DIA);
    }

    private function tramo(int $dias, int $de, int $a, int $min, int $max): int
    {
        return (int) round($min + ($max - $min) * ($dias - $de) / max(1, $a - $de));
    }
}
