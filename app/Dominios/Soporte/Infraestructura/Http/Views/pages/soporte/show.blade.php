{{--
    Page: soporte/show (GET /panel/soporte/{ticket}, panel.soporte.show)
    Ficha de un ticket de soporte (ADR 0057) — arquetipo Detalle (§6.4 de
    docs/diseno/guia_pantalla_panel.md): cabecera con el estado y las acciones de
    soporte (atender, cerrar, reabrir), KPIs, los datos del ticket y, al lado, las
    capturas y la conversación con el formulario de respuesta.

    Datos esperados (ver TicketsController::show()): la cáscara de CascaraPanel, más
    $ticket (Ticket), $autor (string), $atiende (?string), $conversacion
    (list<array{title, meta, tone}>), $capturas (Collection<AdjuntoDeTicket>), $enviado,
    $actividad y $cerradoEn (string), $puedeVerServicio, $puedeTomar, $puedeResponder,
    $puedeCerrar y $puedeReabrir (bool).

    Gateada por `soporte.ticket.ver`, verificado server-side en el controlador; atender,
    responder, cerrar y reabrir exigen `soporte.ticket.atender`.
--}}
@php
    $titulo = __('soporte.panel.detalle_titulo', ['id' => $ticket->id]);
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
                :subtitle="__('soporte.panel.detalle_subtitulo', ['asunto' => $ticket->asunto])"
            >
                <x-slot:chip>
                    <x-atoms.badge :variant="$ticket->estado->tono()">{{ __('soporte.estado.'.$ticket->estado->value) }}</x-atoms.badge>
                </x-slot:chip>
                <x-slot:actions>
                    <x-molecules.boton-volver :href="route('panel.soporte.index')" :label="__('soporte.panel.volver')" />
                    @if ($puedeVerServicio)
                        <x-atoms.button :href="route('panel.solicitudes.show', $ticket->solicitud_id)" variant="info-outline" icon="request_quote">
                            {{ __('soporte.panel.ver_servicio', ['solicitud' => $ticket->solicitud_id]) }}
                        </x-atoms.button>
                    @endif
                    @if ($puedeTomar)
                        <form method="POST" action="{{ route('panel.soporte.tomar', $ticket->id) }}">
                            @csrf
                            <x-atoms.button type="submit" variant="info-outline" icon="assignment_ind">
                                {{ __('soporte.panel.tomar') }}
                            </x-atoms.button>
                        </form>
                    @endif
                    @if ($puedeCerrar)
                        <form method="POST" action="{{ route('panel.soporte.cerrar', $ticket->id) }}">
                            @csrf
                            <x-atoms.button type="submit" variant="success-outline" icon="task_alt">
                                {{ __('soporte.panel.cerrar') }}
                            </x-atoms.button>
                        </form>
                    @endif
                    @if ($puedeReabrir)
                        <form method="POST" action="{{ route('panel.soporte.reabrir', $ticket->id) }}">
                            @csrf
                            <x-atoms.button type="submit" variant="info-outline" icon="restart_alt">
                                {{ __('soporte.panel.reabrir') }}
                            </x-atoms.button>
                        </form>
                    @endif
                </x-slot:actions>
            </x-organisms.page-header>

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
                    :label="__('soporte.panel.kpi_mensajes')"
                    icon="forum"
                    :value="count($conversacion)"
                    :foot="__('soporte.panel.kpi_mensajes_pie')"
                    state="info"
                />
                <x-molecules.stat-card
                    :label="__('soporte.panel.kpi_capturas')"
                    icon="photo_library"
                    :value="$capturas->count()"
                    :foot="__('soporte.panel.kpi_capturas_pie')"
                    state="info"
                />
            </div>

            <x-molecules.form-layout>
                <x-molecules.form-section accent="primary-2" :title="__('soporte.panel.seccion_ticket')" :count="__('soporte.panel.campos_contador', ['cantidad' => 9])">
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('soporte.panel.campo_categoria') }}</p>
                        <p class="ag-detalle__campo-valor">{{ __('soporte.categoria.'.$ticket->categoria->value) }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('soporte.panel.campo_autor') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $autor }} · {{ $ticket->tipo_cuenta === null ? __('soporte.panel.autor_web') : __('soporte.panel.autor_'.$ticket->tipo_cuenta->value) }}</p>
                    </div>
                    @if ($ticket->esDeLaWeb())
                        <div class="ag-detalle__campo ag-form-section__field--full">
                            <p class="ag-detalle__campo-label">{{ __('soporte.panel.campo_contacto') }}</p>
                            @if ($ticket->datos_borrados_en !== null)
                                <p class="ag-detalle__campo-valor">{{ __('soporte.panel.datos_borrados') }}</p>
                            @endif
                            @if ($ticket->contacto_correo !== null)
                                <p class="ag-detalle__campo-valor">{{ $ticket->contacto_correo }}</p>
                            @endif
                            @if ($ticket->contacto_celular !== null)
                                <p class="ag-detalle__campo-valor">
                                    <span style="user-select: all">{{ $ticket->contacto_celular }}</span> ·
                                    <a href="tel:{{ $ticket->contacto_celular }}">{{ __('soporte.panel.llamar') }}</a> ·
                                    <a href="https://wa.me/{{ ltrim($ticket->contacto_celular, '+') }}" target="_blank" rel="noopener noreferrer">{{ __('soporte.panel.whatsapp') }}</a>
                                </p>
                            @endif
                        </div>
                        @if ($posibles !== [])
                            <div class="ag-detalle__campo ag-form-section__field--full">
                                <p class="ag-detalle__campo-label">{{ __('soporte.panel.campo_podria_ser') }}</p>
                                @foreach ($posibles as $cuenta)
                                    <p class="ag-detalle__campo-valor">{{ $cuenta->nombre }}</p>
                                @endforeach
                                <p class="ag-detalle__campo-valor">{{ __('soporte.panel.podria_ser_aviso') }}</p>
                            </div>
                        @endif
                    @endif
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('soporte.panel.campo_app') }}</p>
                        <p class="ag-detalle__campo-valor">{{ __('soporte.panel.app_'.$ticket->app) }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('soporte.panel.campo_version') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $ticket->version_app ?? '—' }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('soporte.panel.campo_servicio') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $ticket->solicitud_id === null ? '—' : '#'.$ticket->solicitud_id }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('soporte.panel.campo_atendido_por') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $atiende ?? '—' }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('soporte.panel.campo_enviado') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $enviado }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('soporte.panel.campo_actividad') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $actividad }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('soporte.panel.campo_cierre') }}</p>
                        <p class="ag-detalle__campo-valor">
                            @if ($ticket->cerrado_en !== null)
                                {{ __('soporte.panel.cierre_por', ['quien' => __('soporte.panel.cierre_quien_'.$ticket->cerrado_por_rol), 'fecha' => $cerradoEn]) }}
                            @else
                                —
                            @endif
                        </p>
                    </div>
                    <div class="ag-detalle__campo ag-form-section__field--full">
                        <p class="ag-detalle__campo-label">{{ __('soporte.panel.campo_detalle') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $ticket->detalle }}</p>
                    </div>
                </x-molecules.form-section>

                <x-slot:aside>
                    <x-molecules.form-section accent="distintivo-2" :title="__('soporte.panel.conversacion_titulo')" :count="(string) count($conversacion)">
                        <div class="ag-form-section__field--full">
                            @if (count($conversacion) === 0)
                                <p class="ag-detalle__campo-valor">{{ __('soporte.panel.conversacion_vacia') }}</p>
                            @else
                                <x-molecules.timeline :items="$conversacion" />
                            @endif
                        </div>
                        @if ($puedeResponder)
                            <form id="ticket-mensaje-form" method="POST" action="{{ route('panel.soporte.mensaje', $ticket->id) }}" class="ag-form-section__field--full">
                                @csrf
                                @if ($ticket->esDeLaWeb())
                                    <p class="ag-detalle__campo-valor">
                                        {{ $ticket->contacto_correo !== null
                                            ? __('soporte.panel.respuesta_por_correo', ['correo' => $ticket->contacto_correo])
                                            : __('soporte.panel.respuesta_sin_correo', ['celular' => $ticket->contacto_celular]) }}
                                    </p>
                                @endif
                                <x-atoms.textarea
                                    name="texto"
                                    id="ticket-mensaje-texto"
                                    :label="__('soporte.panel.mensaje_etiqueta')"
                                    :rows="4"
                                    required
                                />
                                <x-atoms.button type="submit" variant="primary" icon="send">
                                    {{ __('soporte.panel.enviar') }}
                                </x-atoms.button>
                            </form>
                        @elseif ($ticket->estado->value === 'cerrado')
                            <p class="ag-detalle__campo-valor ag-form-section__field--full">{{ __('soporte.panel.cerrado_aviso') }}</p>
                        @endif
                    </x-molecules.form-section>

                    <x-molecules.form-section accent="success" :title="__('soporte.panel.capturas_titulo')" :count="(string) $capturas->count()">
                        <div class="ag-form-section__field--full">
                            @if ($capturas->isEmpty())
                                <p class="ag-detalle__campo-valor">{{ __('soporte.panel.capturas_vacio') }}</p>
                            @else
                                @foreach ($capturas as $captura)
                                    <a href="{{ route('panel.soporte.archivo', $captura->id) }}" target="_blank" rel="noopener">
                                        <img src="{{ route('panel.soporte.archivo', ['adjunto' => $captura->id, 'variante' => 'miniatura']) }}" width="96" height="96" loading="lazy" alt="{{ __('soporte.panel.captura_de', ['numero' => $loop->iteration]) }}">
                                    </a>
                                @endforeach
                            @endif
                        </div>
                    </x-molecules.form-section>
                </x-slot:aside>
            </x-molecules.form-layout>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
