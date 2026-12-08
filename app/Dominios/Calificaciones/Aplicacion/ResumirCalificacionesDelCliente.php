<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Contratos\CumplimientoDeLasPartes;
use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Calificaciones\Dominio\AutorCalificacion;
use App\Dominios\Calificaciones\Dominio\EstadoCalificacion;
use App\Dominios\Calificaciones\Dominio\Excepciones\CalificacionInvalida;
use App\Dominios\Calificaciones\Dominio\PromedioDeCalificaciones;
use App\Dominios\Calificaciones\Dominio\SujetoCalificacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Calificacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Solicitudes\Contratos\ReputacionDeClientes;

/**
 * El resumen de las calificaciones que recibe el cliente de la cuenta
 * (`GET /api/clientes/mi/calificaciones`): promedio, conteo y reparto por
 * estrellas de las mismas calificaciones que entran a su promedio (las últimas
 * 100 que cuentan), más una estrella por cada rescisión del cliente (ADR 0052), que también
 * informa aparte como `rescisiones`. Las reseñas una por una salen de `ListarResenasDelCliente`
 * (ADR 0051). Parte del cliente de la cuenta (invariante 5).
 */
final class ResumirCalificacionesDelCliente
{
    public function __construct(
        private readonly ReputacionDeClientes $clientes,
        private readonly ParametrosDeCalificacion $parametros,
        private readonly CumplimientoDeLasPartes $cumplimiento,
        private readonly RestriccionesDeCuenta $restricciones,
    ) {}

    /**
     * @return array{calificacion_promedio: string, calificaciones_conteo: int, por_estrellas: array<int, int>, rescisiones: int, cumplimiento: array<string, mixed>, puntos_90d: int, nivel_reincidencia: string, restriccion: array<string, mixed>|null}
     *
     * @throws CalificacionInvalida `sinCliente` (404) si la cuenta no tiene ficha de cliente.
     */
    public function ejecutar(int $usuarioId): array
    {
        $clienteId = $this->clientes->clienteDeLaCuenta($usuarioId) ?? throw CalificacionInvalida::sinCliente();

        $propia = $this->restricciones->resumenDeLaCuenta($usuarioId);

        $contables = array_map(fn (EstadoCalificacion $estado): string => $estado->value, array_filter(EstadoCalificacion::cases(), fn (EstadoCalificacion $estado): bool => $estado->cuentaParaPromedio()));

        $estrellas = Calificacion::query()
            ->where('cliente_id', $clienteId)
            ->where('autor_rol', AutorCalificacion::Proveedor->value)
            ->where('sujeto_tipo', SujetoCalificacion::Cliente->value)
            ->whereIn('estado', $contables)
            ->orderByDesc('id')
            ->limit($this->parametros->ventana())
            ->pluck('estrellas')
            ->map(fn ($valor): int => (int) $valor)
            ->all();

        $pesos = Penalizacion::query()->vigentes()
            ->where('cliente_id', $clienteId)
            ->where('parte', AutorCalificacion::Cliente->value)
            ->orderByDesc('id')
            ->limit($this->parametros->ventana())
            ->pluck('peso')
            ->map(fn ($valor): int => (int) $valor)
            ->all();

        $rescisiones = count($pesos);
        $estrellas = [...$estrellas, ...array_fill(0, array_sum($pesos), 1)];

        $porEstrellas = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        foreach ($estrellas as $valor) {
            $porEstrellas[$valor]++;
        }

        return [
            'calificacion_promedio' => PromedioDeCalificaciones::simple($estrellas),
            'calificaciones_conteo' => count($estrellas),
            'por_estrellas' => $porEstrellas,
            'rescisiones' => $rescisiones,
            'cumplimiento' => $this->cumplimiento->deCliente($clienteId, $usuarioId),
            'puntos_90d' => $propia['puntos_90d'],
            'nivel_reincidencia' => $propia['nivel'],
            'restriccion' => $propia['restriccion'],
        ];
    }
}
