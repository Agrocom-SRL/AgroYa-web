<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Compartido\Aplicacion\ExigirCuentaAprobada;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaEnEspera;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaNoAprobada;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaRestringida;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;

/**
 * Resuelve el cliente de la cuenta autenticada. Es el ancla del alcance de
 * toda la API del cliente (invariante 5 de CLAUDE.md): cada consulta parte de
 * `cliente_id`, nunca de la tabla global con un `where` agregado después.
 */
final class ClienteDeLaCuenta
{
    public function __construct(private readonly ExigirCuentaAprobada $compuerta, private readonly RestriccionesDeCuenta $restricciones) {}

    /** @throws SolicitudInvalida si la cuenta no tiene ficha de cliente. */
    public function resolver(int $usuarioId): Cliente
    {
        $cliente = Cliente::query()->where('usuario_id', $usuarioId)->first();

        if ($cliente === null) {
            throw SolicitudInvalida::sinCliente();
        }

        return $cliente;
    }

    /**
     * Como {@see resolver()} pero exige que la cuenta pueda gestionar lo suyo: sus terrenos, sus
     * contactos y sus borradores. Un cliente `pendiente` o `rechazado` puede (ADR 0046, punto 12); uno
     * `suspendido` o dado de baja solo ve lo propio y su historial.
     *
     * @throws SolicitudInvalida si la cuenta no tiene ficha o está suspendida o dada de baja.
     */
    public function activo(int $usuarioId): Cliente
    {
        $cliente = $this->resolver($usuarioId);

        if (in_array($cliente->estado, [EstadoAprobacion::Suspendido, EstadoAprobacion::Baja], true)) {
            throw SolicitudInvalida::clienteSuspendido();
        }

        return $cliente;
    }

    /**
     * Como {@see resolver()} pero exige que la cuenta esté `aprobada`: publicar una solicitud, y aceptar o
     * contraofertar, son del cliente aprobado (ADR 0046, punto 12).
     *
     * @throws SolicitudInvalida si la cuenta no tiene ficha.
     * @throws CuentaNoAprobada si no está aprobada: `403 cuenta_no_aprobada` con su estado.
     * @throws CuentaRestringida `403 cuenta_restringida` si tiene una suspensión confirmada.
     */
    public function aprobado(int $usuarioId): Cliente
    {
        $cliente = $this->resolver($usuarioId);

        $this->compuerta->exigir($cliente->estado);
        // Una suspensión que un administrador confirmó por rescisiones repetidas (ADR 0058): `403 cuenta_restringida`.
        $this->restricciones->exigirSinRestriccion($usuarioId);

        return $cliente;
    }

    /**
     * La cuenta que un administrador puso «en espera» no publica ni republica solicitudes nuevas (ADR 0066). Solo eso: aceptar, contraofertar,
     * editar lo que ya tiene, el chat, finalizar, calificar y los reclamos no pasan por acá.
     *
     * @throws CuentaEnEspera `403 cuenta_en_espera`.
     */
    public function exigirSinEspera(Cliente $cliente): void
    {
        if ($cliente->en_espera_desde !== null) {
            throw new CuentaEnEspera('cliente', $cliente->en_espera_desde->toIso8601String(), $cliente->en_espera_motivo);
        }
    }
}
