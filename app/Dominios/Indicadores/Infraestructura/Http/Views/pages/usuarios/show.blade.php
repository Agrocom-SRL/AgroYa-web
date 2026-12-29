{{--
    Page: usuarios/show (GET /panel/calificaciones/usuarios/{usuario}). Una cuenta dentro de Mercado: su barra, sus
    hechos, sus calificaciones y penalizaciones, y las acciones manuales (ADR 0111).
--}}
<x-templates.panel-shell :title="__('indicadores.pestanas.usuarios')" :tema="$tema">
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
        :vista-actual="__('indicadores.pestanas.usuarios')"
    >
        @php
            $esCliente = $sujeto->tipo === 'cliente';
            $urlFicha = \Illuminate\Support\Uri::of(route($esCliente ? 'panel.cuentas.clientes.show' : 'panel.cuentas.operadores.show', $ficha['id']))->withQuery([
                'volver_a' => request()->fullUrlWithQuery(['volver_a' => null, 'volver_texto' => null, 'volver_p' => null]),
                'volver_texto' => $ficha['nombre'],
                'volver_p' => \App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion::profundidad(),
            ])->value();
        @endphp
        <div class="ag-detalle">
            <x-organisms.page-header :title="$ficha['nombre']" :subtitle="__('indicadores.tipo.'.$sujeto->tipo)">
                @if ($indicador['suspendida'])
                    <x-slot:chip>
                        <x-atoms.badge variant="neutral">{{ __('indicadores.suspendida') }}</x-atoms.badge>
                    </x-slot:chip>
                @endif
                <x-slot:actions>
                    <x-molecules.boton-volver :href="route('panel.calificaciones.usuarios')" :label="__('indicadores.volver')" />
                    <x-atoms.button :href="$urlFicha" variant="outline" icon="badge">{{ __('indicadores.ver_ficha') }}</x-atoms.button>
                </x-slot:actions>
            </x-organisms.page-header>

            @if ($errors->any())
                <x-molecules.alert-strip variant="danger" icon="error">{{ $errors->first() }}</x-molecules.alert-strip>
            @endif
            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">{{ session('estado') }}</x-molecules.alert-strip>
            @endif

            <div class="ag-detalle__kpis">
                <x-molecules.tarjeta-estado :nivel="$indicador['nivel']" icon="traffic" :label="__('indicadores.col_nivel')" :value="__('indicadores.nivel.'.$indicador['nivel'])" />
                <x-molecules.tarjeta-estado :nivel="$nivelDeUso" icon="schedule" :label="__('indicadores.col_actividad')" :value="$indicador['ultima_actividad']?->format('d/m/Y') ?? __('indicadores.sin_ultima_actividad_corto')" />
                <x-molecules.stat-card :label="__('indicadores.col_hechos')" icon="flag" :value="count($indicador['hechos']) + ($indicador['ocultos'] ?? 0)" />
            </div>

            <x-molecules.form-layout>
            <x-organisms.semaforo-tarjeta :indicador="$indicador" />

            @if ($calificaciones !== null)
                <section class="ag-card ag-card--padded">
                    <header class="ag-card__head"><h2 class="ag-card__title">{{ __('indicadores.calificaciones_recibidas') }}</h2></header>
                    @if ($calificaciones === [])
                        <p>{{ __('indicadores.sin_calificaciones') }}</p>
                    @else
                        <ul>
                            @foreach ($calificaciones as $c)
                                <li>
                                    {{ $c['fecha']->format('d/m/Y') }} · {{ trans_choice('indicadores.estrellas', $c['estrellas']) }} · {{ __('indicadores.estado_calificacion.'.$c['estado']) }}
                                    ·
                                    @if ($puedeVerSolicitudes)
                                        <a class="ag-conducta__enlace" href="{{ route('panel.solicitudes.show', $c['solicitud_id']) }}">{{ __('indicadores.servicio', ['id' => $c['solicitud_id']]) }}</a>
                                    @else
                                        {{ __('indicadores.servicio', ['id' => $c['solicitud_id']]) }}
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif

            @if ($penalizaciones !== null)
                <section class="ag-card ag-card--padded">
                    <header class="ag-card__head"><h2 class="ag-card__title">{{ __('indicadores.penalizaciones') }}</h2></header>
                    @if ($penalizaciones === [])
                        <p>{{ __('indicadores.sin_penalizaciones') }}</p>
                    @else
                        <ul>
                            @foreach ($penalizaciones as $p)
                                <li>
                                    {{ $p['fecha']->format('d/m/Y') }} · {{ __('indicadores.estado_penalizacion.'.$p['estado']) }} · {{ trans_choice('indicadores.puntos', $p['puntos']) }}
                                    @if ($p['motivo']) · {{ $p['motivo'] }} @endif
                                    ·
                                    @if ($puedeVerSolicitudes)
                                        <a class="ag-conducta__enlace" href="{{ route('panel.solicitudes.show', $p['solicitud_id']) }}">{{ __('indicadores.servicio', ['id' => $p['solicitud_id']]) }}</a>
                                    @else
                                        {{ __('indicadores.servicio', ['id' => $p['solicitud_id']]) }}
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif
            <x-slot:aside>
            <section class="ag-card ag-card--padded">
                <header class="ag-card__head"><h2 class="ag-card__title">{{ __('indicadores.acciones') }}</h2></header>
                @if ($puedeSuspender)
                    <p>{{ __('indicadores.acciones_detalle') }}</p>
                    <div>
                        <x-atoms.button type="button" data-bs-toggle="modal" data-bs-target="#cuenta-suspender-modal" variant="neutral-outline" icon="block">
                            {{ __('indicadores.suspender') }}
                        </x-atoms.button>
                    </div>
                    {{-- Los mismos formularios y permisos de la ficha; `desde=listado` vuelve a esta página. --}}
                    <form id="cuenta-suspender-form" method="POST" action="{{ route($esCliente ? 'panel.cuentas.clientes.suspender' : 'panel.cuentas.operadores.resolver', $ficha['id']) }}" hidden>
                        @csrf
                        <input type="hidden" name="desde" value="listado">
                        @unless ($esCliente)
                            <input type="hidden" name="accion" value="suspender">
                        @endunless
                    </form>
                    <x-molecules.confirm-modal
                        id="cuenta-suspender-modal"
                        form-id="cuenta-suspender-form"
                        :title="__('indicadores.suspender_titulo', ['nombre' => $ficha['nombre']])"
                        :message="__($esCliente ? 'solicitudes.clientes.suspender_mensaje' : 'proveedores.aprobacion.modal.suspender.mensaje')"
                        :confirm-label="__('indicadores.suspender')"
                        tone="neutral"
                    >
                        <x-atoms.textarea name="motivo" id="cuenta-suspender-motivo" form="cuenta-suspender-form" :label="__('solicitudes.clientes.motivo_etiqueta')" :rows="3" required />
                    </x-molecules.confirm-modal>
                @else
                    <p>{{ __($suspendible ? 'indicadores.sin_acciones' : 'indicadores.no_suspendible') }}</p>
                @endif
            </section>

            </x-slot:aside>
            </x-molecules.form-layout>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
