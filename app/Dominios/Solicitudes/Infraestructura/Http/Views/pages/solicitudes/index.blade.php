{{--
    Page: solicitudes/index (GET /panel/solicitudes, panel.solicitudes.index)
    Cola y seguimiento de las solicitudes de servicio (ADR 0027): arquetipo
    Listado, §6.2 de docs/diseno/guia_pantalla_panel.md — cabecera → toolbar →
    tabla → paginación. Las que esperan proveedor (sin proveedor, en asignación,
    publicadas) van primero. La ficha trae el historial y la cancelación: decidir
    sobre una solicitud exige ver su recorrido.

    Datos esperados (ver SolicitudesController::index()): la cáscara de
    CascaraPanel, más:
    - $solicitudes (LengthAwarePaginator<SolicitudServicio>) con `terreno` y `cliente`.
    - $filtros (array{q, estado, departamento}) y $departamentosFiltro (código => nombre).
    - $estadosFiltro (list<EstadoSolicitud>).

    Gateada por `solicitudes.solicitud.ver`, verificado server-side en el
    controlador. Estilos en resources/css/pages/solicitudes.css — cero color
    hardcodeado (CLAUDE.md invariante 11).
--}}
@php
    // Si se llegó saltando (hay pasos apilados), abrir una fila apila también este listado.
    $conPaso = fn (string $destino): string => session('navegacion_pila') ? \Illuminate\Support\Uri::of($destino)->withQuery([
        'volver_a' => request()->fullUrlWithQuery(['volver_a' => null, 'volver_texto' => null, 'volver_p' => null]),
        'volver_texto' => __('solicitudes.panel.titulo'),
        'volver_p' => \App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion::profundidad(),
    ])->value() : $destino;
