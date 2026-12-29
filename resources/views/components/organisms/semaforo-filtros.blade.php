{{--
    Organismo: los dos campos del indicador (ADR 0111) dentro del panel de filtros de un listado.
--}}
@props(['niveles' => [], 'nivel' => null, 'orden' => null])
<x-atoms.select
    name="nivel"
    id="filtro-nivel"
    :label="__('indicadores.filtro_nivel')"
    :options="collect($niveles)->mapWithKeys(fn ($n) => [$n => __('indicadores.nivel.'.$n)])->all()"
    :value="$nivel"
    :placeholder="__('solicitudes.panel.filtro_todos')"
/>
<x-atoms.select
    name="orden"
    id="filtro-orden"
    :label="__('indicadores.filtro_orden')"
    :options="['riesgo' => __('indicadores.orden_riesgo'), 'inactividad' => __('indicadores.orden_inactividad')]"
    :value="$orden"
    :placeholder="__('solicitudes.panel.filtro_todos')"
/>
