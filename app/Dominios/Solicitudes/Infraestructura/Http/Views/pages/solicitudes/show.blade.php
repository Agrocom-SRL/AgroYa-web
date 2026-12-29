{{--
    Page: solicitudes/show (GET /panel/solicitudes/{solicitud}, panel.solicitudes.show)
    Ficha de una solicitud de servicio — arquetipo Detalle (§6.4 de
    docs/diseno/guia_pantalla_panel.md): cabecera con el estado y la acción de
    cancelar (con motivo, en un modal), KPIs, los datos de lo pedido y del
    terreno, y el historial inmutable de cada cambio de estado.

    Datos esperados (ver SolicitudesController::show()): la cáscara de
    CascaraPanel, más $solicitud (con `terreno`, `cliente` e `historial`),
    $ubicacion (nombres del catálogo, centroide, geometría y enlace de Google Maps),
    $puedeCancelar (bool, ya cruzado con que el estado admita cancelación),
    $puedeFinalizar (bool: permiso de finalizar y trabajo adjudicado o en ejecución, ADR 0104),
    $avances (Collection<AvanceDelTrabajo>: fotos del avance, la más reciente primero),
    $puedeIntervenir (bool: permiso de intervenir y solicitud abierta a
    ofertas), $lineaDeTiempo (list<array{title, meta, tone}>), $contexto
    (?DatosContextoSolicitud), $negocia (forma de
    LecturaNegociacionParaPanel::deLaSolicitud()): negociaciones con sus
    rondas, $accesoAlChat (lo que abre el chat: un reclamo o un ticket, o
    null) y $chat (el chat ya leído y registrado, solo en
    panel.solicitudes.chat; si no, null). Sin reclamo ni ticket abierto el
    chat no se lee: se muestra el bloqueo (ADR 0047).

    Gateada por `solicitudes.solicitud.ver`, verificado server-side en el
    controlador; cancelar exige además `solicitudes.solicitud.cancelar`, finalizar
    el trabajo, `solicitudes.solicitud.finalizar`, y
    cerrar la negociación de un proveedor, `solicitudes.solicitud.intervenir`.
--}}
@php
    $titulo = __('solicitudes.panel.detalle_titulo', ['id' => $solicitud->id]);
    $fecha = fn (?\DateTimeInterface $momento): string => $momento === null
        ? '—'
        : \Illuminate\Support\Carbon::instance($momento)->timezone($zonaHoraria ?: config('app.timezone'))->format('d/m/Y H:i');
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
            <x-organisms.page-header
                destacado
                :title="$solicitud->terreno->nombre"
                :subtitle="__('solicitudes.panel.detalle_subtitulo', ['id' => $solicitud->id, 'cliente' => $solicitud->cliente->razon_social])"
            >
                <x-slot:chip>
                    <x-atoms.badge :variant="$solicitud->estado->tono()">{{ __('solicitudes.estado.'.$solicitud->estado->value) }}</x-atoms.badge>
                </x-slot:chip>
                <x-slot:actions>
                    <x-molecules.boton-volver :href="route('panel.solicitudes.index')" :label="__('solicitudes.panel.volver')" />
                    @if ($puedeFinalizar)
                        <x-atoms.button
                            type="button"
                            data-bs-toggle="modal"
                            data-bs-target="#solicitud-finalizar-modal"
                            variant="primary"
                            icon="task_alt"
                        >
                            {{ __('solicitudes.panel.finalizar_accion') }}
                        </x-atoms.button>
                    @endif
                    @if ($puedeCancelar)
                        <x-atoms.button
                            type="button"
                            data-bs-toggle="modal"
                            data-bs-target="#solicitud-cancelar-modal"
                            variant="alert-outline"
                            icon="cancel"
                        >
                            {{ __('solicitudes.panel.cancelar_accion') }}
                        </x-atoms.button>
                    @endif
                </x-slot:actions>
            </x-organisms.page-header>

            @if ($puedeCancelar)
                <form id="solicitud-cancelar-form" method="POST" action="{{ route('panel.solicitudes.cancelar', $solicitud) }}" hidden>
                    @csrf
                </form>

                <x-molecules.confirm-modal
                    id="solicitud-cancelar-modal"
                    form-id="solicitud-cancelar-form"
                    :title="__('solicitudes.panel.cancelar_titulo', ['id' => $solicitud->id])"
                    :message="__('solicitudes.panel.cancelar_mensaje')"
                    :confirm-label="__('solicitudes.panel.cancelar_accion')"
                    tone="alert"
                >
                    <x-atoms.textarea
                        name="motivo"
                        id="solicitud-cancelar-motivo"
                        form="solicitud-cancelar-form"
                        :label="__('solicitudes.panel.motivo_etiqueta')"
                        :help="__('solicitudes.panel.motivo_ayuda')"
                        :rows="3"
                        required
                    />
                </x-molecules.confirm-modal>
            @endif

            @if ($puedeFinalizar)
                <form id="solicitud-finalizar-form" method="POST" action="{{ route('panel.solicitudes.finalizar', $solicitud) }}" hidden>
                    @csrf
                </form>

                <x-molecules.confirm-modal
                    id="solicitud-finalizar-modal"
                    form-id="solicitud-finalizar-form"
                    :title="__('solicitudes.panel.finalizar_titulo', ['id' => $solicitud->id])"
                    :message="__('solicitudes.panel.finalizar_mensaje')"
                    :confirm-label="__('solicitudes.panel.finalizar_accion')"
                    tone="success"
                >
                    <x-atoms.textarea
                        name="motivo"
                        id="solicitud-finalizar-motivo"
                        form="solicitud-finalizar-form"
                        :label="__('solicitudes.panel.finalizar_motivo_etiqueta')"
                        :help="__('solicitudes.panel.finalizar_motivo_ayuda')"
                        :rows="3"
                        required
                    />
                </x-molecules.confirm-modal>
            @endif

            @if ($errors->any())
                <x-molecules.alert-strip variant="danger" icon="error">
                    {{ $errors->first() }}
                </x-molecules.alert-strip>
            @endif

            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">
                    {{ session('estado') }}
                </x-molecules.alert-strip>
            @endif

            @if ($solicitud->motivo_cancelacion)
                <x-molecules.alert-strip variant="danger" icon="info">
                    {{ __('solicitudes.panel.motivo_cancelacion', ['quien' => mb_strtolower(__('solicitudes.origen.'.$solicitud->cancelada_por->value)), 'motivo' => $solicitud->motivo_cancelacion]) }}
                </x-molecules.alert-strip>
            @endif

            <div class="ag-detalle__kpis">
                <x-molecules.stat-card
                    :label="__('solicitudes.panel.kpi_hectareas')"
                    icon="landscape"
                    :value="number_format((float) $solicitud->hectareas_solicitadas, 2, ',', '.')"
                    value-suffix="ha"
                    state="info"
                />
                <x-molecules.stat-card
                    :label="__('solicitudes.panel.kpi_monto')"
                    icon="payments"
                    :value="$solicitud->monto_estimado !== null ? number_format((float) $solicitud->monto_estimado, 2, ',', '.') : '—'"
                    :foot="$solicitud->precio_ha_acordado !== null ? __('solicitudes.panel.kpi_tarifa_pie', ['tarifa' => number_format((float) $solicitud->precio_ha_acordado, 2, ',', '.')]) : ($solicitud->precio_ha_propuesto !== null ? __('solicitudes.panel.kpi_tarifa_pie', ['tarifa' => number_format((float) $solicitud->precio_ha_propuesto, 2, ',', '.')]) : __('solicitudes.panel.kpi_sin_publicar'))"
                    state="success"
                />
            </div>

            <x-molecules.form-layout>
                <x-molecules.form-section accent="danger" :title="__('solicitudes.panel.seccion_ubicacion')">
                    <div class="ag-form-section__field--full">
                        @php
                            $lugar = implode(' · ', array_filter([$ubicacion['municipio'], $ubicacion['provincia'], $ubicacion['departamento']]));
                        @endphp
                        @if ($lugar !== '')
                            <p class="ag-mapa-punto__resumen">{{ $lugar }}</p>
                        @endif
                        <x-molecules.mapa-punto
                            amplio
                            :latitud="$ubicacion['latitud']"
                            :longitud="$ubicacion['longitud']"
                            :geometria="$ubicacion['geometria']"
                            :enlace="$ubicacion['enlace']"
                            :label="__('solicitudes.panel.mapa_etiqueta')"
                            :link-label="__('solicitudes.panel.ver_en_google_maps')"
                            :empty-text="__('solicitudes.panel.mapa_sin_punto')"
                        />
                    </div>
                </x-molecules.form-section>

                <x-molecules.form-section accent="primary-2" :title="__('solicitudes.panel.seccion_servicio')" :count="trans_choice('solicitudes.panel.campos_contador', 9, ['cantidad' => 9])">
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_aplicacion') }}</p>
                        <p class="ag-detalle__campo-valor">{{ __('solicitudes.tipo_aplicacion.'.$solicitud->tipo_aplicacion->value) }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_cultivo') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $solicitud->cultivo ?? '—' }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_producto') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $solicitud->producto_indicado }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_aporta_producto') }}</p>
                        <p class="ag-detalle__campo-valor">{{ __('solicitudes.aporta_producto.'.$solicitud->aporta_producto->value) }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_cliente') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $solicitud->cliente->razon_social }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_proveedor') }}</p>
                        <p class="ag-detalle__campo-valor">
                            @if ($solicitud->proveedor_id !== null)
                                <a class="ag-dash__link" href="{{ route('panel.cuentas.proveedores.show', $solicitud->proveedor_id) }}">{{ $nombreProveedor }}</a>
                            @else
                                {{ __('solicitudes.panel.sin_proveedor') }}
                            @endif
                        </p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_observaciones') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $solicitud->observaciones ?? '—' }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_ventana') }}</p>
                        <p class="ag-detalle__campo-valor">
                            {{ $solicitud->ventana_desde !== null ? $solicitud->ventana_desde->format('d/m').' – '.$solicitud->ventana_hasta->format('d/m') : __('solicitudes.panel.sin_fecha_deseada') }}
                            @if ($solicitud->urgente)
                                <x-atoms.badge variant="warning">{{ __('solicitudes.panel.urgente') }}</x-atoms.badge>
                            @endif
                        </p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_disposicion_lotes') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $solicitud->disposicion_lotes !== null ? __('solicitudes.disposicion_lotes.'.$solicitud->disposicion_lotes->value) : '—' }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.solicitudes.campo_detalle_hectareas') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $solicitud->detalle_hectareas ?? '—' }}</p>
                    </div>
                </x-molecules.form-section>

                <x-molecules.form-section accent="info" :title="__('solicitudes.panel.seccion_terreno')" :count="trans_choice('solicitudes.panel.campos_contador', 7, ['cantidad' => 7])">
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_terreno') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $solicitud->terreno->nombre }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_hectareas_terreno') }}</p>
                        <p class="ag-detalle__campo-valor">{{ number_format((float) $solicitud->terreno->hectareas, 2, ',', '.') }} ha</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_municipio') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $ubicacion['municipio'] ?? '—' }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_provincia') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $ubicacion['provincia'] ?? '—' }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_departamento') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $ubicacion['departamento'] ?? '—' }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_acceso') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $solicitud->terreno->referencias_acceso ?? '—' }}@if ($solicitud->terreno->acceso_dificil) · {{ __('solicitudes.panel.acceso_dificil') }}@endif</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_colindantes') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $solicitud->terreno->colindantes_sensibles ?? '—' }}</p>
                    </div>
                </x-molecules.form-section>

                <x-molecules.form-section accent="success" :title="__('solicitudes.panel.seccion_negociacion')" :count="(string) count($negocia['negociaciones'])">
                    <div class="ag-form-section__field--full">
                        @include('solicitudes::pages.solicitudes._negociacion', ['negociaciones' => $negocia['negociaciones']])
                    </div>
                </x-molecules.form-section>

                @if ($solicitud->proveedor_id !== null || $avances->isNotEmpty())
                <x-molecules.form-section id="avance" accent="primary-2" :title="__('solicitudes.panel.seccion_avance')" :count="(string) $avances->count()">
                    @forelse ($avances as $avance)
                        <div class="ag-detalle__campo">
                            <a href="{{ route('panel.solicitudes.avance', $avance) }}" target="_blank" rel="noopener">
                                <img src="{{ route('panel.solicitudes.avance', ['avance' => $avance->id, 'variante' => 'miniatura']) }}" width="96" height="96" loading="lazy" decoding="async" alt="{{ $avance->comentario ?? __('solicitudes.panel.avance_foto') }}">
                            </a>
                            <p class="ag-detalle__campo-label">{{ $fecha($avance->created_at) }}</p>
                            @if ($avance->comentario !== null)
                                <p class="ag-detalle__campo-valor">{{ $avance->comentario }}</p>
                            @endif
                        </div>
                    @empty
                        <div class="ag-form-section__field--full">
                            <p class="ag-detalle__campo-valor">{{ __('solicitudes.panel.avance_vacio') }}</p>
                        </div>
                    @endforelse
                </x-molecules.form-section>
                @endif

                @if ($puedeVerSeguimiento)
                <x-molecules.form-section id="chat" accent="info" :title="__('solicitudes.panel.seccion_chat')" :count="$chat === null ? null : (string) count($chat['mensajes'])">
                    <div class="ag-form-section__field--full">
                        @if ($chat !== null)
                            <x-molecules.alert-strip variant="info" icon="visibility">
                                {{ __('solicitudes.panel.chat_leido_'.$chat['motivo'], ['id' => $chat['id']]) }}
                            </x-molecules.alert-strip>
                            @include('solicitudes::pages.solicitudes._chat', ['mensajes' => $chat['mensajes']])
                        @elseif ($accesoAlChat !== null)
                            <x-molecules.alert-strip variant="info" icon="lock_open">
                                {{ __('solicitudes.panel.chat_disponible_'.$accesoAlChat['motivo'], ['id' => $accesoAlChat['id']]) }}
                                <x-slot:action>
                                    <x-atoms.button :href="route('panel.solicitudes.chat', $solicitud).'#chat'" variant="info-outline" icon="forum">
                                        {{ __('solicitudes.panel.chat_leer') }}
                                    </x-atoms.button>
                                </x-slot:action>
                            </x-molecules.alert-strip>
                        @else
                            <x-molecules.alert-strip variant="warning" icon="lock">
                                {{ __('solicitudes.panel.chat_bloqueado') }}
                            </x-molecules.alert-strip>
                        @endif
                    </div>
                </x-molecules.form-section>
                @endif

                <x-slot:aside>
                    <x-molecules.form-section accent="distintivo-2" :title="__('solicitudes.panel.historial_titulo')" :count="(string) count($lineaDeTiempo)">
                        <div class="ag-form-section__field--full">
                            <x-molecules.timeline :items="$lineaDeTiempo" />
                        </div>
                    </x-molecules.form-section>
                </x-slot:aside>
            </x-molecules.form-layout>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
