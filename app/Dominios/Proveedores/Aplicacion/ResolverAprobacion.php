<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Aplicacion\SeparacionDeFunciones;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeAprobacionCambiado;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeCuentaCambio;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\ConstanciaDeAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionPropia;
use App\Dominios\Compartido\Dominio\Excepciones\DocumentosIncompletos;
use App\Dominios\Compartido\Dominio\Excepciones\MotivoRequerido;
use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Dominio\OrigenCambio;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Compartido\Dominio\TransicionesAprobacion;
use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Proveedores\Aplicacion\MaquinaEstados\MaquinaEstadosAprobacion;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\HistorialEstado;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Único camino para cambiar el estado de aprobación de un proveedor o operador
 * (invariante 7 de CLAUDE.md; ADR 0032): valida la transición contra
 * la tabla de {@see TransicionesAprobacion},
 * exige motivo donde corresponde, exige los documentos obligatorios vigentes
 * para rehabilitar (aprobar no los exige, ADR 0103), deja la fila de historial con autor y motivo y
 * anuncia {@see EstadoDeAprobacionCambiado}. Todo en una transacción, con la
 * fila bloqueada: dos administradores decidiendo a la vez no se pisan.
 *
 * **Aprobación única del independiente (ADR 0096, punto 2).** Un proveedor independiente es su propio
 * operador: la misma persona tiene dos filas, `prv_proveedores` y `prv_operadores`
 * ({@see SujetosEquivalentes::otro()}). Pedir una acción sobre cualquiera de las dos aplica la MISMA
 * transición a la otra, en esta misma transacción y con las dos filas bloqueadas: se escribe un historial
 * por cada fila que de verdad cambia de estado y se avisa una sola vez (el destinatario es la misma persona
 * de los dos lados, así que un único evento alcanza). Si el otro lado ya está en el estado destino —por
 * ejemplo, quedaron desparejos por el bug corregido en el PR #658, antes de que existiera esta
 * sincronización—, no se lo toca: nada que mutar, ni historial, ni aviso para ese lado; la próxima acción
 * sobre cualquiera de los dos los deja alineados. Si en cambio el otro lado está en un estado desde el que
 * esta acción no corresponde (desincronizados de verdad, no solo adelantados), la operación entera no se
 * aplica —ni siquiera al sujeto pedido—: la transacción se revierte y la excepción indica cuál de los dos lo
 * impide. Un operador de una empresa (`tercero`) o de Agrocom (`propio`) no tiene fila de proveedor propia:
 * para ellos esto no cambia nada de lo que ya hacía.
 *
 * Quién puede decidir (el permiso por acción) lo verifica el controlador contra
 * el rol activo; quién puede reenviar (el solicitante) lo verifica el alcance
 * de la API. Acá solo se aplican las reglas del dominio. El cliente y el dron no pasan por acá: se resuelven en
 * `Solicitudes` (`CambiarEstadoDeCliente`) y en `Flota` (`ResolverAprobacionDron`).
 *
 * **Aprobación en cascada (decisión del dueño, 2026-12-21; ADR 0101).** «Aprobar» —nunca rechazar, suspender
 * ni rehabilitar— aprueba también, en la misma transacción, los documentos que la persona tiene en revisión
 * (por contrato, {@see VerificacionDocumental::aprobarEnRevision()}), para que el documento obligatorio que
 * falta siga frenando la aprobación solo cuando de verdad no se subió nada. Sus drones pendientes los aprueba
 * `Flota`, reaccionando después a `EstadoDeAprobacionCambiado` (ver `FlotaServiceProvider`): no se pide por
 * contrato para no acoplar este módulo a Flota.
 */
final class ResolverAprobacion
{
    public function __construct(
        private readonly VerificacionDocumental $documentos,
        private readonly LecturaCuentas $cuentas,
        private readonly MaquinaEstadosAprobacion $estados,
        private readonly RecordarDocumentosDeOperadores $recordatorio,
        private readonly SujetosEquivalentes $equivalentes,
    ) {}

