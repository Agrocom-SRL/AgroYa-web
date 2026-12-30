{{-- Avisos, confirmaciones e historial de las decisiones manuales (ADR 0116). Los botones están en `_botones`. --}}
@if ($veto !== null)
    <x-molecules.alert-strip variant="warning" icon="gavel">{{ __('indicadores.veto_vigente', ['desde' => $veto['vetada_en']->format('d/m/Y'), 'hasta' => $veto['vence_en']->format('d/m/Y'), 'motivo' => $veto['motivo']]) }}</x-molecules.alert-strip>
@endif

    @if ($puedeSuspender && $veto === null)
        <form id="cuenta-suspender-form" method="POST" action="{{ route('panel.calificaciones.usuarios.suspender', $sujeto->usuarioId) }}" hidden>
            @csrf
        </form>
        <x-molecules.confirm-modal id="cuenta-suspender-modal" form-id="cuenta-suspender-form" modal-icon="block" confirm-variant="neutral" :title="__('indicadores.suspender_titulo', ['nombre' => $ficha['nombre']])" :message="__('indicadores.suspender_titulo_detalle')" :confirm-label="__('indicadores.suspender')" tone="neutral">
            <x-atoms.textarea name="motivo" id="cuenta-suspender-motivo" form="cuenta-suspender-form" :label="__('indicadores.motivo')" :rows="3" required />
            <x-atoms.date name="hasta" id="cuenta-suspender-hasta" form="cuenta-suspender-form" :label="__('indicadores.hasta')" />
        </x-molecules.confirm-modal>
    @endif

    @if (! $ficha['suspendible'] && ! $indicador['suspendida'] && $indicador['nivel'] !== 'vetado')
        <x-molecules.alert-strip variant="info" icon="info">{{ __('indicadores.no_suspendible') }}</x-molecules.alert-strip>
    @endif

    @if ($puedeVetar && $veto === null)
        @if ($trabajoEnMarcha)
            <x-molecules.alert-strip variant="info" icon="info">{{ __('indicadores.rechazo.trabajo_en_marcha') }}</x-molecules.alert-strip>
        @else
        <form id="cuenta-vetar-form" method="POST" action="{{ route('panel.calificaciones.usuarios.vetar', $sujeto->usuarioId) }}" hidden>
            @csrf
        </form>
        <x-molecules.confirm-modal id="cuenta-vetar-modal" form-id="cuenta-vetar-form" modal-icon="gavel" confirm-variant="alert" :title="__('indicadores.vetar_titulo', ['nombre' => $ficha['nombre']])" :message="__('indicadores.vetar_titulo_detalle')" :confirm-label="__('indicadores.vetar')" tone="danger">
            <x-atoms.textarea name="motivo" id="cuenta-vetar-motivo" form="cuenta-vetar-form" :label="__('indicadores.motivo')" :rows="3" required />
            @if ($otraCuenta !== null)
                <p>{{ __('indicadores.otra_cuenta.'.$otraCuenta['tipo']) }} <a class="ag-conducta__enlace" href="{{ $otraCuenta['url'] }}">{{ __('indicadores.otra_cuenta_ver') }}</a></p>
                <x-atoms.checkbox name="tambien_otra" id="cuenta-vetar-otra" form="cuenta-vetar-form" :label="__('indicadores.otra_cuenta_vetar')" />
            @endif
        </x-molecules.confirm-modal>
        @endif
    @elseif ($puedeVetar)
        <form id="cuenta-quitar-veto-form" method="POST" action="{{ route('panel.calificaciones.usuarios.quitar-veto', $sujeto->usuarioId) }}" hidden>
            @csrf
        </form>
        <x-molecules.confirm-modal id="cuenta-quitar-veto-modal" form-id="cuenta-quitar-veto-form" modal-icon="lock_open" confirm-variant="success" :title="__('indicadores.quitar_veto_titulo', ['nombre' => $ficha['nombre']])" :message="__('indicadores.quitar_veto_titulo_detalle')" :confirm-label="__('indicadores.quitar_veto')" tone="neutral">
            <x-atoms.textarea name="motivo" id="cuenta-quitar-veto-motivo" form="cuenta-quitar-veto-form" :label="__('indicadores.motivo')" :rows="3" required />
        </x-molecules.confirm-modal>
        <form id="cuenta-renovar-veto-form" method="POST" action="{{ route('panel.calificaciones.usuarios.renovar-veto', $sujeto->usuarioId) }}" hidden>
            @csrf
        </form>
        <x-molecules.confirm-modal id="cuenta-renovar-veto-modal" form-id="cuenta-renovar-veto-form" modal-icon="history" confirm-variant="neutral" :title="__('indicadores.renovar_veto_titulo', ['nombre' => $ficha['nombre']])" :message="__('indicadores.renovar_veto_titulo_detalle')" :confirm-label="__('indicadores.renovar_veto')" tone="neutral">
            <x-atoms.textarea name="motivo" id="cuenta-renovar-veto-motivo" form="cuenta-renovar-veto-form" :label="__('indicadores.motivo')" :rows="3" required />
        </x-molecules.confirm-modal>
    @endif

    @if ($puedeEscribir)
        <form id="cuenta-escribir-form" method="POST" action="{{ route('panel.calificaciones.usuarios.escribir', $sujeto->usuarioId) }}" hidden>
            @csrf
        </form>
        <x-molecules.confirm-modal id="cuenta-escribir-modal" form-id="cuenta-escribir-form" modal-icon="mail" confirm-variant="neutral" :title="__('indicadores.escribir_titulo', ['nombre' => $ficha['nombre']])" :message="__('indicadores.escribir_titulo_detalle')" :confirm-label="__('indicadores.escribir')" tone="neutral">
            <input type="hidden" name="clave" value="{{ (string) \Illuminate\Support\Str::uuid() }}" form="cuenta-escribir-form">
            <x-atoms.textarea name="texto" id="cuenta-escribir-texto" form="cuenta-escribir-form" :label="__('indicadores.mensaje')" :rows="4" maxlength="500" required />
        </x-molecules.confirm-modal>
    @endif

    @if ($puedeEliminar)
        @if ($impedimentos !== [] && collect($impedimentos)->doesntContain(fn (string $m): bool => str_starts_with($m, \App\Dominios\Indicadores\Aplicacion\AccionesSobreCuenta::FALTA_PLAZO)))
            <x-molecules.alert-strip variant="info" icon="info">{{ __('indicadores.no_eliminable') }} {{ collect($impedimentos)->map(\App\Dominios\Indicadores\Aplicacion\AccionesSobreCuenta::explicar(...))->implode(' ') }}</x-molecules.alert-strip>
        @endif
        @if ($impedimentos === [])
        <form id="cuenta-eliminar-form" method="POST" action="{{ route('panel.calificaciones.usuarios.eliminar', $sujeto->usuarioId) }}" hidden>
            @csrf
        </form>
        <x-molecules.confirm-modal id="cuenta-eliminar-modal" form-id="cuenta-eliminar-form" modal-icon="delete" confirm-variant="danger" :title="__('indicadores.eliminar_titulo', ['nombre' => $ficha['nombre']])" :message="__('indicadores.eliminar_titulo_detalle')" :confirm-label="__('indicadores.eliminar')" tone="danger">
            <x-atoms.textarea name="motivo" id="cuenta-eliminar-motivo" form="cuenta-eliminar-form" :label="__('indicadores.motivo')" :rows="3" required />
            <x-atoms.input name="nombre" id="cuenta-eliminar-nombre" form="cuenta-eliminar-form" :label="__('indicadores.escribe_nombre', ['nombre' => $ficha['nombre']])" required />
        </x-molecules.confirm-modal>
        @endif
    @endif

@if ($historialDeAcciones !== [])
    <section class="ag-card ag-card--padded">
        <header class="ag-card__head"><h2 class="ag-card__title">{{ __('indicadores.hecho_por_administradores') }}</h2></header>
        <x-molecules.timeline :items="array_map(fn (array $a): array => [
            'title' => __('indicadores.accion.'.$a['accion']),
            'meta' => collect([$a['fecha']->format('d/m/Y H:i'), $a['actor'], $a['detalle']])->filter()->implode(' · '),
        ], $historialDeAcciones)" />
    </section>
@endif
