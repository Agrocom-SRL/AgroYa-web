{{--
    Atom: escena-3d
    Contenedor de la escena 3D del sitio (`resources/js/sitio/escena/`), compartido
    por la portada (`sitio/inicio.blade.php`) y el acceso al panel
    (`templates/auth-layout.blade.php`), para que los dos dibujen el mismo dron y
    el mismo campo de soya de Blender.

    Pasa a la escena las direcciones de los modelos solo si los archivos existen
    en `public/` (`config/sitio.php`): sin el dron dibuja el procedimental y sin
    los tres archivos del campo, el campo procedimental. Los archivos de
    `modelos/` no llevan hash en el nombre: la fecha del archivo en la URL
    permite cachearlos un mes (`docker/nginx.conf`).

    Slot: la imagen de respaldo que se ve mientras la escena no está lista (o si
    no llega a cargarse). Atributos extra (clases, `aria-hidden`) se suman al div.
--}}
@php
    $versionado = fn (string $ruta) => asset($ruta).'?v='.filemtime(public_path($ruta));

    $modelo = config('sitio.modelo_dron');
    $modelo = $modelo && is_file(public_path($modelo)) ? $modelo : null;

    $campo = config('sitio.modelo_campo', []);
    $campo = $campo && collect($campo)->every(fn ($ruta) => $ruta && is_file(public_path($ruta))) ? $campo : null;

    $datos = array_filter([
        'data-ag-escena-modelo' => $modelo ? $versionado($modelo) : null,
        'data-ag-escena-terreno' => $campo ? $versionado($campo['terreno']) : null,
        'data-ag-escena-soya' => $campo ? $versionado($campo['soya']) : null,
        'data-ag-escena-soya-estres' => $campo ? $versionado($campo['soya_estres']) : null,
    ]);
@endphp
<div {{ $attributes->merge(['class' => 'ag-escena'])->merge($datos) }} data-ag-escena>{{ $slot }}</div>
