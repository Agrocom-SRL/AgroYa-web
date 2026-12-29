<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Dominio\TextoLibre;
use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosSolicitud;
use App\Dominios\Solicitudes\Dominio\AportaProducto;
use App\Dominios\Solicitudes\Dominio\DisposicionLotes;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Dominio\LimpiezaTerreno;
use App\Dominios\Solicitudes\Dominio\TipoAplicacionServicio;
use App\Dominios\Solicitudes\Dominio\TipoInsumoSolicitud;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Terreno;
use Brick\Math\BigDecimal;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Crea una solicitud de servicio en `borrador` (especificación §10.1,
 * `POST /solicitudes`). Es idempotente por `uuid_cliente` (invariante 1 de
 * CLAUDE.md): reintentar el mismo uuid devuelve la solicitud ya creada y nunca
 * una segunda. El precio por hectárea propuesto puede venir al crearla o fijarse
 * antes de publicar; es obligatorio para abrirla al mercado. El contacto de
 * referencia se elige entre los del cliente; una empresa sin elección usa su
 * contacto principal. El tipo de insumo, los productos del catálogo, el número
 * de aplicaciones y la urgencia (fecha límite y motivo) son del cliente; la
 * limpieza, si no la envía, se copia del
 * terreno. Los campos nuevos solo se escriben cuando traen valor.
 */
final class CrearSolicitud
{
    public function __construct(
        private readonly ClienteDeLaCuenta $clientes,
        private readonly MaquinaEstadosSolicitud $estados,
        private readonly CuentasVigentes $cuentas,
    ) {}

    /**
     * @param  array{uuid_cliente: string, terreno_id: int, tipo_aplicacion: string, hectareas_solicitadas: string|int|float, cultivo?: ?string, producto_indicado?: ?string, aporta_producto?: ?string, amplia_a_otros_departamentos?: bool, ventana_desde?: ?string, ventana_hasta?: ?string, urgente?: ?bool, observaciones?: ?string, precio_ha_propuesto?: string|int|float|null, justificacion_precio?: ?string, tipo_insumo?: ?string, productos?: ?list<string>, numero_aplicaciones?: ?int, fecha_limite?: ?string, motivo_urgencia?: ?string, limpieza?: ?string, disposicion_lotes?: ?string, detalle_hectareas?: ?string}  $datos
     * @return array{0: SolicitudServicio, 1: bool} la solicitud y si se creó ahora (`false` = reintento).
     *
     * @throws SolicitudInvalida
     */
    public function ejecutar(int $usuarioId, array $datos): array
    {
        // La fila de la cuenta, antes que nada: un veto o una eliminación a la vez esperan o la encuentran rechazada (ADR 0116).
        return DB::transaction(function () use ($usuarioId, $datos): array {
            $this->cuentas->bloquear([$usuarioId]);

            return $this->crear($usuarioId, $datos);
        });
    }

