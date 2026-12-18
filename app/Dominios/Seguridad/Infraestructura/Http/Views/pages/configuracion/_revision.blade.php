{{--
    Pestaña «Cuentas de revisión» (ADR 0097): correos de App Store y Google Play que entran con un código fijo.
    El código se muestra para copiarlo a App Store Connect o a Play Console.
--}}
<x-molecules.form-section :title="__('configuracion.revision.titulo')">
    <p>{{ __('configuracion.revision.ayuda') }}</p>

    <form method="POST" action="{{ route('panel.configuracion.revision.interruptor') }}">
        @csrf
        <input type="hidden" name="activas" value="0">
        <label class="form-check form-switch">
            <input class="form-check-input" type="checkbox" name="activas" value="1" @checked($revisionActivas) onchange="this.form.submit()">
            <span class="form-check-label">{{ __('configuracion.revision.activas') }}</span>
        </label>
    </form>

    @if ($cuentasDeRevision->isEmpty())
        <p>{{ __('configuracion.revision.vacio') }}</p>
    @else
        <table class="table">
            <thead>
                <tr>
                    <th>{{ __('configuracion.revision.correo') }}</th>
                    <th>{{ __('configuracion.revision.app') }}</th>
                    <th>{{ __('configuracion.revision.codigo') }}</th>
                    <th>{{ __('configuracion.revision.ingresos') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($cuentasDeRevision as $cuenta)
                    <tr>
                        <td>
                            {{ $cuenta->correo }}
                            <span class="badge">{{ __('configuracion.revision.insignia') }}</span>
                            @if ($cuenta->nota)
                                <div>{{ $cuenta->nota }}</div>
                            @endif
                        </td>
                        <td>{{ __('configuracion.revision.app_'.$cuenta->app) }}</td>
                        <td><code>{{ $cuenta->codigo }}</code></td>
                        <td>{{ $cuenta->ingresos }}</td>
                        <td>
                            <form method="POST" action="{{ route('panel.configuracion.revision.regenerar', $cuenta->id) }}">
                                @csrf
                                <x-atoms.button type="submit" variant="secondary">{{ __('configuracion.revision.regenerar') }}</x-atoms.button>
                            </form>
                            <form method="POST" action="{{ route('panel.configuracion.revision.quitar', $cuenta->id) }}">
                                @csrf
                                @method('DELETE')
                                <x-atoms.button type="submit" variant="danger">{{ __('configuracion.revision.quitar') }}</x-atoms.button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <form method="POST" action="{{ route('panel.configuracion.revision.agregar') }}" autocomplete="off">
        @csrf
        <label>{{ __('configuracion.revision.correo') }} <input class="form-control" type="email" name="correo" required maxlength="190"></label>
        <label>{{ __('configuracion.revision.app') }}
            <select class="form-select" name="app">
                <option value="cliente">{{ __('configuracion.revision.app_cliente') }}</option>
                <option value="proveedor">{{ __('configuracion.revision.app_proveedor') }}</option>
            </select>
        </label>
        <label>{{ __('configuracion.revision.nota') }} <input class="form-control" type="text" name="nota" maxlength="200"></label>
        <x-atoms.button type="submit" variant="primary">{{ __('configuracion.revision.agregar') }}</x-atoms.button>
    </form>
</x-molecules.form-section>
