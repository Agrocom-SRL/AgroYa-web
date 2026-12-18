{{--
    Page: operadores/show (GET /panel/cuentas/operadores/{operador}, panel.cuentas.operadores.show)
    Ficha de revisión de un operador — arquetipo Detalle (§6.4 de
    docs/diseno/guia_pantalla_panel.md): cabecera con el estado y las acciones de
    aprobación que el rol activo puede hacer, KPIs, los datos de la licencia, los
    documentos con su revisión y el historial.

    Datos esperados (ver OperadoresController::show()): la cáscara de CascaraPanel,
    más $operador (con `proveedor`), $cuenta (?DatosCuenta), $documentos
    (list<DatosDocumento>), $documentosFaltantes, $aprobarPorOficina, $verificadaPor, $acciones, los permisos
    `$puede*` y $lineaDeTiempo.

    Gateada por `proveedores.operador.ver`, verificado server-side en el
    controlador; cada acción exige además su propio permiso.
--}}
@php
    $nombreOperador = $cuenta->nombre ?? "#{$operador->usuario_id}";
@endphp
<x-templates.panel-shell :title="$nombreOperador" :tema="$tema">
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
        :vista-actual="$nombreOperador"
    >
        <div class="ag-detalle">
            <x-organisms.page-header
                :title="$nombreOperador"
                :subtitle="__('proveedores.operadores.detalle_subtitulo', ['proveedor' => $operador->proveedor->razon_social])"
            >
                <x-slot:chip>
                    <x-atoms.badge :variant="$operador->estado->tono()">{{ __('aprobacion.estado.'.$operador->estado->value) }}</x-atoms.badge>
                </x-slot:chip>
                <x-slot:actions>
                    <x-molecules.boton-volver :href="route('panel.cuentas.operadores.index')" :label="__('proveedores.operadores.volver')" />
                    @if ($aprobarPorOficina)
                        <x-atoms.button type="button" variant="primary" icon="verified_user" data-bs-toggle="modal" data-bs-target="#operador-aprobar-modal">
                            {{ __('proveedores.aprobacion.oficina.boton') }}
                        </x-atoms.button>
                    @endif
                    <x-molecules.cuentas.boton-eliminar-aprobacion :acciones="$acciones" modal-base="operador" />
                </x-slot:actions>
            </x-organisms.page-header>

            <x-organisms.cuentas.maquina-estado-aprobacion :acciones="$acciones" :estado="$operador->estado" modal-base="operador" />

            <x-organisms.cuentas.modales-aprobacion :acciones="$acciones" :estado="$operador->estado" :nombre="$nombreOperador" :aprobar-por-oficina="$aprobarPorOficina" :url-resolver="route('panel.cuentas.operadores.resolver', $operador)" modal-base="operador" />

            @if ($errors->any())
                <x-molecules.alert-strip variant="danger" icon="error">
                    {{ $errors->first() }}
                </x-molecules.alert-strip>
            @endif

            @if ($operador->verificada_por_oficina_en)
                <x-molecules.alert-strip variant="info" icon="verified_user">
                    {{ __('proveedores.aprobacion.oficina.marca', ['fecha' => $operador->verificada_por_oficina_en->format('d/m/Y'), 'autor' => $verificadaPor ?? '—', 'motivo' => $operador->verificada_por_oficina_motivo]) }}
                </x-molecules.alert-strip>
            @endif

            @isset($espera)
                <x-organisms.cuentas.espera-de-cuenta :espera="$espera" modal-base="operador" :nombre="$nombreOperador" />
            @endisset

            @isset($celular)
                <x-organisms.cuentas.cambiar-celular :celular="$celular" modal-base="operador" :nombre="$nombreOperador" />
            @endisset

            @isset($correo)
                <x-organisms.cuentas.cambiar-correo :correo="$correo" modal-base="operador" :nombre="$nombreOperador" />
            @endisset

            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">
                    {{ session('estado') }}
                </x-molecules.alert-strip>
            @endif

            @if ($operador->motivo_estado && in_array($operador->estado->value, ['rechazado', 'suspendido', 'baja'], true))
                <x-molecules.alert-strip variant="danger" icon="info">
                    {{ __('proveedores.proveedores.motivo_estado', ['estado' => mb_strtolower(__('aprobacion.estado.'.$operador->estado->value)), 'motivo' => $operador->motivo_estado]) }}
                </x-molecules.alert-strip>
            @endif

            @php
                $licenciaVencida = $operador->licencia_vence?->isPast() ?? false;
            @endphp
            <div class="ag-detalle__kpis">
                <x-molecules.stat-card
                    :label="__('proveedores.operadores.kpi_documentos')"
                    icon="folder_open"
                    :value="(string) count($documentos)"
                    :foot="$documentosFaltantes === [] ? __('proveedores.documentos.completos') : __('proveedores.documentos.faltan', ['cantidad' => count($documentosFaltantes)])"
                    :foot-tone="$documentosFaltantes === [] ? 'success' : 'warning'"
                    state="distintivo-1"
                />
            </div>

            <x-molecules.form-layout>
                <x-molecules.form-section accent="primary-2" :title="__('proveedores.operadores.seccion_datos')" :count="__('proveedores.campos_contador', ['cantidad' => 5])">
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.operadores.campo_nombre') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $nombreOperador }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.operadores.campo_cuenta') }}</p>
                        <p class="ag-detalle__campo-valor">
                            {{ $cuenta->username ?? __('proveedores.sin_dato') }}
                            @if ($cuenta?->email)
                                <span class="ag-proveedores__sub">{{ $cuenta->email }}</span>
                            @endif
                        </p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.operadores.campo_proveedor') }}</p>
                        <p class="ag-detalle__campo-valor">
                            @if ($puedeVerProveedor)
                                <a href="{{ route('panel.cuentas.proveedores.show', $operador->proveedor) }}">{{ $operador->proveedor->razon_social }}</a>
                            @else
                                {{ $operador->proveedor->razon_social }}
                            @endif
                        </p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.operadores.campo_licencia') }}</p>
                        <p class="ag-detalle__campo-valor">@if ($operador->licencia_numero){{ $operador->licencia_numero }} · {{ $operador->licencia_vence?->format('d/m/Y') }}@else{{ __('proveedores.sin_dato') }}@endif
                            @if ($licenciaVencida)
                                <x-atoms.badge variant="warning">{{ __('proveedores.operadores.licencia_vencida') }}</x-atoms.badge>
                            @endif
                        </p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.operadores.campo_categoria') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $operador->categoria_habilitacion ?? __('proveedores.sin_dato') }}</p>
                    </div>
                </x-molecules.form-section>

                <x-organisms.cuentas.documentos-sujeto :documentos="$documentos" :documentos-faltantes="$documentosFaltantes" :puede-ver-documentos="$puedeVerDocumentos" :items-documentos="$itemsDocumentos" :puede-subir-documentos="$puedeSubirDocumentos" sujeto-tipo="operador" :sujeto-id="$operador->id" />

                <x-slot:aside>
                    <x-molecules.form-section accent="info" :title="__('proveedores.historial.titulo')" :count="(string) count($lineaDeTiempo)">
                        <div class="ag-form-section__field--full">
                            @if ($lineaDeTiempo === [])
                                <p class="ag-detalle__campo-valor">{{ __('proveedores.historial.vacio') }}</p>
                            @else
                                <x-molecules.timeline :items="$lineaDeTiempo" />
                            @endif
                        </div>
                    </x-molecules.form-section>
                </x-slot:aside>
            </x-molecules.form-layout>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
