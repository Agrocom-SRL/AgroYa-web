<?php

namespace App\Dominios\Verificacion\Aplicacion;

use App\Dominios\Compartido\Contratos\Eventos\EstadoDeCuentaCambio;
use App\Dominios\Proveedores\Contratos\FichaDeSujetoProveedor;
use App\Dominios\Solicitudes\Contratos\LecturaDeFichaDeCliente;
use App\Dominios\Verificacion\Dominio\TipoSujeto;

/**
 * Tras subir o revisar un documento de la cuenta, anuncia en vivo (`CuentaActualizada`, ADR 0066) si ya no le queda nada por subir: la app
 * que la tiene abierta deja de pedirle documentos y relee su estado. Solo cuentas de app (cliente, operador y titular); el dron no tiene cuenta.
 * Lo llaman la carga y la revisión del documento, así que lo suben la persona, la oficina o lo aprueba un administrador, y sale lo mismo.
 * El proveedor y el operador se resuelven por contrato ({@see FichaDeSujetoProveedor}, desde la F-A del ADR 0100: antes de esa fase esta
 * clase vivía en `Proveedores` y leía `Proveedor`/`Operador` directo).
 */
final class AnunciarDocumentosDeCuenta
{
    public function __construct(
        private readonly EstadoDocumentalDeSujeto $documentos,
        private readonly LecturaDeFichaDeCliente $clientes,
        private readonly FichaDeSujetoProveedor $proveedores,
    ) {}

    public function ejecutar(TipoSujeto $tipo, int $sujetoId): void
    {
        [$usuarioId, $estado, $enEspera] = match ($tipo) {
            TipoSujeto::Operador, TipoSujeto::Proveedor => $this->deProveedorOOperador($tipo, $sujetoId),
            TipoSujeto::Cliente => $this->deCliente($sujetoId),
            TipoSujeto::Dron => [null, '', false],
        };

        if ($usuarioId === null) {
            return;
        }

        event(new EstadoDeCuentaCambio($usuarioId, EstadoDeCuentaCambio::DOCUMENTOS, $estado, $enEspera, $this->documentos->sinSubir($tipo->value, $sujetoId) === []));
    }

    /** @return array{0: int|null, 1: string, 2: bool} */
    private function deProveedorOOperador(TipoSujeto $tipo, int $id): array
    {
        $ficha = $this->proveedores->de($tipo->value, $id);

        return $ficha === null ? [null, '', false] : [$ficha['usuario_id'], $ficha['estado'], $ficha['en_espera']];
    }

    /** @return array{0: int|null, 1: string, 2: bool} */
    private function deCliente(int $id): array
    {
        $ficha = $this->clientes->de($id);

        return $ficha === null ? [null, '', false] : [$ficha['usuario_id'], $ficha['estado'], $ficha['en_espera']];
    }
}
