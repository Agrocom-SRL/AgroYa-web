{{--
    Page: operadores/index (GET /panel/cuentas/operadores, panel.cuentas.operadores.index)
    Cola de operadores de todos los proveedores (ADR 0032): arquetipo Listado, §6.2
    de docs/diseno/guia_pantalla_panel.md. Los pendientes primero. La aprobación
    vive en la ficha (`show`): decidir exige ver la licencia y los documentos.

    Datos esperados (ver OperadoresController::index()): la cáscara de CascaraPanel,
    más $operadores (LengthAwarePaginator<Operador>), $nombres (array<int, DatosCuenta>),
    $proveedores (Collection<int, string>), $filtros (array{q: string, estado: ?string, proveedor: ?int})
    y $estadosFiltro (list<EstadoAprobacion>). F5: $proveedorFiltrado (?Proveedor) cuando la ficha de un
    proveedor sin operador redirigió acá filtrado por su `?proveedor=`.

    Gateada por `proveedores.operador.ver`, verificado server-side en el controlador.
    Estilos en resources/css/pages/proveedores.css — cero color hardcodeado
    (CLAUDE.md invariante 11).
--}}
<x-templates.panel-shell :title="__('proveedores.operadores.titulo')" :tema="$tema">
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
        :vista-actual="__('proveedores.operadores.titulo')"
    >
        <div class="ag-proveedores">
            <x-organisms.page-header
                :title="__('proveedores.operadores.titulo')"
                :subtitle="__('proveedores.operadores.subtitulo')"
            >
                @if ($puedeCrearProveedor)
                    <x-slot:actions>
                        {{-- F5 (ADR 0096): "Proveedores" ya no tiene ítem propio en el menú; su alta se ofrece acá.
                             «Registrar operador» bajo una empresa ya existente se retiró (decisión del dueño,
                             2026-12-21, ADR 0101): dar de alta una cuenta operadora nueva es siempre esta. --}}
                        <x-atoms.button :href="route('panel.cuentas.operadores.create')" variant="primary" icon="domain_add">{{ __('proveedores.alta_manual.registrar_proveedor') }}</x-atoms.button>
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

            @if ($proveedorFiltrado)
                <x-molecules.alert-strip variant="info" icon="filter_alt">
                    {{ __('proveedores.operadores.filtro_proveedor', ['nombre' => $proveedorFiltrado->nombre]) }}
                </x-molecules.alert-strip>
            @endif

            @php
                $hayFiltrosActivos = collect($filtros)->contains(fn ($valor) => $valor !== null && $valor !== '');
                $filtrosPanelActivos = collect(['estado', 'equipo', 'orden'])
                    ->filter(fn ($campo) => $filtros[$campo] !== null && $filtros[$campo] !== '')
                    ->count();
                $opcionesEstado = collect($estadosFiltro)->mapWithKeys(fn ($opcion) => [$opcion->value => __('aprobacion.estado.'.$opcion->value)])->all();
            @endphp

            @if ($hayFiltrosActivos || $operadores->isNotEmpty())
                <div class="ag-table-toolbar">
                    <x-organisms.filter-panel
                        :action="route('panel.cuentas.operadores.index')"
                        :active-count="$filtrosPanelActivos"
                    >
                        <input type="hidden" name="q" value="{{ $filtros['q'] }}">
                        @if ($filtros['proveedor'])
                            <input type="hidden" name="proveedor" value="{{ $filtros['proveedor'] }}">
                        @endif
                        <x-atoms.select
                            name="estado"
                            id="filtro-estado"
                            :label="__('proveedores.filtro_estado')"
                            :options="$opcionesEstado"
                            :value="$filtros['estado']"
                            :placeholder="__('proveedores.filtro_todos')"
                        />
                        <x-atoms.select
                            name="equipo"
                            id="filtro-equipo"
                            :label="__('proveedores.agrocom.filtro')"
                            :options="['agrocom' => __('proveedores.agrocom.equipo'), 'otros' => __('proveedores.agrocom.filtro_otros')]"
                            :value="$filtros['equipo']"
                            :placeholder="__('proveedores.filtro_todos')"
                        />
                        <x-atoms.select
                            name="orden"
                            id="filtro-orden"
                            :label="__('ui.tabla.orden_registro')"
                            :options="['recientes' => __('ui.tabla.orden_recientes'), 'antiguos' => __('ui.tabla.orden_antiguos')]"
                            :value="$filtros['orden']"
                            :placeholder="__('ui.tabla.orden_por_estado')"
                        />
                    </x-organisms.filter-panel>

                    <x-molecules.table-search
                        :action="route('panel.cuentas.operadores.index')"
                        :value="$filtros['q']"
                        :placeholder="__('proveedores.operadores.filtro_busqueda_placeholder')"
                        :clear-label="__('ui.tabla.buscador_limpiar')"
                        :preserve="['proveedor' => $filtros['proveedor']]"
                    />
                </div>
            @endif

            @if ($operadores->isEmpty())
                @if ($hayFiltrosActivos)
                    <x-molecules.empty-state
                        icon="search_off"
                        :title="__('proveedores.operadores.filtro_vacio_titulo')"
                        :detail="__('proveedores.operadores.filtro_vacio_detalle')"
                    />
                @else
                    <x-molecules.empty-state
                        icon="person"
                        :title="__('proveedores.operadores.vacio_titulo')"
                        :detail="__('proveedores.operadores.vacio_detalle')"
                    />
                @endif
            @else
                <x-molecules.index-table columns="3rem minmax(0, 1.6fr) minmax(0, 0.8fr) minmax(0, 0.8fr) var(--ag-row-actions-width)">
                    <x-slot:head>
                        <span role="columnheader" class="ag-index-table__indice">{{ __('ui.tabla.col_indice') }}</span>
                        <span role="columnheader">{{ __('proveedores.operadores.col_operador') }}</span>
                        <span role="columnheader">{{ __('proveedores.operadores.col_estado') }}</span>
                        <span role="columnheader">{{ __('proveedores.operadores.col_alta') }}</span>
                        <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                    </x-slot:head>

                    @foreach ($operadores as $fila)
                        <div class="ag-index-table__row" role="row">
                            <span role="cell" class="ag-index-table__indice">
                                {{ ($operadores->currentPage() - 1) * $operadores->perPage() + $loop->iteration }}
                            </span>
                            <span role="cell">
                                <span class="ag-proveedores__nombre">{{ $nombres[$fila->usuario_id]->nombre ?? ($proveedores[$fila->proveedor_id] ?? "#{$fila->usuario_id}") }}</span>
                                @if (($proveedoresObjetos[$fila->proveedor_id]->es_de_agrocom ?? false) || ($proveedoresObjetos[$fila->proveedor_id]->tipo->value ?? null) === 'propio')
                                    <x-atoms.badge variant="primary-2">{{ __('proveedores.agrocom.equipo') }}</x-atoms.badge>
                                @endif
                            </span>
                            <span role="cell">
                                <x-atoms.badge :variant="$fila->estado->tono()">{{ __('aprobacion.estado.'.$fila->estado->value) }}</x-atoms.badge>
                            </span>
                            <span role="cell">{{ $fila->created_at->timezone('America/La_Paz')->format('d/m/Y H:i') }}</span>
                            <span role="cell" class="ag-index-table__acciones">
                                <x-organisms.row-actions-aprobacion
                                    :acciones="$accionesPorEstado[$fila->estado->value] ?? []"
                                    :estado="$fila->estado"
                                    :nombre="$nombres[$fila->usuario_id]->nombre ?? '#'.$fila->usuario_id"
                                    :url-resolver="route('panel.cuentas.operadores.resolver', $fila->id)"
                                    :modal-base="'operador-'.$fila->id"
                                    :href-ver="route('panel.cuentas.operadores.show', $fila)"
                                    :label-ver="__('proveedores.ver')"
                                    :href-calificacion="$urlsCalificacion[$fila->usuario_id] ?? null"
                                />
                            </span>
                        </div>
                    @endforeach
                </x-molecules.index-table>

                <x-molecules.pagination :paginator="$operadores" :aria-label="__('proveedores.operadores.paginacion_aria')" />
            @endif
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
