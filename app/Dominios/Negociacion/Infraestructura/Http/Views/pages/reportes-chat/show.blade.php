{{--
    Page: reportes-chat/show (GET /panel/reportes-chat/{reporte}, panel.reportes-chat.show)
    Ficha de un reporte del chat (ADR 0047, puntos 16 y 17) — arquetipo Detalle, §6.4 de
    docs/diseno/guia_pantalla_panel.md. Muestra lo reportado y su contexto cercano (el mensaje
    y los 10 anteriores y 10 posteriores, o los últimos 50 si se reportó la conversación) SOLO
    mientras el reporte está abierto; cada lectura queda en la bitácora sin el contenido.
    Resolver cierra ese acceso y pide la decisión y su motivo.

    Datos esperados (ver ReportesDelChatController::show()): la cáscara de CascaraPanel, más
    $reporte (Reporte), $nombres (array<int, string>), $mensajes (Collection<Mensaje>, vacía si
    el reporte ya está resuelto), $puedeResolver (bool) y $resoluciones (list<ResolucionDeReporte>).

    Gateada por `negociacion.reporte.ver`; resolver exige además `negociacion.reporte.resolver`.
--}}
@php
    $titulo = __('negociacion.panel.reportes.detalle_titulo', ['id' => $reporte->id]);
    $opcionesResolucion = collect($resoluciones)
        ->reject(fn ($opcion) => $opcion->value === 'contenido_ocultado' && $reporte->objeto->value !== 'mensaje')
        ->mapWithKeys(fn ($opcion) => [$opcion->value => __('negociacion.panel.reportes.resolucion.'.$opcion->value)])->all();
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
                :title="$titulo"
                :subtitle="__('negociacion.panel.reportes.detalle_subtitulo', ['solicitud' => $reporte->solicitud_id])"
            >
                <x-slot:chip>
                    <x-atoms.badge :variant="$reporte->estaAbierto() ? 'warning' : 'success'">{{ __('negociacion.panel.reportes.estado.'.$reporte->estado->value) }}</x-atoms.badge>
                </x-slot:chip>
                <x-slot:actions>
                    <x-molecules.boton-volver :href="route('panel.reportes-chat.index')" :label="__('negociacion.panel.reportes.volver')" />
                    @if ($puedeResolver)
                        <x-atoms.button
                            type="button"
                            data-bs-toggle="modal"
                            data-bs-target="#reporte-resolver-modal"
                            variant="success-outline"
                            icon="gavel"
                        >
                            {{ __('negociacion.panel.reportes.resolver') }}
                        </x-atoms.button>
                    @endif
                </x-slot:actions>
            </x-organisms.page-header>

            @if ($puedeResolver)
                <form id="reporte-resolver-form" method="POST" action="{{ route('panel.reportes-chat.resolver', $reporte->id) }}" hidden>
                    @csrf
                </form>

                <x-molecules.confirm-modal
                    id="reporte-resolver-modal"
                    form-id="reporte-resolver-form"
                    :title="__('negociacion.panel.reportes.resolver_titulo', ['id' => $reporte->id])"
                    :message="__('negociacion.panel.reportes.resolver_mensaje')"
                    :confirm-label="__('negociacion.panel.reportes.resolver')"
                    tone="success"
                >
                    <x-atoms.select
                        name="resolucion"
                        id="reporte-resolucion"
                        form="reporte-resolver-form"
                        :label="__('negociacion.panel.reportes.resolucion_etiqueta')"
                        :options="$opcionesResolucion"
                        :value="old('resolucion')"
                        :placeholder="__('negociacion.panel.reportes.resolucion_placeholder')"
                        required
                    />
                    <x-atoms.textarea
                        name="motivo"
                        id="reporte-motivo"
                        form="reporte-resolver-form"
                        :label="__('negociacion.panel.reportes.motivo_etiqueta')"
                        :help="__('negociacion.panel.reportes.motivo_ayuda')"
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

            <div class="ag-detalle__kpis">
                <x-molecules.stat-card
                    :label="__('negociacion.panel.reportes.kpi_antiguedad')"
                    icon="schedule"
                    :value="$reporte->created_at->diffForHumans(null, true)"
                    :foot="__('negociacion.panel.reportes.kpi_antiguedad_pie')"
                    :state="$reporte->estaAbierto() ? 'warning' : 'success'"
                />
                <x-molecules.stat-card
                    :label="__('negociacion.panel.reportes.kpi_mensajes')"
                    icon="forum"
                    :value="(string) $mensajes->count()"
                    :foot="__('negociacion.panel.reportes.kpi_mensajes_pie')"
                    state="info"
                />
            </div>

            <x-molecules.form-layout>
                <x-molecules.form-section accent="primary-2" :title="__('negociacion.panel.reportes.seccion_reporte')" :count="__('negociacion.panel.reportes.campos_contador', ['cantidad' => 6])">
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('negociacion.panel.reportes.col_objeto') }}</p>
                        <p class="ag-detalle__campo-valor">{{ __('negociacion.panel.reportes.objeto.'.$reporte->objeto->value) }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('negociacion.panel.reportes.col_motivo') }}</p>
                        <p class="ag-detalle__campo-valor">{{ __('negociacion.panel.reportes.motivo.'.$reporte->motivo->value) }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('negociacion.panel.reportes.col_reportante') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $nombres[$reporte->reportante_usuario_id] ?? '—' }} · {{ __('negociacion.panel.reportes.rol.'.$reporte->reportante_rol) }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('negociacion.panel.reportes.col_reportado') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $reporte->reportado_usuario_id === null ? __('negociacion.panel.reportes.reportado_proveedor') : ($nombres[$reporte->reportado_usuario_id] ?? '—') }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('negociacion.panel.reportes.col_fecha') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $reporte->created_at->format('d/m/Y H:i') }}</p>
                    </div>
                    <div class="ag-detalle__campo ag-form-section__field--full">
                        <p class="ag-detalle__campo-label">{{ __('negociacion.panel.reportes.campo_detalle') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $reporte->detalle ?? __('negociacion.panel.reportes.sin_detalle') }}</p>
                    </div>
                    @if ($reporte->resolucion !== null)
                        <div class="ag-detalle__campo ag-form-section__field--full">
                            <p class="ag-detalle__campo-label">{{ __('negociacion.panel.reportes.campo_resolucion') }}</p>
                            <p class="ag-detalle__campo-valor">{{ __('negociacion.panel.reportes.resolucion.'.$reporte->resolucion->value) }} · {{ $reporte->resolucion_motivo }}</p>
                        </div>
                    @endif
                </x-molecules.form-section>

                <x-slot:aside>
                    <x-molecules.form-section accent="distintivo-2" :title="__('negociacion.panel.reportes.contexto_titulo')" :count="(string) $mensajes->count()">
                        <div class="ag-form-section__field--full">
                            @if (! $reporte->estaAbierto())
                                <p class="ag-detalle__campo-valor">{{ __('negociacion.panel.reportes.contexto_cerrado') }}</p>
                            @elseif ($mensajes->isEmpty())
                                <p class="ag-detalle__campo-valor">{{ __('negociacion.panel.reportes.contexto_vacio') }}</p>
                            @else
                                <p class="ag-detalle__campo-label">{{ __('negociacion.panel.reportes.contexto_aviso') }}</p>
                                @foreach ($mensajes as $mensaje)
                                    <div class="ag-detalle__campo">
                                        <p class="ag-detalle__campo-label">
                                            {{ __('negociacion.panel.reportes.rol.'.$mensaje->autor_rol) }} · {{ $mensaje->created_at->format('d/m H:i') }}
                                            @if ($mensaje->id === $reporte->mensaje_id)
                                                · <strong>{{ __('negociacion.panel.reportes.mensaje_reportado') }}</strong>
                                            @endif
                                        </p>
                                        <p class="ag-detalle__campo-valor">
                                            @if ($mensaje->oculto_en !== null)
                                                {{ __('negociacion.mensaje_oculto') }}
                                            @elseif ($mensaje->tipo === 'foto')
                                                <img src="{{ route('panel.reportes-chat.foto', [$reporte->id, $mensaje->id]) }}" alt="{{ __('negociacion.panel.reportes.foto_alt') }}" class="ag-detalle__foto" loading="lazy">
                                                {{ $mensaje->texto }}
                                            @else
                                                {{ $mensaje->texto }}
                                            @endif
                                        </p>
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    </x-molecules.form-section>
                </x-slot:aside>
            </x-molecules.form-layout>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
