<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Indicadores\Contratos\DirectorioDeSujetos;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;

final class DirectorioDeClientes implements DirectorioDeSujetos
{
    public function tipo(): string
    {
        return 'cliente';
    }

    public function usuarios(): array
    {
        return array_values(Cliente::query()->whereNotNull('usuario_id')->pluck('usuario_id')->map(fn ($id): int => (int) $id)->all());
    }

    public function sujeto(int $usuarioId): ?SujetoDelIndicador
    {
        $cliente = Cliente::query()->where('usuario_id', $usuarioId)->first(['id', 'estado']);

        return $cliente === null ? null : new SujetoDelIndicador($usuarioId, $this->tipo(), clienteId: $cliente->id, suspendida: $cliente->estado === EstadoAprobacion::Suspendido);
    }

    public function usuarioDe(string $entidad, int $id): ?int
    {
        return $entidad === 'cliente' ? Cliente::query()->whereKey($id)->first(['usuario_id'])?->usuario_id : null;
    }

    public function fichas(array $usuarioIds): array
    {
        return Cliente::query()->whereIn('usuario_id', $usuarioIds)->get(['id', 'usuario_id', 'razon_social', 'estado'])
            ->mapWithKeys(fn (Cliente $c): array => [(int) $c->usuario_id => [
                'id' => $c->id,
                'nombre' => (string) $c->razon_social,
                'suspendible' => $c->estado === EstadoAprobacion::Aprobado,
            ]])->all();
    }

    public function buscar(string $texto): array
    {
        return array_values(Cliente::query()->whereNotNull('usuario_id')
            ->where('razon_social', 'like', '%'.addcslashes($texto, '%_\\').'%')
            ->pluck('usuario_id')->map(fn ($id): int => (int) $id)->all());
    }
}
