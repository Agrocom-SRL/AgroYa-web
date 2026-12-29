<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Dominio\Excepciones\CuentaEnEspera;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaNoAprobada;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaRestringida;
use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Seguridad\Contratos\CuentaNoVigente;
use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosSolicitud;
use App\Dominios\Solicitudes\Dominio\ActorSolicitud;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\EstadoNoPermiteAccion;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Dominio\Excepciones\TransicionSolicitudNoPermitida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Terreno;
use Illuminate\Support\Facades\DB;

/**
 * Vuelve a publicar una solicitud cancelada sin cargarla de nuevo (`POST /solicitudes/{id}/republicar`, ADR 0064).
 * Clona, no resucita: `cancelada` sigue siendo terminal (auditoría y penalización intactas) y la copia es una
 * solicitud nueva en `borrador` que, por defecto, se abre al mercado con {@see PublicarSolicitud} (cuenta
 * aprobada, teléfono, límites y demás guardas). Copia lo que el cliente pidió y nunca lo que pasó: ni ofertas,
 * adjudicación, rescisión, historial ni la ubicación congelada, que se recalcula al publicar.
 *
 * Idempotente: la cancelada guarda el id de su copia (`republicada_en_id`) y la copia el de su origen (único), así que un
 * segundo intento devuelve la misma copia en vez de duplicar. Si publicar falla por una regla, la copia queda en
 * `borrador` y el error sube; reintentar la publica sin crear otra.
 */
final class RepublicarSolicitud
{
    public function __construct(
        private readonly ClienteDeLaCuenta $clientes,
        private readonly ObtenerSolicitudDelCliente $solicitudes,
        private readonly MaquinaEstadosSolicitud $estados,
        private readonly PublicarSolicitud $publicar,
        private readonly CuentasVigentes $cuentas,
    ) {}

    /**
     * @return array{0: SolicitudServicio, 1: bool} la solicitud nueva y si se creó ahora (`false` = reintento).
     *
     * @throws SolicitudInvalida `solicitudAjena` (404) si no es del cliente; `terrenoNoDisponible` si su terreno ya no existe.
     * @throws EstadoNoPermiteAccion `estado_no_permite_republicar` si no está cancelada.
     * @throws CuentaEnEspera si se pide publicar y un administrador puso la cuenta «en espera».
     * @throws CuentaNoAprobada si se pide publicar y la cuenta no está aprobada (la copia queda en borrador).
     * @throws CuentaRestringida `403 cuenta_restringida` con una restricción vigente (ADR 0058).
     * @throws TransicionSolicitudNoPermitida
     * @throws CuentaNoVigente si la cuenta del cliente está vetada o eliminada.
     */
    public function ejecutar(int $usuarioId, int $solicitudId, bool $publicar = true): array
    {
        $origen = $this->solicitudes->ejecutar($usuarioId, $solicitudId);
        $cliente = $this->clientes->activo($usuarioId);

        // En espera no se republica (ADR 0066): se rechaza antes de clonar, sin dejar un borrador de más.
        if ($publicar) {
            $this->clientes->exigirSinEspera($cliente);
        }

        [$copia, $creada] = DB::transaction(function () use ($origen, $usuarioId, $cliente): array {
            $this->cuentas->bloquear([$usuarioId]);

            return $this->clonar($origen, $usuarioId, $cliente->id);
        });

        if ($publicar && $copia->estado === EstadoSolicitud::Borrador) {
            $excluido = $origen->rescindida_por === ActorSolicitud::Proveedor ? $origen->proveedor_id : null;
            $copia = $this->publicar->ejecutar($usuarioId, $copia->id, $excluido);
        }

        return [$copia->load(['terreno', 'historial']), $creada];
    }

    /** @return array{0: SolicitudServicio, 1: bool} */
    private function clonar(SolicitudServicio $origen, int $usuarioId, int $clienteId): array
    {
        // Bloquea la cancelada: dos intentos a la vez se serializan y el segundo ve la copia del primero.
        /** @var SolicitudServicio $bloqueada */
        $bloqueada = SolicitudServicio::query()->lockForUpdate()->findOrFail($origen->id);

        if ($bloqueada->republicada_en_id !== null) {
            return [SolicitudServicio::query()->where('cliente_id', $clienteId)->findOrFail($bloqueada->republicada_en_id), false];
        }

        if ($bloqueada->estado !== EstadoSolicitud::Cancelada) {
            throw EstadoNoPermiteAccion::republicar();
        }

        /** @var Terreno|null $terreno */
        $terreno = Terreno::query()->where('cliente_id', $clienteId)->find($bloqueada->terreno_id);
        if ($terreno === null) {
            throw SolicitudInvalida::terrenoNoDisponible();
        }

        $copia = $this->estados->crear(
            [...$this->atributosDe($bloqueada), 'cliente_id' => $clienteId, 'uuid_cliente' => (string) str()->uuid()],
            $usuarioId,
            ['republicada_de_id' => $bloqueada->id],
            Texto::de('solicitudes.republicada_desde', ['id' => $bloqueada->id]),
        );

        $bloqueada->forceFill(['republicada_en_id' => $copia->id])->save();

        return [$copia->refresh(), true];
    }

    /**
     * Lo que el cliente pidió. La fecha deseada vencida y la urgencia que ya no se sostiene se limpian en vez de
     * rechazar la copia: el cliente las vuelve a elegir si quiere.
     *
     * @return array<string, mixed>
     */
    private function atributosDe(SolicitudServicio $origen): array
    {
        $atributos = [
            'terreno_id' => $origen->terreno_id,
            'tipo_aplicacion' => $origen->tipo_aplicacion,
            'hectareas_solicitadas' => $origen->hectareas_solicitadas,
            'cultivo' => $origen->cultivo,
            'producto_indicado' => $origen->producto_indicado,
            'aporta_producto' => $origen->aporta_producto,
            'tipo_insumo' => $origen->tipo_insumo,
            'productos' => $origen->productos,
            'numero_aplicaciones' => $origen->numero_aplicaciones,
            'limpieza' => $origen->limpieza,
            'amplia_a_otros_departamentos' => $origen->amplia_a_otros_departamentos,
            'observaciones' => $origen->observaciones,
            'detalle_hectareas' => $origen->detalle_hectareas,
            'precio_ha_propuesto' => $origen->precio_ha_propuesto,
            'justificacion_precio' => $origen->justificacion_precio,
            'ventana_desde' => $origen->ventana_desde?->toDateString(),
            'ventana_hasta' => $origen->ventana_hasta?->toDateString(),
            'urgente' => false,
            'fecha_limite' => null,
            'motivo_urgencia' => null,
        ];

        try {
            PublicarSolicitud::validarVentanaDe($atributos['ventana_hasta'], $atributos['ventana_desde']);
        } catch (SolicitudInvalida) {
            $atributos['ventana_desde'] = $atributos['ventana_hasta'] = null;
        }

        if ($origen->urgente) {
            try {
                $urgencia = UrgenciaDeSolicitud::validar(true, $origen->fecha_limite?->toDateString(), $origen->motivo_urgencia?->value, $atributos['ventana_desde'], $atributos['ventana_hasta']);
                $atributos['urgente'] = true;
                $atributos['fecha_limite'] = $urgencia['fecha_limite'];
                $atributos['motivo_urgencia'] = $urgencia['motivo_urgencia'];
            } catch (SolicitudInvalida) {
                // La fecha límite pasó: la copia nace sin urgencia.
            }
        }

        return $atributos;
    }
}
