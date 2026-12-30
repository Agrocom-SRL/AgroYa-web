{{--
    Page: metricas/equipo (GET /panel/metricas/equipo, panel.metricas.equipo)
    El equipo Agrocom frente a los independientes en un periodo: dos columnas comparables y la tabla por operador, ordenada por
    hectáreas. Solo cantidades, sin porcentajes. Gateada por `metricas.panel.ver` en el controlador.

    Datos (ver MetricasController::equipo()): la cáscara, $informe (ArmarInformeDeEquipo), $periodo, $filtros y $operadores
    (paginador).
--}}
@php
    $titulo = __('metricas.equipo.titulo');
    $entero = fn (int $n): string => number_format($n, 0, ',', '.');
    $hectareas = fn (?string $h): string => $h === null ? '—' : number_format((float) $h, 2, ',', '.');
    $fecha = fn (string $dia): string => \Illuminate\Support\Carbon::parse($dia)->format('d/m/Y');
    $filtrosActivos = collect($filtros)->filter()->count();
@endphp
<x-templates.panel-shell :title="$titulo" :tema="$tema">
    <x-templates.panel-layout
        :menu="$menu"
        :roles="$roles"
        :rol-activo-id="$rolActivoId"
        :active-role-label="$activeRoleLabel"
        :user-name="$userName"
        :zona-horaria="$zonaHoraria ?? null"
        :notifications="$notifications"
        :menu-badges="$menuBadges"
        :version="$version"
        :vista-actual="$titulo"
    >
        <div class="ag-detalle">
            <x-organisms.page-header :title="$titulo" :subtitle="__('metricas.equipo.subtitulo', ['desde' => $fecha($periodo->desde), 'hasta' => $fecha($periodo->hasta)])">
                <x-slot:actions>
                    <x-molecules.boton-volver :href="route('panel.metricas.index')" />
                </x-slot:actions>
            </x-organisms.page-header>

            <div class="ag-table-toolbar">
                <x-organisms.filter-panel :action="route('panel.metricas.equipo')" :active-count="$filtrosActivos">
                    <x-atoms.date name="desde" id="filtro-desde" :label="__('metricas.equipo.desde')" :value="$periodo->desde" />
                    <x-atoms.date name="hasta" id="filtro-hasta" :label="__('metricas.equipo.hasta')" :value="$periodo->hasta" />
                </x-organisms.filter-panel>
            </div>

            <div class="row g-3 mb-3">
                @foreach (['equipo' => 'groups', 'independientes' => 'person'] as $grupo => $icono)
                    <div class="col-12 col-lg-6">
                        <section class="ag-card ag-card--padded h-100">
                            <header class="ag-card__head">
                                <h2 class="ag-card__title">{{ __('metricas.equipo.grupo.'.$grupo) }}</h2>
                            </header>
                            <div class="row g-3">
                                <div class="col-12 col-sm-6">
                                    <x-molecules.stat-card :label="__('metricas.equipo.activos')" :icon="$icono" :value="$entero($informe[$grupo]['activos'])" state="info" />
                                </div>
                                <div class="col-12 col-sm-6">
                                    <x-molecules.stat-card :label="__('metricas.equipo.trabajos')" icon="handshake" :value="$entero($informe[$grupo]['trabajos'])" state="success" />
                                </div>
                                <div class="col-12 col-sm-6">
                                    <x-molecules.stat-card :label="__('metricas.equipo.hectareas')" icon="landscape" :value="$hectareas($informe[$grupo]['hectareas'])" value-suffix="ha" state="distintivo-1" />
                                </div>
                                <div class="col-12 col-sm-6">
                                    <x-molecules.stat-card :label="__('metricas.equipo.hectareas_por_operador')" icon="straighten" :value="$hectareas($informe[$grupo]['hectareas_por_operador'])" :value-suffix="$informe[$grupo]['hectareas_por_operador'] === null ? null : 'ha'" state="distintivo-2" />
                                </div>
                            </div>
                        </section>
                    </div>
                @endforeach
            </div>

            <section class="ag-card ag-card--padded">
                <header class="ag-card__head">
                    <h2 class="ag-card__title">{{ __('metricas.equipo.por_operador') }}</h2>
                </header>
                @if ($operadores->total() === 0)
                    <x-molecules.empty-state icon="groups" :title="__('metricas.equipo.vacio_titulo')" :detail="__('metricas.equipo.vacio_detalle')" />
                @else
                    <x-molecules.index-table columns="3rem minmax(0, 1.6fr) minmax(0, 0.9fr) minmax(0, 0.7fr) minmax(0, 0.7fr) minmax(0, 0.7fr) minmax(0, 0.9fr)">
                        <x-slot:head>
                            <span role="columnheader" class="ag-index-table__indice">{{ __('ui.tabla.col_indice') }}</span>
                            <span role="columnheader">{{ __('metricas.equipo.col_operador') }}</span>
                            <span role="columnheader">{{ __('metricas.equipo.col_grupo') }}</span>
                            <span role="columnheader">{{ __('metricas.equipo.col_avisos') }}</span>
                            <span role="columnheader">{{ __('metricas.equipo.col_ofertas') }}</span>
                            <span role="columnheader">{{ __('metricas.equipo.col_trabajos') }}</span>
                            <span role="columnheader">{{ __('metricas.equipo.col_hectareas') }}</span>
                        </x-slot:head>

                        @foreach ($operadores as $fila)
                            <div class="ag-index-table__row" role="row">
                                <span role="cell" class="ag-index-table__indice">{{ $operadores->firstItem() + $loop->index }}</span>
                                <span role="cell">
                                    <a class="ag-dash__link" href="{{ route('panel.cuentas.proveedores.show', $fila['proveedor_id']) }}">{{ $fila['nombre'] }}</a>
                                </span>
                                <span role="cell">{{ __($fila['del_equipo'] ? 'metricas.equipo.es_del_equipo' : 'metricas.equipo.es_independiente') }}</span>
                                <span role="cell" class="ag-solicitudes__cifra"><span class="d-lg-none">{{ __('metricas.equipo.col_avisos') }}: </span>{{ $entero($fila['avisos']) }}</span>
                                <span role="cell" class="ag-solicitudes__cifra"><span class="d-lg-none">{{ __('metricas.equipo.col_ofertas') }}: </span>{{ $entero($fila['ofertas']) }}</span>
                                <span role="cell" class="ag-solicitudes__cifra"><span class="d-lg-none">{{ __('metricas.equipo.col_trabajos') }}: </span>{{ $entero($fila['trabajos']) }}</span>
                                <span role="cell" class="ag-solicitudes__cifra"><span class="d-lg-none">{{ __('metricas.equipo.col_hectareas') }}: </span>{{ $hectareas($fila['hectareas']) }} ha</span>
                            </div>
                        @endforeach
                    </x-molecules.index-table>
                    <x-molecules.pagination :paginator="$operadores" :aria-label="__('metricas.equipo.paginacion_aria')" />
                @endif
            </section>

            <section class="ag-card ag-card--padded mt-3">
                <header class="ag-card__head">
                    <h2 class="ag-card__title">{{ __('metricas.equipo.ayuda_titulo') }}</h2>
                </header>
                @foreach (['activo', 'avisos', 'ofertas', 'trabajos', 'hectareas', 'marca'] as $punto)
                    <p class="ag-solicitudes__sub">{{ __('metricas.equipo.ayuda.'.$punto) }}</p>
                @endforeach
            </section>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
