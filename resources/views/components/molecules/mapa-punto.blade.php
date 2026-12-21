{{--
    Molecule: mapa-punto
    Mapa satelital interactivo de solo lectura con un punto (en rojo, token
    `--ag-color-danger`) y, si hay geometría, su polígono. Sin latitud y
    longitud no hay mapa: muestra el mensaje vacío. El enlace a Google Maps es
    un `<a>` común (pestaña nueva, `rel="noopener"`), así que sirve aunque el
    JS no cargue. Lo usan la ficha de la solicitud y la de la propiedad; el JS
    vive en `resources/js/organisms/mapa-punto.js`.

    Props:
    - latitud, longitud (nullable): el centroide del terreno.
    - geometria (nullable): GeoJSON (`Point`, `Polygon` o `MultiPolygon`) del terreno.
    - enlace (nullable): URL de Google Maps.
    - label, linkLabel, emptyText: textos ya traducidos.
    - amplio (bool): lienzo más alto, para cuando el mapa es el protagonista de la sección.
--}}
@props(['latitud' => null, 'longitud' => null, 'geometria' => null, 'enlace' => null, 'label' => null, 'linkLabel' => null, 'emptyText' => null, 'amplio' => false])
<div {{ $attributes->class(['ag-mapa-punto', 'ag-mapa-punto--amplio' => $amplio]) }}>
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
            <x-atoms.button class="ag-mapa-punto__enlace" :href="$enlace" target="_blank" rel="noopener" variant="outline" size="sm" icon="open_in_new">{{ $linkLabel }}</x-atoms.button>
        @endif
    @else
        <p class="ag-mapa-punto__vacio">{{ $emptyText }}</p>
    @endif
</div>
