<?php

use App\Dominios\Compartido\Dominio\CentroideDeGeometria;

$anillo = [[-63.0, -17.0], [-62.0, -17.0], [-62.0, -16.0], [-63.0, -16.0], [-63.0, -17.0]];

test('un punto es su propio centro, con [longitud, latitud]', function () {
    expect(CentroideDeGeometria::de(['type' => 'Point', 'coordinates' => [-63.1821, -17.7833]]))
        ->toBe(['latitud' => -17.7833, 'longitud' => -63.1821]);
});

test('un polígono promedia los vértices de su anillo exterior', function () use ($anillo) {
    $centro = CentroideDeGeometria::de(['type' => 'Polygon', 'coordinates' => [$anillo]]);

    expect($centro['latitud'])->toEqualWithDelta(-16.6, 0.0001)
        ->and($centro['longitud'])->toEqualWithDelta(-62.6, 0.0001);
});

test('un multipolígono usa el primer polígono', function () use ($anillo) {
    $multi = CentroideDeGeometria::de(['type' => 'MultiPolygon', 'coordinates' => [[$anillo], [[[10, 10], [11, 10], [10, 11], [10, 10]]]]]);

    expect($multi)->toBe(CentroideDeGeometria::de(['type' => 'Polygon', 'coordinates' => [$anillo]]));
});

test('un Feature y una FeatureCollection dan el centro de su geometría', function () use ($anillo) {
    $poligono = ['type' => 'Polygon', 'coordinates' => [$anillo]];
    $feature = ['type' => 'Feature', 'geometry' => $poligono, 'properties' => []];

    expect(CentroideDeGeometria::de($feature))->toBe(CentroideDeGeometria::de($poligono))
        ->and(CentroideDeGeometria::de(['type' => 'FeatureCollection', 'features' => [$feature]]))->toBe(CentroideDeGeometria::de($poligono));
});

test('una geometría nula, vacía o inválida no tiene centro', function () {
    expect(CentroideDeGeometria::de(null))->toBeNull()
        ->and(CentroideDeGeometria::de([]))->toBeNull()
        ->and(CentroideDeGeometria::de(['type' => 'LineString', 'coordinates' => [[0, 0], [1, 1]]]))->toBeNull()
        ->and(CentroideDeGeometria::de(['type' => 'Polygon', 'coordinates' => []]))->toBeNull()
        ->and(CentroideDeGeometria::de(['type' => 'Polygon', 'coordinates' => [[['x'], 5]]]))->toBeNull()
        ->and(CentroideDeGeometria::de(['type' => 'Point', 'coordinates' => 'texto']))->toBeNull()
        ->and(CentroideDeGeometria::de(['type' => 'FeatureCollection', 'features' => []]))->toBeNull();
});
