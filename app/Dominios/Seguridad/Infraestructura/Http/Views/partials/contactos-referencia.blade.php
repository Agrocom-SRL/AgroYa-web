{{-- Contactos de referencia de una cuenta (ADR 0109), para las fichas del panel. Recibe $usuarioId. --}}
@inject('lecturaContactos', \App\Dominios\Seguridad\Contratos\LecturaContactosDeReferencia::class)
@php($contactos = $lecturaContactos->deCuentas([$usuarioId])[$usuarioId] ?? [])

<x-molecules.form-section accent="distintivo-1" :title="__('seguridad.contactos_referencia.titulo')" :count="(string) count($contactos)">
    <div class="ag-form-section__field--full">
        @if ($contactos === [])
            <x-molecules.empty-state icon="contacts" :title="__('seguridad.contactos_referencia.vacio_titulo')" :detail="__('seguridad.contactos_referencia.vacio_detalle')" />
        @else
            <div class="ag-tablero__scroll">
                <table class="ag-tablero__tabla">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('seguridad.contactos_referencia.columna_nombre') }}</th>
                            <th scope="col">{{ __('seguridad.contactos_referencia.columna_telefono') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($contactos as $contacto)
                            <tr>
                                <th scope="row">{{ $contacto['nombre'] }}</th>
                                <td>{{ $contacto['telefono'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-molecules.form-section>