@endphp
<x-templates.panel-shell :title="__('solicitudes.panel.titulo')" :tema="$tema">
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
        :vista-actual="__('solicitudes.panel.titulo')"
    >
        <div class="ag-solicitudes">
            <x-molecules.rastro-navegacion />

            <x-organisms.page-header
                :title="__('solicitudes.panel.titulo')"
                :subtitle="__('solicitudes.panel.subtitulo')"
            >
                @if (session('navegacion_pila'))
                    <x-slot:actions>
                        <x-molecules.boton-volver :href="route('panel.solicitudes.index')" :label="__('ui.navegacion.volver')" />
                    </x-slot:actions>
                @endif
            </x-organisms.page-header>

            @if ($relacion !== null)
                <x-molecules.alert-strip variant="info" icon="filter_alt" class="ag-alert-strip--filtro">
                    <x-slot:action>
                        <a href="{{ route('panel.solicitudes.index') }}">{{ __('solicitudes.relaciones.filtro_quitar') }}</a>
                    </x-slot:action>
                    {{ $relacion['titulo'] }}
                </x-molecules.alert-strip>
            @endif

            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">
                    {{ session('estado') }}
                </x-molecules.alert-strip>
            @endif

            @php
                $hayFiltrosActivos = collect($filtros)->contains(fn ($valor) => $valor !== null && $valor !== '');
                $filtrosPanelActivos = collect([$filtros['estado'], $filtros['departamento']])->filter(fn ($valor) => $valor !== null && $valor !== '')->count();
                $opcionesEstado = collect($estadosFiltro)->mapWithKeys(fn ($opcion) => [$opcion->value => __('solicitudes.estado.'.$opcion->value)])->all();
            @endphp

            @if ($hayFiltrosActivos || $relacion !== null || $solicitudes->isNotEmpty())
                <div class="ag-table-toolbar">
                    <x-organisms.filter-panel
                        :action="route('panel.solicitudes.index')"
                        :active-count="$filtrosPanelActivos"
                    >
                        <input type="hidden" name="q" value="{{ $filtros['q'] }}">
                        @if ($relacion !== null)
                            <input type="hidden" name="{{ $relacion['clave'] }}" value="{{ $relacion['id'] }}">
                        @endif
                        <x-atoms.select
                            name="estado"
                            id="filtro-estado"
                            :label="__('solicitudes.panel.filtro_estado')"
                            :options="$opcionesEstado"
                            :value="$filtros['estado']"
                            :placeholder="__('solicitudes.panel.filtro_todos')"
                        />
                        <x-atoms.select
                            name="departamento"
                            id="filtro-departamento"
                            :label="__('solicitudes.panel.filtro_departamento')"
                            :options="$departamentosFiltro"
                            :value="$filtros['departamento']"
                            :placeholder="__('solicitudes.panel.filtro_todos')"
                        />
                    </x-organisms.filter-panel>

                    <x-molecules.table-search
                        :action="route('panel.solicitudes.index')"
                        :value="$filtros['q']"
                        :preserve="$relacion === null ? [] : [$relacion['clave'] => $relacion['id']]"
                        :placeholder="__('solicitudes.panel.buscar_placeholder')"
                        :clear-label="__('ui.tabla.buscador_limpiar')"
                    />
                </div>
            @endif

            @if ($solicitudes->isEmpty())
                @if ($hayFiltrosActivos || $relacion !== null)
                    <x-molecules.empty-state
                        icon="search_off"
                        :title="__('solicitudes.panel.filtro_vacio_titulo')"
                        :detail="__('solicitudes.panel.filtro_vacio_detalle')"
                    />
                @else
                    <x-molecules.empty-state
                        icon="request_quote"
                        :title="__('solicitudes.panel.vacio_titulo')"
                        :detail="__('solicitudes.panel.vacio_detalle')"
                    />
                @endif
            @else
                <x-molecules.index-table columns="3rem minmax(0, 1.6fr) minmax(0, 1fr) minmax(0, 0.9fr) minmax(0, 0.8fr) minmax(0, 0.9fr) var(--ag-row-actions-width)">
                    <x-slot:head>
                        <span role="columnheader" class="ag-index-table__indice">{{ __('ui.tabla.col_indice') }}</span>
                        <span role="columnheader">{{ __('solicitudes.panel.col_solicitud') }}</span>
                        <span role="columnheader">{{ __('solicitudes.panel.col_aplicacion') }}</span>
                        <span role="columnheader">{{ __('solicitudes.panel.col_estado') }}</span>
                        <span role="columnheader">{{ __('solicitudes.panel.col_hectareas') }}</span>
                        <span role="columnheader">{{ __('solicitudes.panel.col_ventana') }}</span>
                        <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                    </x-slot:head>

                    @foreach ($solicitudes as $solicitud)
                        <div class="ag-index-table__row" role="row">
                            <span role="cell" class="ag-index-table__indice">
                                {{ ($solicitudes->currentPage() - 1) * $solicitudes->perPage() + $loop->iteration }}
                            </span>
                            <span role="cell">
                                <span class="ag-solicitudes__nombre">{{ $solicitud->terreno->nombre }}</span>
                                <span class="ag-solicitudes__sub">#{{ $solicitud->id }} · {{ $solicitud->cliente->razon_social }}</span>
                            </span>
                            <span role="cell">
                                {{ __('solicitudes.tipo_aplicacion.'.$solicitud->tipo_aplicacion->value) }}
                                @if ($solicitud->urgente)
                                    <x-atoms.badge variant="alert">{{ __('solicitudes.panel.urgente') }}</x-atoms.badge>
                                @endif
                            </span>
                            <span role="cell">
                                <x-atoms.badge :variant="$solicitud->estado->tono()">{{ __('solicitudes.estado.'.$solicitud->estado->value) }}</x-atoms.badge>
                            </span>
                            <span role="cell" class="ag-solicitudes__cifra">{{ number_format((float) $solicitud->hectareas_solicitadas, 2, ',', '.') }} ha</span>
                            <span role="cell">{{ $solicitud->ventana_desde !== null ? $solicitud->ventana_desde->format('d/m').' – '.$solicitud->ventana_hasta->format('d/m/Y') : __('solicitudes.panel.sin_fecha_deseada') }}</span>
                            <span role="cell" class="ag-index-table__acciones">
                                <x-organisms.row-actions>
                                    <x-slot:ver>
                                        <x-molecules.row-action kind="ver" :href="$conPaso(route('panel.solicitudes.show', $solicitud))" icon="visibility" :label="__('solicitudes.panel.ver')" />
                                    </x-slot:ver>
                                </x-organisms.row-actions>
                            </span>
                        </div>
                    @endforeach
                </x-molecules.index-table>

                <x-molecules.pagination :paginator="$solicitudes" :aria-label="__('solicitudes.panel.paginacion_aria')" />
            @endif
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
