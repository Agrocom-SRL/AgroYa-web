<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Contratos\Eventos\ReputacionDeProveedorActualizada;
use App\Dominios\Calificaciones\Dominio\AutorCalificacion;
use App\Dominios\Calificaciones\Dominio\EstadoCalificacion;
use App\Dominios\Calificaciones\Dominio\PromedioDeCalificaciones;
use App\Dominios\Calificaciones\Dominio\SujetoCalificacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Calificacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;
use App\Dominios\Proveedores\Contratos\CalificacionDeProveedores;
use App\Dominios\Solicitudes\Contratos\ReputacionDeClientes;
use Illuminate\Support\Facades\DB;

/**
 * Recalcula la reputación de un proveedor o de un cliente desde sus calificaciones
 * visibles (política de calificación, «Promedio y umbrales»; ADR 0039) y la guarda
 * en la ficha del módulo dueño por contrato. Se llama tras cada calificación y
 * tras cada moderación. Idempotente: con las mismas calificaciones deja el mismo
 * resultado.
 *
 * Proveedor: sobre los últimos 100 servicios que recibieron alguna calificación
 * visible del cliente, el promedio ponderado por sujeto (proveedor y
 * operador). Cliente: el promedio de las últimas 100 calificaciones visibles que
 * le dieron los proveedores. Una calificación `oculta` no cuenta; una reportada
 * (`en_moderacion`) sí, hasta que un administrador decide.
 *
 * Una rescisión (ADR 0052 y 0058) suma tantas calificaciones de 1 estrella como el peso de su tramo al promedio de quien
 * rescindió (una exonerada no cuenta): al proveedor, con el peso del proveedor y su servicio en el conteo; al
 * cliente, como una estrella más de las que le dieron los proveedores. Las
 * penalizaciones se acotan a la misma ventana de 100 que las calificaciones.
 */
final class RecalcularReputacion
{
    public function __construct(
        private readonly CalificacionDeProveedores $proveedores,
        private readonly ReputacionDeClientes $clientes,
        private readonly ParametrosDeCalificacion $parametros,
    ) {}

    /**
     * Recalcula y guarda el promedio del proveedor.
     *
     * @return array{promedio: string, conteo: int}
     */
    public function deProveedor(int $proveedorId): array
    {
        $resultado = $this->promedioDeProveedor($proveedorId);

        DB::transaction(function () use ($proveedorId, $resultado): void {
            $this->proveedores->actualizar($proveedorId, $resultado['promedio'], $resultado['conteo']);

            event(new ReputacionDeProveedorActualizada($proveedorId, $resultado['promedio'], $resultado['conteo']));
        });

        return $resultado;
    }

    /**
     * El promedio del proveedor sin guardarlo. `$pesoExtra` simula una penalización nueva de ese peso (la vista previa de rescindir).
     *
     * @return array{promedio: string, conteo: int}
     */
    public function promedioDeProveedor(int $proveedorId, int $pesoExtra = 0): array
    {
        $contables = array_map(fn (EstadoCalificacion $estado): string => $estado->value, array_filter(EstadoCalificacion::cases(), fn (EstadoCalificacion $estado): bool => $estado->cuentaParaPromedio()));
        $sujetos = array_map(fn (SujetoCalificacion $sujeto): string => $sujeto->value, SujetoCalificacion::delLadoProveedor());

        $base = fn () => Calificacion::query()
            ->where('proveedor_id', $proveedorId)
            ->where('autor_rol', AutorCalificacion::Cliente->value)
            ->whereIn('sujeto_tipo', $sujetos)
            ->whereIn('estado', $contables);

        $solicitudes = $base()
            ->select('solicitud_id')
            ->groupBy('solicitud_id')
            ->orderByRaw('MAX(id) DESC')
            ->limit($this->parametros->ventana())
            ->pluck('solicitud_id')
            ->all();

        $calificaciones = $solicitudes === []
            ? []
            : $base()->whereIn('solicitud_id', $solicitudes)->get(['sujeto_tipo', 'estrellas'])
                ->map(fn (Calificacion $c): array => ['sujeto' => $c->sujeto_tipo->value, 'estrellas' => $c->estrellas])
                ->all();

        // Una rescisión suma `peso` estrellas de 1 (ADR 0058); una exonerada no cuenta y una de gracia pesa 0.
        $penalizadas = Penalizacion::query()->vigentes()
            ->where('proveedor_id', $proveedorId)
            ->where('parte', AutorCalificacion::Proveedor->value)
            ->where('peso', '>', 0)
            ->orderByDesc('id')
            ->limit($this->parametros->ventana())
            ->get(['solicitud_id', 'peso']);

        foreach ($penalizadas as $penalizada) {
            for ($i = 0; $i < $penalizada->peso; $i++) {
                $calificaciones[] = ['sujeto' => SujetoCalificacion::Proveedor->value, 'estrellas' => 1];
            }
        }

        for ($i = 0; $i < $pesoExtra; $i++) {
            $calificaciones[] = ['sujeto' => SujetoCalificacion::Proveedor->value, 'estrellas' => 1];
        }

        $promedio = PromedioDeCalificaciones::ponderado($calificaciones, $this->parametros->pesos());
        $conteo = count(array_unique([...array_map(fn ($valor): int => (int) $valor, $solicitudes), ...$penalizadas->pluck('solicitud_id')->map(fn ($v): int => (int) $v)->all()])) + ($pesoExtra > 0 ? 1 : 0);

        return ['promedio' => $promedio, 'conteo' => $conteo];
    }

    /**
     * Recalcula y guarda el promedio del cliente.
     *
     * @return array{promedio: string, conteo: int}
     */
    public function deCliente(int $clienteId): array
    {
        $resultado = $this->promedioDeCliente($clienteId);

        $this->clientes->actualizar($clienteId, $resultado['promedio'], $resultado['conteo']);

        return $resultado;
    }

    /**
     * El promedio del cliente sin guardarlo; `$pesoExtra` simula una penalización nueva.
     *
     * @return array{promedio: string, conteo: int}
     */
    public function promedioDeCliente(int $clienteId, int $pesoExtra = 0): array
    {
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

        $estrellas = [...$estrellas, ...array_fill(0, array_sum($pesos) + $pesoExtra, 1)];

        return ['promedio' => PromedioDeCalificaciones::simple($estrellas), 'conteo' => count($estrellas)];
    }
}
