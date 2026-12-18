{{--
    Page: proveedores/show (GET /panel/cuentas/proveedores/{proveedor}, panel.cuentas.proveedores.show)
    Ficha de revisión de un proveedor — arquetipo Detalle (§6.4 de
    docs/diseno/guia_pantalla_panel.md): cabecera con el estado y las acciones
    de aprobación que el rol activo puede hacer (aprobar, rechazar, suspender,
    rehabilitar, dar de baja — las dos que piden motivo lo piden en el modal),
    KPIs, los datos, los documentos con su revisión, el personal y el historial.

    Datos esperados (ver ProveedoresController::show()): la cáscara de
    CascaraPanel, más $proveedor, $titular (?DatosCuenta),
    $operadores (Collection), $nombres (array<int, DatosCuenta>),
    $documentos (list<DatosDocumento>), $documentosFaltantes, $aptoParaOfertas,
    $acciones (list<AccionAprobacion>), los permisos `$puede*` y $lineaDeTiempo.

    Gateada por `proveedores.proveedor.ver`, verificado server-side en el
    controlador; cada acción exige además su propio permiso.
--}}
<x-templates.panel-shell :title="$proveedor->razon_social" :tema="$tema">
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
        :vista-actual="$proveedor->razon_social"
    >
        <div class="ag-detalle">
            <x-organisms.page-header
                :title="$proveedor->razon_social"
                :subtitle="__('proveedores.proveedores.detalle_subtitulo', ['tipo' => __('proveedores.tipo.'.$proveedor->tipo->value)])"
            >
                <x-slot:chip>
                    <x-atoms.badge :variant="$proveedor->estado->tono()">{{ __('aprobacion.estado.'.$proveedor->estado->value) }}</x-atoms.badge>
                </x-slot:chip>
                <x-slot:actions>
                    <x-molecules.boton-volver :href="route('panel.cuentas.proveedores.index')" :label="__('proveedores.proveedores.volver')" />
                    @if ($puedeRegistrarOperador)
                        <x-atoms.button :href="route('panel.cuentas.operadores.create', ['proveedor' => $proveedor->id])" variant="outline" icon="person_add">{{ __('proveedores.alta_manual.registrar_operador') }}</x-atoms.button>
                    @endif
                    @if ($puedeRegistrarDron)
                        <x-atoms.button :href="route('panel.cuentas.drones.create', ['proveedor' => $proveedor->id])" variant="outline" icon="add">{{ __('flota.alta_manual.registrar') }}</x-atoms.button>
                    @endif
                @include('proveedores::pages._boton-eliminar-aprobacion', ['acciones' => $acciones, 'modalBase' => 'proveedor'])
                </x-slot:actions>
            </x-organisms.page-header>

            @include('proveedores::pages._maquina-estado-aprobacion', ['acciones' => $acciones, 'estado' => $proveedor->estado, 'modalBase' => 'proveedor'])

            @include('proveedores::pages._modales-aprobacion', [
                'acciones' => $acciones,
                'estado' => $proveedor->estado,
                'nombre' => $proveedor->razon_social,
                'urlResolver' => route('panel.cuentas.proveedores.resolver', $proveedor),
                'modalBase' => 'proveedor',
            ])

            @if ($errors->any())
                <x-molecules.alert-strip variant="danger" icon="error">
                    {{ $errors->first() }}
                </x-molecules.alert-strip>
            @endif

            @isset($espera)
                @include('proveedores::pages._espera-de-cuenta', ['espera' => $espera, 'modalBase' => 'proveedor', 'nombre' => $proveedor->razon_social])
            @endisset

            @isset($celular)
                @include('proveedores::pages._cambiar-celular', ['celular' => $celular, 'modalBase' => 'proveedor', 'nombre' => $proveedor->razon_social])
            @endisset

            @isset($correo)
                @include('proveedores::pages._cambiar-correo', ['correo' => $correo, 'modalBase' => 'proveedor', 'nombre' => $proveedor->razon_social])
            @endisset

            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">
                    {{ session('estado') }}
                </x-molecules.alert-strip>
            @endif

            @if ($registradoPor && $proveedor->estado->value === 'pendiente')
                <x-molecules.alert-strip variant="info" icon="info">
                    {{ __('proveedores.alta_manual.registrado_por', ['nombre' => $registradoPor]) }}
                </x-molecules.alert-strip>
            @endif

            @if ($proveedor->motivo_estado && in_array($proveedor->estado->value, ['rechazado', 'suspendido', 'baja'], true))
                <x-molecules.alert-strip variant="danger" icon="info">
                    {{ __('proveedores.proveedores.motivo_estado', ['estado' => mb_strtolower(__('aprobacion.estado.'.$proveedor->estado->value)), 'motivo' => $proveedor->motivo_estado]) }}
                </x-molecules.alert-strip>
            @endif

            <div class="ag-detalle__kpis">
                <x-molecules.stat-card
                    :label="__('proveedores.proveedores.kpi_personal')"
                    icon="groups"
                    :value="(string) $operadores->count()"
                    :foot="__('proveedores.proveedores.kpi_personal_pie', ['operadores' => $operadores->count()])"
                    state="info"
                />
                <x-molecules.stat-card
                    :label="__('proveedores.proveedores.kpi_calificacion')"
                    icon="star"
                    :value="$proveedor->calificaciones_conteo > 0 ? $proveedor->calificacion_promedio : '—'"
                    :foot="__('proveedores.proveedores.kpi_calificacion_pie', ['conteo' => $proveedor->calificaciones_conteo])"
                    state="distintivo-1"
                />
            </div>

            <x-molecules.form-layout>
                <x-molecules.form-section accent="primary-2" :title="__('proveedores.proveedores.seccion_datos')" :count="__('proveedores.campos_contador', ['cantidad' => 8])">
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.proveedores.campo_razon_social') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $proveedor->razon_social }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.proveedores.campo_tipo') }}</p>
                        <p class="ag-detalle__campo-valor">{{ __('proveedores.tipo.'.$proveedor->tipo->value) }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.proveedores.campo_documento_fiscal') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $proveedor->documento_fiscal ?? __('proveedores.sin_dato') }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.proveedores.campo_titular') }}</p>
                        <p class="ag-detalle__campo-valor">
                            {{ $titular->nombre ?? __('proveedores.sin_dato') }}
                            @if ($titular)
                                <span class="ag-proveedores__sub">{{ $titular->username }}@if ($titular->email) · {{ $titular->email }}@endif</span>
                            @endif
                        </p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.proveedores.campo_telefono') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $proveedor->telefono ?? __('proveedores.sin_dato') }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.proveedores.campo_aprobado') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $proveedor->aprobado_en?->format('d/m/Y H:i') ?? __('proveedores.sin_dato') }}</p>
                    </div>
                                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.proveedores.campo_ofertas') }}</p>
                        <p class="ag-detalle__campo-valor"><x-atoms.badge :variant="$aptoParaOfertas ? 'success' : 'neutral'">{{ $aptoParaOfertas ? __('proveedores.proveedores.apto_si') : __('proveedores.proveedores.apto_no') }}</x-atoms.badge>
                        <span class="ag-proveedores__sub">{{ $aptoParaOfertas ? __('proveedores.proveedores.apto_si_pie') : __('proveedores.proveedores.apto_no_pie') }}</span></p>
                    </div>
