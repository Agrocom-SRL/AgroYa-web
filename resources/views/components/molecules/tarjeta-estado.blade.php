{{--
    Molecule: tarjeta-estado. Un dato que es texto o fecha (un nivel, la última actividad) teñido con el color del nivel
    del indicador de cuenta (ADR 0111). `stat-card` es solo para cifras. El dato va siempre escrito.

    Props: label (rótulo), nivel (nivel del indicador), icon (Material Symbols), value (texto ya traducido).
--}}
@props(['label', 'nivel', 'icon', 'value'])

<div {{ $attributes->class(['ag-tarjeta-estado', 'ag-semaforo--'.$nivel]) }}>
    <span class="ag-tarjeta-estado__icono"><x-atoms.icon :name="$icon" size="md" /></span>
    <span class="ag-tarjeta-estado__rotulo">{{ $label }}</span>
    <strong class="ag-tarjeta-estado__valor">{{ $value }}</strong>
</div>