    /**
     * @param  array{uuid_cliente: string, terreno_id: int, tipo_aplicacion: string, hectareas_solicitadas: string|int|float, cultivo?: ?string, producto_indicado?: ?string, aporta_producto?: ?string, amplia_a_otros_departamentos?: bool, ventana_desde?: ?string, ventana_hasta?: ?string, urgente?: ?bool, observaciones?: ?string, precio_ha_propuesto?: string|int|float|null, justificacion_precio?: ?string, tipo_insumo?: ?string, productos?: ?list<string>, numero_aplicaciones?: ?int, fecha_limite?: ?string, motivo_urgencia?: ?string, limpieza?: ?string, disposicion_lotes?: ?string, detalle_hectareas?: ?string}  $datos
     *
     * @return array{0: SolicitudServicio, 1: bool}
     */
    private function crear(int $usuarioId, array $datos): array
    {
        $cliente = $this->clientes->activo($usuarioId);

        $existente = SolicitudServicio::query()->where('uuid_cliente', $datos['uuid_cliente'])->first();
        if ($existente !== null) {
            return [$this->deLaCuenta($existente, $cliente->id), false];
        }

        /** @var Terreno|null $terreno */
        $terreno = Terreno::query()->where('cliente_id', $cliente->id)->find($datos['terreno_id']);
        if ($terreno === null) {
            throw SolicitudInvalida::terrenoAjeno();
        }

        $hectareas = BigDecimal::of((string) $datos['hectareas_solicitadas']);
        if ($hectareas->isGreaterThan(BigDecimal::of($terreno->hectareas))) {
            throw SolicitudInvalida::hectareasExcedenTerreno((string) $hectareas, $terreno->hectareas);
        }

        PublicarSolicitud::validarVentanaDe($datos['ventana_hasta'] ?? null, $datos['ventana_desde'] ?? null);

        $urgente = (bool) ($datos['urgente'] ?? false);
        $urgencia = UrgenciaDeSolicitud::validar(
            $urgente,
            $datos['fecha_limite'] ?? null,
            $datos['motivo_urgencia'] ?? null,
            $datos['ventana_desde'] ?? null,
            $datos['ventana_hasta'] ?? null,
        );

        $productos = $datos['productos'] ?? [];
        $productoIndicado = trim((string) ($datos['producto_indicado'] ?? ''));
        if ($productoIndicado === '') {
            // Solo marcó productos del catálogo: el texto que leen el panel y las apps es su lista de nombres.
            $productoIndicado = implode(', ', array_map(fn (string $codigo): string => Texto::de("solicitudes.productos.{$codigo}"), $productos));
        }

        $precio = isset($datos['precio_ha_propuesto']) ? (string) $datos['precio_ha_propuesto'] : null;
        if ($precio !== null) {
            PublicarSolicitud::validarPrecioDe($precio);
        }

        $atributos = [
            'uuid_cliente' => $datos['uuid_cliente'],
            'cliente_id' => $cliente->id,
            'terreno_id' => $terreno->id,
            'tipo_aplicacion' => TipoAplicacionServicio::from($datos['tipo_aplicacion']),
            'hectareas_solicitadas' => (string) $hectareas,
            'cultivo' => $datos['cultivo'] ?? $terreno->cultivo,
            'producto_indicado' => $productoIndicado,
            'aporta_producto' => AportaProducto::from($datos['aporta_producto'] ?? AportaProducto::Cliente->value),
            'ventana_desde' => $datos['ventana_desde'] ?? null,
            'ventana_hasta' => $datos['ventana_hasta'] ?? null,
            'urgente' => $urgente,
            'amplia_a_otros_departamentos' => (bool) ($datos['amplia_a_otros_departamentos'] ?? false),
            'observaciones' => $datos['observaciones'] ?? null,
            'detalle_hectareas' => $datos['detalle_hectareas'] ?? null,
            'precio_ha_propuesto' => $precio,
        ];

        $limpieza = isset($datos['limpieza']) ? LimpiezaTerreno::from($datos['limpieza']) : $terreno->limpieza;

        // Solo se escriben si traen valor: así una base sin estas columnas sigue creando solicitudes.
        $atributos += array_filter([
            'tipo_insumo' => isset($datos['tipo_insumo']) ? TipoInsumoSolicitud::from($datos['tipo_insumo']) : null,
            'productos' => $productos === [] ? null : $productos,
            'numero_aplicaciones' => isset($datos['numero_aplicaciones']) ? (int) $datos['numero_aplicaciones'] : null,
            'fecha_limite' => $urgencia['fecha_limite'],
            'motivo_urgencia' => $urgencia['motivo_urgencia'],
            'limpieza' => $limpieza,
            'disposicion_lotes' => isset($datos['disposicion_lotes']) ? DisposicionLotes::from($datos['disposicion_lotes']) : null,
        ], fn (mixed $valor): bool => $valor !== null);

        // Solo se escribe si el cliente la dio (ADR 0049).
        $justificacion = TextoLibre::sanear($datos['justificacion_precio'] ?? null);
        if ($justificacion !== null) {
            $atributos['justificacion_precio'] = $justificacion;
        }

        try {
            $solicitud = $this->estados->crear($atributos, $usuarioId);
        } catch (QueryException $excepcion) {
            // Dos reintentos en paralelo: gana el primero y el segundo recibe esa misma fila.
            $ganadora = SolicitudServicio::query()->where('uuid_cliente', $datos['uuid_cliente'])->first();
            if ($ganadora === null) {
                throw $excepcion;
            }

            return [$this->deLaCuenta($ganadora, $cliente->id), false];
        }

        return [$solicitud->refresh(), true];
    }

    /** Un `uuid_cliente` ya usado por OTRO cliente no se revela: se rechaza como en uso. */
    private function deLaCuenta(SolicitudServicio $solicitud, int $clienteId): SolicitudServicio
    {
        if ($solicitud->cliente_id !== $clienteId) {
            throw SolicitudInvalida::uuidEnUso();
        }

        return $solicitud;
    }
}
