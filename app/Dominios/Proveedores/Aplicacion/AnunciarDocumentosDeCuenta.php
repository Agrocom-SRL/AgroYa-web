<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Contratos\Eventos\EstadoDeCuentaCambio;
use App\Dominios\Proveedores\Dominio\TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Solicitudes\Contratos\LecturaDeFichaDeCliente;

/**
 * Tras subir o revisar un documento de la cuenta, anuncia en vivo (`CuentaActualizada`, ADR 0066) si ya no le queda nada por subir: la app
 * que la tiene abierta deja de pedirle documentos y relee su estado. Solo cuentas de app (cliente, operador y titular); el dron no tiene cuenta.
 * Lo llaman la carga y la revisión del documento, así que lo suben la persona, la oficina o lo aprueba un administrador, y sale lo mismo.
 */
final class AnunciarDocumentosDeCuenta
{
    public function __construct(private readonly EstadoDocumentalDeSujeto $documentos, private readonly LecturaDeFichaDeCliente $clientes) {}

    public function ejecutar(TipoSujeto $tipo, int $sujetoId): void
    {
        [$usuarioId, $estado, $enEspera] = match ($tipo) {
            TipoSujeto::Operador => $this->deOperador($sujetoId),
            TipoSujeto::Proveedor => $this->deProveedor($sujetoId),
            TipoSujeto::Cliente => $this->deCliente($sujetoId),
            TipoSujeto::Dron => [null, '', false],
        };

        if ($usuarioId === null) {
            return;
        }

        event(new EstadoDeCuentaCambio($usuarioId, EstadoDeCuentaCambio::DOCUMENTOS, $estado, $enEspera, $this->documentos->sinSubir($tipo->value, $sujetoId) === []));
    }

    /** @return array{0: int|null, 1: string, 2: bool} */
    private function deOperador(int $id): array
    {
        $operador = Operador::query()->find($id);

        return $operador === null ? [null, '', false] : [$operador->usuario_id, $operador->estado->value, $operador->en_espera_desde !== null];
    }

    /** @return array{0: int|null, 1: string, 2: bool} */
    private function deProveedor(int $id): array
    {
        $proveedor = Proveedor::query()->find($id);

        return $proveedor === null ? [null, '', false] : [$proveedor->usuario_titular_id, $proveedor->estado->value, $proveedor->en_espera_desde !== null];
    }

    /** @return array{0: int|null, 1: string, 2: bool} */
    private function deCliente(int $id): array
    {
        $ficha = $this->clientes->de($id);

        return $ficha === null ? [null, '', false] : [$ficha['usuario_id'], $ficha['estado'], $ficha['en_espera']];
    }
}
