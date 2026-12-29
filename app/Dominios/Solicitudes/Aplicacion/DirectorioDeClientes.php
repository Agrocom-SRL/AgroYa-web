<?php

namespace App\Dominios\Solicitudes\Aplicacion;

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
        $cliente = Cliente::query()->where('usuario_id', $usuarioId)->first(['id']);

        return $cliente === null ? null : new SujetoDelIndicador($usuarioId, $this->tipo(), clienteId: $cliente->id);
    }

    public function usuarioDe(string $entidad, int $id): ?int
    {
        return $entidad === 'cliente' ? Cliente::query()->whereKey($id)->first(['usuario_id'])?->usuario_id : null;
    }
}
