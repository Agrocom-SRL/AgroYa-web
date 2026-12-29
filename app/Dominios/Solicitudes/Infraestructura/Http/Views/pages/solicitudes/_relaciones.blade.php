{{-- «Quiénes y qué» de la solicitud: cliente, operador, propiedad y dron, con las fotos de la propiedad y del dron. --}}
@php
    ['operador' => $operador, 'equipo' => $equipo] = $relaciones;
    $terreno = $solicitud->terreno;
    $origen = __('solicitudes.panel.detalle_titulo', ['id' => $solicitud->id]);
    $fotoTerreno = $relaciones['verPropiedad'] ? $terreno->fotos->first() : null;
    $fotoDron = $equipo !== null && $relaciones['verDron'] ? ($equipo->fotos[0] ?? null) : null;
@endphp

<x-molecules.form-section id="relaciones" accent="primary-2" :title="__('solicitudes.relaciones.titulo')">
    <div class="ag-form-section__field--full ag-relaciones-marco">
        <div class="ag-relaciones">
        <x-molecules.tarjeta-relacion
            :tipo="__('solicitudes.relaciones.cliente')"
            :nombre="$solicitud->cliente->razon_social"
            :detalle="$solicitud->cliente->telefono"
            :foto="$relaciones['fotoCliente'] ? url($relaciones['fotoCliente']) : null"
            icono="person"
            :estado="__('solicitudes.clientes.estado.'.$solicitud->cliente->estado->value)"
            :tono="$solicitud->cliente->estado->tono()"
            :href="$relaciones['verCliente'] ? route('panel.cuentas.clientes.show', $solicitud->cliente) : null"
            :origen="$origen"
        />

        @if ($operador !== null)
            <x-molecules.tarjeta-relacion
                :tipo="__('solicitudes.relaciones.operador')"
                :nombre="$operador->nombre"
                :detalle="$nombreProveedor !== $operador->nombre ? $nombreProveedor : null"
                :foto="$relaciones['fotoOperador'] ? url($relaciones['fotoOperador']) : null"
                icono="engineering"
                :estado="__('aprobacion.estado.'.$operador->estado)"
                :tono="\App\Dominios\Compartido\Dominio\EstadoAprobacion::from($operador->estado)->tono()"
                :href="$relaciones['verOperador'] ? route('panel.cuentas.operadores.show', $operador->id) : null"
                :origen="$origen"
            />
        @else
            <x-molecules.tarjeta-relacion
                :tipo="__('solicitudes.relaciones.operador')"
                :nombre="$solicitud->proveedor_id !== null ? $nombreProveedor : __('solicitudes.relaciones.sin_operador')"
                icono="engineering"
                :href="$solicitud->proveedor_id !== null && $relaciones['verProveedor'] ? route('panel.cuentas.proveedores.show', $solicitud->proveedor_id) : null"
                :origen="$origen"
            />
        @endif

        <x-molecules.tarjeta-relacion
            :tipo="__('solicitudes.relaciones.propiedad')"
            :nombre="$terreno->nombre"
            :detalle="implode(' · ', array_filter([number_format((float) $terreno->hectareas, 2, ',', '.').' ha', $ubicacion['municipio'], $ubicacion['departamento']]))"
            :foto="$fotoTerreno ? route('panel.cuentas.propiedades.foto', ['foto' => $fotoTerreno->id, 'variante' => 'miniatura']) : null"
            icono="landscape"
            :href="$relaciones['verPropiedad'] ? route('panel.cuentas.propiedades.show', $terreno) : null"
            :origen="$origen"
        />

        @if ($equipo !== null)
            <x-molecules.tarjeta-relacion
                :tipo="__('solicitudes.relaciones.dron')"
                :nombre="$equipo->dron"
                :detalle="__('solicitudes.relaciones.tanque', ['litros' => $equipo->capacidadTanqueL])"
                :foto="$fotoDron ? route('panel.cuentas.drones.foto', ['foto' => $fotoDron, 'variante' => 'miniatura']) : null"
                icono="flight"
                :estado="__('aprobacion.estado.'.$equipo->dronEstado)"
                :tono="\App\Dominios\Compartido\Dominio\EstadoAprobacion::from($equipo->dronEstado)->tono()"
                :href="$relaciones['verDron'] ? route('panel.cuentas.drones.show', $equipo->dronId) : null"
                :origen="$origen"
            />
        @else
            <x-molecules.tarjeta-relacion :tipo="__('solicitudes.relaciones.dron')" :nombre="__('solicitudes.relaciones.sin_dron')" icono="flight" :origen="$origen" />
        @endif
        </div>
    </div>

    @if ($relaciones['verPropiedad'] && $terreno->fotos->isNotEmpty())
        <div class="ag-form-section__field--full">
            <p class="ag-detalle__campo-label">{{ __('solicitudes.relaciones.fotos_propiedad') }}</p>
            <div class="ag-galeria">
                @foreach ($terreno->fotos as $foto)
                    <a href="{{ route('panel.cuentas.propiedades.foto', $foto) }}" target="_blank" rel="noopener">
                        <img src="{{ route('panel.cuentas.propiedades.foto', ['foto' => $foto->id, 'variante' => 'miniatura']) }}" width="96" height="96" loading="lazy" decoding="async" alt="{{ $foto->descripcion ?? __('solicitudes.relaciones.fotos_propiedad') }}">
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    @if ($equipo !== null && $relaciones['verDron'] && $equipo->fotos !== [])
        <div class="ag-form-section__field--full">
            <p class="ag-detalle__campo-label">{{ __('solicitudes.relaciones.fotos_dron') }}</p>
            <div class="ag-galeria">
                @foreach ($equipo->fotos as $foto)
                    <a href="{{ route('panel.cuentas.drones.foto', $foto) }}" target="_blank" rel="noopener">
                        <img src="{{ route('panel.cuentas.drones.foto', ['foto' => $foto, 'variante' => 'miniatura']) }}" width="96" height="96" loading="lazy" decoding="async" alt="{{ __('solicitudes.relaciones.fotos_dron') }}">
                    </a>
                @endforeach
            </div>
        </div>
    @endif
</x-molecules.form-section>
