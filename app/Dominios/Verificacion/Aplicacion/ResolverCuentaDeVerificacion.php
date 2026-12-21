<?php

namespace App\Dominios\Verificacion\Aplicacion;

use App\Dominios\Proveedores\Contratos\AlcanceDeSujetoProveedor;
use App\Dominios\Proveedores\Contratos\FichaDeSujetoProveedor;
use App\Dominios\Solicitudes\Contratos\FichaDeCuentaCliente;
use App\Dominios\Verificacion\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Verificacion\Dominio\TipoSujeto;

/**
 * Resuelve el sujeto de verificación de identidad de la cuenta autenticada, para las tres cuentas de app
 * (invariante 5 de CLAUDE.md; ADR 0100, puntos A.5 y B.7). Si la cuenta es de cliente, ignora cualquier
 * `sujeto_tipo`/`sujeto_id` que llegue de la app y resuelve siempre su propia ficha de cliente — nunca un id que
 * mande la app. Si es de proveedor o de operador, usa los recibidos (si puede gestionarlos) o, si no llegan, su
 * propio sujeto (su operador si es un operador, su proveedor si es el titular).
 *
 * Pide la ficha de cada sujeto por contrato (`Solicitudes\Contratos\FichaDeCuentaCliente`,
 * `Proveedores\Contratos\{AlcanceDeSujetoProveedor,FichaDeSujetoProveedor}`): este módulo no conoce `sol_clientes`,
 * `prv_proveedores` ni `prv_operadores`.
 */
final class ResolverCuentaDeVerificacion
{
    public function __construct(
        private readonly FichaDeCuentaCliente $clientes,
        private readonly AlcanceDeSujetoProveedor $alcance,
        private readonly FichaDeSujetoProveedor $fichaProveedor,
    ) {}

    /**
     * `GET /api/verificacion` y `POST /api/verificacion/documentos`: resuelve el sujeto propio o el pedido.
     *
     * @throws RegistroInvalido `esAjeno` si el sujeto pedido no es de esta cuenta, o si la cuenta no tiene ningún
     *                          sujeto de verificación (ni cliente, ni proveedor, ni operador).
     */
    public function ejecutar(int $usuarioId, ?string $sujetoTipoPedido, ?int $sujetoIdPedido): CuentaDeVerificacion
    {
        $deCliente = $this->deCliente($usuarioId);

        if ($deCliente !== null) {
            return $deCliente;
        }

        [$tipo, $sujetoId] = $this->resolverSujetoProveedor($usuarioId, $sujetoTipoPedido, $sujetoIdPedido);

        return $this->deSujetoProveedor($tipo, $sujetoId);
    }

    /**
     * `DELETE /api/verificacion/documentos/{id}`: el sujeto ya se conoce (el de un documento existente) — solo hay
     * que confirmar que esta cuenta lo puede gestionar.
     */
    public function puedeGestionar(int $usuarioId, TipoSujeto $tipo, int $sujetoId): bool
    {
        if ($tipo === TipoSujeto::Cliente) {
            return ($this->clientes->propia($usuarioId)['cliente_id'] ?? null) === $sujetoId;
        }

        return $this->alcance->puedeGestionar($usuarioId, $tipo->value, $sujetoId);
    }

    /** La ficha de un sujeto ya conocido y ya autorizado (ver {@see self::puedeGestionar()}). */
    public function conocido(int $usuarioId, TipoSujeto $tipo, int $sujetoId): CuentaDeVerificacion
    {
        if ($tipo === TipoSujeto::Cliente) {
            return $this->deCliente($usuarioId) ?? throw RegistroInvalido::sujetoAjeno();
        }

        return $this->deSujetoProveedor($tipo, $sujetoId);
    }

    private function deCliente(int $usuarioId): ?CuentaDeVerificacion
    {
        $cliente = $this->clientes->propia($usuarioId);

        if ($cliente === null) {
            return null;
        }

        return new CuentaDeVerificacion(
            TipoSujeto::Cliente,
            $cliente['cliente_id'],
            $cliente['estado'],
            $cliente['motivo_estado'],
            $cliente['verificada_por_oficina'],
        );
    }

    private function deSujetoProveedor(TipoSujeto $tipo, int $sujetoId): CuentaDeVerificacion
    {
        $ficha = $this->fichaProveedor->de($tipo->value, $sujetoId);

        if ($ficha === null) {
            throw RegistroInvalido::sujetoAjeno();
        }

        return new CuentaDeVerificacion($tipo, $sujetoId, $ficha['estado'], $ficha['motivo_estado'], $ficha['verificada_por_oficina']);
    }

    /** @return array{0: TipoSujeto, 1: int} */
    private function resolverSujetoProveedor(int $usuarioId, ?string $sujetoTipoPedido, ?int $sujetoIdPedido): array
    {
        if ($sujetoTipoPedido !== null && $sujetoIdPedido !== null) {
            if (
                ! in_array($sujetoTipoPedido, ['proveedor', 'operador'], true)
                || ! $this->alcance->puedeGestionar($usuarioId, $sujetoTipoPedido, $sujetoIdPedido)
            ) {
                throw RegistroInvalido::sujetoAjeno();
            }

            return [TipoSujeto::from($sujetoTipoPedido), $sujetoIdPedido];
        }

        $propio = $this->alcance->sujetoPropio($usuarioId);

        if ($propio === null) {
            throw RegistroInvalido::sujetoAjeno();
        }

        return [TipoSujeto::from($propio['tipo']), $propio['id']];
    }
}