</x-molecules.form-section>

                @include('proveedores::pages._documentos-sujeto', [
                    'documentos' => $documentos,
                    'documentosFaltantes' => $documentosFaltantes,
                    'puedeVerDocumentos' => $puedeVerDocumentos,
                    'itemsDocumentos' => $itemsDocumentos,
                    'puedeRevisarDocumentos' => $puedeRevisarDocumentos,
                ])

                <x-molecules.form-section accent="distintivo-1" :title="__('proveedores.proveedores.seccion_operadores')" :count="(string) $operadores->count()">
                    @if ($operadores->isEmpty())
                        <div class="ag-form-section__field--full">
                            <x-molecules.empty-state icon="person_off" :title="__('proveedores.proveedores.operadores_vacio_titulo')" :detail="__('proveedores.proveedores.operadores_vacio_detalle')" />
                        </div>
                    @else
                        <div class="ag-form-section__field--full">
                            <x-molecules.index-table columns="minmax(0, 1.4fr) minmax(0, 1fr) minmax(0, 0.8fr) var(--ag-row-actions-width)">
                                <x-slot:head>
                                    <span role="columnheader">{{ __('proveedores.operadores.col_operador') }}</span>
                                    <span role="columnheader">{{ __('proveedores.operadores.col_licencia') }}</span>
                                    <span role="columnheader">{{ __('proveedores.operadores.col_estado') }}</span>
                                    <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                                </x-slot:head>
                                @foreach ($operadores as $operador)
                                    <div class="ag-index-table__row" role="row">
                                        <span role="cell">{{ $nombres[$operador->usuario_id]->nombre ?? "#{$operador->usuario_id}" }}</span>
                                        <span role="cell">{{ $operador->licencia_numero ? $operador->licencia_numero.' · '.$operador->licencia_vence?->format('d/m/Y') : __('proveedores.sin_dato') }}</span>
                                        <span role="cell"><x-atoms.badge :variant="$operador->estado->tono()">{{ __('aprobacion.estado.'.$operador->estado->value) }}</x-atoms.badge></span>
                                        <span role="cell" class="ag-index-table__acciones">
                                            @if ($puedeVerOperadores)
                                                <x-organisms.row-actions>
                                                    <x-slot:ver>
                                                        <x-molecules.row-action kind="ver" :href="route('panel.cuentas.operadores.show', $operador)" icon="visibility" :label="__('proveedores.ver')" />
                                                    </x-slot:ver>
                                                </x-organisms.row-actions>
                                            @endif
                                        </span>
                                    </div>
                                @endforeach
                            </x-molecules.index-table>
                        </div>
                    @endif
                </x-molecules.form-section>

                <x-slot:aside>
                    <x-molecules.form-section accent="info" :title="__('proveedores.historial.titulo')" :count="(string) count($lineaDeTiempo)">
                        @if ($lineaDeTiempo === [])
                            <div class="ag-form-section__field--full">
                                <p class="ag-detalle__campo-valor">{{ __('proveedores.historial.vacio') }}</p>
                            </div>
                        @else
                            <div class="ag-form-section__field--full">
                                <x-molecules.timeline :items="$lineaDeTiempo" />
                            </div>
                        @endif
                    </x-molecules.form-section>
                </x-slot:aside>
            </x-molecules.form-layout>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
