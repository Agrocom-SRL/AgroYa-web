{{--
    Los vetos vigentes (ADR 0116), también de cuentas ya eliminadas: sin datos de la persona, solo número de cuenta, fechas,
    motivo y quién, para renovarlos o quitarlos.
--}}
@if ($errors->any())
    <x-molecules.alert-strip variant="danger" icon="error">{{ $errors->first() }}</x-molecules.alert-strip>
@endif
@if (session('estado'))
    <x-molecules.alert-strip variant="success" icon="check_circle">{{ session('estado') }}</x-molecules.alert-strip>
@endif

@if ($vetos->isEmpty())
    <x-molecules.empty-state icon="task_alt" :title="__('indicadores.vetos_vacio')" :detail="__('indicadores.vetos_vacio_detalle')" />
@else
    <x-molecules.index-table columns="3rem minmax(0, 1.4fr) minmax(0, 1.1fr) minmax(0, 1.4fr) minmax(0, 0.9fr) var(--ag-row-actions-width)">
        <x-slot:head>
            <span role="columnheader" class="ag-index-table__indice">{{ __('ui.tabla.col_indice') }}</span>
            <span role="columnheader">{{ __('indicadores.col_cuenta') }}</span>
            <span role="columnheader">{{ __('indicadores.col_vigencia') }}</span>
            <span role="columnheader">{{ __('indicadores.motivo') }}</span>
            <span role="columnheader">{{ __('indicadores.col_quien') }}</span>
            <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
        </x-slot:head>

        @foreach ($vetos as $veto)
            <div class="ag-index-table__row" role="row">
                <span role="cell" class="ag-index-table__indice">{{ ($vetos->currentPage() - 1) * $vetos->perPage() + $loop->iteration }}</span>
                <span role="cell">
                    <span class="ag-solicitudes__nombre">{{ $cuentasVetadas[$veto->usuario_id]['nombre'] }}</span>
                    <span class="ag-solicitudes__sub">{{ $cuentasVetadas[$veto->usuario_id]['tipo'] === null ? '' : __('indicadores.tipo.'.$cuentasVetadas[$veto->usuario_id]['tipo']) }}</span>
                </span>
                <span role="cell">{{ \Illuminate\Support\Carbon::parse($veto->vetada_en)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($veto->vence_en)->format('d/m/Y') }}</span>
                <span role="cell">{{ $veto->motivo }}</span>
                <span role="cell">{{ $autores[$veto->vetada_por]->nombre ?? '' }}</span>
                <span role="cell" class="ag-index-table__acciones">
                    @php $renovar = "veto-{$veto->usuario_id}-renovar-veto"; $quitar = "veto-{$veto->usuario_id}-quitar-veto"; @endphp
                    <x-organisms.row-actions>
                        <x-slot:transiciones>
                            <x-molecules.row-action kind="transicion" icon="history" :modal="$renovar.'-modal'" :label="__('indicadores.renovar_veto')" />
                            <x-molecules.row-action kind="transicion" icon="lock_open" :modal="$quitar.'-modal'" :label="__('indicadores.quitar_veto')" />
                        </x-slot:transiciones>
                    </x-organisms.row-actions>
                    @foreach (['renovar_veto' => 'renovar-veto', 'quitar_veto' => 'quitar-veto'] as $clave => $ruta)
                        @php $id = "veto-{$veto->usuario_id}-{$ruta}"; @endphp
                        <form id="{{ $id }}-form" method="POST" action="{{ route('panel.calificaciones.usuarios.'.$ruta, $veto->usuario_id) }}" hidden>
                            @csrf
                        </form>
                        <x-molecules.confirm-modal id="{{ $id }}-modal" form-id="{{ $id }}-form" :modal-icon="$ruta === 'quitar-veto' ? 'lock_open' : 'history'" :confirm-variant="$ruta === 'quitar-veto' ? 'success' : 'neutral'" :title="__('indicadores.'.$clave)" :message="__('indicadores.'.$clave.'_titulo_detalle')" :confirm-label="__('indicadores.'.$clave)" tone="neutral">
                            <x-atoms.textarea name="motivo" id="{{ $id }}-motivo" form="{{ $id }}-form" :label="__('indicadores.motivo')" :rows="3" required />
                        </x-molecules.confirm-modal>
                    @endforeach
                </span>
            </div>
        @endforeach
    </x-molecules.index-table>

    <x-molecules.pagination :paginator="$vetos" :aria-label="__('indicadores.paginacion')" />
@endif
