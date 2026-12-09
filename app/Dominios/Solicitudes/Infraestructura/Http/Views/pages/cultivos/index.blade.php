{{--
    Page: cultivos/index (GET /panel/cultivos, panel.cultivos.index)
    Listado del catálogo de cultivos que la app del cliente sugiere: arquetipo Listado, §6.2 de
    docs/diseno/guia_pantalla_panel.md — cabecera → buscador → tabla → paginación.

    Datos esperados (ver CultivosController::index()): la cáscara de CascaraPanel, más
    - $cultivos (LengthAwarePaginator<Cultivo>), $filtros (array{q: string}), $puedeGestionar (bool).

    Acciones de fila en el orden del panel: Editar, activar o desactivar y Eliminar al final.
    Gateada por `solicitudes.cultivo.ver`; cada mutación la revalida el controlador.
--}}
<x-templates.panel-shell :title="__('solicitudes.cultivos.titulo')" :tema="$tema">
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
        :vista-actual="__('solicitudes.cultivos.titulo')"
    >
        <div class="ag-proveedores">
            <x-organisms.page-header
                :title="__('solicitudes.cultivos.titulo')"
                :subtitle="__('solicitudes.cultivos.subtitulo')"
            >
                @if ($puedeGestionar)
                    <x-slot:actions>
                        <x-atoms.button :href="route('panel.cultivos.create')" variant="primary" icon="add">{{ __('solicitudes.cultivos.nuevo') }}</x-atoms.button>
                    </x-slot:actions>
                @endif
            </x-organisms.page-header>

            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">
                    {{ session('estado') }}
                </x-molecules.alert-strip>
            @endif

            @if ($errors->any())
                <x-molecules.alert-strip variant="danger" icon="error">
                    {{ $errors->first() }}
                </x-molecules.alert-strip>
            @endif

            @php
                $hayBusqueda = ($filtros['q'] ?? '') !== '' || ($filtros['categoria'] ?? '') !== '';
                $opcionesCategoria = collect(\App\Dominios\Solicitudes\Dominio\CategoriaDeCultivo::cases())->mapWithKeys(fn ($caso) => [$caso->value => $caso->etiqueta()])->all();
            @endphp

            @if ($hayBusqueda || $cultivos->isNotEmpty())
                <div class="ag-table-toolbar">
                    <x-organisms.filter-panel
                        :action="route('panel.cultivos.index')"
                        :active-count="($filtros['categoria'] ?? '') !== '' ? 1 : 0"
                    >
                        <input type="hidden" name="q" value="{{ $filtros['q'] }}">
                        <x-atoms.select
                            name="categoria"
                            id="filtro-categoria"
                            :label="__('solicitudes.cultivos.col_categoria')"
                            :options="$opcionesCategoria"
                            :value="$filtros['categoria']"
                            :placeholder="__('solicitudes.cultivos.filtro_todas')"
                            :searchable="false"
                        />
                    </x-organisms.filter-panel>

                    <x-molecules.table-search
                        :action="route('panel.cultivos.index')"
                        :value="$filtros['q']"
                        :placeholder="__('solicitudes.cultivos.busqueda_placeholder')"
                        :clear-label="__('ui.tabla.buscador_limpiar')"
                    />
                </div>
            @endif

            @if ($cultivos->isEmpty())
                @if ($hayBusqueda)
                    <x-molecules.empty-state
                        icon="search_off"
                        :title="__('solicitudes.cultivos.filtro_vacio_titulo')"
                        :detail="__('solicitudes.cultivos.filtro_vacio_detalle')"
                    />
                @else
                    <x-molecules.empty-state
                        icon="grass"
                        :title="__('solicitudes.cultivos.vacio_titulo')"
                        :detail="__('solicitudes.cultivos.vacio_detalle')"
                    />
                @endif
            @else
                <x-molecules.index-table columns="3rem minmax(0, 2.5fr) minmax(0, 1.2fr) minmax(0, 1fr) var(--ag-row-actions-width)">
                    <x-slot:head>
                        <span role="columnheader" class="ag-index-table__indice">{{ __('ui.tabla.col_indice') }}</span>
                        <span role="columnheader">{{ __('solicitudes.cultivos.col_nombre') }}</span>
                        <span role="columnheader">{{ __('solicitudes.cultivos.col_categoria') }}</span>
                        <span role="columnheader">{{ __('solicitudes.cultivos.col_estado') }}</span>
                        <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                    </x-slot:head>

                    @foreach ($cultivos as $cultivo)
                        @php
                            $formIdActivo = "cultivo-activo-{$cultivo->id}";
                            $formIdEliminar = "cultivo-eliminar-{$cultivo->id}";
                            $modalIdActivo = "cultivo-activo-modal-{$cultivo->id}";
                            $modalIdEliminar = "cultivo-eliminar-modal-{$cultivo->id}";
                        @endphp

                        <div class="ag-index-table__row" role="row">
                            <span role="cell" class="ag-index-table__indice">
                                {{ ($cultivos->currentPage() - 1) * $cultivos->perPage() + $loop->iteration }}
                            </span>
                            <span role="cell">
                                <span class="ag-proveedores__nombre">{{ $cultivo->nombre }}</span>
                            </span>
                            <span role="cell">{{ $cultivo->categoria->etiqueta() }}</span>
                            <span role="cell">
                                <x-atoms.badge :variant="$cultivo->activo ? 'success' : 'neutral'">
                                    {{ __($cultivo->activo ? 'solicitudes.cultivos.estado_activo' : 'solicitudes.cultivos.estado_inactivo') }}
                                </x-atoms.badge>
                            </span>

                            <span role="cell" class="ag-index-table__acciones">
                                {{-- Los forms y los modales van FUERA de row-actions: ese organism repite
                                     su slot en el menú ⋮ y un id duplicado ahí no abriría. --}}
                                @if ($puedeGestionar)
                                    <form id="{{ $formIdActivo }}" method="POST" action="{{ route('panel.cultivos.activo', $cultivo) }}">
                                        @csrf
                                    </form>

                                    <x-molecules.confirm-modal
                                        :id="$modalIdActivo"
                                        :form-id="$formIdActivo"
                                        :title="__($cultivo->activo ? 'solicitudes.cultivos.confirmar_desactivar_titulo' : 'solicitudes.cultivos.confirmar_activar_titulo')"
                                        :message="__($cultivo->activo ? 'solicitudes.cultivos.confirmar_desactivar' : 'solicitudes.cultivos.confirmar_activar', ['cultivo' => $cultivo->nombre])"
                                        :confirm-label="__($cultivo->activo ? 'solicitudes.cultivos.desactivar' : 'solicitudes.cultivos.activar')"
                                        :tone="$cultivo->activo ? 'neutral' : 'success'"
                                    />

                                    <form id="{{ $formIdEliminar }}" method="POST" action="{{ route('panel.cultivos.destroy', $cultivo) }}">
                                        @csrf
                                        @method('DELETE')
                                    </form>

                                    <x-molecules.confirm-modal
                                        :id="$modalIdEliminar"
                                        :form-id="$formIdEliminar"
                                        :title="__('solicitudes.cultivos.confirmar_eliminar_titulo')"
                                        :message="__('solicitudes.cultivos.confirmar_eliminar', ['cultivo' => $cultivo->nombre])"
                                        :confirm-label="__('solicitudes.cultivos.eliminar')"
                                    />
                                @endif

                                @if ($puedeGestionar)
                                    <x-organisms.row-actions>
                                        <x-slot:editar>
                                            <x-molecules.row-action kind="editar" :href="route('panel.cultivos.edit', $cultivo)" icon="edit" :label="__('solicitudes.cultivos.editar')" />
                                        </x-slot:editar>

                                        <x-slot:transiciones>
                                            <x-molecules.row-action
                                                kind="transicion"
                                                :tone="$cultivo->activo ? 'neutral' : 'success'"
                                                :modal="$modalIdActivo"
                                                :icon="$cultivo->activo ? 'visibility_off' : 'visibility'"
                                                :label="__($cultivo->activo ? 'solicitudes.cultivos.desactivar' : 'solicitudes.cultivos.activar')"
                                            />
                                        </x-slot:transiciones>

                                        <x-slot:eliminar>
                                            <x-molecules.row-action kind="eliminar" :modal="$modalIdEliminar" icon="delete" :label="__('solicitudes.cultivos.eliminar')" />
                                        </x-slot:eliminar>
                                    </x-organisms.row-actions>
                                @endif
                            </span>
                        </div>
                    @endforeach
                </x-molecules.index-table>

                <x-molecules.pagination :paginator="$cultivos" :aria-label="__('solicitudes.cultivos.paginacion_aria')" />
            @endif
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
