<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Compartido\Aplicacion\ExigirCuentaAprobada;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaEnEspera;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaNoAprobada;
use App\Dominios\Compartido\Dominio\SiguientePasoDeVerificacion;
use App\Dominios\Compartido\Dominio\TextoLibre;
use App\Dominios\Flota\Contratos\DatosEquipoApto;
use App\Dominios\Flota\Contratos\EquiposDeOfertas;
use App\Dominios\Flota\Contratos\FlotaDeLaCuenta;
use App\Dominios\Flota\Contratos\LecturaDrones;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Negociacion\Aplicacion\MaquinaEstados\MaquinaEstadosOferta;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Cancelacion;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Proveedores\Contratos\NombreVisibleDelProveedor;
use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use App\Dominios\Solicitudes\Contratos\DatosSolicitudNegociable;
use App\Dominios\Solicitudes\Contratos\LecturaDeDatosPropiosDelCliente;
use App\Dominios\Solicitudes\Contratos\LecturaEstadoDeCliente;
use App\Dominios\Solicitudes\Contratos\PasosDeSolicitud;
use App\Dominios\Solicitudes\Contratos\SolicitudNoNegociable;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * La negociación de punta a punta (`negociacion-contrato.md` §2 y §3): el proveedor
 * oferta (acepta el precio propuesto o contraoferta), cada parte responde a la
 * oferta vigente de la otra (acepta, contraoferta o rechaza) y el autor puede
 * retirarla. Aceptar adjudica la solicitud y cierra las demás ofertas.
 *
 * Toda decisión bloquea primero la fila de la solicitud y después las de sus
 * ofertas, siempre en ese orden, así dos aceptaciones simultáneas dejan una
 * `aceptada` y la otra con 409. El `lado` (`cliente` o `proveedor`) lo decide el
 * permiso del rol del token, no el cuerpo del request.
 */
final class Negociar
{
    public const string LADO_CLIENTE = 'cliente';

    public const string LADO_PROVEEDOR = 'proveedor';

    public function __construct(
        private readonly LecturaIntegrantesDeEquipo $integrantesDeEquipo,
        private readonly PasosDeSolicitud $solicitudes,
        private readonly LecturaProveedores $proveedores,
        private readonly NombreVisibleDelProveedor $nombreVisible,
        private readonly LecturaEquipos $equipos,
        private readonly EquiposDeOfertas $equiposDeOfertas,
        private readonly FlotaDeLaCuenta $flota,
        private readonly MaquinaEstadosOferta $estados,
        private readonly ParametrosDeNegociacion $parametros,
        private readonly Avisador $avisos,
        private readonly SinAutocontratacion $autocontratacion,
        private readonly ExigirCuentaAprobada $compuerta,
        private readonly LecturaEstadoDeCliente $estadoDeClientes,
        private readonly LecturaDeDatosPropiosDelCliente $datosPropiosDelCliente,
        private readonly VerificacionDocumental $verificacionDocumental,
        private readonly LecturaDrones $drones,
        private readonly RestriccionesDeCuenta $restricciones,
        private readonly Bloqueos $bloqueos,
        private readonly RegistroDeAvisos $registroDeAvisos,
        private readonly PartesSancionadas $sancionadas,
        private readonly CuentasVigentes $cuentas,
    ) {}

    /**
     * La primera oferta de una negociación (`POST /solicitudes/{id}/ofertas`).
     *
     * @param  array{uuid_cliente: string, tipo: string, precio_ha?: string|int|float|null, equipo_id?: int|null, nota?: string|null, justificacion_precio?: string|null}  $datos
     * @return array{0: Oferta, 1: bool} la oferta y si se creó ahora (`false` = reintento del mismo uuid).
     *
     * @throws NegociacionInvalida
     * @throws CuentaEnEspera `403 cuenta_en_espera`.
     */
    public function ofertar(int $usuarioId, int $solicitudId, array $datos): array
    {
        $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId) ?? throw NegociacionInvalida::ajeno('sin_proveedor');

        $existente = Oferta::query()->where('uuid_cliente', $datos['uuid_cliente'])->first();
        if ($existente !== null) {
            return [$this->deProveedor($existente, $proveedor, $solicitudId), false];
        }

