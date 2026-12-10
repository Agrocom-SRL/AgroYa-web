{{--
    Parcial: un campo de configuracion/index (una clave del catálogo, una fila de
    ListarConfiguracionPorGrupo). Variables: $fila, $grupo, $puedeEditar, $antiguos y,
    opcionales, $etiqueta y $ayuda (la pestaña Correo pone las suyas).

    - Ancho: `formato` del catálogo (`config/configuracion.php`): 'corto' ocupa media fila
      (dos por fila en escritorio, una en móvil); los demás, la fila entera.
    - Enmascarada (un secreto o la llave de Google Maps): un secreto llega vacío; la llave
      de Maps, con su valor oculto tras el ojo. Va en el `atoms/input` `type="password"` del panel (con su ojo), con
      `autocomplete="new-password"` para que el navegador no ofrezca la contraseña del
      panel (bug real: llenó «Phone number ID» con el usuario y un token con la clave).
    - Ningún campo se autocompleta: `autocomplete="off"` en los de texto, `id` neutro (no
      `usuario` ni `telefono`) y las marcas que ignoran los gestores de contraseñas.
    - «Eliminar» (solo si hay un valor guardado en el panel): confirma con `molecules/confirm-button`
      y envía el formulario `DELETE` de esa clave, que vive FUERA del formulario de guardar
      (`_quitar.blade.php`, sin formularios anidados).
--}}
@php
    $clave = $fila['clave'];
    $idCampo = 'ag-cfg-'.substr(md5($clave), 0, 10);
    $etiqueta ??= $fila['descripcion'];
    $error = $errors->first('valores.'.$clave);
    $guardadaEnPanel = $fila['origen'] === 'panel';
@endphp

<div @class([
    'ag-configuracion__campo',
    'ag-form-section__field--full' => $fila['formato'] !== 'corto',
])>
    @if ($fila['enmascarada'])
        <x-atoms.input
            type="password"
            :name="'valores['.$clave.']'"
            :id="$idCampo"
            :label="$etiqueta"
            :value="$puedeEditar ? ($fila['valorVisible'] ?? '') : ''"
            :help="$ayuda ?? __('configuracion.ayuda_secreto')"
            :error="$error"
            :disabled="! $puedeEditar"
            autocomplete="new-password"
            data-1p-ignore
            data-lpignore="true"
            data-bwignore
            data-form-type="other"
        />
    @else
        <x-atoms.input
            type="text"
            :name="'valores['.$clave.']'"
            :id="$idCampo"
            :label="$etiqueta"
            :value="array_key_exists($clave, $antiguos) ? $antiguos[$clave] : $fila['valorVisible']"
            :help="$ayuda ?? __('configuracion.ayuda_texto')"
            :error="$error"
            :disabled="! $puedeEditar"
            autocomplete="off"
            data-1p-ignore
            data-lpignore="true"
            data-bwignore
            data-form-type="other"
        />
    @endif

    <div class="ag-configuracion__estado">
        @if ($fila['configurada'] && $guardadaEnPanel)
            <x-atoms.badge variant="success" icon="check_circle">
                {{ $fila['enmascarada'] ? __('configuracion.estado_configurada') : __('configuracion.estado_guardada_panel') }}
            </x-atoms.badge>

            @if ($fila['ultimos4'])
                <span class="ag-configuracion__ultimos4">
                    {{ __('configuracion.estado_termina_en', ['ultimos4' => $fila['ultimos4']]) }}
                </span>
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

        @if ($guardadaEnPanel && $puedeEditar)
            <x-molecules.confirm-button
                :form-id="'ag-cfg-quitar-'.substr(md5($clave), 0, 10)"
                :title="__('configuracion.quitar_titulo')"
                :message="__('configuracion.quitar_mensaje', ['campo' => $etiqueta])"
                :confirm-label="__('configuracion.quitar_confirmar')"
                variant="danger-outline"
                icon="delete"
                class="ag-configuracion__quitar"
                data-ag-config-quitar="{{ $clave }}"
            >
                {{ __('configuracion.accion_quitar') }}
            </x-molecules.confirm-button>
        @endif
    </div>
</div>
