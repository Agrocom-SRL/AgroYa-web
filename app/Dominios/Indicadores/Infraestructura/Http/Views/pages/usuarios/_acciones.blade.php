{{--
    Las decisiones manuales sobre la cuenta (ADR 0116). Cada botón abre su confirmación y pide lo que necesita;
    el servidor vuelve a comprobar permiso y condiciones.
--}}
<section class="ag-card ag-card--padded">
    <header class="ag-card__head"><h2 class="ag-card__title">{{ __('indicadores.acciones') }}</h2></header>

    @if ($veto !== null)
        <p>{{ __('indicadores.veto_vigente', ['desde' => $veto['vetada_en']->format('d/m/Y'), 'hasta' => $veto['vence_en']->format('d/m/Y'), 'motivo' => $veto['motivo']]) }}</p>
    @endif

    @if ($puedeSuspender && $veto === null)
        <div>
            <x-atoms.button type="button" data-bs-toggle="modal" data-bs-target="#cuenta-suspender-modal" variant="neutral-outline" icon="block">{{ __('indicadores.suspender') }}</x-atoms.button>
        </div>
        <form id="cuenta-suspender-form" method="POST" action="{{ route('panel.calificaciones.usuarios.suspender', $sujeto->usuarioId) }}" hidden>
            @csrf
        </form>
        <x-molecules.confirm-modal id="cuenta-suspender-modal" form-id="cuenta-suspender-form" :title="__('indicadores.suspender_titulo', ['nombre' => $ficha['nombre']])" :message="__('indicadores.suspender_titulo_detalle')" :confirm-label="__('indicadores.suspender')" tone="neutral">
            <x-atoms.textarea name="motivo" id="cuenta-suspender-motivo" form="cuenta-suspender-form" :label="__('indicadores.motivo')" :rows="3" required />
            <x-atoms.date name="hasta" id="cuenta-suspender-hasta" form="cuenta-suspender-form" :label="__('indicadores.hasta')" />
        </x-molecules.confirm-modal>
    @endif

    @if (! $ficha['suspendible'] || $indicador['nivel'] === 'vetado')
        <p>{{ __('indicadores.no_suspendible') }}</p>
    @endif

    @if ($puedeVetar && $veto === null)
        @if ($trabajoEnMarcha)
            <p>{{ __('indicadores.rechazo.trabajo_en_marcha') }}</p>
        @else
        <div>
            <x-atoms.button type="button" data-bs-toggle="modal" data-bs-target="#cuenta-vetar-modal" variant="neutral-outline" icon="block">{{ __('indicadores.vetar') }}</x-atoms.button>
        </div>
        <form id="cuenta-vetar-form" method="POST" action="{{ route('panel.calificaciones.usuarios.vetar', $sujeto->usuarioId) }}" hidden>
            @csrf
        </form>
        <x-molecules.confirm-modal id="cuenta-vetar-modal" form-id="cuenta-vetar-form" :title="__('indicadores.vetar_titulo', ['nombre' => $ficha['nombre']])" :message="__('indicadores.vetar_titulo_detalle')" :confirm-label="__('indicadores.vetar')" tone="danger">
            <x-atoms.textarea name="motivo" id="cuenta-vetar-motivo" form="cuenta-vetar-form" :label="__('indicadores.motivo')" :rows="3" required />
            @if ($otraCuenta !== null)
                <p>{{ __('indicadores.otra_cuenta.'.$otraCuenta['tipo']) }} <a class="ag-conducta__enlace" href="{{ $otraCuenta['url'] }}">{{ __('indicadores.otra_cuenta_ver') }}</a></p>
                <x-atoms.checkbox name="tambien_otra" id="cuenta-vetar-otra" form="cuenta-vetar-form" :label="__('indicadores.otra_cuenta_vetar')" />
            @endif
        </x-molecules.confirm-modal>
        @endif
    @elseif ($puedeVetar)
        <div>
            <x-atoms.button type="button" data-bs-toggle="modal" data-bs-target="#cuenta-quitar-veto-modal" variant="neutral-outline" icon="lock_open">{{ __('indicadores.quitar_veto') }}</x-atoms.button>
        </div>
        <form id="cuenta-quitar-veto-form" method="POST" action="{{ route('panel.calificaciones.usuarios.quitar-veto', $sujeto->usuarioId) }}" hidden>
            @csrf
        </form>
        <x-molecules.confirm-modal id="cuenta-quitar-veto-modal" form-id="cuenta-quitar-veto-form" :title="__('indicadores.quitar_veto_titulo', ['nombre' => $ficha['nombre']])" :message="__('indicadores.quitar_veto_titulo_detalle')" :confirm-label="__('indicadores.quitar_veto')" tone="neutral">
            <x-atoms.textarea name="motivo" id="cuenta-quitar-veto-motivo" form="cuenta-quitar-veto-form" :label="__('indicadores.motivo')" :rows="3" required />
        </x-molecules.confirm-modal>
        <div>
            <x-atoms.button type="button" data-bs-toggle="modal" data-bs-target="#cuenta-renovar-veto-modal" variant="neutral-outline" icon="history">{{ __('indicadores.renovar_veto') }}</x-atoms.button>
        </div>
        <form id="cuenta-renovar-veto-form" method="POST" action="{{ route('panel.calificaciones.usuarios.renovar-veto', $sujeto->usuarioId) }}" hidden>
            @csrf
        </form>
        <x-molecules.confirm-modal id="cuenta-renovar-veto-modal" form-id="cuenta-renovar-veto-form" :title="__('indicadores.renovar_veto_titulo', ['nombre' => $ficha['nombre']])" :message="__('indicadores.renovar_veto_titulo_detalle')" :confirm-label="__('indicadores.renovar_veto')" tone="neutral">
            <x-atoms.textarea name="motivo" id="cuenta-renovar-veto-motivo" form="cuenta-renovar-veto-form" :label="__('indicadores.motivo')" :rows="3" required />
        </x-molecules.confirm-modal>
    @endif

    @if ($puedeEscribir)
        <div>
            <x-atoms.button type="button" data-bs-toggle="modal" data-bs-target="#cuenta-escribir-modal" variant="neutral-outline" icon="mail">{{ __('indicadores.escribir') }}</x-atoms.button>
        </div>
        <form id="cuenta-escribir-form" method="POST" action="{{ route('panel.calificaciones.usuarios.escribir', $sujeto->usuarioId) }}" hidden>
            @csrf
        </form>
        <x-molecules.confirm-modal id="cuenta-escribir-modal" form-id="cuenta-escribir-form" :title="__('indicadores.escribir_titulo', ['nombre' => $ficha['nombre']])" :message="__('indicadores.escribir_titulo_detalle')" :confirm-label="__('indicadores.escribir')" tone="neutral">
            <input type="hidden" name="clave" value="{{ (string) \Illuminate\Support\Str::uuid() }}" form="cuenta-escribir-form">
            <x-atoms.textarea name="texto" id="cuenta-escribir-texto" form="cuenta-escribir-form" :label="__('indicadores.mensaje')" :rows="4" maxlength="500" required />
        </x-molecules.confirm-modal>
    @endif

    @if ($puedeEliminar)
        @if ($impedimentos !== [])
            <p>{{ __('indicadores.no_eliminable') }} {{ collect($impedimentos)->map(fn (string $m): string => __('indicadores.rechazo.'.$m))->implode(' ') }}</p>
        @else
        <div>
            <x-atoms.button type="button" data-bs-toggle="modal" data-bs-target="#cuenta-eliminar-modal" variant="neutral-outline" icon="delete">{{ __('indicadores.eliminar') }}</x-atoms.button>
        </div>
        <form id="cuenta-eliminar-form" method="POST" action="{{ route('panel.calificaciones.usuarios.eliminar', $sujeto->usuarioId) }}" hidden>
            @csrf
        </form>
        <x-molecules.confirm-modal id="cuenta-eliminar-modal" form-id="cuenta-eliminar-form" :title="__('indicadores.eliminar_titulo', ['nombre' => $ficha['nombre']])" :message="__('indicadores.eliminar_titulo_detalle')" :confirm-label="__('indicadores.eliminar')" tone="danger">
            <x-atoms.textarea name="motivo" id="cuenta-eliminar-motivo" form="cuenta-eliminar-form" :label="__('indicadores.motivo')" :rows="3" required />
            <x-atoms.input name="nombre" id="cuenta-eliminar-nombre" form="cuenta-eliminar-form" :label="__('indicadores.escribe_nombre', ['nombre' => $ficha['nombre']])" required />
        </x-molecules.confirm-modal>
        @endif
    @endif

    @if (! $puedeSuspender && ! $puedeVetar && ! $puedeEscribir && ! $puedeEliminar)
        <p>{{ __('indicadores.sin_acciones') }}</p>
    @endif

    @if ($historialDeAcciones !== [])
        <h3 class="ag-semaforo__subtitulo">{{ __('indicadores.hecho_por_administradores') }}</h3>
        <ul>
            @foreach ($historialDeAcciones as $a)
                <li>{{ $a['fecha']->format('d/m/Y H:i') }} · {{ __('indicadores.accion.'.$a['accion']) }} · {{ $a['actor'] }}@if ($a['detalle'] !== '') · {{ $a['detalle'] }}@endif</li>
            @endforeach
        </ul>
    @endif
</section>