        // Solo un proveedor aprobado oferta (ADR 0046, punto 12): `403 cuenta_no_aprobada` con su estado.
        $this->exigirAprobada(self::LADO_PROVEEDOR, $usuarioId, $proveedor);
        $this->exigirProveedorDisponible($proveedor->id, null);

        // En espera (ADR 0066): no oferta sobre solicitudes nuevas. Las negociaciones que ya tiene siguen (contraofertar y aceptar no pasan por acá).
        $espera = $this->proveedores->esperaDeLaCuenta($usuarioId);
        if ($espera !== null) {
            throw new CuentaEnEspera('proveedor', $espera->desde, $espera->motivo);
        }

        $trato = $this->cuentasDelTrato($usuarioId, $solicitudId, $proveedor->id);

        try {
            return [DB::transaction(function () use ($usuarioId, $proveedor, $solicitudId, $datos, $trato): Oferta {
                $this->cuentas->bloquear($trato);
                $solicitud = $this->bloquear($solicitudId, true);

                // Con un bloqueo vigente entre las partes la solicitud no existe para el proveedor (ADR 0047, punto 18).
                if ($this->bloqueos->hayEntre($solicitud->clienteUsuarioId, $proveedor->id)) {
                    throw NegociacionInvalida::ajeno('solicitud_ajena');
                }

                // Lo de un cliente sancionado está oculto; quien ya había negociado recibe la respuesta neutra.
                if ($this->sancionadas->cliente($solicitud->clienteUsuarioId)) {
                    throw Oferta::query()->where('solicitud_id', $solicitudId)->where('proveedor_id', $proveedor->id)->exists()
                        ? NegociacionInvalida::conflicto('otra_parte_no_disponible')
                        : NegociacionInvalida::ajeno('solicitud_ajena');
                }

                // Ni sobre lo publicado por su propia cuenta de cliente ni por otra cuenta de la misma persona (ADR 0046, punto 10).
                if ($this->autocontratacion->esPropia($solicitud->clienteUsuarioId, $proveedor->id)) {
                    throw NegociacionInvalida::dato('propia_cuenta');
                }

                $equipo = $this->equipoApto($usuarioId, $proveedor->id, $datos['equipo_id'] ?? null);
                $numero = $this->numeroDeLaNuevaNegociacion($solicitudId, $proveedor->id);
                $precio = $this->precioDeLaPrimera($solicitud, $datos);

                $oferta = $this->estados->crear([
                    'uuid_cliente' => $datos['uuid_cliente'],
                    'solicitud_id' => $solicitudId,
                    'proveedor_id' => $proveedor->id,
                    'equipo_id' => $equipo->equipoId,
                    'numero' => $numero,
                    'autor' => self::LADO_PROVEEDOR,
                    'tipo' => $datos['tipo'],
                    'precio_ha' => $precio,
                    'monto_estimado' => $this->monto($solicitud, $precio),
                    'es_definitiva' => $numero >= $this->parametros->maxOfertas(),
                    'nota' => $this->nota($datos['nota'] ?? null),
                    ...$this->justificacion($datos['justificacion_precio'] ?? null),
                    'vence_en' => $this->venceEn(),
                ]);

                $this->solicitudes->marcarConOfertas($solicitudId);
                $this->registroDeAvisos->oferto($usuarioId, $solicitudId);

                $this->avisos->avisar('oferta_recibida', "oferta_recibida:{$oferta->id}", [
                    'solicitud' => $solicitudId,
                    'proveedor' => $this->nombreVisible->de($proveedor, $this->integrantesDeEquipo->integrantes($equipo->equipoId)?->operadorId),
                    'precio' => $precio,
                ], $solicitudId, [$solicitud->clienteUsuarioId], $this->usuariosDe($proveedor->id));

                return $oferta;
            }), true];
        } catch (UniqueConstraintViolationException) {
            // Dos reintentos en paralelo, o dos ofertas vigentes del mismo proveedor: gana la primera.
            $ganadora = Oferta::query()->where('uuid_cliente', $datos['uuid_cliente'])->first();
            if ($ganadora === null) {
                throw NegociacionInvalida::conflicto('negociacion_vigente');
            }

            return [$this->deProveedor($ganadora, $proveedor, $solicitudId), false];
        }
    }

    /**
     * Responde con una contraoferta a la oferta vigente de la contraparte.
     *
     * @return array{0: Oferta, 1: bool} la oferta nueva y si se creó ahora.
     *
     * @throws NegociacionInvalida
     */
    public function contraofertar(string $lado, int $usuarioId, int $ofertaId, string $precioHa, ?string $nota, ?string $uuidCliente, ?string $justificacionPrecio = null): array
    {
        $uuidCliente ??= (string) Str::uuid();

        $previa = Oferta::query()->where('uuid_cliente', $uuidCliente)->first();
        if ($previa !== null) {
            $this->autorizar($lado, $usuarioId, $previa->id === $ofertaId ? $previa : (Oferta::query()->find($ofertaId) ?? throw NegociacionInvalida::ajeno('oferta_ajena')));

            return [$previa, false];
        }

        $trato = $this->cuentasDeLaOferta($usuarioId, $ofertaId);

        return [DB::transaction(function () use ($lado, $usuarioId, $ofertaId, $precioHa, $nota, $uuidCliente, $justificacionPrecio, $trato): Oferta {
            $this->cuentas->bloquear($trato);
            [$solicitud, $actual] = $this->bloquearConOferta($lado, $usuarioId, $ofertaId);

            // Contraofertar es de la cuenta aprobada (ADR 0046, punto 12).
            $this->exigirAprobada($lado, $usuarioId);

            $this->exigirRespondible($lado, $solicitud, $actual);
            $this->exigirPartesDisponibles($lado, $solicitud, $actual);

            if ($actual->es_definitiva) {
                throw NegociacionInvalida::conflicto('oferta_definitiva');
            }

            $this->validarPrecio($precioHa);
            if (BigDecimal::of($precioHa)->isEqualTo(BigDecimal::of((string) $actual->precio_ha))) {
                throw NegociacionInvalida::dato('precio_sin_cambio', 'precio_ha');
            }

            $precio = (string) BigDecimal::of($precioHa)->toScale(4);
            $this->estados->transicionar($actual, EstadoOferta::Reemplazada);

            $nueva = $this->estados->crear([
                'uuid_cliente' => $uuidCliente,
                'solicitud_id' => $actual->solicitud_id,
                'proveedor_id' => $actual->proveedor_id,
                'equipo_id' => $actual->equipo_id,
                'numero' => $actual->numero + 1,
                'autor' => $lado,
                'tipo' => 'contraoferta',
                'precio_ha' => $precio,
                'monto_estimado' => $this->monto($solicitud, $precio),
                'es_definitiva' => $actual->numero + 1 >= $this->parametros->maxOfertas(),
                'nota' => $this->nota($nota),
                ...$this->justificacion($justificacionPrecio),
                'oferta_anterior_id' => $actual->id,
                'vence_en' => $this->venceEn(),
            ]);

            if ($lado === self::LADO_PROVEEDOR) {
                $this->registroDeAvisos->oferto($usuarioId, $solicitud->id);
            }

            $this->avisos->avisar('oferta_recibida', "oferta_recibida:{$nueva->id}", [
                'solicitud' => $solicitud->id,
                'proveedor' => $this->nombreDeProveedor($actual->proveedor_id, $actual->equipo_id),
                'precio' => $precio,
            ], $solicitud->id, $lado === self::LADO_CLIENTE ? $this->usuariosDe($actual->proveedor_id) : [$solicitud->clienteUsuarioId], [$solicitud->clienteUsuarioId, ...$this->usuariosDe($actual->proveedor_id)]);

            return $nueva;
        }), true];
    }

    /**
     * Acepta la oferta vigente de la contraparte: adjudica la solicitud, fija el precio
     * acordado y cierra las demás ofertas vigentes. Aceptar dos veces la misma oferta
     * devuelve la misma oferta.
     *
     * @throws NegociacionInvalida
     */
    public function aceptar(string $lado, int $usuarioId, int $ofertaId): Oferta
    {
        $trato = $this->cuentasDeLaOferta($usuarioId, $ofertaId);

        return DB::transaction(function () use ($lado, $usuarioId, $ofertaId, $trato): Oferta {
            $this->cuentas->bloquear($trato);
            [$solicitud, $actual] = $this->bloquearConOferta($lado, $usuarioId, $ofertaId);

            if ($actual->estado === EstadoOferta::Aceptada && $solicitud->ofertaAdjudicadaId === $actual->id) {
                return $actual;
            }

            // Aceptar adjudica: es de la cuenta aprobada, de cualquiera de las dos partes (ADR 0046, punto 12).
            $this->exigirAprobada($lado, $usuarioId);

            if ($solicitud->estado === 'adjudicada' || $solicitud->estado === 'en_ejecucion') {
                throw NegociacionInvalida::conflicto('solicitud_ya_adjudicada');
            }

            $this->exigirRespondible($lado, $solicitud, $actual);
            $this->exigirPartesDisponibles($lado, $solicitud, $actual);

            $proveedor = $this->proveedores->proveedor($actual->proveedor_id);
            $equipo = $proveedor === null || ! $proveedor->estaAprobado() || $actual->equipo_id === null
                ? null
                : $this->equiposDeOfertas->disponible($actual->proveedor_id, $actual->equipo_id);

            if ($equipo === null || $this->equipoOcupado($equipo->equipoId, $solicitud)) {
                throw NegociacionInvalida::conflicto('equipo_no_disponible');
            }

            $this->estados->transicionar($actual, EstadoOferta::Aceptada);

            $perdedoras = Oferta::query()
                ->where('solicitud_id', $solicitud->id)
                ->where('estado', EstadoOferta::Vigente->value)
                ->whereKeyNot($actual->id)
                ->lockForUpdate()
                ->get();
            $perdedoras->each(fn (Oferta $otra) => $this->estados->transicionar($otra, EstadoOferta::Cerrada));

            try {
                $this->solicitudes->adjudicar($solicitud->id, $actual->proveedor_id, $equipo->equipoId, $actual->id, (string) $actual->precio_ha, $lado, $usuarioId);
            } catch (SolicitudNoNegociable) {
                throw NegociacionInvalida::conflicto('solicitud_ya_adjudicada');
            }

            $this->avisos->avisar('solicitud_adjudicada', "solicitud_adjudicada:{$solicitud->id}", [
                'solicitud' => $solicitud->id,
                'proveedor' => $this->nombreVisible->de($proveedor, $this->integrantesDeEquipo->integrantes($equipo->equipoId)?->operadorId),
                'precio' => (string) $actual->precio_ha,
            ], $solicitud->id, [$solicitud->clienteUsuarioId, ...$this->usuariosDe($actual->proveedor_id)]);

            // Quienes tenían una oferta vigente y no ganaron: su negociación se cerró (obligatorio).
            foreach ($perdedoras as $otra) {
                $this->avisos->avisar('oferta_no_adjudicada', "oferta_no_adjudicada:{$otra->id}", ['solicitud' => $solicitud->id], $solicitud->id, $this->usuariosDe($otra->proveedor_id));
            }

            return $actual;
        });
    }

    /**
     * Rechaza la oferta vigente de la contraparte: cierra la negociación y el proveedor no
     * puede abrir otra en esa solicitud.
     *
     * @throws NegociacionInvalida
     */
    public function rechazar(string $lado, int $usuarioId, int $ofertaId): Oferta
    {
        return DB::transaction(function () use ($lado, $usuarioId, $ofertaId): Oferta {
            [$solicitud, $actual] = $this->bloquearConOferta($lado, $usuarioId, $ofertaId);

            if ($actual->estado === EstadoOferta::Rechazada) {
                return $actual;
            }

            $this->exigirRespondible($lado, $solicitud, $actual);
            $this->estados->transicionar($actual, EstadoOferta::Rechazada);
            $this->reabrirSiNoQuedan($solicitud->id);

            $this->avisos->avisar('oferta_rechazada', "oferta_rechazada:{$actual->id}", ['solicitud' => $solicitud->id], $solicitud->id, $this->usuariosDelLado($actual->autor, $solicitud, $actual), [$solicitud->clienteUsuarioId, ...$this->usuariosDe($actual->proveedor_id)]);

            return $actual;
        });
    }

    /**
     * El autor retira su oferta mientras sigue vigente.
     *
     * @throws NegociacionInvalida
     */
    public function retirar(string $lado, int $usuarioId, int $ofertaId): Oferta
    {
        return DB::transaction(function () use ($lado, $usuarioId, $ofertaId): Oferta {
            [$solicitud, $actual] = $this->bloquearConOferta($lado, $usuarioId, $ofertaId);

            if ($actual->estado === EstadoOferta::Retirada) {
                return $actual;
            }

            if ($actual->autor !== $lado) {
                throw NegociacionInvalida::conflicto('no_es_su_turno');
            }

            $this->estados->transicionar($actual, EstadoOferta::Retirada);
            $this->reabrirSiNoQuedan($solicitud->id);

            $contraparte = $actual->autor === self::LADO_CLIENTE ? self::LADO_PROVEEDOR : self::LADO_CLIENTE;
            $this->avisos->avisar('oferta_retirada_por_autor', "oferta_retirada_por_autor:{$actual->id}", ['solicitud' => $solicitud->id], $solicitud->id, $this->usuariosDelLado($contraparte, $solicitud, $actual), [$solicitud->clienteUsuarioId, ...$this->usuariosDe($actual->proveedor_id)]);

            return $actual;
        });
    }

    /** Reabre la solicitud (`con_ofertas` → `abierta`) cuando no queda ninguna oferta vigente. */
    public function reabrirSiNoQuedan(int $solicitudId): void
    {
        if (! Oferta::query()->where('solicitud_id', $solicitudId)->where('estado', EstadoOferta::Vigente->value)->exists()) {
            $this->solicitudes->reabrirSinOfertas($solicitudId);
        }
    }

    /** @throws NegociacionInvalida `solicitud_ajena` (404) si no existe. */
    private function bloquear(int $solicitudId, bool $enMercado): DatosSolicitudNegociable
    {
        $solicitud = $this->solicitudes->datos($solicitudId, true) ?? throw NegociacionInvalida::ajeno('solicitud_ajena');

        if ($enMercado && ! $solicitud->enMercado()) {
            throw NegociacionInvalida::conflicto('solicitud_no_abierta');
        }

        return $solicitud;
    }

    /**
     * Bloquea la solicitud y después la oferta (siempre en ese orden) y comprueba que la cuenta
     * es parte de la negociación.
     *
     * @return array{0: DatosSolicitudNegociable, 1: Oferta}
     */
    private function bloquearConOferta(string $lado, int $usuarioId, int $ofertaId): array
    {
        $previa = Oferta::query()->find($ofertaId) ?? throw NegociacionInvalida::ajeno('oferta_ajena');
        $this->autorizar($lado, $usuarioId, $previa);

        $solicitud = $this->solicitudes->datos($previa->solicitud_id, true) ?? throw NegociacionInvalida::ajeno('solicitud_ajena');
        $oferta = Oferta::query()->lockForUpdate()->findOrFail($ofertaId);

        return [$solicitud, $oferta];
    }

    /**
     * La compuerta de la cuenta (ADR 0046, punto 12 y ADR 0058): el cliente y el proveedor no aprobados, o con una suspensión confirmada, entran y miran, pero
     * no ofertan, contraofertan ni aceptan. Rechazar y retirar no se frenan: salir de una negociación siempre se puede.
     *
     * @throws CuentaNoAprobada `403 cuenta_no_aprobada` con el estado de la cuenta.
     */
    private function exigirAprobada(string $lado, int $usuarioId, ?DatosProveedor $proveedor = null): void
    {
        if ($lado === self::LADO_PROVEEDOR) {
            $proveedor ??= $this->proveedores->proveedorDeLaCuenta($usuarioId);

            if ($proveedor !== null) {
                $estado = EstadoAprobacion::from($proveedor->estado);
                // Lo que falta solo se calcula cuando de verdad frena (evita la consulta extra en el camino feliz,
                // el único que migran los tests de negociación que no tocan documentos).
                $this->compuerta->exigir($estado, $estado === EstadoAprobacion::Aprobado ? [] : $this->faltaDeProveedor($estado, $proveedor));

                // Y la ficha de operador con la que actúa, aunque el proveedor siga aprobado.
                $deOperador = $this->sancionadas->estadoDeOperadorSancionado($usuarioId, $proveedor->id);
                if ($deOperador !== null) {
                    $this->compuerta->exigir($deOperador, [$deOperador->value]);
                }
            }

            // Suspensión confirmada por un administrador (ADR 0058): ofertar, contraofertar y aceptar responden `403 cuenta_restringida`.
            $this->restricciones->exigirSinRestriccion($usuarioId);

            return;
        }

        $estado = $this->estadoDeClientes->deLaCuenta($usuarioId);

        if ($estado !== null) {
            $this->compuerta->exigir($estado, $estado === EstadoAprobacion::Aprobado ? [] : $this->faltaDeCliente($usuarioId));
        }

        $this->restricciones->exigirSinRestriccion($usuarioId);
    }

    /**
     * Qué le falta al proveedor para quedar aprobado, con el mismo vocabulario que `siguiente_paso` de
     * `GET /api/proveedores/mi`: documentos (`VerificacionDocumental`, por contrato) y, si no es el
     * proveedor propio, dron (`Flota`, por contrato). Nunca por su modelo Eloquent (ADR 0003, regla 2).
     *
     * @return list<string>
     */
    private function faltaDeProveedor(EstadoAprobacion $estado, DatosProveedor $proveedor): array
    {
        if ($this->verificacionDocumental->sinSubir('proveedor', $proveedor->id) !== []) {
            return ['subir_documentos'];
        }

        if ($proveedor->tipo !== 'propio') {
            if (! $this->drones->tieneDron($proveedor->id)) {
                return ['registrar_dron'];
            }

            if (! $this->drones->tieneDronConFotosSubidas($proveedor->id)) {
                return ['subir_fotos_dron'];
            }

            // `esperar_revision_dron` es solo de la cuenta ya `aprobada` que agrega un dron nuevo: acá
            // la cuenta en sí todavía no lo está, así que con documentos y fotos del dron al día pasa a
            // `en_revision` (o al código del estado) como cualquier otro pendiente.
        }

        return match ($estado) {
            EstadoAprobacion::Pendiente => ['en_revision'],
            EstadoAprobacion::Rechazado => ['corregir'],
            EstadoAprobacion::Suspendido => ['suspendido'],
            EstadoAprobacion::Baja => ['baja'],
            EstadoAprobacion::Aprobado => [],
        };
    }

    /**
     * Como {@see faltaDeProveedor()} pero para el cliente: se lo pide a `Solicitudes` por contrato.
     *
     * @return list<string>
     */
    private function faltaDeCliente(int $usuarioId): array
    {
        $datos = $this->datosPropiosDelCliente->de($usuarioId);

        if ($datos === null) {
            return [];
        }

        $paso = SiguientePasoDeVerificacion::de(EstadoAprobacion::from($datos->estado), $datos->documentosPorSubir)->value;

        return $paso === 'listo' ? [] : [$paso];
    }

    /** @throws NegociacionInvalida 404 si la oferta no es de la cuenta. */
    public function autorizar(string $lado, int $usuarioId, Oferta $oferta): void
    {
        if ($lado === self::LADO_PROVEEDOR) {
            $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId);
            if ($proveedor === null || $proveedor->id !== $oferta->proveedor_id) {
                throw NegociacionInvalida::ajeno('oferta_ajena');
            }

            return;
        }

        $solicitud = $this->solicitudes->datos($oferta->solicitud_id);
        if ($solicitud === null || $solicitud->clienteUsuarioId !== $usuarioId) {
            throw NegociacionInvalida::ajeno('oferta_ajena');
        }
    }

    /**
     * Aceptar y contraofertar exigen que ningún lado del trato esté sancionado (ADR 0058); la cuenta que actúa ya pasó su
     * compuerta. Rechazar y retirar no pasan por acá.
     *
     * @throws NegociacionInvalida `proveedor_no_habilitado` (403) si es el propio equipo; `otra_parte_no_disponible` (409),
     *                             sin decir por qué, si es la contraparte.
     */
    private function exigirPartesDisponibles(string $lado, DatosSolicitudNegociable $solicitud, Oferta $oferta): void
    {
        if ($lado === self::LADO_PROVEEDOR) {
            $this->exigirProveedorDisponible($oferta->proveedor_id, $oferta->equipo_id);
        }

        $contraparte = $lado === self::LADO_CLIENTE
            ? $this->sancionadas->proveedor($oferta->proveedor_id, $oferta->equipo_id)
            : $this->sancionadas->cliente($solicitud->clienteUsuarioId);

        if ($contraparte) {
            throw NegociacionInvalida::conflicto('otra_parte_no_disponible');
        }
    }

    /**
     * Otra cuenta del mismo equipo está sancionada: no se cierran tratos, sin contar de quién es ni por qué.
     *
     * @throws NegociacionInvalida
     */
    private function exigirProveedorDisponible(int $proveedorId, ?int $equipoId): void
    {
        if ($this->sancionadas->proveedor($proveedorId, $equipoId)) {
            throw NegociacionInvalida::prohibido('proveedor_no_habilitado');
        }
    }

    /** Responder (aceptar, rechazar, contraofertar) exige la vigente y vigente de la contraparte, en el mercado. */
    private function exigirRespondible(string $lado, DatosSolicitudNegociable $solicitud, Oferta $oferta): void
    {
        if (! $oferta->estado->estaVigente() || $oferta->vence_en->lte(Carbon::now())) {
            throw NegociacionInvalida::conflicto('oferta_no_vigente');
        }

        if (! $solicitud->enMercado()) {
            throw NegociacionInvalida::conflicto('solicitud_no_abierta');
        }

        if ($oferta->autor === $lado) {
            throw NegociacionInvalida::conflicto('no_es_su_turno');
        }
    }

    private function deProveedor(Oferta $oferta, DatosProveedor $proveedor, int $solicitudId): Oferta
    {
        if ($oferta->proveedor_id !== $proveedor->id || $oferta->solicitud_id !== $solicitudId) {
            throw NegociacionInvalida::dato('uuid_en_uso', 'uuid_cliente');
        }

        return $oferta;
    }

    /** @throws NegociacionInvalida `equipo_no_apto` (422) si no hay un equipo apto. */
    private function equipoApto(int $usuarioId, int $proveedorId, ?int $equipoId): DatosEquipoApto
    {
        // No se oferta con el equipo de un operador sancionado.
        $aptos = array_values(array_filter(
            $this->equipos->aptosDe($proveedorId),
            fn (DatosEquipoApto $equipo): bool => ! $this->sancionadas->operador($equipo->operadorId),
        ));

        // Sin elegir equipo se oferta con el de la propia cuenta, el de su dron principal (ADR 0105), antes que con el de otro operador.
        if ($equipoId === null) {
            $propios = $this->equipos->equiposDeCuenta($usuarioId);
            usort($aptos, static fn (DatosEquipoApto $a, DatosEquipoApto $b): int => in_array($b->equipoId, $propios, true) <=> in_array($a->equipoId, $propios, true));
        }

        foreach ($aptos as $equipo) {
            if ($equipoId === null || $equipo->equipoId === $equipoId) {
                return $equipo;
            }
        }

        // El código no cambia; el texto dice la causa concreta (ADR 0103).
        throw NegociacionInvalida::equipoNoApto($this->flota->motivosDeNoAptitud($proveedorId, $equipoId));
    }

    /** El equipo está ocupado si su operador o su dron ya tienen un trabajo en esas fechas, aunque fuera con otro equipo (ADR 0105). */
    private function equipoOcupado(int $equipoId, DatosSolicitudNegociable $solicitud): bool
    {
        foreach ($this->equiposDeOfertas->conLosMismosIntegrantes($equipoId) as $id) {
            if ($this->solicitudes->equipoOcupado($id, $solicitud->ventanaDesde, $solicitud->ventanaHasta, $solicitud->id)) {
                return true;
            }
        }

        return false;
    }

    /**
     * El número de la oferta con que arranca una negociación: 1, o el siguiente impar si el
     * proveedor ya tuvo una cerrada por vencimiento o retiro.
     *
     * @throws NegociacionInvalida si hay una negociación vigente o cerrada para siempre.
     */
    private function numeroDeLaNuevaNegociacion(int $solicitudId, int $proveedorId): int
    {
        $previas = Oferta::query()->where('solicitud_id', $solicitudId)->where('proveedor_id', $proveedorId)->get();

        if ($previas->contains(fn (Oferta $o): bool => $o->estado === EstadoOferta::Vigente)) {
            throw NegociacionInvalida::conflicto('negociacion_vigente');
        }

        if ($previas->contains(fn (Oferta $o): bool => $o->estado === EstadoOferta::Rechazada || $o->estado === EstadoOferta::Aceptada)
            || Cancelacion::query()->where('solicitud_id', $solicitudId)->where('proveedor_id', $proveedorId)->exists()) {
            throw NegociacionInvalida::conflicto('negociacion_cerrada');
        }

        $maximo = (int) $previas->max('numero');
        $numero = $maximo === 0 ? 1 : ($maximo % 2 === 0 ? $maximo + 1 : $maximo + 2);

        if ($numero > $this->parametros->maxOfertas()) {
            throw NegociacionInvalida::conflicto('negociacion_cerrada');
        }

        return $numero;
    }

    /** @param  array{tipo: string, precio_ha?: string|int|float|null}  $datos */
    private function precioDeLaPrimera(DatosSolicitudNegociable $solicitud, array $datos): string
    {
        $propuesto = (string) BigDecimal::of((string) $solicitud->precioHaPropuesto)->toScale(4);

        if ($datos['tipo'] === 'acepta_propuesta') {
            return $propuesto;
        }

        $precio = (string) ($datos['precio_ha'] ?? '');
        $this->validarPrecio($precio);

        if (BigDecimal::of($precio)->isEqualTo(BigDecimal::of($propuesto))) {
            throw NegociacionInvalida::dato('precio_igual_propuesto', 'precio_ha');
        }

        return (string) BigDecimal::of($precio)->toScale(4);
    }

    /** @throws NegociacionInvalida */
    private function validarPrecio(string $precio): void
    {
        if ($precio === '' || ! is_numeric($precio) || BigDecimal::of($precio)->isLessThanOrEqualTo(0)) {
            throw NegociacionInvalida::dato('precio_invalido', 'precio_ha');
        }

        if (BigDecimal::of($precio)->isGreaterThan(BigDecimal::of($this->parametros->precioMaximo()))) {
            throw NegociacionInvalida::dato('precio_excede_maximo', 'precio_ha', ['maximo' => $this->parametros->precioMaximo()]);
        }
    }

    private function monto(DatosSolicitudNegociable $solicitud, string $precioHa): string
    {
        return (string) BigDecimal::of($solicitud->hectareasSolicitadas)->multipliedBy(BigDecimal::of($precioHa))->toScale(2, RoundingMode::HalfUp);
    }

    /** `ahora + vigencia de la oferta`: la oferta vence por su propio parámetro; la solicitud no la acota porque no vence. */
    private function venceEn(): Carbon
    {
        return Carbon::now()->addHours($this->parametros->vigenciaOfertaHoras());
    }

    /**
     * La justificación del precio de esta oferta (ADR 0049), saneada; solo viaja si el autor la escribió.
     *
     * @return array<string, string>
     */
    private function justificacion(?string $texto): array
    {
        $limpio = TextoLibre::sanear($texto);

        return $limpio === null ? [] : ['justificacion_precio' => $limpio];
    }

    private function nota(?string $nota): ?string
    {
        $nota = $nota === null ? null : trim($nota);

        return $nota === '' ? null : $nota;
    }

    private function nombreDeProveedor(int $proveedorId, ?int $equipoId): string
    {
        $proveedor = $this->proveedores->proveedor($proveedorId);

        return $proveedor === null ? '' : $this->nombreVisible->de($proveedor, $equipoId === null ? null : $this->integrantesDeEquipo->integrantes($equipoId)?->operadorId);
    }

    /**
     * Las cuentas de un lado de la negociación: el cliente de la solicitud o los usuarios del proveedor de la oferta.
     *
     * @return list<int>
     */
    private function usuariosDelLado(string $lado, DatosSolicitudNegociable $solicitud, Oferta $oferta): array
    {
        return $lado === self::LADO_CLIENTE ? [$solicitud->clienteUsuarioId] : $this->usuariosDe($oferta->proveedor_id);
    }

    /**
     * Quién actúa y las cuentas de las dos partes: se bloquean antes que la solicitud y la oferta (ADR 0116).
     *
     * @return list<int>
     */
    private function cuentasDelTrato(int $usuarioId, int $solicitudId, int $proveedorId): array
    {
        return array_values(array_filter([
            $usuarioId,
            $this->solicitudes->datos($solicitudId)?->clienteUsuarioId,
            $this->proveedores->proveedor($proveedorId)?->usuarioTitularId,
        ]));
    }

    /** @return list<int> */
    private function cuentasDeLaOferta(int $usuarioId, int $ofertaId): array
    {
        $oferta = Oferta::query()->find($ofertaId);

        // La oferta que no existe la rechaza la autorización, con su respuesta.
        return $oferta === null ? [$usuarioId] : $this->cuentasDelTrato($usuarioId, $oferta->solicitud_id, $oferta->proveedor_id);
    }

    /** @return list<int> */
    private function usuariosDe(int $proveedorId): array
    {
        return $this->proveedores->usuariosDeAviso($proveedorId);
    }
}
