{{--
    Organismo: el filtro por nivel del indicador (ADR 0111) dentro del panel de filtros de un listado.
--}}
@props(['niveles' => [], 'nivel' => null])
<x-atoms.select
    name="nivel"
    id="filtro-nivel"
    :label="__('indicadores.filtro_nivel')"
    :options="collect($niveles)->mapWithKeys(fn ($n) => [$n => __('indicadores.nivel.'.$n)])->all()"
    :value="$nivel"
    :placeholder="__('solicitudes.panel.filtro_todos')"
/>
