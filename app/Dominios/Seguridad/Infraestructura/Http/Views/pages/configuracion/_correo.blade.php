{{--
    Parcial de la pestaña "Correo" de configuracion/index (HU-55, recuperar el acceso).
    Variables: $filas (de ListarConfiguracionPorGrupo, grupo `correo`), $correoDeBase (bool:
    ya hay un servidor guardado en la base), $presetsCorreo, $puedeEditar.

    Contraseña de aplicación: la pinta `_campo.blade.php` (área enmascarada que llega SIEMPRE
    vacía, sin el final del valor; solo el estado, y «Eliminar» con confirmación). Dejarla vacía
    conserva lo guardado. Ningún campo se autocompleta (bug real: el navegador ponía el usuario
    y la contraseña del panel).

    Sin servidor en la base el formulario arranca con Gmail y su preset (no con el respaldo
    del `.env`, que en desarrollo es Mailpit): así quien configura parte de un valor útil.
--}}
@php
    $porClave = collect($filas)->keyBy('clave');
    $antiguos = (array) old('valores', []);
    $valor = function (string $clave, ?string $predeterminado = null) use ($porClave, $antiguos, $correoDeBase) {
        if (array_key_exists($clave, $antiguos)) {
            return $antiguos[$clave];
        }
        if (! $correoDeBase && $predeterminado !== null) {
            return $predeterminado;
        }

        return $correoDeBase ? ($porClave[$clave]['valorVisible'] ?? $predeterminado) : $predeterminado;
    };

    $proveedor = $valor('correo.proveedor', 'gmail');
    $preset = $presetsCorreo[$proveedor] ?? $presetsCorreo['gmail'];
    $opcionesProveedor = ['gmail' => __('configuracion.correo.proveedor_gmail'), 'outlook' => __('configuracion.correo.proveedor_outlook'), 'otro' => __('configuracion.correo.proveedor_otro')];
    $opcionesCifrado = ['tls' => __('configuracion.correo.cifrado_tls'), 'ssl' => __('configuracion.correo.cifrado_ssl'), 'ninguno' => __('configuracion.correo.cifrado_ninguno')];
    $password = $porClave['correo.password'];
@endphp

<form
    class="ag-configuracion__form"
    method="POST"
    autocomplete="off"
    action="{{ route('panel.configuracion.actualizar', ['grupo' => 'correo']) }}"
    data-ag-correo-presets='@json($presetsCorreo)'
>
    @csrf
    <x-molecules.form-section :title="__('configuracion.grupo_correo')" :count="__('seguridad.organizacion.campos_contador', ['cantidad' => count($filas)])">
        @unless ($correoDeBase)
            <div class="ag-form-section__field--full">
                <x-molecules.alert-strip variant="info" icon="info">
                    {{ __('configuracion.correo.sin_servidor_guardado') }}
                </x-molecules.alert-strip>
            </div>
        @endunless

        <x-atoms.select
            name="valores[correo.proveedor]"
            id="ag-cfg-77d6de84ba"
            :label="__('configuracion.claves')['correo.proveedor']"
            :options="$opcionesProveedor"
            :value="$proveedor"
            :error="$errors->first('valores.correo.proveedor')"
            :disabled="! $puedeEditar"
            :searchable="false"
            data-ag-correo-proveedor
        />

        <x-atoms.input
            name="valores[correo.usuario]"
            id="ag-cfg-278231c8f1"
            :label="__('configuracion.claves')['correo.usuario']"
            :value="$valor('correo.usuario')"
            :error="$errors->first('valores.correo.usuario')"
            :help="__('configuracion.correo.ayuda_usuario')"
            :disabled="! $puedeEditar"
            autocomplete="off"
            data-1p-ignore
            data-lpignore="true"
            data-bwignore
            data-form-type="other"
        />

        @include('seguridad::pages.configuracion._campo', [
            'fila' => $password,
            'grupo' => 'correo',
            'antiguos' => [],
            'etiqueta' => __('configuracion.claves')['correo.password'],
            'ayuda' => __('configuracion.correo.ayuda_password'),
        ])

        <div class="ag-form-section__field--full ag-configuracion__avanzado" data-ag-correo-otro @if ($proveedor !== 'otro') hidden @endif>
        <x-atoms.input
            name="valores[correo.host]"
            id="ag-cfg-f317cf5c9d"
            :label="__('configuracion.claves')['correo.host']"
            :value="$valor('correo.host', $preset['host'])"
            :error="$errors->first('valores.correo.host')"
            :disabled="! $puedeEditar"
            autocomplete="off"
            data-1p-ignore
            data-lpignore="true"
            data-bwignore
            data-form-type="other"
            data-ag-correo-host
        />

        <x-atoms.input
            name="valores[correo.puerto]"
            id="ag-cfg-5b9d69c99f"
            type="number"
            :label="__('configuracion.claves')['correo.puerto']"
            :value="$valor('correo.puerto', $preset['puerto'])"
            :error="$errors->first('valores.correo.puerto')"
            :disabled="! $puedeEditar"
            data-ag-correo-puerto
            autocomplete="off"
            data-1p-ignore
            data-lpignore="true"
            data-bwignore
            data-form-type="other"
        />

        <x-atoms.select
            name="valores[correo.cifrado]"
            id="ag-cfg-5bb83ba529"
            :label="__('configuracion.claves')['correo.cifrado']"
            :options="$opcionesCifrado"
            :value="$valor('correo.cifrado', $preset['cifrado'])"
            :error="$errors->first('valores.correo.cifrado')"
            :help="__('configuracion.correo.ayuda_cifrado')"
            :disabled="! $puedeEditar"
            :searchable="false"
            data-ag-correo-cifrado
        />
        </div>

        <x-molecules.disclosure
            class="ag-form-section__field--full"
            :title="__('configuracion.correo.avanzado')"
            icon="tune"
            :open="$proveedor === 'otro'"
        >
        <x-atoms.input
            type="email"
            name="valores[correo.remitente]"
            id="ag-cfg-0c1c1b0a9a"
            :label="__('configuracion.claves')['correo.remitente']"
            :value="$valor('correo.remitente')"
            :error="$errors->first('valores.correo.remitente')"
            :help="__('configuracion.correo.ayuda_remitente')"
            :disabled="! $puedeEditar"
            autocomplete="off"
            data-1p-ignore
            data-lpignore="true"
            data-bwignore
            data-form-type="other"
        />

        <x-atoms.input
            name="valores[correo.remitente_nombre]"
            id="ag-cfg-7f462eca8e"
            :label="__('configuracion.claves')['correo.remitente_nombre']"
            :value="$valor('correo.remitente_nombre', 'AgroYa')"
            :error="$errors->first('valores.correo.remitente_nombre')"
            :disabled="! $puedeEditar"
            autocomplete="off"
            data-1p-ignore
            data-lpignore="true"
            data-bwignore
            data-form-type="other"
        />
        </x-molecules.disclosure>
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

@include('seguridad::pages.configuracion._quitar', ['filas' => [$password], 'grupo' => 'correo'])

@if ($puedeEditar)
    <form class="ag-configuracion__prueba" method="POST" action="{{ route('panel.configuracion.correo.prueba') }}">
        @csrf
        <p class="ag-configuracion__ayuda">{{ __('configuracion.correo.prueba_ayuda') }}</p>
        <x-atoms.button type="submit" variant="outline" icon="forward_to_inbox">
            {{ __('configuracion.correo.prueba_boton') }}
        </x-atoms.button>
    </form>
@endif