    /**
     * @throws TransicionDeAprobacionInvalida
     * @throws MotivoRequerido
     * @throws AprobacionPropia si el actor es el titular de la cuenta que aprueba (nadie aprueba su propia cuenta).
     * @throws DocumentosIncompletos si se rehabilita a quien no tiene todos sus documentos obligatorios aprobados y vigentes.
     *
     * Si al aprobar faltan documentos, se aprueba igual (ADR 0103): el operador queda «verificado por la oficina» con autor y fecha, y
     * `$motivoDeLaOficina`, opcional, se guarda si se dio. Lo que faltaba queda en el historial. `$aprobacionTotal` viene de «Aprobar
     * todo» ({@see AprobarTodoDelOperador}) y vale también desde `rechazado`.
     */
    public function ejecutar(
        TipoSujetoProveedor $tipo,
        int $sujetoId,
        AccionAprobacion $accion,
        ?int $actorUsuarioId,
        ?string $motivo = null,
        OrigenCambio $origen = OrigenCambio::Administrador,
        ?string $motivoDeLaOficina = null,
        bool $aprobacionTotal = false,
    ): void {
        DB::transaction(function () use ($tipo, $sujetoId, $accion, $actorUsuarioId, $motivo, $origen, $motivoDeLaOficina, $aprobacionTotal): void {
            $sujeto = $this->bloquear($tipo, $sujetoId);
            $anterior = $sujeto->estado;

            $destino = $this->estados->destino($sujeto, $accion, $motivo, $aprobacionTotal);

            SeparacionDeFunciones::exigir($accion, $this->titular($sujeto), $actorUsuarioId);

            $motivoDeLaOficina = trim((string) $motivoDeLaOficina);
            $faltantes = [];

            if ($destino === EstadoAprobacion::Aprobado) {
                // Decisión del dueño (2026-12-21): aprobar a un proveedor o a un operador aprueba en
                // cascada, en la misma operación, los documentos que la persona ya subió y están en
                // revisión — así el chequeo de faltantes que sigue ya los cuenta y el panel no tiene que
                // aprobarlos aparte para destrabar al sujeto. Sus drones pendientes los aprueba `Flota`,
                // reaccionando a `EstadoDeAprobacionCambiado` más abajo (ver `FlotaServiceProvider`): no se
                // pide por contrato para no acoplar esta clase a Flota. Rechazar, suspender y rehabilitar no
                // cascadean; esto es solo para «aprobar».
                if ($accion === AccionAprobacion::Aprobar && $actorUsuarioId !== null) {
                    $this->documentos->aprobarEnRevision($tipo->value, $sujetoId, $actorUsuarioId);
                }

                $faltantes = array_map(
                    static fn (string $valor): TipoDocumento => TipoDocumento::from($valor),
                    $this->documentos->faltantes($tipo->value, $sujetoId),
                );

                // Quien fue aprobado por la oficina sin documentos vuelve a ese estado al rehabilitarlo (ADR 0062).
                $vuelve = $accion === AccionAprobacion::Rehabilitar && $this->aprobadoPorLaOficina($tipo, $sujeto);

                if ($faltantes !== [] && $accion !== AccionAprobacion::Aprobar && ! $vuelve) {
                    throw new DocumentosIncompletos($faltantes);
                }
            }

            // ADR 0096, punto 2: si `$sujeto` es la persona de un proveedor independiente, el otro lado
            // (proveedor↔operador) se bloquea y se valida ACÁ, antes de escribir nada: si de verdad no
            // corresponde (más allá de que ya haya llegado a destino), la transacción entera se revierte.
            $par = $this->equivalentes->otro($tipo, $sujetoId);

            /** @var array{sujeto: Proveedor|Operador, anterior: EstadoAprobacion, tipo: TipoSujetoProveedor, id: int}|null $sincronizacion */
            $sincronizacion = null;

            if ($par !== null) {
                $otroSujeto = $this->bloquear($par['tipo'], $par['id']);

                if ($otroSujeto->estado !== $destino) {
                    $this->estados->destino($otroSujeto, $accion, $motivo, $aprobacionTotal);
                    SeparacionDeFunciones::exigir($accion, $this->titular($otroSujeto), $actorUsuarioId);

                    $sincronizacion = ['sujeto' => $otroSujeto, 'anterior' => $otroSujeto->estado, 'tipo' => $par['tipo'], 'id' => $par['id']];
                }
            }

            $marcarPorOficina = $accion === AccionAprobacion::Aprobar && $faltantes !== [] && $sujeto instanceof Operador;
            $motivoDelHistorial = $accion === AccionAprobacion::Aprobar
                ? ConstanciaDeAprobacion::texto(
                    array_map(static fn (TipoDocumento $documento): string => Texto::de('proveedores.documentos.tipo.'.$documento->value), $faltantes),
                    $motivoDeLaOficina !== '' ? $motivoDeLaOficina : $motivo,
                    $sujeto->created_by,
                    $actorUsuarioId,
                )
                : (trim((string) $motivo) ?: null);

            $this->estados->aplicar($sujeto, $accion, $destino, $actorUsuarioId, $motivo);

            if ($marcarPorOficina) {
                $sujeto->forceFill([
                    'verificada_por_oficina_en' => Carbon::now(),
                    'verificada_por_oficina_por' => $actorUsuarioId,
                    'verificada_por_oficina_motivo' => mb_substr($motivoDeLaOficina, 0, 255) ?: null,
                ])->save();
            }

            $historial = new HistorialEstado([
                'sujeto_tipo' => $tipo,
                'sujeto_id' => $sujetoId,
                'estado_anterior' => $anterior,
                'estado_nuevo' => $destino,
                'accion' => $accion,
                'origen' => $origen,
                'actor_usuario_id' => $actorUsuarioId,
                'motivo' => $motivoDelHistorial,
            ]);
            $historial->save();

            if ($sincronizacion !== null) {
                $this->estados->aplicar($sincronizacion['sujeto'], $accion, $destino, $actorUsuarioId, $motivo);

                (new HistorialEstado([
                    'sujeto_tipo' => $sincronizacion['tipo'],
                    'sujeto_id' => $sincronizacion['id'],
                    'estado_anterior' => $sincronizacion['anterior'],
                    'estado_nuevo' => $destino,
                    'accion' => $accion,
                    'origen' => $origen,
                    'actor_usuario_id' => $actorUsuarioId,
                    'motivo' => $motivoDelHistorial,
                ]))->save();
            }

            // Un solo aviso: la persona de los dos lados es la misma (`anunciar()` ya deduplica sus cuentas).
            $this->anunciar($tipo, $sujeto, $historial->id, $accion, $motivo, $origen, $actorUsuarioId);
            $this->anunciarEnVivo($tipo, $sujeto);

            // Entra sin sus documentos y el sistema se los recuerda: el primer aviso sale ahora (ADR 0066).
            if ($marcarPorOficina) {
                $this->recordatorio->alAprobar($sujeto);
            }
        });
    }

