<?php

use App\Dominios\Solicitudes\Dominio\ColorDeCliente;

/** Matiz (0-360) y saturación (0-1) de un color #RRGGBB. */
function matizYSaturacion(string $hex): array
{
    [$r, $g, $b] = array_map(fn (string $c): float => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));
    $max = max($r, $g, $b);
    $min = min($r, $g, $b);
    $d = $max - $min;
    if ($d === 0.0) {
        return [0.0, 0.0];
    }
    $h = match ($max) {
        $r => 60 * fmod((($g - $b) / $d) + 6, 6),
        $g => 60 * ((($b - $r) / $d) + 2),
        default => 60 * ((($r - $g) / $d) + 4),
    };

    return [$h, $d / ($max === 0.0 ? 1 : $max)];
}

it('da el mismo color a un cliente siempre, de la paleta', function () {
    expect(ColorDeCliente::de(42))->toBe(ColorDeCliente::de(42))->toBeIn(ColorDeCliente::PALETA);
});

it('reparte ids consecutivos sin repetir hasta agotar la paleta', function () {
    $colores = array_map(fn (int $id): string => ColorDeCliente::de($id), range(1, count(ColorDeCliente::PALETA)));

    expect(array_unique($colores))->toHaveCount(count(ColorDeCliente::PALETA));
});

it('la paleta no tiene verdes (salvo limas), ni tonos del naranja de acento ni del vino de peligro', function () {
    expect(ColorDeCliente::PALETA)->toHaveCount(16)->and(array_unique(ColorDeCliente::PALETA))->toHaveCount(16);

    foreach (ColorDeCliente::PALETA as $hex) {
        [$matiz, $saturacion] = matizYSaturacion($hex);
        if ($saturacion < 0.25) {
            continue; // gris pizarra
        }
        // Rojos, vinos, naranjas, ámbar y amarillos (330°-360° y 0°-60°) quedan para el estado; verdes 90°-170°, fuera.
        $prohibido = $matiz >= 330 || $matiz < 60 || ($matiz > 90 && $matiz < 175);
        expect($prohibido)->toBeFalse("{$hex} (matiz {$matiz})");
    }
});
