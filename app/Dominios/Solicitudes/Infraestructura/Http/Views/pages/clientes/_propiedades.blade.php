{{-- Propiedades del cliente como tarjetas de relación. --}}
<x-molecules.form-section accent="success" :title="__('solicitudes.relaciones.propiedades')" :count="(string) $totalTerrenos">
    <div class="ag-form-section__field--full ag-relaciones">
        @forelse ($terrenos as $terreno)
            @php $foto = $puedeVerPropiedades ? $terreno->fotos->first() : null; @endphp
            <x-molecules.tarjeta-relacion
                :tipo="__('solicitudes.relaciones.propiedad')"
                :nombre="$terreno->nombre"
                :detalle="implode(' · ', array_filter([$terreno->hectareas !== null ? number_format((float) $terreno->hectareas, 2, ',', '.').' ha' : null, $terreno->cultivo]))"
                :foto="$foto ? route('panel.cuentas.propiedades.foto', ['foto' => $foto->id, 'variante' => 'miniatura']) : null"
                icono="landscape"
                :href="$puedeVerPropiedades ? route('panel.cuentas.propiedades.show', $terreno) : null"
                :origen="$titulo"
            />
        @empty
            <p class="ag-detalle__campo-valor">{{ __('solicitudes.relaciones.propiedades_vacio') }}</p>
        @endforelse
        @if ($totalTerrenos > $terrenos->count())
            <x-molecules.tarjeta-relacion
                :tipo="__('solicitudes.relaciones.listado')"
                :nombre="__('solicitudes.relaciones.ver_todas', ['total' => $totalTerrenos])"
                icono="list"
                :href="$puedeVerPropiedades ? route('panel.cuentas.propiedades.index', ['cliente' => $cliente->id]) : null"
                :origen="$titulo"
            />
        @endif
    </div>
</x-molecules.form-section>
