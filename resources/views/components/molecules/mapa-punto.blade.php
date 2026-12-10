{{--
    Molecule: mapa-punto
    Mapa satelital de solo lectura con el punto de un terreno y, si hay geometría,
    su polígono. Sin latitud y longitud no hay mapa: muestra el mensaje vacío.
    El enlace a Google Maps es un `<a>` común, así que sirve aunque el JS no cargue.

    Props:
    - latitud, longitud (nullable): el centroide del terreno.
    - geometria (nullable): GeoJSON (`Point`, `Polygon` o `MultiPolygon`) del terreno.
    - enlace (nullable): URL de Google Maps.
    - label, linkLabel, emptyText: textos ya traducidos.
--}}
@props(['latitud' => null, 'longitud' => null, 'geometria' => null, 'enlace' => null, 'label' => null, 'linkLabel' => null, 'emptyText' => null])
<div {{ $attributes->class(['ag-mapa-punto']) }}>
    @if ($latitud !== null && $longitud !== null)
        <div
            class="ag-mapa-punto__lienzo"
            data-ag-mapa-punto
            data-lat="{{ $latitud }}"
            data-lng="{{ $longitud }}"
            @if ($geometria) data-geometria="{{ json_encode($geometria) }}" @endif
            role="application"
            aria-label="{{ $label }}"
        ></div>
        @if ($enlace)
            <a class="ag-mapa-punto__enlace" href="{{ $enlace }}" target="_blank" rel="noopener">{{ $linkLabel }}</a>
        @endif
    @else
        <p class="ag-mapa-punto__vacio">{{ $emptyText }}</p>
    @endif
</div>
