<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\AltaDeContactosDeReferencia;
use App\Dominios\Seguridad\Contratos\ContactoDeReferenciaRechazado;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecContactoReferencia;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Los contactos de referencia de una cuenta (ADR 0109): hasta cinco, sin número repetido. Todo parte de la cuenta
 * recibida (invariante 5): un id ajeno responde como si no existiera. El número no es único entre cuentas ni se
 * compara con el teléfono de ninguna.
 */
final class GestionarContactosDeReferencia implements AltaDeContactosDeReferencia
{
    public const MAXIMO = 5;

    /** @return Collection<int, SecContactoReferencia> */
    public function listar(int $usuarioId): Collection
    {
        return SecContactoReferencia::query()->where('usuario_id', $usuarioId)->orderBy('id')->get();
    }

    /** @param  array{nombre: string, telefono: string}  $datos */
    public function agregar(int $usuarioId, array $datos): SecContactoReferencia
    {
        return DB::transaction(function () use ($usuarioId, $datos): SecContactoReferencia {
            $this->bloquear($usuarioId);

            if ($this->listar($usuarioId)->count() >= self::MAXIMO) {
                throw ContactoDeReferenciaRechazado::limite();
            }

            return SecContactoReferencia::query()->create([
                'usuario_id' => $usuarioId,
                'nombre' => trim($datos['nombre']),
                'telefono' => $this->numeroLibre($usuarioId, $datos['telefono']),
            ]);
        });
    }

    /** @param  array{nombre: string, telefono: string}  $datos */
    public function actualizar(int $usuarioId, int $id, array $datos): SecContactoReferencia
    {
        return DB::transaction(function () use ($usuarioId, $id, $datos): SecContactoReferencia {
            $this->bloquear($usuarioId);
            $contacto = $this->obtener($usuarioId, $id);
            $contacto->nombre = trim($datos['nombre']);
            $contacto->telefono = $this->numeroLibre($usuarioId, $datos['telefono'], $id);
            $contacto->save();

            return $contacto;
        });
    }

    public function eliminar(int $usuarioId, int $id): void
    {
        $this->obtener($usuarioId, $id)->delete();
    }

    private function obtener(int $usuarioId, int $id): SecContactoReferencia
    {
        return SecContactoReferencia::query()->where('usuario_id', $usuarioId)->find($id)
            ?? throw ContactoDeReferenciaRechazado::inexistente();
    }

    private function numeroLibre(int $usuarioId, string $crudo, ?int $salvo = null): string
    {
        $telefono = (string) ReglasDeContacto::telefono($crudo);
        $repetido = SecContactoReferencia::query()->where('usuario_id', $usuarioId)->where('telefono', $telefono)
            ->when($salvo !== null, fn ($consulta) => $consulta->whereKeyNot($salvo))->exists();

        if ($repetido) {
            throw ContactoDeReferenciaRechazado::repetido();
        }

        return $telefono;
    }

    /** Dos altas simultáneas de la misma cuenta no superan el máximo. */
    private function bloquear(int $usuarioId): void
    {
        SecUser::query()->whereKey($usuarioId)->lockForUpdate()->first();
    }
}
