{{--
    Page: operadores/show (GET /panel/cuentas/operadores/{operador}, panel.cuentas.operadores.show)
    Ficha de revisión de un operador — arquetipo Detalle (§6.4 de
    docs/diseno/guia_pantalla_panel.md): F5 absorbe datos del proveedor (razón social, tipo,
    documento fiscal, teléfono, estado de ofertas), y la lista de operadores vinculados
    si es empresa. La cabecera tiene el estado y las acciones de aprobación que el rol
    activo puede hacer; los KPIs, los datos, los documentos con su revisión y el historial.

    Datos esperados (ver OperadoresController::show()): la cáscara de CascaraPanel,
    más $operador, $proveedor, $esIndependiente, $cuenta (?DatosCuenta), $documentos
    (list<DatosDocumento>), $documentosFaltantes, $aprobarPorOficina, $verificadaPor, $acciones,
    los permisos `$puede*`, $lineaDeTiempo, $operadoresVinculados, $nombresOperadores, $aptoParaOfertas,
    $motivosDeNoAptitud (códigos), $drones (list<DatosDronDeCuenta>|null sin permiso) y $aprobarTodo (?ResumenDeAprobacionTotal, ADR 0103).
    F6 (ADR 0096): $puedeVerSesiones, $sesionesVivas, $sesionesRevocadas, $puedeCerrarSesion,
    $aceptaciones, $eliminacion, $preferenciaAvisos, $preferenciaOperador.

    Gateada por `proveedores.operador.ver`, verificado server-side en el
    controlador; cada acción exige además su propio permiso.

    F5/ADR 0096 punto 2 (aprobación única): la ficha del proveedor ya no existe por separado, y desde
    ResolverAprobacion tampoco hace falta su propia máquina de estados acá — aprobar, rechazar, suspender,
    rehabilitar o dar de baja a este operador aplica la misma decisión al registro de proveedor de la misma
    persona, en una sola transacción. $proveedorDesparejo avisa si quedaron desparejas (p. ej. por el bug
    corregido en #658, antes de que existiera esta sincronización); la próxima acción las realinea. «En
    espera» ($esperaProveedor) sigue siendo un interruptor aparte del proveedor (ADR 0066, no es parte de la
    máquina de aprobación) y conserva su propio permiso `proveedores.proveedor.suspender`.

    F6 (ADR 0096, #648): el principio rector («todo lo que la persona crea o ve en las apps se
    puede ver en el panel») monta acá las mismas secciones que ya tiene la ficha de Clientes —
    dispositivos y sesiones (con cierre auditado), notificaciones y disponibilidad, términos
    aceptados y eliminación de cuenta — con los componentes compartidos de
    resources/views/components/organisms/cuentas, sobre la cuenta del operador (la misma persona,
    también si es el titular independiente de su proveedor).
--}}
@php
    // Sin nombre de persona en la cuenta, el nombre con el que se registró.
    $nombreOperador = $cuenta->nombre ?? ($proveedor->razon_social ?: "#{$operador->usuario_id}");
@endphp
<x-templates.panel-shell :title="$nombreOperador" :tema="$tema">
    <x-templates.panel-layout
        :menu="$menu"
        :roles="$roles"
        :rol-activo-id="$rolActivoId"
        :active-role-label="$activeRoleLabel"
        :user-name="$userName"
        :zona-horaria="$zonaHoraria ?? null"
        :notifications="$notifications"
        :menu-badges="$menuBadges"
        :version="$version"
        :vista-actual="$nombreOperador"
    >
        <div class="ag-detalle">
            @php
                $subtitulo = null;
                if ($esIndependiente && $proveedor->empresa && $proveedor->empresa !== $nombreOperador) {
                    $subtitulo = __('proveedores.operadores.detalle_subtitulo_empresa', ['empresa' => $proveedor->empresa]);
                }
            @endphp
            <x-organisms.page-header
                :title="$nombreOperador"
                :subtitle="$subtitulo"
            >
                <x-slot:chip>
                    <x-atoms.badge :variant="$operador->estado->tono()">{{ __('aprobacion.estado.'.$operador->estado->value) }}</x-atoms.badge>
                    @if ($preferenciaOperador && $preferenciaOperador['nuevas_solicitudes'] !== null)
                        <x-atoms.badge :variant="$preferenciaOperador['nuevas_solicitudes'] ? 'success' : 'neutral'">{{ $preferenciaOperador['nuevas_solicitudes'] ? __('solicitudes.cuentas.operador_disponible') : __('solicitudes.cuentas.operador_no_disponible') }}</x-atoms.badge>
                    @endif
                </x-slot:chip>
                <x-slot:actions>
                    <x-molecules.boton-volver :href="route('panel.cuentas.operadores.index')" :label="__('proveedores.operadores.volver')" />
                    @if ($aprobarTodo !== null)
                        <x-atoms.button type="button" variant="primary" icon="done_all" data-bs-toggle="modal" data-bs-target="#operador-aprobar-todo-modal">
                            {{ __('aprobacion.total.boton') }}
                        </x-atoms.button>
                    @endif
                    <x-molecules.cuentas.boton-eliminar-aprobacion :acciones="$acciones" modal-base="operador" />
                </x-slot:actions>
            </x-organisms.page-header>

            <x-organisms.cuentas.maquina-estado-aprobacion :acciones="$acciones" :estado="$operador->estado" modal-base="operador" />

            <x-organisms.cuentas.modales-aprobacion :acciones="$acciones" :estado="$operador->estado" :nombre="$nombreOperador" :aprobar-por-oficina="$aprobarPorOficina" :url-resolver="route('panel.cuentas.operadores.resolver', $operador)" modal-base="operador" />

            @if ($aprobarTodo !== null)
                <x-organisms.cuentas.aprobar-todo :resumen="$aprobarTodo" :nombre="$nombreOperador" :url="route('panel.cuentas.operadores.aprobar-todo', $operador)" modal-base="operador" />
            @endif

            @if ($errors->any())
                <x-molecules.alert-strip variant="danger" icon="error">
                    {{ $errors->first() }}
                </x-molecules.alert-strip>
            @endif

            @if ($operador->verificada_por_oficina_en)
                <x-molecules.alert-strip variant="info" icon="verified_user">
                    {{ __('proveedores.aprobacion.oficina.marca', ['fecha' => $operador->verificada_por_oficina_en->format('d/m/Y'), 'autor' => $verificadaPor ?? '—', 'motivo' => $operador->verificada_por_oficina_motivo ?: '—']) }}
                </x-molecules.alert-strip>
            @endif

            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">
                    {{ session('estado') }}
                </x-molecules.alert-strip>
            @endif

            @if ($operador->motivo_estado && in_array($operador->estado->value, ['rechazado', 'suspendido', 'baja'], true))
                <x-molecules.alert-strip variant="danger" icon="info">
                    {{ __('proveedores.proveedores.motivo_estado', ['estado' => mb_strtolower(__('aprobacion.estado.'.$operador->estado->value)), 'motivo' => $operador->motivo_estado]) }}
                </x-molecules.alert-strip>
            @endif

            <div class="ag-detalle__kpis">
                <x-molecules.stat-card
                    :label="__('proveedores.proveedores.kpi_calificacion')"
                    icon="star"
                    :value="$proveedor->calificaciones_conteo > 0 ? $proveedor->calificacion_promedio : '—'"
                    :foot="__('proveedores.proveedores.kpi_calificacion_pie', ['conteo' => $proveedor->calificaciones_conteo])"
                    state="distintivo-1"
                />
            </div>

            @php
                // Contar campos reales que se muestran
                $camposConteo = 3; // Nombre, Correo, Teléfono siempre
                if ($esIndependiente && $proveedor->empresa) {
                    $camposConteo++;
                }
                $camposConteo++; // Puede ofertar siempre
            @endphp
            <x-molecules.form-layout>
                {{-- F5: Sección de datos del operador --}}
                <x-molecules.form-section accent="primary-2" :title="__('proveedores.operadores.seccion_datos')" :count="trans_choice('proveedores.campos_contador', $camposConteo, ['cantidad' => $camposConteo])">
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.operadores.campo_nombre') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $nombreOperador }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.operadores.campo_correo') }}</p>
                        <p class="ag-detalle__campo-valor">
                            {{ $cuenta->email ?? __('proveedores.sin_dato') }}
                        </p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.proveedores.campo_telefono') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $proveedor->telefono ?? __('proveedores.sin_dato') }}</p>
                    </div>
                    {{-- Empresa de referencia opcional (ADR 0096, punto 3): solo la declara el titular
                         independiente; el operador de una empresa ya muestra la suya como «campo_proveedor». --}}
                    @if ($esIndependiente && $proveedor->empresa)
                        <div class="ag-detalle__campo">
                            <p class="ag-detalle__campo-label">{{ __('proveedores.operadores.campo_empresa') }}</p>
                            <p class="ag-detalle__campo-valor">{{ $proveedor->empresa }}</p>
                        </div>
                    @endif
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('proveedores.proveedores.campo_ofertas') }}</p>
                        <p class="ag-detalle__campo-valor"><x-atoms.badge :variant="$aptoParaOfertas ? 'success' : 'neutral'">{{ $aptoParaOfertas ? __('proveedores.proveedores.apto_si') : __('proveedores.proveedores.apto_no') }}</x-atoms.badge>
                        <span class="ag-proveedores__sub">{{ $aptoParaOfertas ? __('proveedores.proveedores.apto_si_pie') : collect($motivosDeNoAptitud)->map(fn ($codigo) => __('flota.aptitud.panel.'.$codigo))->implode(' ') }}</span></p>
                    </div>
                    @if ($preferenciaOperador && $preferenciaOperador['hectareas_minimas'])
                        <div class="ag-detalle__campo">
                            <p class="ag-detalle__campo-label">{{ __('solicitudes.cuentas.operador_hectareas_minimas') }}</p>
                            <p class="ag-detalle__campo-valor">{{ $preferenciaOperador['hectareas_minimas'] }} ha</p>
                        </div>
                        @php
                            $camposConteo++;
                        @endphp
                    @endif
                </x-molecules.form-section>

                <x-organisms.cuentas.documentos-sujeto :documentos="$documentos" :documentos-faltantes="$documentosFaltantes" :puede-ver-documentos="$puedeVerDocumentos" :items-documentos="$itemsDocumentos" :puede-subir-documentos="$puedeSubirDocumentos" sujeto-tipo="operador" :sujeto-id="$operador->id" />

                @include('seguridad::partials.contactos-referencia', ['usuarioId' => $operador->usuario_id])

                {{-- Sus drones junto a sus documentos (ADR 0103): el estado y las fotos de cada uno; se revisa y se aprueba en su ficha. --}}
                @if ($drones !== null)
                    <x-molecules.form-section accent="success" :title="__('flota.del_operador.titulo')" :count="(string) count($drones)">
                        <div class="ag-form-section__field--full">
                            @if ($drones === [])
                                <x-molecules.empty-state icon="flight" :title="__('flota.del_operador.vacio_titulo')" :detail="__('flota.del_operador.vacio_detalle')" />
                            @else
                                <x-molecules.index-table columns="minmax(0, 1.4fr) minmax(0, 0.8fr) minmax(0, 0.8fr) var(--ag-row-actions-width)">
                                    <x-slot:head>
                                        <span role="columnheader">{{ __('flota.del_operador.col_dron') }}</span>
                                        <span role="columnheader">{{ __('flota.del_operador.col_fotos') }}</span>
                                        <span role="columnheader">{{ __('flota.del_operador.col_estado') }}</span>
                                        <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                                    </x-slot:head>
                                    @foreach ($drones as $dron)
                                        <div class="ag-index-table__row" role="row">
                                            <span role="cell">{{ $dron->nombre }}@if ($dron->principal) <x-atoms.badge variant="success">{{ __('flota.del_operador.principal') }}</x-atoms.badge>@endif</span>
                                            <span role="cell">{{ trans_choice('flota.del_operador.fotos', $dron->fotos, ['cantidad' => $dron->fotos]) }}</span>
                                            <span role="cell"><x-atoms.badge :variant="\App\Dominios\Compartido\Dominio\EstadoAprobacion::from($dron->estado)->tono()">{{ __('aprobacion.estado.'.$dron->estado) }}</x-atoms.badge></span>
                                            <span role="cell" class="ag-index-table__acciones">
                                                <x-organisms.row-actions>
                                                    <x-slot:ver>
                                                        <x-molecules.row-action kind="ver" :href="route('panel.cuentas.drones.show', $dron->id)" icon="visibility" :label="__('flota.del_operador.revisar', ['nombre' => $dron->nombre])" />
                                                    </x-slot:ver>
                                                </x-organisms.row-actions>
                                            </span>
                                        </div>
                                    @endforeach
                                </x-molecules.index-table>
                            @endif
                        </div>
                    </x-molecules.form-section>
                @endif

                {{--
                    ADR 0096 punto 2 (aprobación única): un independiente es titular y operador a la vez —misma
                    persona, dos filas—; las acciones de arriba (aprobar, rechazar, suspender, rehabilitar, dar de
                    baja) ya aplican también a su registro de proveedor (ResolverAprobacion, en una sola
                    transacción), así que no hay una segunda máquina de estados que mostrar acá. Si quedaron
                    desparejas por el bug corregido en #658 (antes de que existiera esta sincronización), se avisa:
                    la próxima acción sobre este operador las realinea. «En espera» sale de esta versión (decisión
                    del dueño, 2026-12-22): no se renderiza acá — se retoma en otro PR cuando haya cobro/suscripción.
                --}}
                @if ($esIndependiente && $puedeVerProveedor && $proveedorDesparejo)
                    <x-molecules.alert-strip variant="warning" icon="sync_problem">
                        {{ __('proveedores.proveedores.aprobacion_desparejo', [
                            'estadoProveedor' => __('aprobacion.estado.'.$proveedor->estado->value),
                            'estadoOperador' => __('aprobacion.estado.'.$operador->estado->value),
                        ]) }}
                    </x-molecules.alert-strip>
                @endif

                {{-- F5: Sección de operadores vinculados (si no es independiente) --}}
                @if (!$esIndependiente && $operadoresVinculados->isNotEmpty())
                    <x-molecules.form-section accent="distintivo-1" :title="__('proveedores.proveedores.seccion_operadores')" :count="(string) $operadoresVinculados->count()">
                        <div class="ag-form-section__field--full">
                            <x-molecules.index-table columns="minmax(0, 1.4fr) minmax(0, 0.8fr) var(--ag-row-actions-width)">
                                <x-slot:head>
                                    <span role="columnheader">{{ __('proveedores.operadores.col_operador') }}</span>
                                    <span role="columnheader">{{ __('proveedores.operadores.col_estado') }}</span>
                                    <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                                </x-slot:head>
                                @foreach ($operadoresVinculados as $operadorVinculado)
                                    <div class="ag-index-table__row" role="row">
                                        <span role="cell">{{ $nombresOperadores[$operadorVinculado->usuario_id]->nombre ?? "#{$operadorVinculado->usuario_id}" }}</span>
                                        <span role="cell"><x-atoms.badge :variant="$operadorVinculado->estado->tono()">{{ __('aprobacion.estado.'.$operadorVinculado->estado->value) }}</x-atoms.badge></span>
                                        <span role="cell" class="ag-index-table__acciones">
                                            <x-organisms.row-actions>
                                                <x-slot:ver>
                                                    <x-molecules.row-action kind="ver" :href="route('panel.cuentas.operadores.show', $operadorVinculado)" icon="visibility" :label="__('proveedores.ver')" />
                                                </x-slot:ver>
                                            </x-organisms.row-actions>
                                        </span>
                                    </div>
                                @endforeach
                            </x-molecules.index-table>
                        </div>
                    </x-molecules.form-section>
                @endif

                {{-- Secciones de F6 (ADR 0096, #648): dispositivos y sesiones, términos aceptados y
                     eliminación piden su propio permiso de lectura (seguridad.sesion.ver), distinto del
                     que abre la ficha; notificaciones y disponibilidad no. Componentes compartidos con
                     la ficha de Clientes: viven en resources/views/components, no en este módulo
                     (AcoplamientoEntreModulosTest). --}}
                @if ($puedeVerSesiones)
                    <x-organisms.cuentas.seccion-dispositivos-y-sesiones
                        :sesiones-vivas="$sesionesVivas"
                        :sesiones-revocadas="$sesionesRevocadas"
                        :usuario-id="$operador->usuario_id"
                        :puede-cerrar-sesion="$puedeCerrarSesion"
                        ruta-cerrar-sesion="panel.cuentas.operadores.cerrar-sesion"
                    />

                    <x-organisms.cuentas.seccion-eliminacion-de-cuenta :eliminacion="$eliminacion" />
                @endif

                <x-slot:aside>
                    {{-- «Poner en espera» sale de esta versión (decisión del dueño, 2026-12-22): es un tema
                         para cuando haya cobro/suscripción, no una cuenta gratuita. El organism y su backend
                         siguen vivos (otro PR los retoma); acá simplemente no se muestra ni cuenta. --}}
                    @php
                        $accionesCount = collect([$celular, $correo])->filter()->count() + ($puedeRegistrarDron ? 1 : 0);
                    @endphp
                    @if ($accionesCount > 0)
                        <x-molecules.form-section accent="distintivo-2" :title="__('proveedores.operadores.acciones_titulo')" :count="(string) $accionesCount">
                            <div class="ag-form-section__field--full" style="display: flex; flex-direction: column; gap: 0.75rem;">
                                @isset($celular)
                                    <x-organisms.cuentas.cambiar-celular :celular="$celular" modal-base="operador" :nombre="$nombreOperador" :buttonBlock="true" />
                                @endisset

                                @isset($correo)
                                    <x-organisms.cuentas.cambiar-correo :correo="$correo" modal-base="operador" :nombre="$nombreOperador" :buttonBlock="true" />
                                @endisset

                                @if ($puedeRegistrarDron)
                                    <x-atoms.button
                                        :href="route('panel.cuentas.drones.create', ['operador' => $operador->id])"
                                        variant="neutral-outline"
                                        icon="add"
                                        block
                                    >
                                        {{ __('flota.alta_manual.registrar') }}
                                    </x-atoms.button>
                                @endif
                            </div>
                        </x-molecules.form-section>
                    @endif

                    <x-molecules.form-section accent="info" :title="__('proveedores.operadores.seccion_notificaciones')" :count="null">
                        <div class="ag-form-section__field--full">
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                                @forelse($preferenciaAvisos['categorias'] as $categoria)
                                    <div style="display: flex; align-items: center; gap: 0.5rem;">
                                        <x-atoms.icon :name="$categoria['activo'] ? 'notifications_active' : 'notifications_off'" />
                                        <span>{{ $categoria['titulo'] }}</span>
                                    </div>
                                @empty
                                    <p class="ag-detalle__campo-valor">{{ __('solicitudes.cuentas.preferencias_no_disponibles') }}</p>
                                @endforelse
                            </div>
                        </div>
                    </x-molecules.form-section>

                    <x-molecules.form-section accent="info" :title="__('proveedores.historial.titulo')" :count="(string) count($lineaDeTiempo)">
                        <div class="ag-form-section__field--full">
                            @if ($lineaDeTiempo === [])
                                <p class="ag-detalle__campo-valor">{{ __('proveedores.historial.vacio') }}</p>
                            @else
                                <x-molecules.timeline :items="$lineaDeTiempo" />
                            @endif
                        </div>
                    </x-molecules.form-section>

                </x-slot:aside>
            </x-molecules.form-layout>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
