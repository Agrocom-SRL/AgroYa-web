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
            $enlace = fn (int $id): \Illuminate\Support\HtmlString|string => $puedeVerSolicitudes
                ? new \Illuminate\Support\HtmlString('<a class="ag-conducta__enlace" href="'.e(route('panel.solicitudes.show', $id)).'">'.e(__('indicadores.servicio', ['id' => $id])).'</a>')
                : __('indicadores.servicio', ['id' => $id]);
            $estado = $indicador['suspendida'] ? 'suspendida' : ($ficha['suspendible'] ? 'aprobada' : null);
            $resumen = array_values(array_filter([
                ['label' => __('indicadores.resumen.tipo'), 'value' => __('indicadores.tipo.'.$sujeto->tipo)],
                ['label' => __('indicadores.resumen.nivel'), 'value' => __('indicadores.nivel.'.$indicador['nivel'])],
                $estado === null ? null : ['label' => __('indicadores.resumen.estado'), 'value' => __('indicadores.resumen.'.$estado)],
            ]));
        @endphp
        <div class="ag-detalle">
            <x-organisms.page-header :title="$ficha['nombre']" :subtitle="__('indicadores.tipo.'.$sujeto->tipo)">
                <x-slot:chip>
                    <x-atoms.semaforo-punto :nivel="$indicador['nivel']" />
                    @if ($indicador['suspendida'])
                        <x-atoms.badge variant="neutral">{{ __('indicadores.suspendida') }}</x-atoms.badge>
                    @endif
                </x-slot:chip>
                <x-slot:actions>
                    <x-molecules.boton-volver :href="route('panel.calificaciones.usuarios')" solo-volver />
                    <x-atoms.button :href="$urlFicha" variant="info" icon="badge">{{ __('indicadores.ver_ficha') }}</x-atoms.button>
                    @if ($puedeSuspender)
                        <x-atoms.button type="button" variant="neutral" icon="block" data-bs-toggle="modal" data-bs-target="#cuenta-suspender-modal">{{ __('indicadores.suspender') }}</x-atoms.button>
                    @endif
                    @if ($puedeReactivar)
                        <x-atoms.button type="submit" variant="success" icon="lock_open" form="cuenta-reactivar-form">{{ __('indicadores.reactivar') }}</x-atoms.button>
                    @endif
                </x-slot:actions>
            </x-organisms.page-header>

            @if ($errors->any())
                <x-molecules.alert-strip variant="danger" icon="error">{{ $errors->first() }}</x-molecules.alert-strip>
            @endif
            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">{{ session('estado') }}</x-molecules.alert-strip>
            @endif

            <div class="ag-detalle__kpis">
                <x-molecules.stat-card :state="$indicador['nivel']" :label="__('indicadores.col_puntos')" icon="traffic" :value="$indicador['puntos']" />
                {{-- Solo los puntos llevan color de nivel; las otras tres, uno fijo que ningún nivel usa. --}}
                <x-molecules.stat-card state="distintivo-1" :label="__('indicadores.col_hechos')" icon="flag" :value="$indicador['cantidad_de_hechos']" />
                <x-molecules.stat-card state="info" :label="__('indicadores.col_promedio')" icon="star" :value="$promedio" :foot="trans_choice('indicadores.calificaciones_n', $cantidadDeCalificaciones)" />
                <x-molecules.stat-card state="distintivo-2" :label="__('indicadores.col_actividad')" icon="schedule" :value="$ultimaFecha" />
            </div>

            @if (! $suspendible && ! $indicador['suspendida'])
                <x-molecules.alert-strip variant="info" icon="info">{{ __('indicadores.no_suspendible') }}</x-molecules.alert-strip>
            @endif

            @if ($puedeReactivar)
                <form id="cuenta-reactivar-form" method="POST" action="{{ route($esCliente ? 'panel.cuentas.clientes.reactivar' : 'panel.cuentas.operadores.resolver', $ficha['id']) }}" hidden>
                    @csrf
                    <input type="hidden" name="desde" value="listado">
                    @unless ($esCliente)
                        <input type="hidden" name="accion" value="rehabilitar">
                    @endunless
                </form>
            @endif

            @if ($puedeSuspender)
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
            @endif

            {{-- En el teléfono el resumen va arriba del contenido. --}}
            <x-molecules.form-layout class="ag-form-layout--resumen-primero">
            <x-slot:aside>
                <x-molecules.summary-card :title="$ficha['nombre']" :items="$resumen">
                    <x-slot:media>
                        {{-- Las iniciales quedan debajo: sin foto, o si la foto no carga, se ven ellas. --}}
                        <div class="ag-conducta__foto">
                            <span aria-hidden="true">{{ mb_strtoupper(mb_substr($ficha['nombre'], 0, 1).mb_substr((string) \Illuminate\Support\Str::of($ficha['nombre'])->trim()->explode(' ')->skip(1)->first(), 0, 1)) }}</span>
                            @if ($fotoUrl !== null)
                                <x-atoms.image-modal :src="$fotoUrl" :label="__('indicadores.foto_de', ['nombre' => $ficha['nombre']])" />
                            @endif
                        </div>
                    </x-slot:media>
                </x-molecules.summary-card>
            </x-slot:aside>
            <x-organisms.semaforo-tarjeta :indicador="$indicador" />

            @if ($calificaciones !== null)
                <section class="ag-card ag-card--padded">
                    <header class="ag-card__head"><h2 class="ag-card__title">{{ __('indicadores.calificaciones_recibidas') }}</h2></header>
                    @if ($calificaciones === [])
                        <x-molecules.empty-state icon="star" :title="__('indicadores.sin_calificaciones_titulo')" :detail="__('indicadores.sin_calificaciones')" />
                    @else
                        <x-molecules.timeline :items="array_map(fn (array $c): array => [
                            'title' => $enlace($c['solicitud_id']),
                            'meta' => $c['fecha']->format('d/m/Y').' · '.trans_choice('indicadores.estrellas', $c['estrellas']).' · '.__('indicadores.estado_calificacion.'.$c['estado']),
                        ], $calificaciones)" />
                    @endif
                </section>
            @endif

            @if ($penalizaciones !== null)
                <section class="ag-card ag-card--padded">
                    <header class="ag-card__head"><h2 class="ag-card__title">{{ __('indicadores.penalizaciones') }}</h2></header>
                    @if ($penalizaciones === [])
                        <x-molecules.empty-state icon="gavel" :title="__('indicadores.sin_penalizaciones_titulo')" :detail="__('indicadores.sin_penalizaciones')" />
                    @else
                        <x-molecules.timeline :items="array_map(fn (array $p): array => [
                            'title' => $enlace($p['solicitud_id']),
                            'meta' => collect([$p['fecha']->format('d/m/Y'), __('indicadores.estado_penalizacion.'.$p['estado']), trans_choice('indicadores.puntos', $p['puntos']), $p['motivo']])->filter()->implode(' · '),
                        ], $penalizaciones)" />
                    @endif
                </section>
            @endif
            </x-molecules.form-layout>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
