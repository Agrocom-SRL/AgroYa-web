{{--
    Page: configuracion/index (GET /panel/configuracion, panel.configuracion.index)
    Tarea 78 (HU-55): llaves y tokens con que EL SISTEMA se parametriza (mapas,
    correo) — separada a propósito de `/panel/organizacion`
    (los datos de LA EMPRESA). Exclusiva del administrador.

    Cada campo lo pinta `_campo.blade.php` (ancho por `formato`, enmascarado, sin
    autocompletar, «Eliminar» con confirmación); los errores van bajo cada campo, sin
    aviso general arriba.

    EL CORAZÓN DE LA TAREA: ningún campo `esSecreto` trae su valor real acá.
    El campo de un secreto SIEMPRE llega vacío (`value=""` fijo, nunca
    `$fila['...']`) — lo único que puede mostrarse es el badge de estado
    ("Configurada"/"Sin configurar") y, como mucho, los últimos 4 caracteres
    (`ListarConfiguracionPorGrupo`). Si algún día alguien agrega
    `value="{{ $fila['valorSecreto'] }}"` acá, está filtrando una llave —
    no existe tal clave en el array que llega a esta vista.

    Mismo mecanismo de pestañas que `/panel/organizacion` (Bootstrap
    `data-bs-toggle="tab"`, sin recarga): todos los sectores llegan renderizados
    siempre, alternados por clase — por eso el controlador arma
    `filasPorGrupo` para todos, no solo el activo.
--}}
@php
    $puedeGestionarRevision = $puedeGestionarRevision ?? false;
@endphp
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

            <x-molecules.tabs
                :items="collect($grupos)->map(fn (array $g) => ['id' => 'ag-tab-'.$g['clave'], 'label' => $g['label'], 'active' => $g['active']])->when($puedeGestionarRevision, fn ($c) => $c->push(['id' => 'ag-tab-revision', 'label' => __('configuracion.grupo_revision'), 'active' => request('grupo') === 'revision']))->all()"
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
                        @elseif ($grupo['clave'] === 'apps')
                            @include('seguridad::pages.configuracion._apps', ['filas' => $filas])
                        @else
                            <form
                                class="ag-configuracion__form"
                                method="POST"
                                autocomplete="off"
                                action="{{ route('panel.configuracion.actualizar', ['grupo' => $grupo['clave']]) }}"
                            >
                                @csrf
                                <x-molecules.form-section
                                    :title="$grupo['label']"
                                    :count="__('seguridad.organizacion.campos_contador', ['cantidad' => count($filas)])"
                                >
                                    @foreach ($filas as $fila)
                                        @include('seguridad::pages.configuracion._campo', [
                                            'fila' => $fila,
                                            'grupo' => $grupo['clave'],
                                            'antiguos' => $antiguos,
                                            'ayuda' => null,
                                        ])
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

                            @include('seguridad::pages.configuracion._quitar', ['filas' => $filas, 'grupo' => $grupo['clave']])
                        @endif
                    </div>
                @endforeach

                @if ($puedeGestionarRevision)
                    <div class="tab-pane fade {{ request('grupo') === 'revision' ? 'show active' : '' }}" id="ag-tab-revision" role="tabpanel" tabindex="0">
                        @include('seguridad::pages.configuracion._revision')
                    </div>
                @endif
            </div>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
