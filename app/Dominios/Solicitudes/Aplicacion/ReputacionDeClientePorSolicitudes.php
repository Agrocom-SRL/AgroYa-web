<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Solicitudes\Contratos\Eventos\ClienteAvisadoPorCalificacion;
use App\Dominios\Solicitudes\Contratos\ReputacionDeClientes;
use App\Dominios\Solicitudes\Dominio\PoliticaDeCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Guarda la calificación promedio del cliente y le aplica la política de
 * calificación (ADR 0039 y 0113): bajo el umbral recibe un aviso, sin ninguna
 * limitación; si el promedio se recupera —porque un administrador moderó
 * calificaciones o llegaron mejores—, el aviso se retira. Idempotente: repetir
 * el mismo promedio no repite avisos.
 */
final class ReputacionDeClientePorSolicitudes implements ReputacionDeClientes
{
    public function __construct(private readonly ParametrosDeServicio $parametros) {}

    public function actualizar(int $clienteId, string $promedio, int $conteo): void
    {
        DB::transaction(function () use ($clienteId, $promedio, $conteo): void {
            $cliente = Cliente::query()->lockForUpdate()->find($clienteId);

            if ($cliente === null) {
                return;
            }

            $ahora = Carbon::now();
            $politica = $this->parametros->calificacionDeCliente();

            $accion = PoliticaDeCliente::evaluar(
                $promedio,
                $conteo,
                $cliente->aviso_calificacion_en !== null,
                $politica['umbral'],
                $politica['minimo_conteo'],
            );

            $cambios = ['calificacion_promedio' => $promedio, 'calificaciones_conteo' => $conteo];

            if ($accion === PoliticaDeCliente::AVISAR) {
                $cambios['aviso_calificacion_en'] = $ahora;
            }

            if ($accion === PoliticaDeCliente::RESTABLECER) {
                $cambios['aviso_calificacion_en'] = null;
            }

            $cliente->forceFill($cambios)->save();

            if ($accion === PoliticaDeCliente::AVISAR) {
                event(new ClienteAvisadoPorCalificacion($cliente->id, $cliente->usuario_id, $promedio));
            }
        });
    }

    public function clienteDeLaCuenta(int $usuarioId): ?int
    {
        $id = Cliente::query()->where('usuario_id', $usuarioId)->value('id');

        return $id === null ? null : (int) $id;
    }
}
