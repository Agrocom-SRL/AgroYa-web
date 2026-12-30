<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Negociacion\Dominio\MotivoDeLiberacion;
use App\Dominios\Negociacion\Dominio\ReglaDePreferente;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Reserva;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Solicitudes\Contratos\DatosSolicitudAbierta;
use Illuminate\Support\Carbon;

/**
 * La reserva de una solicitud preferente para quien tiene prioridad (ADR 0120). Es el ÚNICO lugar que responde si una cuenta puede
 * ver una solicitud ahora en lo que toca a la reserva ({@see ocultas()}): lo usan la lista, el detalle, la oferta y los avisos.
 * Nada de esto sale en la API ni en un texto.
 */
final class ReservaPreferente
{
    public function __construct(private readonly LecturaConfiguracion $configuracion) {}

    /** Si al abrirse esta solicitud corresponde reservarla. Apagada, no preferente o urgente: no. */
    public function corresponde(DatosSolicitudAbierta $solicitud): bool
    {
        return $this->encendida() && ! $solicitud->urgente && $this->regla()->esPreferente(
            $solicitud->hectareasSolicitadas,
            $solicitud->limpieza,
            $solicitud->cultivo,
            $solicitud->provinciaCodigo,
        );
    }

    public function encendida(): bool
    {
        return $this->configuracion->valor('preferentes.encendida') === '1';
    }

    public function regla(): ReglaDePreferente
    {
        $minimas = trim((string) $this->configuracion->valor('preferentes.hectareas_minimas'));

        return new ReglaDePreferente(
            (int) ($this->configuracion->valor('preferentes.criterios_exigidos') ?? 3),
            is_numeric($minimas) ? $minimas : null,
            $this->lista('preferentes.limpiezas'),
            $this->lista('preferentes.cultivos'),
            $this->lista('preferentes.provincias'),
        );
    }

    /** Se decide una sola vez, al abrir: la duración queda escrita y cambiar la configuración después no la altera. */
    public function crear(int $solicitudId, int $ciclo): void
    {
        $minutos = max(1, (int) ($this->configuracion->valor('preferentes.minutos') ?? 30));

        Reserva::query()->firstOrCreate(
            ['solicitud_id' => $solicitudId, 'ciclo' => $ciclo],
            ['hasta' => Carbon::now()->addMinutes($minutos)],
        );
    }

    /** La reserva del ciclo que aún no se dio por terminada (puede estar ya vencida). */
    public function sinLiberar(int $solicitudId, ?int $ciclo = null): ?Reserva
    {
        return Reserva::query()
            ->where('solicitud_id', $solicitudId)
            ->when($ciclo !== null, fn ($consulta) => $consulta->where('ciclo', $ciclo))
            ->whereNull('liberada_en')
            ->first();
    }

    /** Devuelve `false` si otra corrida ya la había liberado. */
    public function liberar(Reserva $reserva, MotivoDeLiberacion $motivo): bool
    {
        return Reserva::query()->whereKey($reserva->id)->whereNull('liberada_en')
            ->update(['liberada_en' => Carbon::now(), 'motivo_liberacion' => $motivo->value]) === 1;
    }

    /**
     * De estas solicitudes, las que esta cuenta no puede ver ahora: reservadas, sin que ella tenga prioridad ni una negociación
     * previa. Depende de la hora (`hasta`), no de que el programador haya corrido.
     *
     * @param  list<int>  $solicitudIds
     * @return list<int>
     */
    public function ocultas(DatosProveedor $proveedor, array $solicitudIds): array
    {
        if ($proveedor->tienePrioridad() || $solicitudIds === []) {
            return [];
        }

        $reservadas = Reserva::query()
            ->whereIn('solicitud_id', $solicitudIds)
            ->whereNull('liberada_en')
            ->where('hasta', '>', Carbon::now())
            ->pluck('solicitud_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        if ($reservadas === []) {
            return [];
        }

        $negociadas = Oferta::query()
            ->where('proveedor_id', $proveedor->id)
            ->whereIn('solicitud_id', $reservadas)
            ->pluck('solicitud_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return array_values(array_diff($reservadas, $negociadas));
    }

    public function oculta(DatosProveedor $proveedor, int $solicitudId): bool
    {
        return $this->ocultas($proveedor, [$solicitudId]) !== [];
    }

    /** @return list<string> */
    private function lista(string $clave): array
    {
        $valores = json_decode((string) $this->configuracion->valor($clave), true);

        return is_array($valores) ? array_values(array_filter($valores, 'is_string')) : [];
    }
}
