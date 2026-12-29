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
    <x-molecules.index-table columns="minmax(0, 0.8fr) minmax(0, 1.2fr) minmax(0, 1.6fr) minmax(0, 0.9fr) minmax(0, 1.6fr)">
        <x-slot:head>
            <span role="columnheader">{{ __('indicadores.col_veto') }}</span>
            <span role="columnheader">{{ __('indicadores.col_vigencia') }}</span>
            <span role="columnheader">{{ __('indicadores.motivo') }}</span>
            <span role="columnheader">{{ __('indicadores.col_quien') }}</span>
            <span role="columnheader">{{ __('indicadores.acciones') }}</span>
        </x-slot:head>

        @foreach ($vetos as $veto)
            <div class="ag-index-table__row" role="row">
                <span role="cell">{{ __('indicadores.cuenta_numero', ['numero' => $veto->usuario_id]) }}</span>
                <span role="cell">{{ \Illuminate\Support\Carbon::parse($veto->vetada_en)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($veto->vence_en)->format('d/m/Y') }}</span>
                <span role="cell">{{ $veto->motivo }}</span>
                <span role="cell">{{ $autores[$veto->vetada_por]->nombre ?? '' }}</span>
                <span role="cell">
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
                        <x-molecules.confirm-modal id="{{ $id }}-modal" form-id="{{ $id }}-form" :title="__('indicadores.'.$clave)" :message="__('indicadores.'.$clave.'_titulo_detalle')" :confirm-label="__('indicadores.'.$clave)" tone="neutral">
                            <x-atoms.textarea name="motivo" id="{{ $id }}-motivo" form="{{ $id }}-form" :label="__('indicadores.motivo')" :rows="3" required />
                        </x-molecules.confirm-modal>
                    @endforeach
                </span>
            </div>
        @endforeach
    </x-molecules.index-table>

    <x-molecules.pagination :paginator="$vetos" :aria-label="__('indicadores.paginacion')" />
@endif
