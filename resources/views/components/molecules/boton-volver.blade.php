{{--
    Molecule: boton-volver (memento de navegación). Botón de regreso de la cabecera: dice siempre «Volver» y es el único
    botón de cabecera transparente con borde; los demás van rellenos (lo vigila PanelHomogeneoTest).

    El destino sale de `session('navegacion_pila')` (tope = último elemento), que apila `RecordarOrigenNavegacion` al
    ver `?volver_a=&volver_texto=`; sin nada apilado se usa `href`. El enlace agrega `?_volver=<profundidad>` para que
    el middleware saque ese escalón al aterrizar. Con escalón apilado, el nombre accesible dice además el origen.
    Se lee de sesión acá porque un componente Blade no hereda las variables de la vista.

    Props:
    - href (requerido): destino por defecto (el índice del propio módulo).
    - retorno (array<string, int|string>, default []): parámetros que se suman a la URL del escalón (lo recién creado
      viaja de vuelta, p. ej. `['cliente_id' => 7]`); si la URL ya trae uno con ese nombre, gana este.
    - cancelar (bool, default false): el «Cancelar» del pie del formulario: mismo destino, sin flecha.
    - label (string, solo con `cancelar`): un pie que dice otra cosa («Cerrar»).
--}}
@props(['href', 'label' => null, 'retorno' => [], 'cancelar' => false])

@php
    $pila = session('navegacion_pila', []);
    $tope = $pila === [] ? null : end($pila);
    $destino = $tope !== null
        ? \Illuminate\Support\Uri::of($tope['url'])->withQuery([...$retorno, '_volver' => $tope['p'] ?? count($pila)])->value()
        : $href;
@endphp

<x-atoms.button
    :href="$destino"
    variant="outline"
    :icon="$cancelar ? null : 'arrow_back'"
    :aria-label="! $cancelar && $tope !== null ? __('ui.navegacion.volver_a', ['origen' => $tope['etiqueta']]) : null"
    {{ $attributes }}
>
    @if ($cancelar)
        {{ $label ?? __('ui.action.cancel') }}
    @else
        {{ __('ui.navegacion.volver') }}
    @endif
</x-atoms.button>
