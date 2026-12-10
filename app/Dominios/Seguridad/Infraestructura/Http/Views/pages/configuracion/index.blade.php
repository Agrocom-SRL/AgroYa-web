{{--
    Page: configuracion/index (GET /panel/configuracion, panel.configuracion.index)
    Tarea 78 (HU-55): llaves y tokens con que EL SISTEMA se parametriza (mapas,
    correo, integraciones) — separada a propósito de `/panel/organizacion`
    (los datos de LA EMPRESA). Exclusiva del administrador.

    EL CORAZÓN DE LA TAREA: ningún campo `esSecreto` trae su valor real acá.
    El `<input>` de un secreto SIEMPRE llega vacío (`value=""` fijo, nunca
    `$fila['...']`) — lo único que puede mostrarse es el badge de estado
    ("Configurada"/"Sin configurar") y, como mucho, los últimos 4 caracteres
    (`ListarConfiguracionPorGrupo`). Si algún día alguien agrega
    `value="{{ $fila['valorSecreto'] }}"` acá, está filtrando una llave —
    no existe tal clave en el array que llega a esta vista.

    Mismo mecanismo de pestañas que `/panel/organizacion` (Bootstrap
    `data-bs-toggle="tab"`, sin recarga): los TRES sectores llegan renderizados
    siempre, alternados por clase — por eso el controlador arma
    `filasPorGrupo` para los tres, no solo el activo.
--}}
<x-templates.panel-shell :title="__('configuracion.titulo')" :tema="$tema">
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
        :vista-actual="__('configuracion.titulo')"
    >
        <div class="ag-configuracion">
            <x-organisms.page-header
                :title="__('configuracion.titulo')"
                :subtitle="__('configuracion.subtitulo')"
            />

            @if (session('correo_prueba'))
                <x-molecules.alert-strip :variant="session('correo_prueba')['ok'] ? 'success' : 'danger'" :icon="session('correo_prueba')['ok'] ? 'mark_email_read' : 'error'" role="status">
                    {{ session('correo_prueba')['mensaje'] }}
                </x-molecules.alert-strip>
            @endif

            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">
                    {{ session('estado') }}
                </x-molecules.alert-strip>
            @endif

            @if ($errors->any())
                <x-molecules.alert-strip variant="danger" icon="error" role="alert">
                    {{ __('configuracion.revisa_campos') }}
                </x-molecules.alert-strip>
            @endif

            <x-molecules.tabs
                :items="collect($grupos)->map(fn (array $g) => ['id' => 'ag-tab-'.$g['clave'], 'label' => $g['label'], 'active' => $g['active']])->all()"
                :aria-label="__('configuracion.tabs_aria')"
            />

            <div class="tab-content ag-configuracion__panes">
                @foreach ($grupos as $grupo)
                    @php
                        $filas = $filasPorGrupo[$grupo['clave']];
                        // `old('valores.'.$clave)` no sirve: las claves traen puntos y `old()` los leería como niveles.
                        $antiguos = (array) old('valores', []);
                    @endphp

                    <div class="tab-pane fade {{ $grupo['active'] ? 'show active' : '' }}" id="ag-tab-{{ $grupo['clave'] }}" role="tabpanel" tabindex="0">
                        @if ($grupo['clave'] === 'correo')
                            @include('seguridad::pages.configuracion._correo', ['filas' => $filas])
                        @elseif (count($filas) === 0)
                            <p class="ag-configuracion__vacio">{{ __('configuracion.vacio_integraciones') }}</p>
                        @else
                            <form
                                class="ag-configuracion__form"
                                method="POST"
                                action="{{ route('panel.configuracion.actualizar', ['grupo' => $grupo['clave']]) }}"
                            >
                                @csrf
                                <x-molecules.form-section
                                    :title="$grupo['label']"
                                    :count="__('seguridad.organizacion.campos_contador', ['cantidad' => count($filas)])"
                                >
                                    @foreach ($filas as $fila)
                                        @if ($fila['esSecreto'])
                                            <div class="ag-form-section__field--full ag-configuracion__campo-secreto">
                                                <x-atoms.input
                                                    type="password"
                                                    name="valores[{{ $fila['clave'] }}]"
                                                    :label="$fila['descripcion']"
                                                    value=""
                                                    :help="__('configuracion.ayuda_secreto')"
                                                    :error="$errors->first('valores.'.$fila['clave'])"
                                                    :disabled="! $puedeEditar"
                                                    :data-ag-config-llave-google="$fila['clave'] === 'mapas.google_maps_api_key'"
                                                />

                                                <div class="ag-configuracion__estado">
                                                    @if ($fila['configurada'])
                                                        <x-atoms.badge variant="success" icon="check_circle">
                                                            {{ __('configuracion.estado_configurada') }}
                                                        </x-atoms.badge>
                                                        <span class="ag-configuracion__ultimos4">
                                                            {{ __('configuracion.estado_termina_en', ['ultimos4' => $fila['ultimos4']]) }}
                                                        </span>

                                                        @if ($puedeEditar)
                                                            <label class="ag-configuracion__borrar">
                                                                <input type="checkbox" name="borrar[{{ $fila['clave'] }}]" value="1">
                                                                {{ __('configuracion.accion_borrar') }}
                                                            </label>
                                                        @endif
                                                    @elseif ($fila['origen'] === 'servidor')
                                                        <x-atoms.badge variant="info" icon="dns">
                                                            {{ __('configuracion.estado_servidor') }}
                                                        </x-atoms.badge>
                                                    @else
                                                        <x-atoms.badge variant="neutral">
                                                            {{ __('configuracion.estado_sin_configurar') }}
                                                        </x-atoms.badge>
                                                    @endif
                                                </div>
                                            </div>
                                        @else
                                            <div class="ag-form-section__field--full ag-configuracion__campo">
                                                <x-atoms.input
                                                    type="text"
                                                    name="valores[{{ $fila['clave'] }}]"
                                                    :label="$fila['descripcion']"
                                                    :value="array_key_exists($fila['clave'], $antiguos) ? $antiguos[$fila['clave']] : $fila['valorVisible']"
                                                    :help="__('configuracion.ayuda_texto')"
                                                    :error="$errors->first('valores.'.$fila['clave'])"
                                                    :disabled="! $puedeEditar"
                                                />

                                                <div class="ag-configuracion__estado">
                                                    @if ($fila['origen'] === 'panel')
                                                        <x-atoms.badge variant="success" icon="check_circle">
                                                            {{ __('configuracion.estado_guardada_panel') }}
                                                        </x-atoms.badge>

                                                        @if ($puedeEditar)
                                                            <label class="ag-configuracion__borrar">
                                                                <input type="checkbox" name="borrar[{{ $fila['clave'] }}]" value="1">
                                                                {{ __('configuracion.accion_borrar') }}
                                                            </label>
                                                        @endif
                                                    @elseif ($fila['origen'] === 'servidor')
                                                        <x-atoms.badge variant="info" icon="dns">
                                                            {{ __('configuracion.estado_servidor') }}
                                                        </x-atoms.badge>
                                                    @else
                                                        <x-atoms.badge variant="neutral">
                                                            {{ __('configuracion.estado_sin_configurar') }}
                                                        </x-atoms.badge>
                                                    @endif
                                                </div>
                                            </div>
                                        @endif
                                    @endforeach
                                </x-molecules.form-section>

                                @if ($puedeEditar)
                                    <x-organisms.form-actions-bar>
                                        <x-slot:actions>
                                            <x-atoms.button type="submit" variant="primary">
                                                {{ __('ui.action.save') }}
                                            </x-atoms.button>
                                        </x-slot:actions>
                                    </x-organisms.form-actions-bar>
                                @endif
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
