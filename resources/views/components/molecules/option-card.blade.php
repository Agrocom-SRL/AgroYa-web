{{--
    Molecule: option-card
    Tarjeta seleccionable tipo radio con título, dato destacado opcional y una
    lista de ítems con ícono (p. ej. 2 o 3 opciones una al lado de la otra:
    planes, modalidades, paquetes). Antes se llamaba `plan-card` y estaba atada a
    la suscripción; ahora solo recibe datos ya traducidos. Compone `atoms/icon` +
    (opcional) `atoms/badge`, por eso es molecule.

    Radio real (`<input type="radio">`) visualmente oculto pero accesible; la
    tarjeta entera (el `<label>`) es el target de click y el estado seleccionado
    sale de `:checked` en CSS, sin JS (mismo criterio que `atoms/switch`). Quien
    arme el grupo de 2+ tarjetas (mismo `name`) las envuelve en un contenedor con
    `role="radiogroup"` y un `aria-label` ya traducido.

    Props:
    - name, value (requeridos): name del grupo y value de ESTE radio.
    - id (nullable): id del input; por defecto se deriva de name+value.
    - title (requerido): título de la tarjeta.
    - highlight (nullable): cifra o dato destacado ya formateado (p. ej. "Bs 450").
    - suffix (nullable): texto corto junto a `highlight` (p. ej. "/mes").
    - items (array, default []): una línea por ítem con ícono delante. Cada ítem
      es un string o un array `['label' => ..., 'icon' => 'check', 'complete' => true]`;
      con `complete` en false el ícono se apaga (estado pendiente).
    - selected, disabled (bool, default false).
    - badge (nullable): si se pasa, la tarjeta se marca como destacada (borde de
      acento) y muestra un `atoms/badge` con ese texto.

    Ejemplo:
        <div role="radiogroup" aria-label="Modalidad">
            <x-molecules.option-card name="modalidad" value="dron" title="Con dron"
                highlight="Bs 80" suffix="/ha" selected badge="Más elegido"
                :items="['Aplicación aérea', ['label' => 'Sin receta', 'complete' => false]]" />
            <x-molecules.option-card name="modalidad" value="tierra" title="Terrestre" :items="['Tractor']" />
        </div>
--}}
@props([
    'name',
    'value',
    'id' => null,
    'title',
    'highlight' => null,
    'suffix' => null,
    'items' => [],
    'selected' => false,
    'disabled' => false,
    'badge' => null,
])

@php
    $inputId = $id ?? \Illuminate\Support\Str::slug("{$name}-{$value}");
@endphp

<div {{ $attributes->class(['ag-option-card', $badge ? 'ag-option-card--highlighted' : '']) }}>
    <input
        type="radio"
        name="{{ $name }}"
        value="{{ $value }}"
        id="{{ $inputId }}"
        class="ag-option-card__input"
        @checked($selected)
        @disabled($disabled)
    >

    <label for="{{ $inputId }}" class="ag-option-card__label">
        @if ($badge)
            <x-atoms.badge variant="accent" class="ag-option-card__ribbon">
                {{ $badge }}
            </x-atoms.badge>
        @endif

        <span class="ag-option-card__name">{{ $title }}</span>

        @if ($highlight)
            <span class="ag-option-card__price">
                <span class="ag-option-card__price-value">{{ $highlight }}</span>
                @if ($suffix)
                    <span class="ag-option-card__price-period">{{ $suffix }}</span>
                @endif
            </span>
        @endif

        @if (count($items) > 0)
            <ul class="ag-option-card__features">
                @foreach ($items as $item)
                    @php
                        $item = is_array($item) ? $item : ['label' => $item];
                        $completo = $item['complete'] ?? true;
                    @endphp
                    <li class="ag-option-card__feature">
                        <x-atoms.icon :name="$item['icon'] ?? 'check'" size="sm" :class="'ag-option-card__feature-icon'.($completo ? '' : ' ag-option-card__feature-icon--pendiente')" />
                        <span>{{ $item['label'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif

        <span class="ag-option-card__check" aria-hidden="true">
            <x-atoms.icon name="check_circle" size="md" />
        </span>
    </label>
</div>