    /** La marca la lleva el operador; en el independiente vale también para su fila de proveedor. */
    private function aprobadoPorLaOficina(TipoSujetoProveedor $tipo, Proveedor|Operador $sujeto): bool
    {
        if ($sujeto instanceof Operador) {
            return $sujeto->verificada_por_oficina_en !== null;
        }

        $par = $this->equivalentes->otro($tipo, $sujeto->id);

        return $par !== null && Operador::query()->find($par['id'])?->verificada_por_oficina_en !== null;
    }

    /**
     * La cuenta dueña del sujeto, para {@see SeparacionDeFunciones}: «nadie aprueba su propia cuenta» (ADR 0046, punto 20;
     * ADR 0044, punto 3). No es `created_by`: el administrador que dio de alta al operador en la oficina puede aprobarlo,
     * también sin sus documentos, como al cliente (ADR 0062, enmienda del 2026-12-21).
     */
    private function titular(Proveedor|Operador $sujeto): ?int
    {
        return $sujeto instanceof Operador ? $sujeto->usuario_id : $sujeto->usuario_titular_id;
    }

    private function bloquear(TipoSujetoProveedor $tipo, int $id): Proveedor|Operador
    {
        $consulta = match ($tipo) {
            TipoSujetoProveedor::Proveedor => Proveedor::query(),
            TipoSujetoProveedor::Operador => Operador::query(),
        };

        return $consulta->lockForUpdate()->findOrFail($id);
    }

    /** La app que tiene abierta la cuenta del sujeto se entera al instante del cambio de estado (ADR 0066). */
    private function anunciarEnVivo(TipoSujetoProveedor $tipo, Proveedor|Operador $sujeto): void
    {
        $usuarioId = $sujeto instanceof Operador ? $sujeto->usuario_id : $sujeto->usuario_titular_id;

        if ($usuarioId === null) {
            return;
        }

        event(new EstadoDeCuentaCambio($usuarioId, EstadoDeCuentaCambio::APROBACION, $sujeto->estado->value, $sujeto->en_espera_desde !== null, $this->documentos->sinSubir($tipo->value, $sujeto->id) === []));
    }

    /**
     * Nombre y cuentas a avisar, igual que antes resolvía `Verificacion\Aplicacion\ResolverSujeto` (hoy inalcanzable
     * desde acá: los documentos y su resolución de sujeto se mudaron a `Verificacion` en la F-A del ADR 0100). Con
     * `$sujeto` ya bloqueado en la transacción no hace falta pedirlo de nuevo por contrato.
     */
    private function anunciar(TipoSujetoProveedor $tipo, Proveedor|Operador $sujeto, int $historialId, AccionAprobacion $accion, ?string $motivo, OrigenCambio $origen, ?int $actorUsuarioId): void
    {
        [$nombre, $usuariosAAvisar] = $sujeto instanceof Proveedor
            ? [$sujeto->razon_social, $this->cuentasUnicas([$sujeto->usuario_titular_id])]
            : [$this->nombreDeCuenta($sujeto->usuario_id), $this->cuentasUnicas([$sujeto->usuario_id, $sujeto->proveedor->usuario_titular_id])];

        event(new EstadoDeAprobacionCambiado(
            sujetoTipo: $tipo->value,
            sujetoId: $sujeto->id,
            nombre: $nombre,
            historialId: $historialId,
            accion: $accion,
            motivo: $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null,
            usuariosDestinatarios: $usuariosAAvisar,
            porElSistema: $origen === OrigenCambio::Sistema,
            actorUsuarioId: $actorUsuarioId,
        ));
    }

    /**
     * @param  list<int|null>  $ids
     * @return list<int>
     */
    private function cuentasUnicas(array $ids): array
    {
        return array_values(array_unique(array_filter($ids, static fn (?int $id): bool => $id !== null)));
    }

    private function nombreDeCuenta(int $usuarioId): string
    {
        return ($this->cuentas->porIds([$usuarioId])[$usuarioId] ?? null)->nombre ?? "#{$usuarioId}";
    }
}
