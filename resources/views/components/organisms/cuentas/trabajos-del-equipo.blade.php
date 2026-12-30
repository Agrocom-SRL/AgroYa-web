{{-- Organism: los trabajos en que participó un operador o un dron, con el equipo de cada uno. --}}
@props(['trabajos', 'total', 'filtro', 'equipos', 'origen', 'mostrar' => 'dron', 'verSolicitud' => false, 'verPropiedad' => false])

<x-molecules.form-section accent="info" :title="__('solicitudes.relaciones.trabajos')" :count="(string) $total">
    <div class="ag-form-section__field--full ag-relaciones">
        @forelse ($trabajos as $trabajo)
            <x-molecules.tarjeta-relacion
                :tipo="__('solicitudes.relaciones.trabajo')"
                :nombre="'#'.$trabajo['id'].' · '.$trabajo['propiedad']"
                :detalle="implode(' · ', array_filter([number_format((float) $trabajo['hectareas'], 2, ',', '.').' ha', $mostrar === 'dron' ? ($equipos[$trabajo['equipo_id']]->dron ?? null) : null]))"
                :foto="$verPropiedad && $trabajo['foto_id'] !== null ? route('panel.cuentas.propiedades.foto', ['foto' => $trabajo['foto_id'], 'variante' => 'miniatura']) : null"
                icono="request_quote"
                :estado="__('solicitudes.estado.'.$trabajo['estado'])"
                :tono="$trabajo['tono']"
                :href="$verSolicitud ? route('panel.solicitudes.show', $trabajo['id']) : null"
                :origen="$origen"
            />
        @empty
            <p class="ag-detalle__campo-valor">{{ __('solicitudes.relaciones.trabajos_vacio') }}</p>
        @endforelse
        @if ($total > count($trabajos))
            <x-molecules.tarjeta-relacion
                :tipo="__('solicitudes.relaciones.listado')"
                :nombre="__('solicitudes.relaciones.ver_todas', ['total' => $total])"
                icono="list"
                :href="$verSolicitud ? route('panel.solicitudes.index', $filtro) : null"
                :origen="$origen"
            />
        @endif
    </div>
</x-molecules.form-section>
