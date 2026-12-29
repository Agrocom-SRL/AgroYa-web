{{--
    Molecule: tarjeta-relacion. Salto entre fichas relacionadas: se toca entera. Muestra miniatura
    (con ícono de respaldo), tipo de relación, nombre, una línea de datos, insignia y flecha.
    Con `href` apila la pantalla actual (`volver_a`/`volver_texto`, ver RecordarOrigenNavegacion)
    bajo el nombre `origen`; sin `href` (sin permiso o sin destino) es la misma tarjeta sin salto.
--}}
@props([
    'tipo',
    'nombre',
    'origen',
    'href' => null,
    'detalle' => null,
    'foto' => null,
    'icono' => 'link',
    'estado' => null,
    'tono' => 'neutral',
])

@php
    $destino = $href === null ? null : \Illuminate\Support\Uri::of($href)->withQuery([
        'volver_a' => request()->fullUrlWithQuery(['volver_a' => null, 'volver_texto' => null, 'volver_p' => null]),
        'volver_texto' => $origen,
        'volver_p' => \App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion::profundidad(),
    ])->value();
    $etiqueta = $destino === null ? 'div' : 'a';
@endphp

<{{ $etiqueta }} @if ($destino !== null) href="{{ $destino }}" @endif {{ $attributes->class(['ag-tarjeta-relacion', 'ag-tarjeta-relacion--salto' => $destino !== null]) }}>
    <span class="ag-tarjeta-relacion__miniatura" aria-hidden="true">
        <x-atoms.icon :name="$icono" size="md" />
        @if ($foto !== null)
            <img src="{{ $foto }}" alt="" width="56" height="56" loading="lazy" decoding="async">
        @endif
    </span>
    <span class="ag-tarjeta-relacion__texto">
        <span class="ag-tarjeta-relacion__tipo">{{ $tipo }}</span>
        <span class="ag-tarjeta-relacion__nombre">{{ $nombre }}</span>
        @if ($detalle !== null && $detalle !== '')
            <span class="ag-tarjeta-relacion__detalle">{{ $detalle }}</span>
        @endif
    </span>
    @if ($estado !== null)
        <span class="ag-tarjeta-relacion__estado"><x-atoms.badge :variant="$tono">{{ $estado }}</x-atoms.badge></span>
    @endif
    @if ($destino !== null)
        <x-atoms.icon name="chevron_right" size="sm" class="ag-tarjeta-relacion__flecha" />
    @endif
</{{ $etiqueta }}>
