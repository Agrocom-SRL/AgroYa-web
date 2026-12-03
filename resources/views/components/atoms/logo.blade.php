{{--
    Atom: logo
    Marca AgroYa en PNG con canal alfa (`public/marca/`), servida en 1x/2x/3x con `srcset`.

    Variantes:
    - horizontal: logo completo en una línea; donde hay poco alto (header, topbar, footer).
    - vertical: logo completo apilado; donde el alto lo permite (login, menú expandido).
    - simbolo: solo el isotipo; donde únicamente cabe el símbolo (riel lateral).

    Tema (el verde de marca no llega a AA sobre fondo oscuro, por eso hay variante `-oscuro`):
    - auto (default): sirve las dos y el CSS muestra la que corresponde al tema del panel.
    - claro | oscuro: fuerza una, para superficies que son siempre oscuras (riel, foto del login).

    Tamaños (alto CSS en horizontal y símbolo, ancho CSS en vertical; coinciden con los PNG):
    - sm: 32 px | 120 px · md: 40 px | 160 px · lg: 48 px | 240 px.

    Props:
    - variante (horizontal|vertical|simbolo, default "horizontal").
    - tema (auto|claro|oscuro, default "auto").
    - size (sm|md|lg, default "md").
    - alt (string|null): por defecto, clave de traducción `ui.logo.alt`.
--}}
@props([
    'variante' => 'horizontal',
    'tema' => 'auto',
    'size' => 'md',
    'alt' => null,
])

@php
    $resolvedAlt = $alt ?? __('ui.logo.alt');
    $dimension = ['sm' => 32, 'md' => 40, 'lg' => 48][$size] ?? 40;

    if ($variante === 'vertical') {
        $dimension = ['sm' => 120, 'md' => 160, 'lg' => 240][$size] ?? 160;
    }

    $archivo = fn (bool $oscuro): string => match ($variante) {
        'vertical' => 'agroya-logo-vertical'.($oscuro ? '-oscuro' : '').'-w'.$dimension,
        'simbolo' => 'agroya-simbolo'.($oscuro ? '-oscuro' : '').'-h'.$dimension,
        default => 'agroya-logo-horizontal'.($oscuro ? '-oscuro' : '').'-h'.$dimension,
    };

    $srcset = fn (bool $oscuro): string => collect([
        asset('marca/'.$archivo($oscuro).'.png').' 1x',
        asset('marca/'.$archivo($oscuro).'@2x.png').' 2x',
        asset('marca/'.$archivo($oscuro).'@3x.png').' 3x',
    ])->implode(', ');

    $imagenes = match ($tema) {
        'oscuro' => [['oscuro' => true, 'clase' => '']],
        'claro' => [['oscuro' => false, 'clase' => '']],
        default => [['oscuro' => false, 'clase' => 'ag-logo__image--claro'], ['oscuro' => true, 'clase' => 'ag-logo__image--oscuro']],
    };
@endphp

<span {{ $attributes->class(['ag-logo', "ag-logo--{$size}", "ag-logo--{$variante}"]) }}>
    @foreach ($imagenes as $imagen)
        <img
            src="{{ asset('marca/'.$archivo($imagen['oscuro']).'.png') }}"
            srcset="{{ $srcset($imagen['oscuro']) }}"
            alt="{{ $resolvedAlt }}"
            class="ag-logo__image {{ $imagen['clase'] }}"
            @if ($loop->index > 0) aria-hidden="true" @endif
        >
    @endforeach
</span>
