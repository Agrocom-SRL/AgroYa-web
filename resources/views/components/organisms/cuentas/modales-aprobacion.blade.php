{{--
    Componente: formularios y modales de confirmación de las acciones de aprobación
    de una ficha (ADR 0032). Cada acción tiene su `<form>` oculto y su
    `confirm-modal` con la ficha «estado actual → estado destino»; rechazar,
    suspender y dar de baja piden el motivo, que viaja con el form por el
    atributo `form` (los controles viven en el modal, el form fuera).

    Espera:
    - $acciones (list<AccionAprobacion>), $estado (EstadoAprobacion), $nombre (string).
    - $urlResolver (string): a dónde se envía la decisión (POST).
    - $modalBase (string): prefijo del id de los modales (el mismo de `organisms/cuentas/maquina-estado-aprobacion`).
    - $aprobarPorOficina (bool|null): el operador tiene documentos faltantes; el modal de «aprobar» lo dice y ofrece
      escribir un motivo (`motivo_oficina`, opcional), y el servidor aprueba marcándolo «verificado por la oficina» (ADR 0062).
    - $aprobarSinFotos (bool): el dron no tiene ninguna foto aprobada; el modal de «aprobar» lo dice y ofrece
      escribir un motivo (`motivo_sin_fotos`, opcional) (ADR 0103).
    - $desde (string|null): `listado` cuando las acciones salen de una fila del listado; el servidor
      vuelve entonces al listado y no a la ficha.
--}}
@props(['acciones', 'estado', 'nombre', 'urlResolver', 'modalBase', 'aprobarPorOficina' => false, 'aprobarSinFotos' => false, 'desde' => null])
@php
    $tonoPorAccion = [
        'aprobar' => 'success',
        'rehabilitar' => 'success',
        'rechazar' => 'alert',
        'suspender' => 'neutral',
        'dar_de_baja' => 'danger',
    ];
@endphp
@foreach ($acciones as $accion)
    @php
        $formId = "{$modalBase}-{$accion->value}-form";
        $destino = $accion->estadoDestino();
        $porOficina = $aprobarPorOficina && $accion === \App\Dominios\Compartido\Dominio\AccionAprobacion::Aprobar;
        $sinFotos = $aprobarSinFotos && $accion === \App\Dominios\Compartido\Dominio\AccionAprobacion::Aprobar;
    @endphp
    <form id="{{ $formId }}" method="POST" action="{{ $urlResolver }}" hidden>
        @csrf
        <input type="hidden" name="accion" value="{{ $accion->value }}">
        @if ($desde !== null)
            <input type="hidden" name="desde" value="{{ $desde }}">
        @endif
    </form>

    <x-molecules.confirm-modal
        :id="$modalBase.'-'.$accion->value.'-modal'"
        :form-id="$formId"
        :title="$porOficina ? __('proveedores.aprobacion.oficina.titulo', ['nombre' => $nombre]) : __('proveedores.aprobacion.modal.'.$accion->value.'.titulo', ['nombre' => $nombre])"
        :message="$porOficina ? __('proveedores.aprobacion.oficina.mensaje') : ($sinFotos ? __('flota.fotos.aprobar_sin_fotos.mensaje') : __('proveedores.aprobacion.modal.'.$accion->value.'.mensaje'))"
        :confirm-label="__('aprobacion.accion.'.$accion->value)"
        :tone="$tonoPorAccion[$accion->value] ?? 'danger'"
    >
        <x-molecules.state-transition
            :from-label="__('aprobacion.estado.'.$estado->value)"
            :to-label="__('aprobacion.estado.'.$destino->value)"
            :from-tone="$estado->tono()"
            :to-tone="$destino->tono()"
            :label="__('proveedores.aprobacion.cambio_aria', ['de' => __('aprobacion.estado.'.$estado->value), 'a' => __('aprobacion.estado.'.$destino->value)])"
        />
        @if ($accion->requiereMotivo())
            <x-atoms.textarea
                name="motivo"
                :id="$modalBase.'-'.$accion->value.'-motivo'"
                :form="$formId"
                :label="__('proveedores.aprobacion.motivo_etiqueta')"
                :help="__('proveedores.aprobacion.motivo_ayuda')"
                :rows="3"
                required
            />
        @endif
        @if ($porOficina)
            <x-atoms.textarea
                name="motivo_oficina"
                :id="$modalBase.'-'.$accion->value.'-motivo-oficina'"
                :form="$formId"
                :label="__('proveedores.aprobacion.oficina.motivo_etiqueta')"
                :help="__('proveedores.aprobacion.oficina.motivo_ayuda')"
                :rows="3"
                maxlength="255"
            />
        @endif
        @if ($sinFotos)
            <x-atoms.textarea
                name="motivo_sin_fotos"
                :id="$modalBase.'-'.$accion->value.'-motivo-sin-fotos'"
                :form="$formId"
                :label="__('aprobacion.total.motivo_etiqueta')"
                :help="__('flota.fotos.aprobar_sin_fotos.motivo_ayuda')"
                :rows="3"
                maxlength="255"
            />
        @endif
    </x-molecules.confirm-modal>
@endforeach
