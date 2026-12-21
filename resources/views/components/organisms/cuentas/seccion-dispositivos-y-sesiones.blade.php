{{--
    Sección: Dispositivos y sesiones (ADR 0096 F6)

    Muestra las sesiones vivas (accesos actuales) y revocadas (cerrados)
    de un usuario en la ficha del panel. Incluye la opción de cerrar una sesión.

    Compartida por las fichas de Clientes y Operadores (ADR 0096 F6: «todo lo que la persona crea o
    ve en las apps se puede ver en el panel», la misma sección en las dos fichas) — vive en
    resources/views/components, no en el módulo Solicitudes, porque ninguna vista de un módulo puede
    incluir la de otro (AcoplamientoEntreModulosTest).

    Props:
    - $sesionesVivas: list<array> sesiones activas
    - $sesionesRevocadas: list<array> sesiones revocadas
    - $usuarioId: int usuario dueño
    - $puedeCerrarSesion: bool permisos
    - $rutaCerrarSesion: string nombre de la ruta `POST .../cerrar-sesion/{tokenId}` de la ficha que
      incluye el componente (`panel.cuentas.clientes.cerrar-sesion` o `panel.cuentas.operadores.cerrar-sesion`).
--}}
@props(['sesionesVivas', 'sesionesRevocadas', 'usuarioId', 'puedeCerrarSesion', 'rutaCerrarSesion'])
@if ($sesionesVivas->isNotEmpty() || $sesionesRevocadas->isNotEmpty())
    <x-molecules.form-section accent="info" :title="__('solicitudes.cuentas.seccion_dispositivos')" :count="(string) ($sesionesVivas->count() + $sesionesRevocadas->count())">
        <div class="ag-form-section__field--full">
            @if ($sesionesVivas->isEmpty() && $sesionesRevocadas->isEmpty())
                <x-molecules.empty-state icon="devices" :title="__('solicitudes.cuentas.sesiones_vacio_titulo')" :detail="__('solicitudes.cuentas.sesiones_vacio_detalle')" />
            @else
                <div class="ag-tablero__scroll">
                    <table class="ag-tablero__tabla">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('solicitudes.cuentas.sesion_dispositivo') }}</th>
                                <th scope="col">{{ __('solicitudes.cuentas.sesion_creada') }}</th>
                                <th scope="col">{{ __('solicitudes.cuentas.sesion_usado') }}</th>
                                <th scope="col" class="ag-tablero__acciones">{{ __('ui.tabla.col_acciones') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sesionesVivas as $sesion)
                                <tr>
                                    <th scope="row">
                                        {{ $sesion['nombre_dispositivo'] ?? __('solicitudes.cuentas.dispositivo_sin_nombre') }}
                                        <x-atoms.badge variant="success">{{ __('solicitudes.cuentas.sesion_viva') }}</x-atoms.badge>
                                    </th>
                                    <td>{{ $sesion['created_at']->format('d/m/Y H:i') }}</td>
                                    <td>{{ $sesion['last_used_at']?->format('d/m/Y H:i') ?? '—' }}</td>
                                    <td class="ag-tablero__num">
                                        <x-organisms.row-actions>
                                            @if ($puedeCerrarSesion)
                                                <form method="POST" action="{{ route($rutaCerrarSesion, [$usuarioId, $sesion['id']]) }}" style="display: inline;">
                                                    @csrf
                                                    <x-atoms.button type="submit" variant="danger-outline" icon="logout" size="sm">
                                                        {{ __('solicitudes.cuentas.cerrar_sesion') }}
                                                    </x-atoms.button>
                                                </form>
                                            @endif
                                        </x-organisms.row-actions>
                                    </td>
                                </tr>
                            @endforeach
                            @foreach ($sesionesRevocadas as $sesion)
                                <tr style="opacity: 0.6;">
                                    <th scope="row">
                                        {{ $sesion['nombre_dispositivo'] ?? __('solicitudes.cuentas.dispositivo_sin_nombre') }}
                                        <x-atoms.badge variant="neutral">{{ __('solicitudes.cuentas.sesion_revocada') }}</x-atoms.badge>
                                    </th>
                                    <td>{{ $sesion['created_at']->format('d/m/Y H:i') }}</td>
                                    <td>{{ $sesion['deleted_at']->format('d/m/Y H:i') }}</td>
                                    <td>—</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </x-molecules.form-section>
@endif
