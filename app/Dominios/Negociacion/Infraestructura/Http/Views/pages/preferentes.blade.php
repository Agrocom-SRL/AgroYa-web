{{-- Page: preferentes (GET /panel/configuracion/preferentes, ADR 0120). --}}
<x-templates.panel-shell :title="__('negociacion.preferentes.titulo')" :tema="$tema">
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
        :vista-actual="__('negociacion.preferentes.titulo')"
    >
        <div class="ag-configuracion ag-preferentes">
            <x-organisms.page-header
                :title="__('negociacion.preferentes.titulo')"
                :subtitle="__('negociacion.preferentes.subtitulo')"
            />

            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">{{ session('estado') }}</x-molecules.alert-strip>
            @endif

            @if ($errors->any())
                <x-molecules.alert-strip variant="danger" icon="error">{{ __('negociacion.preferentes.revisa') }}</x-molecules.alert-strip>
            @endif

            <form class="ag-configuracion__form" method="POST" autocomplete="off" action="{{ route('panel.preferentes.actualizar') }}" novalidate>
                @csrf

                <x-molecules.form-section :title="__('negociacion.preferentes.seccion_estado')">
                    @php
                        $estadoIgual = $encendidaHoy ? __('negociacion.preferentes.encendida') : __('negociacion.preferentes.apagada');
                        $estadoDistinto = $encendidaHoy ? __('negociacion.preferentes.se_apagara') : __('negociacion.preferentes.se_encendera');
                    @endphp
                    <x-atoms.switch
                        name="encendida"
                        value="1"
                        :label="(bool) $valores['encendida'] === $encendidaHoy ? $estadoIgual : $estadoDistinto"
                        :data-ag-guardada="$encendidaHoy ? '1' : '0'"
                        :data-ag-texto-igual="$estadoIgual"
                        :data-ag-texto-distinto="$estadoDistinto"
                        :checked="(bool) $valores['encendida']"
                        :help="__('negociacion.preferentes.encendida_ayuda')"
                        :error="$errors->first('encendida')"
                    />
                    <x-atoms.input
                        type="number"
                        name="minutos"
                        min="5"
                        max="120"
                        :label="__('negociacion.preferentes.minutos')"
                        :value="$valores['minutos']"
                        :help="__('negociacion.preferentes.minutos_ayuda')"
                        :error="$errors->first('minutos')"
                    />
                </x-molecules.form-section>

                <x-molecules.form-section :title="__('negociacion.preferentes.seccion_condiciones')">
                    <x-atoms.input
                        name="hectareas_minimas"
                        inputmode="decimal"
                        :label="__('negociacion.preferentes.hectareas')"
                        :value="$valores['hectareas_minimas']"
                        :help="__('negociacion.preferentes.hectareas_ayuda')"
                        :error="$errors->first('hectareas_minimas')"
                    />
                    <x-atoms.checkbox-group
                        name="limpiezas"
                        :label="__('negociacion.preferentes.terreno')"
                        :options="$limpiezas"
                        :value="(array) $valores['limpiezas']"
                        :error="$errors->first('limpiezas.*')"
                    />
                    @php $elegidos = count((array) $valores['cultivos']); @endphp
                    <div
                        data-ag-contador
                        data-ninguna="{{ __('negociacion.preferentes.cultivos_elegidos.ninguno') }}"
                        data-una="{{ __('negociacion.preferentes.cultivos_elegidos.uno') }}"
                        data-varias="{{ __('negociacion.preferentes.cultivos_elegidos.varios') }}"
                    >
                        <x-atoms.checkbox-group
                            name="cultivos"
                            :label="__('negociacion.preferentes.cultivos')"
                            :options="$cultivos"
                            :value="(array) $valores['cultivos']"
                            :error="$errors->first('cultivos.*')"
                        />
                        <p class="ag-configuracion__ayuda" data-ag-contador-texto aria-live="polite">
                            {{ $elegidos === 0 ? __('negociacion.preferentes.cultivos_elegidos.ninguno') : str_replace(':n', (string) $elegidos, $elegidos === 1 ? __('negociacion.preferentes.cultivos_elegidos.uno') : __('negociacion.preferentes.cultivos_elegidos.varios')) }}
                        </p>
                    </div>
                </x-molecules.form-section>

                <x-molecules.form-section :title="__('negociacion.preferentes.provincias')">
                    @foreach ($departamentos as $departamento)
                        <details
                            class="ag-preferentes__departamento ag-form-section__field--full"
                            data-ag-contador
                            data-ninguna="{{ __('negociacion.preferentes.provincias_elegidas.ninguna') }}"
                            data-una="{{ __('negociacion.preferentes.provincias_elegidas.una') }}"
                            data-varias="{{ __('negociacion.preferentes.provincias_elegidas.varias') }}"
                            @if ($departamento['elegidas'] > 0) open @endif
                        >
                            <summary>
                                {{ $departamento['nombre'] }} ·
                                <span data-ag-contador-texto>{{ $departamento['elegidas'] === 0 ? __('negociacion.preferentes.provincias_elegidas.ninguna') : str_replace(':n', (string) $departamento['elegidas'], $departamento['elegidas'] === 1 ? __('negociacion.preferentes.provincias_elegidas.una') : __('negociacion.preferentes.provincias_elegidas.varias')) }}</span>
                            </summary>
                            <x-atoms.checkbox-group
                                name="provincias"
                                :id="'provincias-'.$departamento['codigo']"
                                :label="$departamento['nombre']"
                                :options="$departamento['opciones']"
                                :value="(array) $valores['provincias']"
                            />
                        </details>
                    @endforeach
                    @if ($provinciasRetiradas !== [])
                        <x-atoms.checkbox-group
                            name="provincias"
                            id="provincias-retiradas"
                            :label="__('negociacion.preferentes.provincias_retiradas')"
                            :options="array_combine($provinciasRetiradas, $provinciasRetiradas)"
                            :value="(array) $valores['provincias']"
                        />
                    @endif
                </x-molecules.form-section>

                <x-molecules.form-section :title="__('negociacion.preferentes.seccion_exigencia')">
                    <x-atoms.input
                        type="number"
                        name="criterios_exigidos"
                        min="1"
                        max="4"
                        :label="__('negociacion.preferentes.exigidos')"
                        :suffix="__('negociacion.preferentes.de_cuatro')"
                        :value="$valores['criterios_exigidos']"
                        :help="__('negociacion.preferentes.exigidos_ayuda')"
                        :error="$errors->first('criterios_exigidos')"
                    />
                </x-molecules.form-section>

                @if ($efecto !== null)
                    <div id="resultado"><x-molecules.alert-strip variant="info" icon="insights" role="status">
                        {{ $efecto['total'] === 0
                            ? __('negociacion.preferentes.efecto_vacio', ['dias' => $dias])
                            : __('negociacion.preferentes.efecto', ['total' => $efecto['total'], 'preferentes' => $efecto['preferentes'], 'dias' => $dias]) }}
                        {{ __('negociacion.preferentes.efecto_sin_guardar') }}
                    </x-molecules.alert-strip></div>
                @endif

                <p class="ag-configuracion__ayuda">{{ __('negociacion.preferentes.efecto_ayuda', ['dias' => $dias]) }}</p>

                <div class="ag-form-actions-bar__actions">
                    <x-atoms.button type="submit" variant="info" icon="insights" :formaction="route('panel.preferentes.efecto').'#resultado'">
                        {{ __('negociacion.preferentes.ver_efecto') }}
                    </x-atoms.button>
                    <x-atoms.button type="submit" variant="primary">{{ __('ui.action.save') }}</x-atoms.button>
                </div>
            </form>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
