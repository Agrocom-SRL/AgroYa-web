{{--
    Foto responsiva del sitio (`public/images/sitio/`): AVIF y WebP con JPEG de
    respaldo, en dos anchos. Siempre decorativa o con su `alt`.

    Datos: $nombre (prefijo del archivo), $anchos ([chico, grande]), $alto y
    $ancho (de la grande, para reservar el espacio), $tamanos (atributo sizes),
    $alt (string, '' si es decorativa), $carga ('lazy'|'eager').
--}}
@php
    $fuente = fn (string $formato) => collect($anchos)->map(fn ($w) => asset("images/sitio/{$nombre}-{$w}.{$formato}")." {$w}w")->implode(', ');
@endphp
<picture>
    <source type="image/avif" srcset="{{ $fuente('avif') }}" sizes="{{ $tamanos }}">
    <source type="image/webp" srcset="{{ $fuente('webp') }}" sizes="{{ $tamanos }}">
    <img
        src="{{ asset("images/sitio/{$nombre}-{$anchos[1]}.jpg") }}"
        srcset="{{ $fuente('jpg') }}"
        sizes="{{ $tamanos }}"
        width="{{ $ancho }}" height="{{ $alto }}"
        alt="{{ $alt }}"
        loading="{{ $carga ?? 'lazy' }}"
        decoding="async"
    >
</picture>
