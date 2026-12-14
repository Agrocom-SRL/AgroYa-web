{{--
    Page: informe-cuentas-sin-telefono/index (GET /panel/informe-cuentas-sin-telefono,
    panel.informe-cuentas-sin-telefono.index) — P1 del ADR 0082.
    Arquetipo Listado (§6.2 de docs/diseno/guia_pantalla_panel.md), solo lectura:
    resumen → filtro → tabla → paginación. Sin acciones de edición.

    Datos esperados (ver InformeCuentasSinTelefonoController::index()):
    - $resumen (array<'cliente'|'proveedor', array{total, sin_telefono, sin_verificar, conflicto, con_problemas}>)
    - $cuentas (LengthAwarePaginator): id, name, username, tipo_cuenta, telefono, sin_telefono, sin_verificar,
      conflicto (bool), cliente_id, proveedor_id.
    - $problema (?string): filtro activo.
    - $busqueda (?string): texto buscado en nombre, usuario o celular.

    Gateada por `seguridad.configuracion.ver`, verificado server-side en el controlador.
--}}
@php
    $tabs = [null => 'todos', 'sin_telefono' => 'sin_telefono', 'sin_verificar' => 'sin_verificar', 'conflicto' => 'conflicto'];
    $hayProblemas = collect($resumen)->sum('con_problemas') > 0;
@endphp
<x-templates.panel-shell :title="__('seguridad.informe_telefonos.titulo')" :tema="$tema">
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
        :vista-actual="__('seguridad.informe_telefonos.titulo')"
    >
        <div class="ag-informe-telefonos">
            <x-organisms.page-header
                :title="__('seguridad.informe_telefonos.titulo')"
                :subtitle="__('seguridad.informe_telefonos.subtitulo')"
            />

            <div class="row g-3">
                @foreach ($resumen as $tipo => $datos)
                    <div class="col-12 col-lg-6">
                        <x-molecules.stat-card
                            :label="__('seguridad.informe_telefonos.resumen_'.$tipo)"
                            icon="phone_iphone"
                            :value="$datos['con_problemas']"
                            :value-suffix="'/ '.$datos['total']"
                            :state="$datos['con_problemas'] > 0 ? 'warning' : 'success'"
                            :foot="__('seguridad.informe_telefonos.resumen_pie', [
                                'sin_telefono' => $datos['sin_telefono'],
                                'sin_verificar' => $datos['sin_verificar'],
                                'conflicto' => $datos['conflicto'],
                            ])"
                        />
                    </div>
                @endforeach
            </div>

            @if (! $hayProblemas)
                <x-molecules.empty-state
                    icon="check_circle"
                    :title="__('seguridad.informe_telefonos.vacio_titulo')"
                    :detail="__('seguridad.informe_telefonos.vacio_detalle')"
                />
            @else
                <nav class="d-flex flex-wrap gap-2" aria-label="{{ __('seguridad.informe_telefonos.filtro_aria') }}">
                    @foreach ($tabs as $valor => $clave)
                        <a
                            href="{{ route('panel.informe-cuentas-sin-telefono.index', $valor ? ['problema' => $valor] : []) }}"
                            class="btn btn-sm {{ $problema === $valor ? 'btn-primary' : 'btn-outline-secondary' }}"
                            @if ($problema === $valor) aria-current="true" @endif
                        >{{ __('seguridad.informe_telefonos.filtro_'.$clave) }}</a>
                    @endforeach
                </nav>

                <x-molecules.table-search
                    :action="route('panel.informe-cuentas-sin-telefono.index')"
                    :value="$busqueda"
                    :preserve="['problema' => $problema]"
                    :placeholder="__('seguridad.informe_telefonos.buscador_placeholder')"
                    :clear-label="__('ui.tabla.buscador_limpiar')"
                />

                @if ($cuentas->isEmpty())
                    <x-molecules.empty-state
                        icon="search_off"
                        :title="__('seguridad.informe_telefonos.filtro_vacio_titulo')"
                        :detail="__('seguridad.informe_telefonos.filtro_vacio_detalle')"
                    />
                @else
                    <x-molecules.index-table columns="3rem 2fr 1fr 1.4fr 2fr minmax(6rem, auto)">
                        <x-slot:head>
                            <span role="columnheader" class="ag-index-table__indice">{{ __('ui.tabla.col_indice') }}</span>
                            <span role="columnheader">{{ __('seguridad.informe_telefonos.columna_cuenta') }}</span>
                            <span role="columnheader">{{ __('seguridad.informe_telefonos.columna_tipo') }}</span>
                            <span role="columnheader">{{ __('seguridad.informe_telefonos.columna_telefono') }}</span>
                            <span role="columnheader">{{ __('seguridad.informe_telefonos.columna_problemas') }}</span>
                            <span role="columnheader">{{ __('seguridad.informe_telefonos.columna_ficha') }}</span>
                        </x-slot:head>

                        @foreach ($cuentas as $cuenta)
                            <div class="ag-index-table__row" role="row">
                                <span role="cell" class="ag-index-table__indice">
                                    {{ ($cuentas->currentPage() - 1) * $cuentas->perPage() + $loop->iteration }}
                                </span>
                                <span role="cell">{{ $cuenta->name }} ({{ $cuenta->username }})</span>
                                <span role="cell">{{ __('seguridad.informe_telefonos.tipo_'.$cuenta->tipo_cuenta) }}</span>
                                <span role="cell">{{ $cuenta->telefono !== null && $cuenta->telefono !== '' ? $cuenta->telefono : '—' }}</span>
                                <span role="cell" class="d-flex flex-wrap gap-1">
                                    @if ($cuenta->sin_telefono)
                                        <x-atoms.badge variant="danger">{{ __('seguridad.informe_telefonos.problema_sin_telefono') }}</x-atoms.badge>
                                    @endif
                                    @if ($cuenta->sin_verificar)
                                        <x-atoms.badge variant="warning">{{ __('seguridad.informe_telefonos.problema_sin_verificar') }}</x-atoms.badge>
                                    @endif
                                    @if ($cuenta->conflicto)
                                        <x-atoms.badge variant="danger">{{ __('seguridad.informe_telefonos.problema_conflicto') }}</x-atoms.badge>
                                    @endif
                                </span>
                                <span role="cell">
                                    @if ($cuenta->tipo_cuenta === 'cliente' && $cuenta->cliente_id && Route::has('panel.clientes.show'))
                                        <a href="{{ route('panel.clientes.show', $cuenta->cliente_id) }}">{{ __('seguridad.informe_telefonos.ver_ficha') }}</a>
                                    @elseif ($cuenta->tipo_cuenta === 'proveedor' && $cuenta->proveedor_id && Route::has('panel.proveedores.show'))
                                        <a href="{{ route('panel.proveedores.show', $cuenta->proveedor_id) }}">{{ __('seguridad.informe_telefonos.ver_ficha') }}</a>
                                    @else
                                        —
                                    @endif
                                </span>
                            </div>
                        @endforeach
                    </x-molecules.index-table>

                    <x-molecules.pagination :paginator="$cuentas" :aria-label="__('seguridad.informe_telefonos.paginacion_aria')" />
                @endif
            @endif
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
