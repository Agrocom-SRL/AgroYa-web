{{--
    Pestaña "Versiones de las apps" (ADR 0099): versión mínima y recomendada de cada app y plataforma.
    Los enlaces a tienda se administran en /panel/organizacion, pestaña Sitio — una sola fuente.
    Variables: $filas (de ListarConfiguracionPorGrupo, grupo `apps`), $puedeEditar.
--}}
@php
    $porClave = collect($filas)->keyBy('clave');
    $antiguos = (array) old('valores', []);
    $valor = function (string $clave, ?string $predeterminado = null) use ($porClave, $antiguos) {
        if (array_key_exists($clave, $antiguos)) {
            return $antiguos[$clave];
        }
        $fila = $porClave[$clave] ?? null;

        return ($fila['origen'] ?? null) === 'panel' && ($fila['valorVisible'] ?? '') !== '' ? $fila['valorVisible'] : $predeterminado;
    };
    $idCampo = function (string $clave): string {
        return 'ag-cfg-'.substr(md5($clave), 0, 10);
    };
@endphp

<x-molecules.alert-strip variant="info" icon="info">
    {{ __('configuracion.apps.nota_tiendas') }}
</x-molecules.alert-strip>

<form
    class="ag-configuracion__form"
    method="POST"
    autocomplete="off"
    action="{{ route('panel.configuracion.actualizar', ['grupo' => 'apps']) }}"
>
    @csrf
    <x-molecules.form-section
        :title="__('configuracion.grupo_apps')"
        :count="__('seguridad.organizacion.campos_contador', ['cantidad' => count($filas)])"
    >
        <div class="ag-configuracion__apps-grid">
            {{-- Columna Cliente Android --}}
            <div class="ag-configuracion__apps-seccion">
                <p class="ag-configuracion__apps-titulo">App Cliente — Android</p>
                <x-atoms.input
                    type="text"
                    name="valores[apps.cliente_android_minima]"
                    :id="$idCampo('apps.cliente_android_minima')"
                    :label="__('configuracion.apps.cliente_android_minima')"
                    :value="$valor('apps.cliente_android_minima')"
                    :error="$errors->first('valores.apps.cliente_android_minima')"
                    :help="__('configuracion.ayuda_version')"
                    :disabled="! $puedeEditar"
                    autocomplete="off"
                    data-1p-ignore
                    data-lpignore="true"
                    data-bwignore
                />
                <x-atoms.input
                    type="text"
                    name="valores[apps.cliente_android_recomendada]"
                    :id="$idCampo('apps.cliente_android_recomendada')"
                    :label="__('configuracion.apps.cliente_android_recomendada')"
                    :value="$valor('apps.cliente_android_recomendada')"
                    :error="$errors->first('valores.apps.cliente_android_recomendada')"
                    :help="__('configuracion.ayuda_version')"
                    :disabled="! $puedeEditar"
                    autocomplete="off"
                    data-1p-ignore
                    data-lpignore="true"
                    data-bwignore
                />
            </div>

            {{-- Columna Cliente iOS --}}
            <div class="ag-configuracion__apps-seccion">
                <p class="ag-configuracion__apps-titulo">App Cliente — iOS</p>
                <x-atoms.input
                    type="text"
                    name="valores[apps.cliente_ios_minima]"
                    :id="$idCampo('apps.cliente_ios_minima')"
                    :label="__('configuracion.apps.cliente_ios_minima')"
                    :value="$valor('apps.cliente_ios_minima')"
                    :error="$errors->first('valores.apps.cliente_ios_minima')"
                    :help="__('configuracion.ayuda_version')"
                    :disabled="! $puedeEditar"
                    autocomplete="off"
                    data-1p-ignore
                    data-lpignore="true"
                    data-bwignore
                />
                <x-atoms.input
                    type="text"
                    name="valores[apps.cliente_ios_recomendada]"
                    :id="$idCampo('apps.cliente_ios_recomendada')"
                    :label="__('configuracion.apps.cliente_ios_recomendada')"
                    :value="$valor('apps.cliente_ios_recomendada')"
                    :error="$errors->first('valores.apps.cliente_ios_recomendada')"
                    :help="__('configuracion.ayuda_version')"
                    :disabled="! $puedeEditar"
                    autocomplete="off"
                    data-1p-ignore
                    data-lpignore="true"
                    data-bwignore
                />
            </div>

            {{-- Columna Operador Android --}}
            <div class="ag-configuracion__apps-seccion">
                <p class="ag-configuracion__apps-titulo">App Operador — Android</p>
                <x-atoms.input
                    type="text"
                    name="valores[apps.operador_android_minima]"
                    :id="$idCampo('apps.operador_android_minima')"
                    :label="__('configuracion.apps.operador_android_minima')"
                    :value="$valor('apps.operador_android_minima')"
                    :error="$errors->first('valores.apps.operador_android_minima')"
                    :help="__('configuracion.ayuda_version')"
                    :disabled="! $puedeEditar"
                    autocomplete="off"
                    data-1p-ignore
                    data-lpignore="true"
                    data-bwignore
                />
                <x-atoms.input
                    type="text"
                    name="valores[apps.operador_android_recomendada]"
                    :id="$idCampo('apps.operador_android_recomendada')"
                    :label="__('configuracion.apps.operador_android_recomendada')"
                    :value="$valor('apps.operador_android_recomendada')"
                    :error="$errors->first('valores.apps.operador_android_recomendada')"
                    :help="__('configuracion.ayuda_version')"
                    :disabled="! $puedeEditar"
                    autocomplete="off"
                    data-1p-ignore
                    data-lpignore="true"
                    data-bwignore
                />
            </div>

            {{-- Columna Operador iOS --}}
            <div class="ag-configuracion__apps-seccion">
                <p class="ag-configuracion__apps-titulo">App Operador — iOS</p>
                <x-atoms.input
                    type="text"
                    name="valores[apps.operador_ios_minima]"
                    :id="$idCampo('apps.operador_ios_minima')"
                    :label="__('configuracion.apps.operador_ios_minima')"
                    :value="$valor('apps.operador_ios_minima')"
                    :error="$errors->first('valores.apps.operador_ios_minima')"
                    :help="__('configuracion.ayuda_version')"
                    :disabled="! $puedeEditar"
                    autocomplete="off"
                    data-1p-ignore
                    data-lpignore="true"
                    data-bwignore
                />
                <x-atoms.input
                    type="text"
                    name="valores[apps.operador_ios_recomendada]"
                    :id="$idCampo('apps.operador_ios_recomendada')"
                    :label="__('configuracion.apps.operador_ios_recomendada')"
                    :value="$valor('apps.operador_ios_recomendada')"
                    :error="$errors->first('valores.apps.operador_ios_recomendada')"
                    :help="__('configuracion.ayuda_version')"
                    :disabled="! $puedeEditar"
                    autocomplete="off"
                    data-1p-ignore
                    data-lpignore="true"
                    data-bwignore
                />
            </div>
        </div>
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

@include('seguridad::pages.configuracion._quitar', ['filas' => $filas, 'grupo' => 'apps'])
