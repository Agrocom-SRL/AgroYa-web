{{--
    Page: soporte/index (GET /panel/soporte, panel.soporte.index)
    Bandeja de tickets de soporte (ADR 0057): arquetipo Listado, §6.2 de
    docs/diseno/guia_pantalla_panel.md — cabecera → toolbar → tabla → paginación.
    Lo que espera a soporte (abiertos, en atención) va primero.

    Datos esperados (ver TicketsController::index()): la cáscara de CascaraPanel,
    más $tickets (LengthAwarePaginator<Ticket>), $autores (array<int, string>) nombre
    de quien escribió cada ticket por id de ticket, $filtros (array{q, estado, categoria}),
    $estadosFiltro (list<EstadoTicket>) y $categoriasFiltro (list<CategoriaTicket>).

    Gateada por `soporte.ticket.ver`, verificado server-side en el controlador.
--}}
<x-templates.panel-shell :title="__('soporte.panel.titulo')" :tema="$tema">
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
        :vista-actual="__('soporte.panel.titulo')"
    >
        <div class="ag-solicitudes">
            <x-organisms.page-header
                :title="__('soporte.panel.titulo')"
                :subtitle="__('soporte.panel.subtitulo')"
            />

            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">
                    {{ session('estado') }}
                </x-molecules.alert-strip>
            @endif

            @php
                $hayFiltrosActivos = collect($filtros)->contains(fn ($valor) => $valor !== null && $valor !== '');
                $filtrosPanelActivos = collect([$filtros['estado'] ?? null, $filtros['categoria'] ?? null, $filtros['tipo_cuenta'] ?? null])->filter(fn ($valor) => $valor !== null && $valor !== '')->count();
                $opcionesEstado = collect($estadosFiltro)->mapWithKeys(fn ($opcion) => [$opcion->value => __('soporte.estado.'.$opcion->value)])->all();
                $opcionesCategoria = collect($categoriasFiltro)->mapWithKeys(fn ($opcion) => [$opcion->value => __('soporte.categoria.'.$opcion->value)])->all();
                $opcionesTipoCuenta = collect($tiposCuentaFiltro)->mapWithKeys(fn ($opcion) => [$opcion->value => __('soporte.panel.filtro_tipo_cuenta_opcion_'.$opcion->value)])->put('web', __('soporte.panel.app_web'))->all();
            @endphp

            @if ($hayFiltrosActivos || $tickets->isNotEmpty())
                <div class="ag-table-toolbar">
                    <x-organisms.filter-panel
                        :action="route('panel.soporte.index')"
                        :active-count="$filtrosPanelActivos"
                    >
                        <input type="hidden" name="q" value="{{ $filtros['q'] }}">
                        <x-atoms.select
                            name="estado"
                            id="filtro-estado"
                            :label="__('soporte.panel.filtro_estado')"
                            :options="$opcionesEstado"
                            :value="$filtros['estado']"
                            :placeholder="__('soporte.panel.filtro_todos')"
                        />
                        <x-atoms.select
                            name="categoria"
                            id="filtro-categoria"
                            :label="__('soporte.panel.filtro_categoria')"
                            :options="$opcionesCategoria"
                            :value="$filtros['categoria']"
                            :placeholder="__('soporte.panel.filtro_todos')"
                        />
                        <x-atoms.select
                            name="tipo_cuenta"
                            id="filtro-tipo-cuenta"
                            :label="__('soporte.panel.filtro_tipo_cuenta')"
                            :options="$opcionesTipoCuenta"
                            :value="$filtros['tipo_cuenta']"
                            :placeholder="__('soporte.panel.filtro_todos')"
                        />
                    </x-organisms.filter-panel>

                    <x-molecules.table-search
                        :action="route('panel.soporte.index')"
                        :value="$filtros['q']"
                        :placeholder="__('soporte.panel.filtro_busqueda_placeholder')"
                        :clear-label="__('ui.tabla.buscador_limpiar')"
                    />
                </div>
            @endif

            @if ($tickets->isEmpty())
                @if ($hayFiltrosActivos)
                    <x-molecules.empty-state
                        icon="search_off"
                        :title="__('soporte.panel.filtro_vacio_titulo')"
                        :detail="__('soporte.panel.filtro_vacio_detalle')"
                    />
                @else
                    <x-molecules.empty-state
                        icon="support_agent"
                        :title="__('soporte.panel.vacio_titulo')"
                        :detail="__('soporte.panel.vacio_detalle')"
                    />
                @endif
            @else
                <x-molecules.index-table columns="3rem minmax(0, 1.6fr) minmax(0, 0.9fr) minmax(0, 1.1fr) minmax(0, 0.9fr) minmax(0, 0.9fr) var(--ag-row-actions-width)">
                    <x-slot:head>
                        <span role="columnheader" class="ag-index-table__indice">{{ __('ui.tabla.col_indice') }}</span>
                        <span role="columnheader">{{ __('soporte.panel.col_ticket') }}</span>
                        <span role="columnheader">{{ __('soporte.panel.col_categoria') }}</span>
                        <span role="columnheader">{{ __('soporte.panel.col_autor') }}</span>
                        <span role="columnheader">{{ __('soporte.panel.col_actividad') }}</span>
                        <span role="columnheader">{{ __('soporte.panel.col_estado') }}</span>
                        <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                    </x-slot:head>

                    @foreach ($tickets as $ticket)
                        <div class="ag-index-table__row" role="row">
                            <span role="cell" class="ag-index-table__indice">
                                {{ ($tickets->currentPage() - 1) * $tickets->perPage() + $loop->iteration }}
                            </span>
                            <span role="cell">
                                <span class="ag-solicitudes__nombre">#{{ $ticket->id }} · {{ $ticket->asunto }}</span>
                                <span class="ag-solicitudes__sub">{{ __('soporte.panel.app_'.$ticket->app) }} · {{ $ticket->created_at->format('d/m/Y') }}</span>
                            </span>
                            <span role="cell">{{ __('soporte.categoria.'.$ticket->categoria->value) }}</span>
                            <span role="cell">
                                <span class="ag-solicitudes__nombre">{{ $autores[$ticket->id] }}</span>
                                <span class="ag-solicitudes__sub">{{ $ticket->tipo_cuenta === null ? __('soporte.panel.desde_la_web') : __('soporte.panel.autor_'.$ticket->tipo_cuenta->value) }}</span>
                            </span>
                            <span role="cell">{{ $ticket->ultima_actividad_en->format('d/m/Y H:i') }}</span>
                            <span role="cell">
                                <x-atoms.badge :variant="$ticket->estado->tono()">{{ __('soporte.estado.'.$ticket->estado->value) }}</x-atoms.badge>
                            </span>
                            <span role="cell" class="ag-index-table__acciones">
                                <x-organisms.row-actions>
                                    <x-slot:ver>
                                        <x-molecules.row-action kind="ver" :href="route('panel.soporte.show', $ticket->id)" icon="visibility" :label="__('soporte.panel.ver')" />
                                    </x-slot:ver>
                                </x-organisms.row-actions>
                            </span>
                        </div>
                    @endforeach
                </x-molecules.index-table>

                <x-molecules.pagination :paginator="$tickets" :aria-label="__('soporte.panel.paginacion_aria')" />
            @endif
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
