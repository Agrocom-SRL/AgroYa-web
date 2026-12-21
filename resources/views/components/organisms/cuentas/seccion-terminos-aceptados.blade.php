{{--
    Sección: Términos aceptados (ADR 0096 F6)

    Lista los términos y políticas aceptados por el usuario. Compartida por las fichas de Clientes y
    Operadores (ver nota de resources/views/components/organisms/cuentas/seccion-dispositivos-y-sesiones.blade.php).

    Props:
    - $aceptaciones: list<array> documentos aceptados
--}}
@props(['aceptaciones'])
@if ($aceptaciones->isNotEmpty())
    <x-molecules.form-section accent="info" :title="__('solicitudes.cuentas.seccion_terminos')" :count="(string) $aceptaciones->count()">
        <div class="ag-form-section__field--full">
            <div class="ag-tablero__scroll">
                <table class="ag-tablero__tabla">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('solicitudes.cuentas.termino_documento') }}</th>
                            <th scope="col">{{ __('solicitudes.cuentas.termino_version') }}</th>
                            <th scope="col">{{ __('solicitudes.cuentas.termino_aceptado') }}</th>
                            <th scope="col">{{ __('solicitudes.cuentas.termino_app') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($aceptaciones as $aceptacion)
                            <tr>
                                <th scope="row">{{ __("solicitudes.cuentas.documento_{$aceptacion['documento']}") }}</th>
                                <td>v{{ $aceptacion['version'] }}</td>
                                <td>{{ $aceptacion['aceptado_en']->format('d/m/Y H:i') }}</td>
                                <td>{{ ucfirst($aceptacion['app']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </x-molecules.form-section>
@endif
