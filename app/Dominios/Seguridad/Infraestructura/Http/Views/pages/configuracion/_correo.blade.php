{{--
    Parcial de la pestaña "Correo" de configuracion/index (HU-55, recuperar el acceso).
    Variables: $filas (de ListarConfiguracionPorGrupo, grupo `correo`), $puedeEditar.

    Sin avisos: el estado lo da la etiqueta «Configurada»/«Sin configurar» de la contraseña y
    cada campo trae su ayuda.

    Tres campos, como la llave de Google Maps en Mapas: correo de Gmail del remitente (usuario
    SMTP y dirección From a la vez), contraseña de aplicación y nombre visible. La conexión es
    fija (smtp.gmail.com, 465, SSL; `ConfiguracionDeCorreo`) y no se muestra.

    Contraseña de aplicación: la pinta `_campo.blade.php` (área enmascarada que llega SIEMPRE
    vacía, sin el final del valor; solo el estado, y «Eliminar» con confirmación). Dejarla vacía
    conserva lo guardado. Ningún campo se autocompleta (bug real: el navegador ponía el usuario
    y la contraseña del panel).

    Los campos muestran solo lo guardado en el panel, nunca el respaldo del `.env` (que en
    desarrollo es Mailpit).
--}}
@php
    $porClave = collect($filas)->keyBy('clave');
    $antiguos = (array) old('valores', []);
    // Solo lo guardado en el panel: nunca el respaldo del `.env` (en desarrollo, Mailpit).
    $valor = function (string $clave, ?string $predeterminado = null) use ($porClave, $antiguos) {
        if (array_key_exists($clave, $antiguos)) {
            return $antiguos[$clave];
        }
        $fila = $porClave[$clave] ?? null;

        return ($fila['origen'] ?? null) === 'panel' && ($fila['valorVisible'] ?? '') !== '' ? $fila['valorVisible'] : $predeterminado;
    };

    $password = $porClave['correo.password'];
@endphp

<form
    class="ag-configuracion__form"
    method="POST"
    autocomplete="off"
    action="{{ route('panel.configuracion.actualizar', ['grupo' => 'correo']) }}"
>
    @csrf
    <x-molecules.form-section :title="__('configuracion.grupo_correo')" :count="__('seguridad.organizacion.campos_contador', ['cantidad' => count($filas)])">
        <x-atoms.input
            type="email"
            name="valores[correo.remitente]"
            id="ag-cfg-0c1c1b0a9a"
            :label="__('configuracion.claves')['correo.remitente']"
            :value="$valor('correo.remitente')"
            :error="$errors->first('valores.correo.remitente')"
            :help="__('configuracion.correo.ayuda_remitente')"
            required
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

        <x-atoms.select
            name="valores[correo.avisos_activos]"
            id="ag-cfg-avisos-activos"
            :label="__('configuracion.claves')['correo.avisos_activos']"
            :options="['1' => __('configuracion.correo.avisos_si'), '0' => __('configuracion.correo.avisos_no')]"
            :value="$valor('correo.avisos_activos', '1')"
            :error="$errors->first('valores.correo.avisos_activos')"
            :disabled="! $puedeEditar"
        />

        <x-atoms.input
            name="valores[correo.avisos_destinatarios]"
            id="ag-cfg-avisos-destinatarios"
            :label="__('configuracion.claves')['correo.avisos_destinatarios']"
            :value="$valor('correo.avisos_destinatarios')"
            :error="$errors->first('valores.correo.avisos_destinatarios')"
            :help="__('configuracion.correo.ayuda_avisos')"
            :disabled="! $puedeEditar"
            autocomplete="off"
            data-1p-ignore
            data-lpignore="true"
        />

        @if (($porClave['correo.avisos_destinatarios']['origen'] ?? null) === 'panel' && $puedeEditar)
            <x-molecules.confirm-button
                :form-id="'ag-cfg-quitar-'.substr(md5('correo.avisos_destinatarios'), 0, 10)"
                :title="__('configuracion.quitar_titulo')"
                :message="__('configuracion.quitar_mensaje', ['campo' => __('configuracion.claves')['correo.avisos_destinatarios']])"
                :confirm-label="__('configuracion.quitar_confirmar')"
                variant="outline"
                icon="delete"
                class="ag-configuracion__quitar"
            >
                {{ __('configuracion.accion_quitar') }}
            </x-molecules.confirm-button>
        @endif

        @include('seguridad::pages.configuracion._campo', [
            'fila' => $password,
            'grupo' => 'correo',
            'antiguos' => [],
            'etiqueta' => __('configuracion.claves')['correo.password'],
            'ayuda' => __('configuracion.correo.ayuda_password'),
        ])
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

@include('seguridad::pages.configuracion._quitar', ['filas' => [$password, $porClave['correo.avisos_destinatarios']], 'grupo' => 'correo'])

@if ($puedeEditar)
    <form class="ag-configuracion__prueba" method="POST" action="{{ route('panel.configuracion.correo.prueba') }}">
        @csrf
        <p class="ag-configuracion__ayuda">{{ __('configuracion.correo.prueba_ayuda') }}</p>
        <x-atoms.button type="submit" variant="outline" icon="forward_to_inbox">
            {{ __('configuracion.correo.prueba_boton') }}
        </x-atoms.button>
    </form>
@endif
