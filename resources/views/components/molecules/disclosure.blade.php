{{--
    Molecule: disclosure (17/12/2026 — primer consumidor: «Avanzado» de
    Configuración → Correo). Bloque plegable sobre `<details>`/`<summary>`
    nativos: teclado (Enter/Espacio), estado abierto y anuncio a lectores de
    pantalla los da el navegador, sin JS. Acá solo va la anatomía: fila
    clicable con borde sutil, chevron que gira al abrir y cuerpo con su
    propio espaciado. Reemplaza el triángulo nativo del navegador.

    Props:
    - title (requerido): rótulo de la fila, ya traducido por el llamador.
    - icon (nullable): ícono Material Symbols a la izquierda del rótulo.
    - open (bool, default false): arranca desplegado.

    Slots: default (contenido). Dentro de un `form-section`, el llamador le
    agrega `ag-form-section__field--full` para que ocupe la fila entera.
--}}
@props([
    'title',
    'icon' => null,
    'open' => false,
])

<details {{ $attributes->class(['ag-disclosure']) }} @if ($open) open @endif>
    <summary class="ag-disclosure__summary">
        @if ($icon)
            <x-atoms.icon :name="$icon" size="sm" class="ag-disclosure__icon" />
        @endif
        <span class="ag-disclosure__title">{{ $title }}</span>
        <x-atoms.icon name="expand_more" size="sm" class="ag-disclosure__chevron" />
    </summary>

    <div class="ag-disclosure__body">
        {{ $slot }}
    </div>
</details>
